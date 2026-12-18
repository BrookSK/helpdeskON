<?php

class WhatsappContact
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function findById($id)
    {
        return $this->db->fetch("SELECT * FROM whatsapp_contacts WHERE id = ?", [$id]);
    }

    /** Verifica (com cache) se uma coluna existe (migrations opcionais, ex.: 172). */
    private function hasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (!isset($cache[$key])) {
            try {
                $r = $this->db->fetch(
                    "SELECT 1 FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
                    [$table, $column]
                );
                $cache[$key] = (bool) $r;
            } catch (\Throwable $e) {
                $cache[$key] = false;
            }
        }
        return $cache[$key];
    }

    // =========================================
    // MENÇÕES (@) EM GRUPOS
    // =========================================

    /**
     * Nomes conhecidos para o autocomplete do @ de um grupo.
     *  - by_jid: quem já mandou mensagem NESTE grupo (participant_jid => sender_name);
     *  - by_phone_key: nome salvo no chat/CRM (contact_name, senão push_name) dos
     *    telefones informados, indexado pelo phoneKey (casa com/sem 9º dígito).
     */
    public function getMentionNameMaps(int $groupContactId, array $phones): array
    {
        $byJid = [];
        $rows = $this->db->fetchAll(
            "SELECT participant_jid, MAX(sender_name) AS sender_name
             FROM whatsapp_messages
             WHERE contact_id = ? AND from_me = 0
               AND participant_jid IS NOT NULL AND participant_jid <> ''
               AND sender_name IS NOT NULL AND sender_name <> ''
             GROUP BY participant_jid",
            [$groupContactId]
        );
        foreach ($rows as $r) {
            $byJid[(string) $r['participant_jid']] = (string) $r['sender_name'];
        }

        $byPhoneKey = [];
        $last8 = [];
        foreach ($phones as $p) {
            $d = preg_replace('/\D/', '', (string) $p);
            if (strlen($d) >= 8) $last8[substr($d, -8)] = true;
        }
        if ($last8) {
            $keys = array_keys($last8);
            $ph = implode(',', array_fill(0, count($keys), '?'));
            $contacts = $this->db->fetchAll(
                "SELECT phone, contact_name, push_name FROM whatsapp_contacts
                 WHERE is_group = 0 AND phone IS NOT NULL AND RIGHT(phone, 8) IN ($ph)
                 ORDER BY (contact_name IS NULL OR contact_name = '') ASC, id ASC",
                $keys
            );
            foreach ($contacts as $c) {
                $key = WhatsappMentionRules::phoneKeyOf((string) $c['phone']);
                $name = trim((string) ($c['contact_name'] ?: $c['push_name']));
                if ($key !== '' && $name !== '' && !isset($byPhoneKey[$key])) {
                    $byPhoneKey[$key] = $name;
                }
            }
        }

        return ['by_jid' => $byJid, 'by_phone_key' => $byPhoneKey];
    }

    /**
     * Participantes do grupo vistos no histórico local (quem já mandou
     * mensagem), no formato de /group/participants. Usado quando a Evolution
     * não responde.
     */
    public function getLocalGroupParticipants(int $groupContactId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT participant_jid, MAX(sender_name) AS sender_name
             FROM whatsapp_messages
             WHERE contact_id = ? AND from_me = 0
               AND participant_jid IS NOT NULL AND participant_jid <> ''
             GROUP BY participant_jid",
            [$groupContactId]
        );
        return array_map(
            fn($r) => ['id' => (string) $r['participant_jid'], 'name' => (string) $r['sender_name']],
            $rows
        );
    }

    /**
     * Grupos com menção ao nosso número ainda não vista, para o aviso (toast).
     * Traz a menção mais recente de cada grupo. [] sem a migration 172.
     *
     * @param int[] $instanceIds instâncias cujas menções este usuário recebe
     */
    public function getUnreadMentionNotifications(array $instanceIds, int $limit = 5): array
    {
        $instanceIds = array_values(array_filter(array_map('intval', $instanceIds)));
        if (empty($instanceIds)
            || !$this->hasColumn('whatsapp_contacts', 'mention_count')
            || !$this->hasColumn('whatsapp_messages', 'mentions_me')) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($instanceIds), '?'));
        $limit = max(1, min(20, $limit));
        return $this->db->fetchAll(
            "SELECT c.id AS contact_id, c.contact_name, c.phone, c.mention_count, c.unread_count,
                    m.sender_name, m.message_text, m.message_type, m.timestamp
             FROM whatsapp_contacts c
             JOIN whatsapp_messages m ON m.id = (
                 SELECT MAX(m2.id) FROM whatsapp_messages m2
                 WHERE m2.contact_id = c.id AND m2.mentions_me = 1
             )
             WHERE c.is_group = 1 AND c.mention_count > 0 AND c.instance_id IN ($ph)
             ORDER BY m.id DESC
             LIMIT {$limit}",
            $instanceIds
        );
    }

    public function findByJid($instanceId, $remoteJid)
    {
        return $this->db->fetch(
            "SELECT * FROM whatsapp_contacts WHERE instance_id = ? AND remote_jid = ?",
            [$instanceId, $remoteJid]
        );
    }

    /**
     * Lista contatos individuais (leads) para seleção na Agenda/CRM.
     * Exclui grupos.
     */
    public function getLeadsForSelect()
    {
        return $this->db->fetchAll(
            "SELECT id, contact_name, phone, lead_email
             FROM whatsapp_contacts wc
             WHERE COALESCE(is_group, 0) = 0 AND " . ContactDeletion::aliveSql('wc') . "
             ORDER BY contact_name IS NULL, contact_name ASC"
        );
    }

    /**
     * Lista os leads para a aba "Meus leads".
     * Um lead é um contato individual (não-grupo) com dados comerciais (briefing) e/ou card no CRM.
     * - super_admin: vê todos.
     * - comercial: só vê os leads atribuídos a ele (assigned_to) ou que ele mesmo inscreveu em sequência.
     *
     * $filters (todos opcionais; ver LeadListRules::parse):
     *   search, temperature, source, assigned_to (estrito), scope_user (atribuído OU inscrito por ele),
     *   archived, unsubscribed (sem 'archived': 1 = só descadastrados; vazio = só não descadastrados), channel, sequence ('any'|'none'|id), seq_status, wa, column ('none'|id),
     *   label ('none'|id), owner ('none'|id), limit, offset
     */
    public function getManagedLeads($filters = [])
    {
        $params = [];
        $where = $this->managedLeadsWhere($filters, $params);

        $sql = "SELECT c.id, c.contact_name, c.push_name, c.phone, c.assigned_to,
                       c.last_message_at, c.is_group, c.lead_source_url, c.lead_email,
                       u.name AS assigned_name,
                       b.lead_temperature, b.lead_source, b.need, b.investment_range,
                       b.urgency, b.main_pain, b.next_step, ls.score AS engagement_score,
                       crm.board_name AS crm_board_name, crm.column_name AS crm_column_name,
                       crm.card_value AS crm_value
                FROM whatsapp_contacts c
                LEFT JOIN users u ON c.assigned_to = u.id
                LEFT JOIN commercial_briefings b ON b.contact_id = c.id
                LEFT JOIN lead_score ls ON ls.contact_id = c.id
                LEFT JOIN (
                    SELECT cc.contact_id, b2.name AS board_name, col.name AS column_name, cc.value AS card_value
                    FROM crm_cards cc
                    JOIN crm_columns col ON cc.column_id = col.id
                    JOIN crm_boards b2 ON col.board_id = b2.id
                    WHERE cc.contact_id IS NOT NULL
                    GROUP BY cc.contact_id
                ) crm ON crm.contact_id = c.id
                WHERE {$where}
                ORDER BY c.last_message_at IS NULL, c.last_message_at DESC, c.contact_name ASC, c.id ASC";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . max(1, (int)$filters['limit']) . " OFFSET " . max(0, (int)($filters['offset'] ?? 0));
        }

        return $this->db->fetchAll($sql, $params);
    }

    /** Quantos leads o filtro alcança (sem paginar). */
    public function countManagedLeads($filters = []): int
    {
        $params = [];
        $where = $this->managedLeadsWhere($filters, $params);
        $r = $this->db->fetch(
            "SELECT COUNT(*) AS n FROM whatsapp_contacts c
             LEFT JOIN commercial_briefings b ON b.contact_id = c.id
             WHERE {$where}",
            $params
        );
        return (int)($r['n'] ?? 0);
    }

    /** Ids dos leads que o filtro alcança (ação em massa "todos do filtro"), com teto. */
    public function getManagedLeadIds($filters = [], int $cap = 2000): array
    {
        $params = [];
        $where = $this->managedLeadsWhere($filters, $params);
        $cap = max(1, $cap);
        $rows = $this->db->fetchAll(
            "SELECT c.id FROM whatsapp_contacts c
             LEFT JOIN commercial_briefings b ON b.contact_id = c.id
             WHERE {$where}
             ORDER BY c.id ASC
             LIMIT {$cap}",
            $params
        );
        return array_map(fn($r) => (int)$r['id'], $rows);
    }

    /**
     * Condições (já com os "?" preenchidos em $params) do filtro de Meus Leads.
     * Usa os aliases c (whatsapp_contacts) e b (commercial_briefings).
     */
    private function managedLeadsWhere(array $filters, array &$params): string
    {
        // Excluídos (exclusão lógica) não aparecem em nenhuma aba nem nas ações em massa.
        $w = ["COALESCE(c.is_group, 0) = 0", ContactDeletion::aliveSql('c')];

        // Arquivados no CRM (campo dedicado — não afeta o arquivamento do chat).
        // Por padrão só mostra ativos; com 'archived' mostra só os arquivados.
        // Ação sobre leads marcados (any_state): a aba não importa, vale o que foi marcado.
        if (!empty($filters['any_state'])) {
            // sem condição de arquivado/descadastrado
        } elseif (!empty($filters['archived'])) {
            $w[] = "c.crm_archived = 1";
        } else {
            $w[] = "COALESCE(c.crm_archived, 0) = 0";
            // Descadastrados (unsubscribed=1) não recebem envios automáticos, então não
            // contam como leads ativos; ficam na aba própria ('unsubscribed').
            // Com o filtro "Saiu da sequência por", mostra os dois juntos: quem saiu por
            // e-mail inválido continua "ativo" e quem saiu por "sem interesse" pode estar
            // em qualquer uma das abas; o objetivo é achar todos para agir sobre eles.
            if (empty($filters['stop'])) {
                $w[] = !empty($filters['unsubscribed']) ? "c.unsubscribed = 1" : "COALESCE(c.unsubscribed, 0) = 0";
            }
        }

        // Só estes leads (ação em massa sobre os marcados)
        if (!empty($filters['ids']) && is_array($filters['ids'])) {
            $ids = array_values(array_unique(array_map('intval', $filters['ids'])));
            $w[] = "c.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")";
            foreach ($ids as $i) $params[] = $i;
        }

        // Escopo por usuário
        if (!empty($filters['assigned_to'])) {
            $w[] = "c.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        // Comercial: os atribuídos a ele OU os que ele mesmo inscreveu em sequência
        // (a conversa nasce sem dono; é a mesma regra do chat do WhatsApp).
        if (!empty($filters['scope_user'])) {
            $w[] = "(c.assigned_to = ? OR EXISTS (SELECT 1 FROM sequence_participants sps WHERE sps.contact_id = c.id AND sps.added_by = ?))";
            $params[] = $filters['scope_user'];
            $params[] = $filters['scope_user'];
        }

        // Busca por nome, telefone ou e-mail
        if (!empty($filters['search'])) {
            $w[] = "(c.contact_name LIKE ? OR c.push_name LIKE ? OR c.phone LIKE ? OR c.lead_email LIKE ?)";
            $s = '%' . $filters['search'] . '%';
            array_push($params, $s, $s, $s, $s);
        }

        if (!empty($filters['temperature'])) {
            // Temperatura que vale (briefing ou pontos): lead sem interação nenhuma é "frio".
            $w[] = LeadTemperatureRules::effectiveSql('b', 'c') . " = ?";
            $params[] = $filters['temperature'];
        }
        if (!empty($filters['source'])) {
            $w[] = "b.lead_source = ?";
            $params[] = $filters['source'];
        }

        // Canal de contato (pelo que está cadastrado)
        $hasPhone = "(c.phone IS NOT NULL AND c.phone <> '')";
        $hasEmail = "(c.lead_email IS NOT NULL AND c.lead_email <> '')";
        switch ($filters['channel'] ?? '') {
            case 'phone':      $w[] = $hasPhone; break;
            case 'no_phone':   $w[] = "NOT {$hasPhone}"; break;
            case 'both':       $w[] = "{$hasPhone} AND {$hasEmail}"; break;
            case 'phone_only': $w[] = "{$hasPhone} AND NOT {$hasEmail}"; break;
            case 'email_only': $w[] = "{$hasEmail} AND NOT {$hasPhone}"; break;
            case 'none':       $w[] = "NOT {$hasPhone} AND NOT {$hasEmail}"; break;
        }

        // Sequência (e situação dentro dela)
        $seq = (string)($filters['sequence'] ?? '');
        $seqStatus = (string)($filters['seq_status'] ?? '');
        if ($seq === 'none') {
            $w[] = "NOT EXISTS (SELECT 1 FROM sequence_participants sp WHERE sp.contact_id = c.id)";
        } elseif ($seq !== '' || $seqStatus !== '') {
            $cond = "sp.contact_id = c.id";
            if ($seq !== '' && $seq !== 'any') { $cond .= " AND sp.sequence_id = ?"; $params[] = (int)$seq; }
            if ($seqStatus !== '') { $cond .= " AND sp.status = ?"; $params[] = $seqStatus; }
            $w[] = "EXISTS (SELECT 1 FROM sequence_participants sp WHERE {$cond})";
        }

        // Por que saiu da sequência (na sequência escolhida, ou em qualquer uma)
        if (!empty($filters['stop'])) {
            $cond = "sps.contact_id = c.id AND sps.stop_reason = ?";
            $params[] = (string)$filters['stop'];
            if ($seq !== '' && $seq !== 'any' && $seq !== 'none') { $cond .= " AND sps.sequence_id = ?"; $params[] = (int)$seq; }
            $w[] = "EXISTS (SELECT 1 FROM sequence_participants sps WHERE {$cond})";
        }

        // WhatsApp: já enviado / ainda não / respondeu (mensagens reais do chat)
        switch ($filters['wa'] ?? '') {
            case 'sent':     $w[] = "EXISTS (SELECT 1 FROM whatsapp_messages wm WHERE wm.contact_id = c.id AND wm.from_me = 1)"; break;
            case 'not_sent': $w[] = "NOT EXISTS (SELECT 1 FROM whatsapp_messages wm WHERE wm.contact_id = c.id AND wm.from_me = 1)"; break;
            case 'replied':  $w[] = "EXISTS (SELECT 1 FROM whatsapp_messages wm WHERE wm.contact_id = c.id AND wm.from_me = 0)"; break;
            // Falhou / foi pulado na sequência (só vale o que aconteceu depois do último "tentar de novo")
            case 'failed':
            case 'skipped':
                $res = $filters['wa'] === 'failed' ? "e.result = 'failed'" : "e.result = 'skipped' AND e.detail LIKE 'Lead sem telefone%'";
                $w[] = "EXISTS (SELECT 1 FROM sequence_executions e JOIN sequence_participants spw ON spw.id = e.participant_id
                                WHERE spw.contact_id = c.id AND e.node_type = 'whatsapp' AND {$res}
                                  AND e.id > COALESCE((SELECT MAX(r.id) FROM sequence_executions r WHERE r.participant_id = e.participant_id AND r.result = 'requeued'), 0)
                                  AND NOT EXISTS (SELECT 1 FROM sequence_executions d WHERE d.participant_id = e.participant_id AND d.node_type = 'whatsapp' AND d.result = 'done'))";
                break;
        }

        // Etapa do CRM
        $col = (string)($filters['column'] ?? '');
        if ($col === 'none') {
            $w[] = "NOT EXISTS (SELECT 1 FROM crm_cards fcc WHERE fcc.contact_id = c.id)";
        } elseif ($col !== '') {
            $w[] = "EXISTS (SELECT 1 FROM crm_cards fcc WHERE fcc.contact_id = c.id AND fcc.column_id = ?)";
            $params[] = (int)$col;
        }

        // Etiqueta
        $label = (string)($filters['label'] ?? '');
        if ($label === 'none') {
            $w[] = "NOT EXISTS (SELECT 1 FROM whatsapp_contact_labels fcl WHERE fcl.contact_id = c.id)";
        } elseif ($label !== '') {
            $w[] = "EXISTS (SELECT 1 FROM whatsapp_contact_labels fcl WHERE fcl.contact_id = c.id AND fcl.label_id = ?)";
            $params[] = (int)$label;
        }

        // Responsável (para quem vê todos)
        $owner = (string)($filters['owner'] ?? '');
        if ($owner === 'none') {
            $w[] = "c.assigned_to IS NULL";
        } elseif ($owner !== '') {
            $w[] = "c.assigned_to = ?";
            $params[] = (int)$owner;
        }

        return implode(' AND ', $w);
    }

    /**
     * Acrescenta a cada lead da lista: etiquetas, sequências (com a situação) e se
     * já houve WhatsApp enviado/respondido. Em consultas por lote (não por linha).
     *
     * @param array $leads linhas de getManagedLeads (alteradas por referência)
     */
    public function attachLeadExtras(array &$leads): void
    {
        foreach ($leads as &$l) { $l['labels'] = []; $l['sequences'] = []; $l['wa_sent'] = 0; $l['wa_replied'] = 0; }
        unset($l);
        if (!$leads) return;

        $ids = array_map(fn($l) => (int)$l['id'], $leads);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $byId = [];
        foreach ($leads as $i => $l) $byId[(int)$l['id']] = $i;

        foreach ($this->db->fetchAll(
            "SELECT cl.contact_id, l.id, l.name, l.color
             FROM whatsapp_contact_labels cl JOIN whatsapp_labels l ON l.id = cl.label_id
             WHERE cl.contact_id IN ($in) ORDER BY l.name", $ids
        ) as $r) {
            $leads[$byId[(int)$r['contact_id']]]['labels'][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'color' => $r['color']];
        }

        foreach ($this->db->fetchAll(
            "SELECT sp.contact_id, sp.sequence_id, sp.status, es.name
             FROM sequence_participants sp JOIN email_sequences es ON es.id = sp.sequence_id
             WHERE sp.contact_id IN ($in) ORDER BY sp.id", $ids
        ) as $r) {
            $leads[$byId[(int)$r['contact_id']]]['sequences'][] = ['id' => (int)$r['sequence_id'], 'name' => $r['name'], 'status' => $r['status']];
        }

        foreach ($this->db->fetchAll(
            "SELECT contact_id, MAX(from_me = 1) AS sent, MAX(from_me = 0) AS replied
             FROM whatsapp_messages WHERE contact_id IN ($in) GROUP BY contact_id", $ids
        ) as $r) {
            $i = $byId[(int)$r['contact_id']];
            $leads[$i]['wa_sent'] = (int)$r['sent'];
            $leads[$i]['wa_replied'] = (int)$r['replied'];
        }
    }

    /**
     * Cria um contato/lead manual (usado quando se cadastra um cliente novo pela Agenda).
     * Usa a instância padrão disponível; gera um remote_jid sintético a partir do telefone.
     */
    public function createManualLead($name, $phone, $assignedTo = null)
    {
        $instance = $this->db->fetch("SELECT id FROM whatsapp_instances WHERE is_default = 1 LIMIT 1")
            ?: $this->db->fetch("SELECT id FROM whatsapp_instances LIMIT 1");
        if (!$instance) return null; // sem instância não é possível criar contato

        $digits = preg_replace('/\D/', '', (string) $phone);
        $waDigits = WhatsappNumberRules::normalize($digits); // com o 55 (o WhatsApp exige)
        $jid = ($waDigits !== '' ? $waDigits : 'manual_' . uniqid()) . '@s.whatsapp.net';

        // Evita duplicar contato existente com o mesmo jid
        $existing = $this->findByJid($instance['id'], $jid);
        if ($existing) return $existing['id'];

        return $this->db->insert('whatsapp_contacts', [
            'instance_id' => $instance['id'],
            'remote_jid' => $jid,
            'phone' => $digits ?: null,
            'contact_name' => $name ?: 'Cliente',
            'assigned_to' => $assignedTo,
        ]);
    }

    // =========================================
    // BRIEFING COMERCIAL
    // =========================================

    public function getBriefing($contactId)
    {
        return $this->db->fetch("SELECT * FROM commercial_briefings WHERE contact_id = ?", [$contactId]);
    }

    /** Dados pessoais (PF/PJ) do contato, usados no contrato. */
    public function getPersonalData($contactId)
    {
        try { return $this->db->fetch("SELECT * FROM contact_personal_data WHERE contact_id = ?", [$contactId]) ?: null; }
        catch (\Throwable $e) { return null; } // tabela ainda não migrada
    }

    public function savePersonalData($contactId, array $data)
    {
        $existing = $this->getPersonalData($contactId);
        if ($existing) {
            $this->db->update('contact_personal_data', $data, 'contact_id = ?', [$contactId]);
            return (int)$existing['id'];
        }
        $data['contact_id'] = $contactId;
        return $this->db->insert('contact_personal_data', $data);
    }

    public function saveBriefing($contactId, $data, $userId = null)
    {
        $existing = $this->getBriefing($contactId);
        if ($existing) {
            $this->db->update('commercial_briefings', $data, 'contact_id = ?', [$contactId]);
            return $existing['id'];
        }
        $data['contact_id'] = $contactId;
        $data['created_by'] = $userId;
        return $this->db->insert('commercial_briefings', $data);
    }

    /**
     * Retorna todos os grupos de WhatsApp conhecidos (para seleção em dropdowns).
     * Independente da instância — usado para vincular grupos a empresas.
     */
    public function getAllGroups()
    {
        return $this->db->fetchAll(
            "SELECT c.id, c.instance_id, c.remote_jid,
                    COALESCE(c.contact_name, c.push_name, c.remote_jid) as name
             FROM whatsapp_contacts c
             WHERE c.is_group = 1
             ORDER BY name ASC"
        );
    }

    /**
     * Exportação de grupos: contatos individuais já salvos (todas as
     * instâncias), indexados por WhatsappGroupExportRules::phoneKey, para
     * enriquecer nome/e-mail/links dos participantes. Em duplicados, fica o
     * registro mais completo.
     */
    public function getExportContactsByPhoneKey(): array
    {
        try {
            $rows = $this->db->fetchAll(
                "SELECT phone, contact_name, push_name, lead_email, linkedin_url, lead_source_url
                 FROM whatsapp_contacts WHERE is_group = 0 AND phone IS NOT NULL AND phone <> ''"
            );
        } catch (Exception $e) {
            // Colunas opcionais ausentes (migrations antigas): usa o básico
            $rows = $this->db->fetchAll(
                "SELECT phone, contact_name, push_name FROM whatsapp_contacts
                 WHERE is_group = 0 AND phone IS NOT NULL AND phone <> ''"
            );
        }
        $map = [];
        foreach ($rows as $r) {
            $key = WhatsappGroupExportRules::phoneKey((string) $r['phone']);
            if ($key === '') continue;
            if (!isset($map[$key]) || count(array_filter($r)) > count(array_filter($map[$key]))) {
                $map[$key] = $r;
            }
        }
        return $map;
    }

    /**
     * Exportação de grupos: nomes de remetentes (pushName) vistos em mensagens
     * de grupo, indexados pelo JID completo (inclusive @lid) e, quando o JID tem
     * telefone, também pelo phoneKey.
     */
    public function getGroupSenderNames(): array
    {
        $rows = $this->db->fetchAll(
            "SELECT participant_jid, MAX(sender_name) AS sender_name
             FROM whatsapp_messages
             WHERE participant_jid IS NOT NULL AND participant_jid <> ''
               AND sender_name IS NOT NULL AND sender_name <> ''
             GROUP BY participant_jid"
        );
        $map = [];
        foreach ($rows as $r) {
            $jid = (string) $r['participant_jid'];
            $map[$jid] = $r['sender_name'];
            $phone = WhatsappGroupExportRules::phoneFromJid($jid);
            if ($phone !== '') $map[WhatsappGroupExportRules::phoneKey($phone)] = $r['sender_name'];
        }
        return $map;
    }

    /**
     * Exportação de grupos (alternativa quando a API não responde): grupos da
     * instância com os participantes que já enviaram mensagem, no mesmo
     * formato do /group/fetchAllGroups (id, subject, participants[id, name]).
     */
    public function getLocalGroupsWithSenders(int $instanceId): array
    {
        $groups = $this->db->fetchAll(
            "SELECT id, remote_jid, contact_name FROM whatsapp_contacts
             WHERE instance_id = ? AND is_group = 1",
            [$instanceId]
        );
        $out = [];
        foreach ($groups as $g) {
            $members = $this->db->fetchAll(
                "SELECT participant_jid, MAX(sender_name) AS sender_name
                 FROM whatsapp_messages
                 WHERE contact_id = ? AND participant_jid IS NOT NULL AND participant_jid <> ''
                 GROUP BY participant_jid",
                [$g['id']]
            );
            $out[] = [
                'id' => $g['remote_jid'],
                'subject' => $g['contact_name'],
                'participants' => array_map(
                    fn($m) => ['id' => $m['participant_jid'], 'name' => (string) $m['sender_name']],
                    $members
                ),
            ];
        }
        return $out;
    }

    /**
     * Busca um grupo pelo remote_jid (qualquer instância).
     */
    public function findGroupByJid($remoteJid)
    {
        return $this->db->fetch(
            "SELECT * FROM whatsapp_contacts WHERE remote_jid = ? AND is_group = 1 LIMIT 1",
            [$remoteJid]
        );
    }

    /**
     * Retorna contatos com filtros (para lista do chat)
     * @param int|array|null $instanceId Um ID, array de IDs, ou null para todas as instâncias
     * @param string $type 'contacts', 'groups' ou 'all'
     */
    public function getAll($instanceId, $filters = [], $type = 'contacts')
    {
        $sql = "SELECT c.*, 
                    wi.display_name as instance_display_name,
                    (SELECT GROUP_CONCAT(l.name SEPARATOR ', ') 
                     FROM whatsapp_contact_labels cl 
                     JOIN whatsapp_labels l ON cl.label_id = l.id 
                     WHERE cl.contact_id = c.id) as labels,
                    u.name as assigned_name,
                    lm.message_text as last_message_text,
                    lm.message_type as last_message_type,
                    lm.from_me as last_message_from_me,
                    lm.sender_name as last_message_sender,
                    crm.board_name as crm_board_name,
                    crm.column_name as crm_column_name
                FROM whatsapp_contacts c
                LEFT JOIN whatsapp_instances wi ON c.instance_id = wi.id
                LEFT JOIN users u ON c.assigned_to = u.id
                LEFT JOIN (
                    SELECT cc.contact_id, b.name as board_name, col.name as column_name
                    FROM crm_cards cc
                    JOIN crm_columns col ON cc.column_id = col.id
                    JOIN crm_boards b ON col.board_id = b.id
                    WHERE cc.contact_id IS NOT NULL
                    GROUP BY cc.contact_id
                ) crm ON crm.contact_id = c.id
                LEFT JOIN (
                    SELECT m1.contact_id, m1.message_text, m1.message_type, m1.from_me, m1.sender_name
                    FROM whatsapp_messages m1
                    INNER JOIN (
                        SELECT contact_id, MAX(id) as max_id
                        FROM whatsapp_messages
                        GROUP BY contact_id
                    ) m2 ON m1.contact_id = m2.contact_id AND m1.id = m2.max_id
                ) lm ON lm.contact_id = c.id
                WHERE " . ContactDeletion::aliveSql('c');
        $params = [];

        // Filtro por instância(s)
        if (is_array($instanceId) && !empty($instanceId)) {
            $placeholders = implode(',', array_fill(0, count($instanceId), '?'));
            $sql .= " AND c.instance_id IN ($placeholders)";
            $params = array_merge($params, $instanceId);
        } elseif (!empty($instanceId) && !is_array($instanceId)) {
            $sql .= " AND c.instance_id = ?";
            $params[] = $instanceId;
        }
        // Se $instanceId é null ou vazio, não filtra — mostra de todas

        // Filtro por tipo (contatos individuais vs grupos)
        if ($type === 'contacts') {
            $sql .= " AND c.is_group = 0";
            // Só entram no chat contatos "conversáveis": com telefone real e JID não-sintético.
            // Leads captados (99Freelas/Apollo sem telefone) usam remote_jid 'lead_...'/'manual_...'
            // e não devem aparecer no chat até serem cadastrados com telefone.
            $sql .= " AND c.phone IS NOT NULL AND c.phone <> ''
                      AND c.remote_jid NOT LIKE 'lead[_]%'
                      AND c.remote_jid NOT LIKE 'manual[_]%'";
        } elseif ($type === 'groups') {
            $sql .= " AND c.is_group = 1";
        }

        // Filtro por status de atendimento
        if (!empty($filters['service_status'])) {
            $sql .= " AND c.service_status = ?";
            $params[] = $filters['service_status'];
        }

        // Filtro por atendente atribuído
        if (!empty($filters['assigned_to_or_unassigned'])) {
            // Mostra contatos atribuídos ao usuário OU sem dono (para que ele possa assumir)
            $sql .= " AND (c.assigned_to = ? OR c.assigned_to IS NULL)";
            $params[] = $filters['assigned_to_or_unassigned'];
        } elseif (!empty($filters['assigned_to'])) {
            if ($filters['assigned_to'] === 'unassigned') {
                $sql .= " AND c.assigned_to IS NULL";
            } else {
                // Visibilidade por PESSOA (espelha o e-mail: "vejo o que enviei").
                // O usuário vê a conversa se está atribuído a ele OU se ele foi o
                // remetente de alguma mensagem dela (whatsapp_messages.sent_by).
                // Isso permite que mais de uma pessoa opere a mesma instância e
                // cada uma enxergue as conversas que efetivamente disparou.
                // Captação: também vê os leads que ele mesmo inscreveu em sequência,
                // mesmo que a conversa nasça sem dono (ex.: criada pela conta de envio).
                $sql .= " AND (c.assigned_to = ?
                               OR EXISTS (SELECT 1 FROM whatsapp_messages wm
                                          WHERE wm.contact_id = c.id AND wm.sent_by = ?)
                               OR EXISTS (SELECT 1 FROM sequence_participants sp
                                          WHERE sp.contact_id = c.id AND sp.added_by = ?))";
                $params[] = $filters['assigned_to'];
                $params[] = $filters['assigned_to'];
                $params[] = $filters['assigned_to'];
            }
        }

        // Filtro por resposta do lead: quem respondeu x quem ainda não
        if (!empty($filters['reply'])) {
            $inbound = "EXISTS (SELECT 1 FROM whatsapp_messages wr WHERE wr.contact_id = c.id AND wr.from_me = 0)";
            if ($filters['reply'] === 'replied') $sql .= " AND {$inbound}";
            elseif ($filters['reply'] === 'no_reply') $sql .= " AND NOT {$inbound}";
            elseif ($filters['reply'] === 'awaiting_us') $sql .= " AND lm.from_me = 0";
        }

        // Filtro por etiqueta
        if (!empty($filters['label_id'])) {
            $sql .= " AND c.id IN (SELECT contact_id FROM whatsapp_contact_labels WHERE label_id = ?)";
            $params[] = $filters['label_id'];
        }

        // Filtro por sequência: leads que estão (ou já estiveram) nela. O chat só lista
        // quem já tem mensagem, então quem ainda não recebeu WhatsApp não aparece aqui.
        if (!empty($filters['sequence_id'])) {
            $sql .= " AND EXISTS (SELECT 1 FROM sequence_participants spf WHERE spf.contact_id = c.id AND spf.sequence_id = ?)";
            $params[] = (int)$filters['sequence_id'];
        }

        // Filtro por busca (nome ou telefone)
        if (!empty($filters['search'])) {
            $sql .= " AND (c.contact_name LIKE ? OR c.push_name LIKE ? OR c.phone LIKE ?)";
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        // Lista padrão do chat (sem busca/etiqueta explícita): esconde leads "sem
        // interesse" (descadastrados, etiqueta ou coluna) e contatos captados que
        // ainda não têm nenhuma mensagem. Eles seguem acessíveis pela busca.
        if ($type === 'contacts' && empty($filters['search']) && empty($filters['label_id']) && empty($filters['show_all']) && empty($filters['show_archived'])) {
            // Exceção: se o lead "sem interesse" mandou mensagem nova (não lida), ele volta a aparecer.
            $sql .= " AND (COALESCE(c.unread_count, 0) > 0 OR (
                          COALESCE(c.unsubscribed, 0) = 0
                          AND NOT EXISTS (SELECT 1 FROM whatsapp_contact_labels nl
                                          JOIN whatsapp_labels nll ON nll.id = nl.label_id
                                          WHERE nl.contact_id = c.id AND LOWER(TRIM(nll.name)) IN ('sem interesse','sem interese'))
                          AND NOT EXISTS (SELECT 1 FROM crm_cards nc
                                          JOIN crm_columns ncol ON ncol.id = nc.column_id
                                          WHERE nc.contact_id = c.id
                                            AND LOWER(TRIM(ncol.name)) IN ('sem interesse','não interessado','nao interessado','não interessados','nao interessados'))))
                      AND EXISTS (SELECT 1 FROM whatsapp_messages anym WHERE anym.contact_id = c.id)";
        }
        // Ocultar arquivados por padrão
        if (empty($filters['show_archived'])) {
            $sql .= " AND c.is_archived = 0";
        }

        $sql .= " ORDER BY c.last_message_at DESC";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . intval($filters['limit']);
        }

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Atualizar status de atendimento
     */
    public function updateServiceStatus($id, $status)
    {
        $validStatuses = ['em_atendimento', 'aguardando', 'concluido', 'novo'];
        if (!in_array($status, $validStatuses)) return false;
        return $this->db->update('whatsapp_contacts', ['service_status' => $status], 'id = ?', [$id]);
    }

    /**
     * Cria ou atualiza um contato (upsert)
     * No update, NÃO sobrescreve contact_name se já editado manualmente
     */
    public function upsert($instanceId, $remoteJid, $data, $pushName = null)
    {
        $existing = $this->findByJid($instanceId, $remoteJid);

        // Evitar duplicatas: se não achou pelo JID exato, tenta casar pelo telefone
        // (mesma pessoa pode aparecer com/sem o 9º dígito ou variações de JID)
        if (!$existing && empty($data['is_group'])) {
            $phoneDigits = preg_replace('/\D/', '', $data['phone'] ?? preg_replace('/@.*/', '', $remoteJid));
            if (!empty($phoneDigits)) {
                $last8 = substr($phoneDigits, -8);
                $existing = $this->db->fetch(
                    "SELECT * FROM whatsapp_contacts
                     WHERE instance_id = ? AND is_group = 0
                       AND REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+','') LIKE ?
                     LIMIT 1",
                    [$instanceId, '%' . $last8]
                );
            }
        }

        if ($existing) {
            $updateData = array_filter($data, fn($v) => $v !== null);
            // Não sobrescrever contact_name se já foi definido manualmente
            unset($updateData['contact_name']);
            if (!empty($updateData)) {
                $this->db->update('whatsapp_contacts', $updateData, 'id = ?', [$existing['id']]);
            }
            return $existing['id'];
        }

        // Novo contato — definir contact_name a partir do pushName
        $insertData = array_merge([
            'instance_id' => $instanceId,
            'remote_jid' => $remoteJid,
            'contact_name' => $pushName ?: null,
        ], $data);

        return $this->db->insert('whatsapp_contacts', $insertData);
    }

    /**
     * Atualiza observações internas
     */
    public function updateNotes($id, $notes)
    {
        return $this->db->update('whatsapp_contacts', ['internal_notes' => $notes], 'id = ?', [$id]);
    }

    /**
     * Atribuir contato a um atendente
     */
    public function assignTo($id, $userId)
    {
        return $this->db->update('whatsapp_contacts', ['assigned_to' => $userId], 'id = ?', [$id]);
    }

    /**
     * Vincula o contato a uma instância (a instância "consome" o contato).
     * O contato pertence à plataforma; este vínculo apenas define por qual
     * conexão as mensagens são enviadas/recebidas e pode ser trocado.
     */
    public function assignInstance($id, $instanceId)
    {
        return $this->db->update('whatsapp_contacts', ['instance_id' => $instanceId], 'id = ?', [$id]);
    }

    /**
     * Arquivar/desarquivar contato (afeta a lista do chat do WhatsApp)
     */
    public function toggleArchive($id)
    {
        $contact = $this->findById($id);
        if (!$contact) return false;
        $newStatus = $contact['is_archived'] ? 0 : 1;
        return $this->db->update('whatsapp_contacts', ['is_archived' => $newStatus], 'id = ?', [$id]);
    }

    /**
     * Define explicitamente o estado de arquivamento do contato/grupo.
     * Usado pelo "concluir/arquivar" da listagem (sai do chat) e pelo
     * desarquivamento automático quando chega uma mensagem nova.
     *
     * @param int  $id        ID do contato/grupo.
     * @param bool $archived   true = arquivado (some da lista); false = ativo.
     */
    public function setArchived($id, bool $archived)
    {
        return $this->db->update(
            'whatsapp_contacts',
            ['is_archived' => $archived ? 1 : 0],
            'id = ?',
            [$id]
        );
    }

    /**
     * Arquivar/desarquivar lead apenas na aba "Meus Leads" do CRM.
     * Usa a coluna crm_archived, sem afetar a visibilidade no chat do WhatsApp.
     */
    public function toggleCrmArchive($id)
    {
        $contact = $this->findById($id);
        if (!$contact) return false;
        $newStatus = empty($contact['crm_archived']) ? 1 : 0;
        return $this->db->update('whatsapp_contacts', ['crm_archived' => $newStatus], 'id = ?', [$id]);
    }

    /**
     * Atualizar última mensagem
     */
    public function updateLastMessage($id, $timestamp)
    {
        return $this->db->update('whatsapp_contacts', [
            'last_message_at' => $timestamp,
        ], 'id = ?', [$id]);
    }

    /**
     * Incrementar contador de não lidas
     */
    public function incrementUnread($id)
    {
        $this->db->query("UPDATE whatsapp_contacts SET unread_count = unread_count + 1 WHERE id = ?", [$id]);
    }

    /**
     * Zerar não lidas
     */
    public function clearUnread($id)
    {
        // Abrir a conversa também "lê" as menções (some o "@" da lista).
        $data = ['unread_count' => 0];
        if ($this->hasColumn('whatsapp_contacts', 'mention_count')) {
            $data['mention_count'] = 0;
        }
        return $this->db->update('whatsapp_contacts', $data, 'id = ?', [$id]);
    }

    /**
     * Zera só as menções (o atendente está com o grupo aberto e a mensagem que
     * o marcou acabou de aparecer na tela).
     */
    public function clearMentions($id)
    {
        if (!$this->hasColumn('whatsapp_contacts', 'mention_count')) return 0;
        return $this->db->update('whatsapp_contacts', ['mention_count' => 0], 'id = ?', [$id]);
    }

    // =========================================
    // ETIQUETAS
    // =========================================

    public function getLabels($contactId)
    {
        return $this->db->fetchAll(
            "SELECT l.* FROM whatsapp_labels l
             JOIN whatsapp_contact_labels cl ON l.id = cl.label_id
             WHERE cl.contact_id = ?",
            [$contactId]
        );
    }

    /**
     * Fonte ÚNICA da regra "sem interesse": o contato NÃO pode receber nenhuma
     * mensagem automática (WhatsApp/e-mail/prospecção) se tiver unsubscribed=1,
     * a etiqueta "sem interesse" OU card na coluna "Sem Interesse"/"Não interessado".
     * Chamada no momento do envio (último portão), então vale mesmo para quem
     * já estava no meio de uma sequência.
     */
    public static function isNoInterest($contactId): bool
    {
        if (!$contactId) return false;
        $db = Database::getInstance();
        try {
            $c = $db->fetch("SELECT unsubscribed FROM whatsapp_contacts WHERE id = ? LIMIT 1", [$contactId]);
            if ($c && !empty($c['unsubscribed'])) return true;
            $r = $db->fetch(
                "SELECT 1 FROM whatsapp_contact_labels ccl
                 JOIN whatsapp_labels l ON l.id = ccl.label_id
                 WHERE ccl.contact_id = ? AND LOWER(TRIM(l.name)) IN ('sem interesse','sem interese') LIMIT 1",
                [$contactId]
            );
            if ($r) return true;
            $r = $db->fetch(
                "SELECT 1 FROM crm_cards cc
                 JOIN crm_columns col ON col.id = cc.column_id
                 WHERE cc.contact_id = ?
                   AND LOWER(TRIM(col.name)) IN ('sem interesse','não interessado','nao interessado','não interessados','nao interessados') LIMIT 1",
                [$contactId]
            );
            return (bool) $r;
        } catch (Throwable $e) { return false; }
    }

    public function addLabel($contactId, $labelId)
    {
        // Etiqueta "sem interesse" (por qualquer tela/fluxo): bloqueia envios
        // futuros do contato e dos duplicados.
        try {
            $lbl = $this->db->fetch("SELECT name FROM whatsapp_labels WHERE id = ?", [$labelId]);
            if ($lbl && in_array(mb_strtolower(trim($lbl['name'])), ['sem interesse', 'sem interese'], true)) {
                $this->unsubscribeWithSiblings($contactId, 'Sem interesse (etiqueta)');
            }
        } catch (Throwable $e) { /* não impede a etiqueta */ }
        // Ignora duplicatas (UNIQUE KEY)
        try {
            $this->db->insert('whatsapp_contact_labels', [
                'contact_id' => $contactId,
                'label_id' => $labelId,
            ]);
        } catch (\Exception $e) {
            // Já existe
        }
    }

    public function removeLabel($contactId, $labelId)
    {
        $this->db->delete('whatsapp_contact_labels', 'contact_id = ? AND label_id = ?', [$contactId, $labelId]);
    }

    // =========================================
    // LABELS CRUD
    // =========================================

    public function getAllLabels()
    {
        return $this->db->fetchAll("SELECT * FROM whatsapp_labels ORDER BY name ASC");
    }

    public function createLabel($name, $color, $createdBy)
    {
        return $this->db->insert('whatsapp_labels', [
            'name' => $name,
            'color' => $color,
            'created_by' => $createdBy,
        ]);
    }

    public function deleteLabel($id)
    {
        return $this->db->delete('whatsapp_labels', 'id = ?', [$id]);
    }

    // =========================================
    // BLOQUEIO DE REENVIO / DUPLICADOS (irmãos)
    // =========================================

    /** A coluna whatsapp_contacts.linkedin_url existe? (migration 080 pode não ter rodado.) */
    private function hasLinkedinColumn(): bool
    {
        static $has = null;
        if ($has !== null) return $has;
        try {
            $r = $this->db->fetch(
                "SELECT COUNT(*) c FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contacts' AND COLUMN_NAME = 'linkedin_url'"
            );
            $has = ((int) ($r['c'] ?? 0) > 0);
        } catch (\Throwable $e) {
            $has = false;
        }
        return $has;
    }

    /**
     * Encontra os "irmãos" de um contato: outras fichas que são a MESMA pessoa,
     * detectadas por chave forte (e-mail igual ou LinkedIn igual). Não inclui o
     * próprio contato nem grupos. Telefone é excluído de propósito (ver CrmRules).
     *
     * @return array<int,array> linhas de whatsapp_contacts (id, lead_email, linkedin_url...)
     */
    public function findSiblings($contactId): array
    {
        $base = $this->db->fetch(
            "SELECT id, lead_email" . ($this->hasLinkedinColumn() ? ", linkedin_url" : "") . "
             FROM whatsapp_contacts WHERE id = ?",
            [$contactId]
        );
        if (!$base) return [];

        $email = mb_strtolower(trim((string) ($base['lead_email'] ?? '')));
        $linkedin = mb_strtolower(trim((string) ($base['linkedin_url'] ?? '')));

        $conds = [];
        $params = [];
        if ($email !== '') {
            $conds[] = "LOWER(TRIM(lead_email)) = ?";
            $params[] = $email;
        }
        if ($linkedin !== '' && $this->hasLinkedinColumn()) {
            $conds[] = "LOWER(TRIM(linkedin_url)) = ?";
            $params[] = $linkedin;
        }
        if (empty($conds)) return []; // sem chave forte: não há como identificar irmãos com segurança

        $sql = "SELECT * FROM whatsapp_contacts
                WHERE id <> ? AND COALESCE(is_group,0) = 0 AND (" . implode(' OR ', $conds) . ")";
        return $this->db->fetchAll($sql, array_merge([$contactId], $params));
    }

    /**
     * Bloqueia o contato para novos envios (unsubscribed=1) e PROPAGA o bloqueio
     * aos irmãos (mesma pessoa por e-mail/LinkedIn). Registra na timeline.
     *
     * Idempotente: contatos já bloqueados não são reprocessados nem duplicam nota.
     * O motor de envio (SequenceEngine) respeita unsubscribed=1, então isto
     * efetivamente impede reenvio por qualquer campanha, inclusive para os
     * duplicados.
     *
     * @return int quantidade de contatos bloqueados agora (0 se já estavam todos).
     */
    public function unsubscribeWithSiblings($contactId, string $reason = 'Sem interesse'): int
    {
        $timeline = new LeadTimelineService();
        $blocked = 0;

        // 1) O próprio contato.
        $self = $this->db->fetch("SELECT id, unsubscribed FROM whatsapp_contacts WHERE id = ?", [$contactId]);
        if (!$self) return 0;
        if ((int) ($self['unsubscribed'] ?? 0) !== 1) {
            $this->db->update('whatsapp_contacts', ['unsubscribed' => 1], 'id = ?', [$contactId]);
            $timeline->add($contactId, 'note', 'Lead bloqueado para novos envios: ' . $reason, ['action' => 'unsubscribe']);
            $blocked++;
        }

        // 2) Os irmãos (duplicados da mesma pessoa).
        foreach ($this->findSiblings($contactId) as $sib) {
            if ((int) ($sib['unsubscribed'] ?? 0) === 1) continue;
            $this->db->update('whatsapp_contacts', ['unsubscribed' => 1], 'id = ?', [$sib['id']]);
            $timeline->add(
                (int) $sib['id'],
                'note',
                'Lead bloqueado por ser duplicado do contato #' . $contactId . ' (' . $reason . ')',
                ['action' => 'unsubscribe', 'sibling_of' => (int) $contactId]
            );
            $blocked++;
        }

        return $blocked;
    }
}
