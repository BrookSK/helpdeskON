<?php

class CrmBoard
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // =========================================
    // BOARDS
    // =========================================

    public function findById($id)
    {
        return $this->db->fetch("SELECT * FROM crm_boards WHERE id = ?", [$id]);
    }

    /**
     * Lista os boards ativos. Boards com visibility='admin' só aparecem para
     * super_admin (usado pela Prospecção Automática).
     * @param string|null $role papel do usuário atual (para filtrar visibilidade)
     */
    public function getAll($role = null)
    {
        // Detecta se a coluna visibility existe (migration pode não ter rodado ainda)
        $hasVisibility = false;
        try {
            $col = $this->db->fetch(
                "SELECT COUNT(*) c FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'crm_boards' AND COLUMN_NAME = 'visibility'"
            );
            $hasVisibility = ((int)($col['c'] ?? 0) > 0);
        } catch (\Throwable $e) { $hasVisibility = false; }

        $where = "b.is_active = 1";
        if ($hasVisibility && $role !== 'super_admin') {
            $where .= " AND (b.visibility IS NULL OR b.visibility <> 'admin')";
        }

        return $this->db->fetchAll(
            "SELECT b.*, u.name as created_by_name,
                    (SELECT COUNT(*) FROM crm_cards c 
                     JOIN crm_columns col ON c.column_id = col.id 
                     WHERE col.board_id = b.id) as total_cards
             FROM crm_boards b
             LEFT JOIN users u ON b.created_by = u.id
             WHERE {$where}
             ORDER BY b.created_at DESC"
        );
    }

    public function create($data)
    {
        return $this->db->insert('crm_boards', $data);
    }

    public function update($id, $data)
    {
        return $this->db->update('crm_boards', $data, 'id = ?', [$id]);
    }

    /**
     * Exclui o board e TODO o seu conteúdo (colunas, cards e atividades).
     * Faz a limpeza explícita em ordem para funcionar mesmo que as FKs
     * com ON DELETE CASCADE não estejam habilitadas no banco.
     */
    public function delete($id)
    {
        // IDs das colunas do board
        $columns = $this->db->fetchAll("SELECT id FROM crm_columns WHERE board_id = ?", [$id]);
        $columnIds = array_column($columns, 'id');

        if (!empty($columnIds)) {
            $placeholders = implode(',', array_fill(0, count($columnIds), '?'));

            // IDs dos cards dessas colunas
            $cards = $this->db->fetchAll(
                "SELECT id FROM crm_cards WHERE column_id IN ($placeholders)",
                $columnIds
            );
            $cardIds = array_column($cards, 'id');

            $this->cancelCardCommissions($cardIds);

            // Atividades dos cards
            if (!empty($cardIds)) {
                $cardPlaceholders = implode(',', array_fill(0, count($cardIds), '?'));
                $this->db->query(
                    "DELETE FROM crm_card_activities WHERE card_id IN ($cardPlaceholders)",
                    $cardIds
                );
            }

            // Cards das colunas
            $this->db->query(
                "DELETE FROM crm_cards WHERE column_id IN ($placeholders)",
                $columnIds
            );

            // Colunas do board
            $this->db->delete('crm_columns', 'board_id = ?', [$id]);
        }

        // Por fim, o board
        return $this->db->delete('crm_boards', 'id = ?', [$id]);
    }

    // =========================================
    // COLUNAS
    // =========================================

    public function getColumns($boardId)
    {
        return $this->db->fetchAll(
            "SELECT * FROM crm_columns WHERE board_id = ? ORDER BY position ASC",
            [$boardId]
        );
    }

    public function findColumn($id)
    {
        return $this->db->fetch("SELECT * FROM crm_columns WHERE id = ?", [$id]);
    }

    public function createColumn($data)
    {
        // Pegar próxima posição
        $last = $this->db->fetch(
            "SELECT MAX(position) as max_pos FROM crm_columns WHERE board_id = ?",
            [$data['board_id']]
        );
        $data['position'] = ($last['max_pos'] ?? -1) + 1;

        return $this->db->insert('crm_columns', $data);
    }

    public function updateColumn($id, $data)
    {
        return $this->db->update('crm_columns', $data, 'id = ?', [$id]);
    }

    public function deleteColumn($id)
    {
        // Os cards da coluna saem junto (FK em cascata): cancela as comissões pendentes deles.
        $this->cancelCardCommissions(array_column(
            $this->db->fetchAll("SELECT id FROM crm_cards WHERE column_id = ?", [$id]), 'id'
        ));
        return $this->db->delete('crm_columns', 'id = ?', [$id]);
    }

    /**
     * Card excluído não paga comissão: as pendentes ligadas a ele viram
     * canceladas (as já pagas ficam). Sem a migration 173, não faz nada.
     */
    private function cancelCardCommissions(array $cardIds): void
    {
        if (empty($cardIds)) return;
        try {
            (new CrmCommissionSync())->cancelPendingForCards($cardIds);
        } catch (\Throwable $e) {
            if (class_exists('Logger')) Logger::error('Falha ao cancelar comissões de cards excluídos', ['cards' => $cardIds, 'error' => $e->getMessage()]);
        }
    }

    public function reorderColumns($boardId, $columnIds)
    {
        foreach ($columnIds as $position => $columnId) {
            $this->db->update('crm_columns', ['position' => $position], 'id = ? AND board_id = ?', [$columnId, $boardId]);
        }
    }

    // =========================================
    // CARDS
    // =========================================

    /** Colunas de perfil do contato (cargo/empresa/e-mail) para o card, conforme o schema. */
    private function contactProfileSelect()
    {
        $sel = ", wc.lead_email";
        $sel .= SchemaInfo::hasColumn('whatsapp_contacts', 'job_title') ? ", wc.job_title" : ", NULL AS job_title";
        $sel .= SchemaInfo::hasColumn('whatsapp_contacts', 'company_name') ? ", wc.company_name" : ", NULL AS company_name";
        $sel .= SchemaInfo::hasColumn('whatsapp_contacts', 'linkedin_url') ? ", wc.linkedin_url" : ", NULL AS linkedin_url";
        return $sel;
    }

    /** Cards carregados por vez em cada coluna do quadro ("Carregar mais" traz os próximos). */
    public const CARDS_PAGE_SIZE = 50;

    /**
     * Cards da coluna na ordem do gestor (position, id).
     *
     * @param int|null $limit  null = todos
     * @param array    $filter q (nome, telefone, e-mail, cargo, empresa) e label (id da etiqueta
     *                         do card ou do lead) — a busca do quadro, feita no banco porque a
     *                         tela só tem parte dos cards
     */
    public function getCards($columnId, ?int $limit = null, int $offset = 0, array $filter = [])
    {
        $params = [(int) $columnId];
        $where = $this->cardFilterSql($filter, $params);
        $sql = "SELECT c.*, u.name as assigned_name, wc.contact_name, wc.phone as contact_phone" . $this->contactProfileSelect() . ",
                    cb.investment_range, cb.lead_temperature, cb.notes AS briefing_notes, ls.score AS engagement_score,
                    l.name as label_name, l.color as label_color
             FROM crm_cards c
             LEFT JOIN users u ON c.assigned_to = u.id
             LEFT JOIN whatsapp_contacts wc ON c.contact_id = wc.id
             LEFT JOIN commercial_briefings cb ON cb.contact_id = c.contact_id
             LEFT JOIN lead_score ls ON ls.contact_id = c.contact_id
             LEFT JOIN whatsapp_labels l ON c.label_id = l.id
             WHERE c.column_id = ?{$where}
             ORDER BY c.position ASC, c.id ASC";
        if ($limit !== null) $sql .= " LIMIT " . max(1, $limit) . " OFFSET " . max(0, $offset);
        return $this->db->fetchAll($sql, $params);
    }

    /** Quantos cards a coluna tem (com o mesmo filtro de getCards). */
    public function countCards($columnId, array $filter = []): int
    {
        $params = [(int) $columnId];
        $where = $this->cardFilterSql($filter, $params);
        $r = $this->db->fetch(
            "SELECT COUNT(*) AS n FROM crm_cards c LEFT JOIN whatsapp_contacts wc ON c.contact_id = wc.id
             WHERE c.column_id = ?{$where}",
            $params
        );
        return (int) ($r['n'] ?? 0);
    }

    /** Condições extras (" AND ...") da busca do quadro. Aliases: c = card, wc = contato. */
    private function cardFilterSql(array $filter, array &$params): string
    {
        // Card de lead excluído (exclusão lógica) não aparece no quadro nem na contagem.
        $sql = ' AND ' . ContactDeletion::cardAliveSql('c');
        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $fields = ['wc.contact_name', 'c.title', 'c.phone', 'wc.phone', 'wc.lead_email'];
            if (SchemaInfo::hasColumn('whatsapp_contacts', 'job_title')) $fields[] = 'wc.job_title';
            if (SchemaInfo::hasColumn('whatsapp_contacts', 'company_name')) $fields[] = 'wc.company_name';
            $sql .= ' AND (' . implode(' OR ', array_map(fn($f) => "{$f} LIKE ?", $fields)) . ')';
            foreach ($fields as $_) $params[] = '%' . $q . '%';
        }
        $label = (int) ($filter['label'] ?? 0);
        if ($label > 0) {
            $sql .= ' AND (c.label_id = ? OR EXISTS (SELECT 1 FROM whatsapp_contact_labels fl WHERE fl.contact_id = c.contact_id AND fl.label_id = ?))';
            $params[] = $label;
            $params[] = $label;
        }
        return $sql;
    }

    public function getCardsByBoard($boardId)
    {
        return $this->db->fetchAll(
            "SELECT c.*, col.name as column_name, col.color as column_color,
                    u.name as assigned_name, wc.contact_name, wc.phone as contact_phone
             FROM crm_cards c
             JOIN crm_columns col ON c.column_id = col.id
             LEFT JOIN users u ON c.assigned_to = u.id
             LEFT JOIN whatsapp_contacts wc ON c.contact_id = wc.id
             WHERE col.board_id = ? AND " . ContactDeletion::cardAliveSql('c') . "
             ORDER BY col.position ASC, c.position ASC",
            [$boardId]
        );
    }

    public function findCard($id)
    {
        return $this->db->fetch(
            "SELECT c.*, col.name as column_name, col.board_id,
                    u.name as assigned_name, wc.contact_name, wc.phone as contact_phone" . $this->contactProfileSelect() . ",
                    wc.remote_jid, COALESCE(wc.email_bounced, 0) AS email_bounced, cb.investment_range, cb.notes AS briefing_notes
             FROM crm_cards c
             JOIN crm_columns col ON c.column_id = col.id
             LEFT JOIN users u ON c.assigned_to = u.id
             LEFT JOIN whatsapp_contacts wc ON c.contact_id = wc.id
             LEFT JOIN commercial_briefings cb ON cb.contact_id = c.contact_id
             WHERE c.id = ?",
            [$id]
        );
    }

    /** ID do card que o lead já tem neste board (null se não tiver). */
    public function findContactCardInBoard($contactId, $boardId)
    {
        if (!$contactId || !$boardId) return null;
        $r = $this->db->fetch(
            "SELECT c.id FROM crm_cards c
             JOIN crm_columns col ON col.id = c.column_id
             WHERE c.contact_id = ? AND col.board_id = ?
             ORDER BY c.id ASC LIMIT 1",
            [(int) $contactId, (int) $boardId]
        );
        return $r ? (int) $r['id'] : null;
    }

    public function createCard($data)
    {
        // Pegar próxima posição na coluna
        $last = $this->db->fetch(
            "SELECT MAX(position) as max_pos FROM crm_cards WHERE column_id = ?",
            [$data['column_id']]
        );
        $data['position'] = ($last['max_pos'] ?? -1) + 1;

        // Origem do card (migration 174): só grava se as colunas existirem.
        foreach (['origin', 'origin_detail'] as $col) {
            if (array_key_exists($col, $data) && !SchemaInfo::hasColumn('crm_cards', $col)) unset($data[$col]);
        }
        if (isset($data['origin_detail'])) $data['origin_detail'] = mb_substr((string) $data['origin_detail'], 0, 190);

        $cardId = $this->db->insert('crm_cards', $data);

        // Registrar atividade
        $this->addActivity($cardId, $data['created_by'] ?? null, 'create', 'Card criado');

        return $cardId;
    }

    /** Campos do card que mexem na comissão automática do financeiro. */
    private const COMMISSION_FIELDS = ['lead_outcome', 'value', 'converted_by', 'prospected_by'];

    public function updateCard($id, $data)
    {
        $touchesCommission = !empty(array_intersect(array_keys($data), self::COMMISSION_FIELDS));
        $previousOutcome = null;
        if ($touchesCommission && array_key_exists('lead_outcome', $data)) {
            $prev = $this->db->fetch("SELECT lead_outcome FROM crm_cards WHERE id = ?", [$id]);
            $previousOutcome = $prev['lead_outcome'] ?? null;
        }

        $result = $this->db->update('crm_cards', $data, 'id = ?', [$id]);

        if ($touchesCommission) {
            // Card fechado gera a comissão "a pagar" no Controle Financeiro;
            // valor/responsável alterado ou card reaberto acertam a pendente.
            try {
                $actor = $_SESSION['user_id'] ?? null;
                (new CrmCommissionSync())->syncCard(
                    (int)$id,
                    ($data['lead_outcome'] ?? null) === 'converted',
                    $previousOutcome,
                    $actor ? (int)$actor : null
                );
            } catch (\Throwable $e) {
                if (class_exists('Logger')) Logger::error('Falha ao lançar a comissão do card no financeiro', ['card' => $id, 'error' => $e->getMessage()]);
            }
        }
        return $result;
    }

    /**
     * Move o card para a coluna, na posição escolhida, sem bagunçar os outros
     * (CrmCardOrderRules). Arrastar no quadro informa os vizinhos ($beforeCardId =
     * card logo abaixo, $afterCardId = logo acima); os movimentos automáticos passam
     * só $position (índice; 0 = topo). A coluna fica com posições 0..n-1.
     */
    public function moveCard($cardId, $newColumnId, $position = 0, ?int $beforeCardId = null, ?int $afterCardId = null)
    {
        $cardId = (int) $cardId;
        $newColumnId = (int) $newColumnId;
        $pdo = $this->db->getConnection();
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            // Trava a coluna de destino: dois gestores arrastando ao mesmo tempo não
            // gravam posições cruzadas.
            $rows = $this->db->fetchAll(
                "SELECT id, position FROM crm_cards WHERE column_id = ? ORDER BY position ASC, id ASC FOR UPDATE",
                [$newColumnId]
            );
            $current = [];
            $others = [];
            foreach ($rows as $r) {
                $current[(int) $r['id']] = (int) $r['position'];
                if ((int) $r['id'] !== $cardId) $others[] = (int) $r['id'];
            }
            $index = CrmCardOrderRules::dropIndex($others, $beforeCardId, $afterCardId, (int) $position);
            $final = CrmCardOrderRules::insertAt($others, $cardId, $index);
            $changes = CrmCardOrderRules::changes($final, $current);

            // O card movido sempre grava coluna + posição; os demais, só se mudaram.
            $this->db->update('crm_cards', ['column_id' => $newColumnId, 'position' => $index], 'id = ?', [$cardId]);
            unset($changes[$cardId]);
            foreach (array_chunk($changes, 500, true) as $chunk) {
                $case = '';
                $params = [];
                foreach ($chunk as $id => $pos) { $case .= ' WHEN ? THEN ?'; $params[] = $id; $params[] = $pos; }
                $ids = array_keys($chunk);
                $this->db->query(
                    "UPDATE crm_cards SET position = CASE id{$case} END WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")",
                    array_merge($params, $ids)
                );
            }
            if ($own) $pdo->commit();
        } catch (\Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        // Log de movimentação
        $newCol = $this->findColumn($newColumnId);
        $this->addActivity($cardId, null, 'move', "Movido para \"{$newCol['name']}\"");
    }

    public function deleteCard($id)
    {
        $this->cancelCardCommissions([(int)$id]);
        return $this->db->delete('crm_cards', 'id = ?', [$id]);
    }

    /**
     * Move o card mais recente de um contato para a coluna de nome $columnName
     * (dentro do board desse card) e carimba o desfecho ($outcome).
     *
     * Usado pelos gatilhos de "perda" (IA classifica recusa, opt-out, fim da
     * sequência sem resposta, etiqueta manual "sem interesse"). Fonte única para
     * manter a coluna do board e o lead_outcome sempre consistentes.
     *
     * Regras:
     *  - só move dentro do MESMO board do card (a coluna é resolvida pelo nome
     *    naquele board);
     *  - anti-regressão: não puxa o card para uma coluna de posição anterior;
     *  - idempotente: se já está na coluna certa, só garante o desfecho.
     *
     * @return bool true se encontrou um card e aplicou (moveu e/ou carimbou).
     */
    public function markOutcomeByContact($contactId, string $columnName, string $outcome = 'lost'): bool
    {
        $card = $this->db->fetch(
            "SELECT cc.id, cc.column_id, cc.lead_outcome, cur.position AS cur_pos, cur.board_id
             FROM crm_cards cc
             LEFT JOIN crm_columns cur ON cc.column_id = cur.id
             WHERE cc.contact_id = ? ORDER BY cc.id DESC LIMIT 1",
            [$contactId]
        );
        if (!$card) return false;

        // Resolve a coluna de destino pelo NOME, no board do card.
        $target = null;
        if (!empty($card['board_id'])) {
            $target = $this->db->fetch(
                "SELECT id, position FROM crm_columns WHERE board_id = ? AND name = ? ORDER BY position ASC LIMIT 1",
                [$card['board_id'], $columnName]
            );
        }

        // Move o card, se a coluna existir e não for regressão.
        if ($target && (int)$target['id'] !== (int)$card['column_id']) {
            $isRegression = $card['cur_pos'] !== null && (int)$target['position'] < (int)$card['cur_pos'];
            if (!$isRegression) {
                $this->moveCard($card['id'], (int)$target['id'], 0);
            }
        }

        // Carimba o desfecho (idempotente).
        if (($card['lead_outcome'] ?? 'open') !== $outcome) {
            $this->updateCard($card['id'], [
                'lead_outcome' => $outcome,
                'outcome_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // Colunas terminais de prospecção ("Sem Interesse"/"Sem Resposta") bloqueiam
        // novos envios: marca unsubscribed=1 e PROPAGA aos irmãos (duplicados).
        if (CrmRules::isNotInterestedColumn($columnName) || CrmRules::isNoReplyColumn($columnName)) {
            try {
                (new WhatsappContact())->unsubscribeWithSiblings(
                    (int) $contactId,
                    CrmRules::isNotInterestedColumn($columnName) ? 'Sem interesse' : 'Sem resposta'
                );
            } catch (\Throwable $e) { /* não interrompe o desfecho por falha no bloqueio */ }
        }
        return true;
    }

    /**
     * Move o card mais recente de um contato para a coluna de nome $columnName,
     * SEM carimbar desfecho de perda (diferente de markOutcomeByContact). Cria a
     * coluna no board do card se ela ainda não existir. Reabre o card (lead_outcome
     * volta a 'open') para que o retrabalho interno conte como negócio em aberto.
     *
     * Usado quando: a reunião é encerrada (vai para "Análise interna") e quando o
     * cliente recusa a proposta (volta para "Análise interna" para refazer).
     *
     * @return bool true se encontrou um card e aplicou.
     */
    public function moveContactToColumn($contactId, string $columnName): bool
    {
        $card = $this->db->fetch(
            "SELECT cc.id, cc.column_id, cur.board_id
             FROM crm_cards cc
             LEFT JOIN crm_columns cur ON cc.column_id = cur.id
             WHERE cc.contact_id = ? ORDER BY cc.id DESC LIMIT 1",
            [$contactId]
        );
        if (!$card || empty($card['board_id'])) return false;

        // Resolve a coluna de destino pelo NOME no board do card; cria se faltar.
        $target = $this->db->fetch(
            "SELECT id FROM crm_columns WHERE board_id = ? AND name = ? ORDER BY position ASC LIMIT 1",
            [$card['board_id'], $columnName]
        );
        if (!$target) {
            // Cria a coluna ao final do board (maior position + 1).
            $max = $this->db->fetch("SELECT COALESCE(MAX(position), -1) AS p FROM crm_columns WHERE board_id = ?", [$card['board_id']]);
            $pos = (int)($max['p'] ?? -1) + 1;
            $newId = $this->db->insert('crm_columns', [
                'board_id' => (int)$card['board_id'],
                'name' => $columnName,
                'position' => $pos,
            ]);
            $target = ['id' => $newId];
        }

        if ((int)$target['id'] !== (int)$card['column_id']) {
            $this->moveCard($card['id'], (int)$target['id'], 0);
        }
        // Garante que o card está "aberto" (retrabalho interno, não é perda/ganho).
        $this->updateCard($card['id'], ['lead_outcome' => 'open', 'outcome_at' => null]);
        return true;
    }

    /**
     * Primeira coluna (menor position) de um board.
     */
    public function getFirstColumn($boardId)
    {
        return $this->db->fetch(
            "SELECT * FROM crm_columns WHERE board_id = ? ORDER BY position ASC LIMIT 1",
            [$boardId]
        );
    }

    /**
     * Move para a primeira coluna os cards cuja data de retomada já chegou.
     * Retorna a quantidade movida.
     */
    public function processFollowUps()
    {
        $cards = $this->db->fetchAll(
            "SELECT c.id, c.follow_up_column_id, col.board_id
             FROM crm_cards c
             JOIN crm_columns col ON c.column_id = col.id
             WHERE c.follow_up_at IS NOT NULL
               AND c.follow_up_at <= NOW()
               AND c.lead_outcome = 'open'"
        );
        $moved = 0;
        foreach ($cards as $c) {
            // Coluna de destino escolhida, ou a primeira coluna como fallback
            $targetColumnId = null;
            $targetName = '';
            if (!empty($c['follow_up_column_id'])) {
                $target = $this->findColumn($c['follow_up_column_id']);
                if ($target) { $targetColumnId = $target['id']; $targetName = $target['name']; }
            }
            if (!$targetColumnId) {
                $first = $this->getFirstColumn($c['board_id']);
                if ($first) { $targetColumnId = $first['id']; $targetName = $first['name']; }
            }
            if ($targetColumnId) {
                $this->db->update('crm_cards', [
                    'column_id' => $targetColumnId,
                    'position' => 0,
                    'follow_up_at' => null,
                    'follow_up_column_id' => null,
                    'in_recovery' => 1,
                ], 'id = ?', [$c['id']]);
                $this->addActivity($c['id'], null, 'move', "Retomada de contato — movido para \"{$targetName}\" (Em recuperação)");
                $moved++;
            }
        }
        return $moved;
    }

    /**
     * Comissões dos usuários comerciais em um período.
     * Baseado nos leads convertidos por cada comercial e no valor cadastrado no lead.
     * $month no formato 'YYYY-MM' (opcional). $userId opcional.
     */
    public function getCommissions($month = null, $userId = null)
    {
        // Comissão de fechamento: leads onde o user é converted_by (ele fechou)
        // Se ele também é o prospected_by (ou assigned_to), usa commission_closing_percent
        // Se ele NÃO é o prospected_by, usa commission_closing_percent do closer
        // Comissão de prospecção: leads onde o user é prospected_by mas outro fechou
        // Usa commission_prospection_percent do prospector

        // IMPORTANTE: usamos SUBQUERIES AGREGADAS SEPARADAS (fechamento e
        // prospecção), e NÃO um duplo LEFT JOIN + SUM(DISTINCT). O antigo
        // SUM(DISTINCT value) colapsava dois cards diferentes de MESMO valor
        // (ex.: dois negócios de R$ 1.000) em um só, subestimando a comissão. Com
        // subqueries por usuário, cada card é somado corretamente (SUM sobre linhas).
        $monthClosed = $month ? " AND DATE_FORMAT(cc.outcome_at, '%Y-%m') = ?" : "";
        $monthProsp  = $month ? " AND DATE_FORMAT(cp.outcome_at, '%Y-%m') = ?" : "";

        $sql = "SELECT u.id as user_id, u.name as user_name,
                       u.commission_percent, u.commission_prospection_percent, u.commission_closing_percent,
                       (SELECT COUNT(*) FROM crm_cards cc
                         WHERE cc.converted_by = u.id AND cc.lead_outcome = 'converted'{$monthClosed}) AS closed_count,
                       (SELECT COALESCE(SUM(cc.value),0) FROM crm_cards cc
                         WHERE cc.converted_by = u.id AND cc.lead_outcome = 'converted'{$monthClosed}) AS closed_value,
                       (SELECT COUNT(*) FROM crm_cards cp
                         WHERE cp.prospected_by = u.id AND cp.lead_outcome = 'converted'
                           AND cp.converted_by <> u.id{$monthProsp}) AS prospected_count,
                       (SELECT COALESCE(SUM(cp.value),0) FROM crm_cards cp
                         WHERE cp.prospected_by = u.id AND cp.lead_outcome = 'converted'
                           AND cp.converted_by <> u.id{$monthProsp}) AS prospected_value
                FROM users u
                WHERE u.role = 'comercial'";
        // Ordem dos parâmetros segue a ordem das subqueries no SELECT:
        // closed_count, closed_value, prospected_count, prospected_value.
        $params = [];
        if ($month) { $params[] = $month; $params[] = $month; $params[] = $month; $params[] = $month; }
        if ($userId) {
            $sql .= " AND u.id = ?";
            $params[] = $userId;
        }
        $sql .= " ORDER BY u.name";

        $rows = $this->db->fetchAll($sql, $params);

        // Calcula comissão total por usuário
        foreach ($rows as &$r) {
            $closingPct = (float)$r['commission_closing_percent'] ?: (float)$r['commission_percent'];
            $prospPct = (float)$r['commission_prospection_percent'];

            $closingCommission = (float)$r['closed_value'] * $closingPct / 100;
            $prospCommission = (float)$r['prospected_value'] * $prospPct / 100;

            $r['closing_commission'] = $closingCommission;
            $r['prospection_commission'] = $prospCommission;
            $r['commission_value'] = $closingCommission + $prospCommission;
            $r['converted_count'] = (int)$r['closed_count'] + (int)$r['prospected_count'];
            $r['total_value'] = (float)$r['closed_value'] + (float)$r['prospected_value'];
        }
        unset($r);

        // Ordena por comissão total desc
        usort($rows, fn($a, $b) => $b['commission_value'] <=> $a['commission_value']);

        return $rows;
    }

    /**
     * Leads convertidos por um comercial em um período (lista resumida).
     */
    public function getConvertedLeadsByUser($userId, $month = null)
    {
        $sql = "SELECT c.id, c.title, c.value, c.outcome_at,
                       wc.contact_name, wc.phone as contact_phone,
                       col.name as column_name
                FROM crm_cards c
                LEFT JOIN whatsapp_contacts wc ON c.contact_id = wc.id
                LEFT JOIN crm_columns col ON c.column_id = col.id
                WHERE c.converted_by = ? AND c.lead_outcome = 'converted'";
        $params = [$userId];
        if ($month) {
            $sql .= " AND DATE_FORMAT(c.outcome_at, '%Y-%m') = ?";
            $params[] = $month;
        }
        $sql .= " ORDER BY c.outcome_at DESC";
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Série temporal dos últimos N meses: leads convertidos e perdidos por mês.
     */
    public function getMonthlyTrend($months = 6, ?int $ownerId = null)
    {
        $result = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $p1 = [$ym];
            $converted = $this->db->fetch(
                "SELECT COUNT(*) as t, COALESCE(SUM(value),0) as v FROM crm_cards
                 WHERE lead_outcome = 'converted' AND DATE_FORMAT(outcome_at, '%Y-%m') = ?" . OwnerScope::ownerIs('assigned_to', $ownerId, $p1),
                $p1
            );
            $p2 = [$ym];
            $lost = $this->db->fetch(
                "SELECT COUNT(*) as t FROM crm_cards
                 WHERE lead_outcome = 'lost' AND DATE_FORMAT(outcome_at, '%Y-%m') = ?" . OwnerScope::ownerIs('assigned_to', $ownerId, $p2),
                $p2
            );
            $result[] = [
                'month' => $ym,
                'label' => date('m/Y', strtotime($ym . '-01')),
                'converted' => (int)($converted['t'] ?? 0),
                'converted_value' => (float)($converted['v'] ?? 0),
                'lost' => (int)($lost['t'] ?? 0),
            ];
        }
        return $result;
    }

    /**
     * Estatísticas do CRM para o dashboard.
     */
    public function getDashboardStats(?int $ownerId = null)
    {
        // Com pessoa escolhida: só os cards em que ela é a responsável.
        $q = function (string $select, string $where = '1=1') use ($ownerId) {
            $params = [];
            // Leads excluídos (exclusão lógica) saem dos números do CRM.
            $sql = "SELECT {$select} FROM crm_cards WHERE ({$where}) AND " . ContactDeletion::cardAliveSql('crm_cards')
                . OwnerScope::ownerIs('assigned_to', $ownerId, $params);
            return $this->db->fetch($sql, $params);
        };
        $total = $q('COUNT(*) as t')['t'] ?? 0;
        $withLabel = $q('COUNT(*) as t', 'label_id IS NOT NULL')['t'] ?? 0;
        $converted = $q('COUNT(*) as t', "lead_outcome = 'converted'")['t'] ?? 0;
        $lost = $q('COUNT(*) as t', "lead_outcome = 'lost'")['t'] ?? 0;
        $open = $q('COUNT(*) as t', "lead_outcome = 'open'")['t'] ?? 0;

        // Valores
        $quotedValue = $q('COALESCE(SUM(value),0) as v')['v'] ?? 0;
        $convertedValue = $q('COALESCE(SUM(value),0) as v', "lead_outcome = 'converted'")['v'] ?? 0;
        $lostValue = $q('COALESCE(SUM(value),0) as v', "lead_outcome = 'lost'")['v'] ?? 0;
        // Em recuperação ou agendado (follow-up definido), ainda em aberto
        $recoveryValue = $q('COALESCE(SUM(value),0) as v', "lead_outcome = 'open' AND (in_recovery = 1 OR follow_up_at IS NOT NULL)")['v'] ?? 0;

        return [
            'total' => (int)$total,
            'with_label' => (int)$withLabel,
            'converted' => (int)$converted,
            'lost' => (int)$lost,
            'open' => (int)$open,
            'total_converted_value' => (float)$convertedValue,
            'quoted_value' => (float)$quotedValue,
            'converted_value' => (float)$convertedValue,
            'lost_value' => (float)$lostValue,
            'recovery_value' => (float)$recoveryValue,
        ];
    }

    // =========================================
    // ATIVIDADES
    // =========================================

    public function getActivities($cardId, $limit = 20)
    {
        return $this->db->fetchAll(
            "SELECT a.*, u.name as user_name
             FROM crm_card_activities a
             LEFT JOIN users u ON a.user_id = u.id
             WHERE a.card_id = ?
             ORDER BY a.created_at DESC
             LIMIT ?",
            [$cardId, $limit]
        );
    }

    public function addActivity($cardId, $userId, $type, $description)
    {
        return $this->db->insert('crm_card_activities', [
            'card_id' => $cardId,
            'user_id' => $userId,
            'activity_type' => $type,
            'description' => $description,
        ]);
    }
}
