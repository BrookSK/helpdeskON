<?php

/**
 * Staging dos leads capturados via Apollo.io.
 * Guarda os prospects pesquisados/enriquecidos e controla a importação
 * para "Meus Leads" (whatsapp_contacts).
 */
class ApolloLead
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function findById($id)
    {
        return $this->db->fetch("SELECT * FROM apollo_leads WHERE id = ?", [$id]);
    }

    public function findByApolloId($apolloId)
    {
        return $this->db->fetch("SELECT * FROM apollo_leads WHERE apollo_id = ?", [$apolloId]);
    }

    public function update($id, array $data)
    {
        return $this->db->update('apollo_leads', $data, 'id = ?', [$id]);
    }

    /**
     * Cria ou atualiza (upsert) um lead a partir do payload do Apollo.
     * Retorna o id local do registro.
     */
    public function upsertFromApollo(array $person, $userId = null)
    {
        $apolloId = $person['id'] ?? null;
        if (!$apolloId) return null;

        $org = $person['organization'] ?? ($person['account'] ?? []);
        $data = [
            'apollo_id' => $apolloId,
            'first_name' => $person['first_name'] ?? null,
            'last_name' => $person['last_name'] ?? null,
            'full_name' => $person['name'] ?? trim(($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? '')) ?: null,
            'title' => $person['title'] ?? null,
            'seniority' => $person['seniority'] ?? null,
            'email' => $this->extractEmail($person),
            'email_status' => $person['email_status'] ?? null,
            'phone' => $this->extractPhone($person),
            'linkedin_url' => $person['linkedin_url'] ?? null,
            'organization_name' => $org['name'] ?? ($person['organization_name'] ?? null),
            'organization_domain' => $org['primary_domain'] ?? ($org['domain'] ?? null),
            'organization_website' => $org['website_url'] ?? null,
            'organization_industry' => $org['industry'] ?? null,
            'city' => $person['city'] ?? null,
            'state' => $person['state'] ?? null,
            'country' => $person['country'] ?? null,
            'raw_json' => json_encode($person, JSON_UNESCAPED_UNICODE),
        ];

        // Considera "enriquecido" quando já veio e-mail real ou telefone
        $hasRealEmail = !empty($data['email']) && stripos($data['email'], 'email_not_unlocked') === false;
        if ($hasRealEmail || !empty($data['phone'])) {
            $data['is_enriched'] = 1;
        }

        $existing = $this->findByApolloId($apolloId);
        if ($existing) {
            // Não sobrescreve com nulos: mantém dados já revelados
            $update = array_filter($data, fn($v) => $v !== null && $v !== '');
            unset($update['apollo_id']);
            $this->db->update('apollo_leads', $update, 'id = ?', [$existing['id']]);
            return $existing['id'];
        }

        $data['created_by'] = $userId;
        return $this->db->insert('apollo_leads', $data);
    }

    /**
     * Extrai o e-mail real (revelado) do payload do Apollo, ignorando
     * placeholders de e-mail bloqueado. Verifica os vários campos possíveis.
     */
    private function extractEmail(array $person)
    {
        $isReal = function ($e) {
            return !empty($e)
                && stripos($e, 'email_not_unlocked') === false
                && stripos($e, 'domain.com') === false
                && filter_var($e, FILTER_VALIDATE_EMAIL);
        };
        if ($isReal($person['email'] ?? null)) return $person['email'];
        if (!empty($person['contact']) && $isReal($person['contact']['email'] ?? null)) {
            return $person['contact']['email'];
        }
        foreach (['personal_emails', 'contact_emails'] as $key) {
            if (!empty($person[$key]) && is_array($person[$key])) {
                foreach ($person[$key] as $item) {
                    $val = is_array($item) ? ($item['email'] ?? null) : $item;
                    if ($isReal($val)) return $val;
                }
            }
        }
        // Mantém o placeholder original (ex.: email_not_unlocked) apenas se nada real veio,
        // para o controller saber que ainda está bloqueado.
        return $person['email'] ?? null;
    }

    /**
     * Extrai o primeiro telefone disponível do payload do Apollo.
     */
    private function extractPhone(array $person)
    {
        if (!empty($person['phone_numbers']) && is_array($person['phone_numbers'])) {
            foreach ($person['phone_numbers'] as $ph) {
                if (!empty($ph['sanitized_number'])) return $ph['sanitized_number'];
                if (!empty($ph['raw_number'])) return $ph['raw_number'];
            }
        }
        return $person['sanitized_phone'] ?? ($person['phone'] ?? null);
    }

    /**
     * Condição de "capturado de verdade": o lead foi enviado ao CRM, teve
     * e-mail/telefone liberado ou pediu telefone. Todo o resto é só resultado de
     * busca guardado em staging (a busca grava TODA pessoa que o Apollo devolve,
     * mesmo as descartadas pelo ICP/score — por isso a tabela chega a dezenas de milhares).
     */
    private const CAPTURED_SQL = "(a.imported_at IS NOT NULL OR a.is_enriched = 1 OR a.phone_status IS NOT NULL)";

    /**
     * Monta o WHERE da listagem (usado pela lista e pela contagem).
     * $filters: search, status (imported|pending|enriched), scope (captured|searched|all),
     *           prospect (never|whatsapp|email|in_campaign|active_campaign|replied)
     */
    private function buildWhere(array $filters, array &$params)
    {
        $sql = " WHERE 1=1";
        if (!empty($filters['search'])) {
            $sql .= " AND (a.full_name LIKE ? OR a.email LIKE ? OR a.organization_name LIKE ? OR a.title LIKE ?)";
            $s = '%' . $filters['search'] . '%';
            array_push($params, $s, $s, $s, $s);
        }
        if (($filters['status'] ?? '') === 'imported') {
            $sql .= " AND a.imported_at IS NOT NULL";
        } elseif (($filters['status'] ?? '') === 'pending') {
            $sql .= " AND a.imported_at IS NULL";
        } elseif (($filters['status'] ?? '') === 'enriched') {
            $sql .= " AND a.is_enriched = 1";
        }

        // Escopo: por padrão só os capturados de verdade.
        $scope = $filters['scope'] ?? 'captured';
        if ($scope === 'captured') {
            $sql .= " AND " . self::CAPTURED_SQL;
        } elseif ($scope === 'searched') {
            $sql .= " AND NOT " . self::CAPTURED_SQL;
        }

        // Histórico de prospecção (via contato do CRM; sem contato = nunca prospectado).
        $waOut = "EXISTS (SELECT 1 FROM whatsapp_messages m WHERE m.contact_id = a.contact_id AND m.from_me = 1)";
        $mailOut = "EXISTS (SELECT 1 FROM email_messages e WHERE e.contact_id = a.contact_id AND e.direction = 'outbound' AND e.status = 'sent')";
        $inSeq = "EXISTS (SELECT 1 FROM sequence_participants sp WHERE sp.contact_id = a.contact_id)";
        switch ($filters['prospect'] ?? '') {
            case 'never':
                $sql .= " AND NOT {$waOut} AND NOT {$mailOut} AND NOT {$inSeq}";
                break;
            case 'whatsapp':
                $sql .= " AND {$waOut}";
                break;
            case 'email':
                $sql .= " AND {$mailOut}";
                break;
            case 'in_campaign':
                $sql .= " AND {$inSeq}";
                break;
            case 'active_campaign':
                $sql .= " AND EXISTS (SELECT 1 FROM sequence_participants sp WHERE sp.contact_id = a.contact_id AND sp.status IN ('active','paused'))";
                break;
            case 'replied':
                $sql .= " AND (EXISTS (SELECT 1 FROM whatsapp_messages m WHERE m.contact_id = a.contact_id AND m.from_me = 0)"
                      . " OR EXISTS (SELECT 1 FROM email_messages e WHERE e.contact_id = a.contact_id AND e.direction = 'inbound'))";
                break;
        }
        return $sql;
    }

    /**
     * Lista os leads (staging), com filtros.
     */
    public function getList($filters = [])
    {
        $params = [];
        $sql = "SELECT a.*, u.name AS imported_by_name,
                       owner.id AS owner_id, owner.name AS owner_name
                FROM apollo_leads a
                LEFT JOIN users u ON a.imported_by = u.id
                LEFT JOIN whatsapp_contacts wc ON a.contact_id = wc.id
                LEFT JOIN users owner ON wc.assigned_to = owner.id"
                . $this->buildWhere($filters, $params);

        $sql .= " ORDER BY a.created_at DESC";
        $limit = min(200, max(1, intval($filters['limit'] ?? 50)));
        $offset = max(0, intval($filters['offset'] ?? 0));
        $sql .= " LIMIT {$limit} OFFSET {$offset}";

        return $this->db->fetchAll($sql, $params);
    }

    public function countList($filters = [])
    {
        $params = [];
        $sql = "SELECT COUNT(*) AS t FROM apollo_leads a" . $this->buildWhere($filters, $params);
        return (int)($this->db->fetch($sql, $params)['t'] ?? 0);
    }

    /** Totais por escopo, para o usuário entender de onde vem o número da lista. */
    public function scopeCounts()
    {
        $r = $this->db->fetch(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN " . self::CAPTURED_SQL . " THEN 1 ELSE 0 END) AS captured
             FROM apollo_leads a"
        );
        $total = (int)($r['total'] ?? 0);
        $captured = (int)($r['captured'] ?? 0);
        return ['total' => $total, 'captured' => $captured, 'searched' => $total - $captured];
    }

    /**
     * Telefone "aguardando" que nunca chegou: depois de $minutes sem resposta do
     * Apollo (webhook), marca como 'unavailable' para a tela deixar de mostrar
     * "aguardando" para sempre. Se o webhook chegar depois, ele sobrescreve.
     */
    public function expireStalePhones($minutes = 30)
    {
        try {
            $this->db->query(
                "UPDATE apollo_leads SET phone_status = 'unavailable'
                 WHERE phone_status = 'pending' AND (phone IS NULL OR phone = '')
                   AND updated_at < (NOW() - INTERVAL " . (int)$minutes . " MINUTE)"
            );
        } catch (\Throwable $e) { /* silencioso */ }
    }

    /**
     * Histórico de prospecção dos contatos do CRM: mensagens de WhatsApp/e-mail
     * enviadas e respostas, e em quais sequências (campanhas) o lead está.
     * @return array contact_id => [wa_sent, wa_replied, email_sent, email_replied, sequences[]]
     */
    public function prospectingInfo(array $contactIds)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $contactIds))));
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $info = [];
        foreach ($ids as $id) {
            $info[$id] = ['wa_sent' => 0, 'wa_replied' => 0, 'email_sent' => 0, 'email_replied' => 0, 'sequences' => []];
        }
        try {
            $rows = $this->db->fetchAll("SELECT contact_id, SUM(from_me = 1) AS sent, SUM(from_me = 0) AS recv FROM whatsapp_messages WHERE contact_id IN ($in) GROUP BY contact_id", $ids);
            foreach ($rows as $r) {
                $info[(int)$r['contact_id']]['wa_sent'] = (int)$r['sent'];
                $info[(int)$r['contact_id']]['wa_replied'] = (int)$r['recv'];
            }
        } catch (\Throwable $e) {}
        try {
            $rows = $this->db->fetchAll("SELECT contact_id, SUM(direction = 'outbound' AND status = 'sent') AS sent, SUM(direction = 'inbound') AS recv FROM email_messages WHERE contact_id IN ($in) GROUP BY contact_id", $ids);
            foreach ($rows as $r) {
                $info[(int)$r['contact_id']]['email_sent'] = (int)$r['sent'];
                $info[(int)$r['contact_id']]['email_replied'] = (int)$r['recv'];
            }
        } catch (\Throwable $e) {}
        try {
            $rows = $this->db->fetchAll("SELECT sp.contact_id, s.name, sp.status FROM sequence_participants sp JOIN email_sequences s ON s.id = sp.sequence_id WHERE sp.contact_id IN ($in) ORDER BY sp.id DESC", $ids);
            foreach ($rows as $r) {
                $info[(int)$r['contact_id']]['sequences'][] = ['name' => $r['name'], 'status' => $r['status']];
            }
        } catch (\Throwable $e) {}
        return $info;
    }

    /**
     * Marca o lead como importado, vinculando ao contato do CRM.
     */
    public function markImported($id, $contactId, $userId)
    {
        return $this->db->update('apollo_leads', [
            'contact_id' => $contactId,
            'imported_at' => date('Y-m-d H:i:s'),
            'imported_by' => $userId,
        ], 'id = ?', [$id]);
    }
}
