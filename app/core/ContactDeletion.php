<?php

/**
 * Exclusão LÓGICA de leads/contatos (whatsapp_contacts.deleted_at) e o histórico
 * (contact_deletions). Regras em ContactDeletionRules.
 *
 * O contato excluído:
 *  - some de Meus Leads, do chat, do quadro do CRM e das listas de campanha;
 *  - não entra em sequência e sai das que estava (não recebe e-mail nem WhatsApp);
 *  - fica com todos os dados guardados (mensagens, briefing, etiquetas, cards);
 *  - volta a ser usado só quando é importado ou captado de novo (LeadResolver::resolve).
 *
 * Funciona antes da migration 183: sem a coluna, nada é filtrado e excluir dá erro claro.
 */
class ContactDeletion
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public static function available(): bool
    {
        return SchemaInfo::hasColumn('whatsapp_contacts', 'deleted_at');
    }

    /** SQL: o contato (alias) não foi excluído. */
    public static function aliveSql(string $alias = 'c'): string
    {
        return self::available() ? "{$alias}.deleted_at IS NULL" : '1=1';
    }

    /** SQL: o card (alias) não é de um contato excluído (card sem contato continua). */
    public static function cardAliveSql(string $cardAlias = 'c'): string
    {
        if (!self::available()) return '1=1';
        return "NOT EXISTS (SELECT 1 FROM whatsapp_contacts dwc WHERE dwc.id = {$cardAlias}.contact_id AND dwc.deleted_at IS NOT NULL)";
    }

    public static function isDeleted(int $contactId): bool
    {
        if (!self::available() || $contactId <= 0) return false;
        return (bool) Database::getInstance()->fetch(
            "SELECT 1 AS x FROM whatsapp_contacts WHERE id = ? AND deleted_at IS NOT NULL", [$contactId]
        );
    }

    /** O usuário logado pode excluir? (lê a permissão do cadastro) */
    public function userCanDelete(array $user): bool
    {
        $flag = 0;
        if (($user['role'] ?? '') !== 'super_admin' && SchemaInfo::hasColumn('users', 'can_delete_leads')) {
            $r = $this->db->fetch("SELECT can_delete_leads FROM users WHERE id = ? AND is_active = 1", [(int) ($user['id'] ?? 0)]);
            $flag = (int) ($r['can_delete_leads'] ?? 0);
        }
        return ContactDeletionRules::canDelete($user['role'] ?? null, $flag);
    }

    /**
     * Exclui (logicamente) o contato e grava o histórico com os dados dele na hora.
     *
     * @param array $actor ['id' => int, 'name' => string]
     * @return bool false quando o contato não existe ou já estava excluído
     */
    public function delete(int $contactId, array $actor, string $origin): bool
    {
        if (!self::available()) throw new \RuntimeException('Exclusão indisponível: aplique a migration 183_contact_soft_delete.sql.');
        $contact = $this->db->fetch("SELECT * FROM whatsapp_contacts WHERE id = ?", [$contactId]);
        if (!$contact || !empty($contact['deleted_at'])) return false;

        $now = date('Y-m-d H:i:s');
        $actorId = (int) ($actor['id'] ?? 0) ?: null;
        $this->db->insert('contact_deletions', [
            'contact_id' => $contactId,
            'contact_name' => mb_substr(ContactDeletionRules::displayName($contact), 0, 190),
            'phone' => $contact['phone'] ?? null,
            'lead_email' => $contact['lead_email'] ?? null,
            'snapshot' => json_encode($this->snapshot($contact), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'deleted_by' => $actorId,
            'deleted_by_name' => isset($actor['name']) ? mb_substr((string) $actor['name'], 0, 190) : null,
            'deleted_at' => $now,
            'origin' => array_key_exists($origin, ContactDeletionRules::ORIGINS) ? $origin : null,
            'ip' => isset($_SERVER['REMOTE_ADDR']) ? mb_substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
        ]);
        // Sai das sequências em andamento: o motor não envia nada para contato excluído.
        $this->db->query(
            "UPDATE sequence_participants SET status = 'finished', stop_reason = 'removed', finished_at = NOW(), next_run_at = NULL
             WHERE contact_id = ? AND status IN ('active','paused')",
            [$contactId]
        );
        $this->db->update('whatsapp_contacts', ['deleted_at' => $now, 'deleted_by' => $actorId], 'id = ?', [$contactId]);
        try {
            (new LeadTimelineService())->add($contactId, 'note', 'Lead excluído' . (isset($actor['name']) ? ' por ' . $actor['name'] : '') . '.',
                ['action' => 'deleted', 'origin' => $origin], $actorId);
        } catch (\Throwable $e) { /* o histórico de exclusões já tem o registro */ }
        return true;
    }

    /**
     * Volta a usar o contato excluído (importado ou captado de novo).
     * @return bool true se estava excluído e voltou
     */
    public function restore(int $contactId, ?int $userId, string $via): bool
    {
        if (!self::available() || !self::isDeleted($contactId)) return false;
        $this->db->update('whatsapp_contacts', ['deleted_at' => null, 'deleted_by' => null], 'id = ?', [$contactId]);
        $last = $this->db->fetch(
            "SELECT id FROM contact_deletions WHERE contact_id = ? AND restored_at IS NULL ORDER BY id DESC LIMIT 1", [$contactId]
        );
        if ($last) {
            $this->db->update('contact_deletions', [
                'restored_at' => date('Y-m-d H:i:s'), 'restored_by' => $userId, 'restored_via' => $via,
            ], 'id = ?', [(int) $last['id']]);
        }
        try {
            (new LeadTimelineService())->add($contactId, 'note',
                'Lead excluído voltou a ser usado: ' . (ContactDeletionRules::RESTORED_VIA[$via] ?? $via) . '.', ['action' => 'restored', 'via' => $via], $userId);
        } catch (\Throwable $e) { /* só registro */ }
        return true;
    }

    /** Dados do contato na hora da exclusão (para o histórico do administrador). */
    private function snapshot(array $contact): array
    {
        $id = (int) $contact['id'];
        $safe = function (string $sql, array $p) {
            try { return $this->db->fetchAll($sql, $p) ?: []; } catch (\Throwable $e) { return []; }
        };
        $one = function (string $sql, array $p) {
            try { return $this->db->fetch($sql, $p) ?: null; } catch (\Throwable $e) { return null; }
        };
        return [
            'contact' => $contact,
            'briefing' => $one("SELECT * FROM commercial_briefings WHERE contact_id = ?", [$id]),
            'score' => $one("SELECT score, classification FROM lead_score WHERE contact_id = ?", [$id]),
            'labels' => array_column($safe("SELECT l.name FROM whatsapp_contact_labels cl JOIN whatsapp_labels l ON l.id = cl.label_id WHERE cl.contact_id = ?", [$id]), 'name'),
            'cards' => $safe(
                "SELECT cc.id, cc.title, cc.value, cc.lead_outcome, col.name AS column_name, b.name AS board_name
                 FROM crm_cards cc LEFT JOIN crm_columns col ON col.id = cc.column_id LEFT JOIN crm_boards b ON b.id = col.board_id
                 WHERE cc.contact_id = ?", [$id]),
            'sequences' => $safe(
                "SELECT s.name, sp.status, sp.stop_reason FROM sequence_participants sp JOIN email_sequences s ON s.id = sp.sequence_id WHERE sp.contact_id = ?", [$id]),
            'messages' => (int) (($one("SELECT COUNT(*) AS n FROM whatsapp_messages WHERE contact_id = ?", [$id]))['n'] ?? 0),
        ];
    }

    /**
     * Histórico para o administrador.
     * @param array $f q (nome/telefone/e-mail), user (id de quem excluiu), from, to (Y-m-d)
     */
    public function history(array $f, int $limit = 100, int $offset = 0): array
    {
        $params = [];
        $where = $this->historyWhere($f, $params);
        return $this->db->fetchAll(
            "SELECT d.*, ru.name AS restored_by_name FROM contact_deletions d
             LEFT JOIN users ru ON ru.id = d.restored_by
             WHERE {$where} ORDER BY d.deleted_at DESC, d.id DESC LIMIT " . max(1, $limit) . " OFFSET " . max(0, $offset),
            $params
        ) ?: [];
    }

    public function countHistory(array $f): int
    {
        $params = [];
        $where = $this->historyWhere($f, $params);
        return (int) ($this->db->fetch("SELECT COUNT(*) AS n FROM contact_deletions d WHERE {$where}", $params)['n'] ?? 0);
    }

    private function historyWhere(array $f, array &$params): string
    {
        $w = ['1=1'];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $w[] = '(d.contact_name LIKE ? OR d.phone LIKE ? OR d.lead_email LIKE ?)';
            array_push($params, "%{$q}%", "%{$q}%", "%{$q}%");
        }
        if (!empty($f['user']) && ctype_digit((string) $f['user'])) { $w[] = 'd.deleted_by = ?'; $params[] = (int) $f['user']; }
        if (!empty($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f['from'])) { $w[] = 'd.deleted_at >= ?'; $params[] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f['to'])) { $w[] = 'd.deleted_at <= ?'; $params[] = $f['to'] . ' 23:59:59'; }
        return implode(' AND ', $w);
    }
}
