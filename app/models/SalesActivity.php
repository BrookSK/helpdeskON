<?php

/**
 * Atividades do dia do comercial (tabela sales_activities, migration 176).
 * Regras de decisão ficam em SalesActivityRules.
 */
class SalesActivity
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** A migration 176 já foi aplicada neste banco? */
    public static function isAvailable(): bool
    {
        return SchemaInfo::hasColumn('sales_activities', 'id');
    }

    public function create(array $data): int
    {
        $row = array_merge([
            'activity_type' => 'task',
            'status' => SalesActivityRules::STATUS_OPEN,
            'source' => SalesActivityRules::SOURCE_MANUAL,
        ], $data);
        return (int) $this->db->insert('sales_activities', $row);
    }

    public function findById($id)
    {
        return $this->db->fetch("SELECT * FROM sales_activities WHERE id = ?", [(int) $id]);
    }

    /**
     * Atividades que aparecem no dia $day: as marcadas para o dia (abertas ou
     * concluídas) e, quando o dia é hoje, também as abertas que ficaram para
     * trás (atrasadas).
     * @param int|null $assignedTo null = de todos (só super_admin)
     */
    public function listForDay(string $day, ?int $assignedTo, bool $includeOverdue): array
    {
        $start = $day . ' 00:00:00';
        $end = $day . ' 23:59:59';
        $where = "(a.due_at BETWEEN ? AND ?) OR (a.status = 'done' AND a.done_at BETWEEN ? AND ?)";
        $params = [$start, $end, $start, $end];
        if ($includeOverdue) {
            $where .= " OR (a.status = 'open' AND a.due_at < ?)";
            $params[] = $start;
        }
        $sql = "SELECT a.*, wc.contact_name, wc.push_name, wc.phone, wc.lead_email,
                       u.name AS assigned_name, s.name AS sequence_name
                FROM sales_activities a
                LEFT JOIN whatsapp_contacts wc ON wc.id = a.contact_id
                LEFT JOIN users u ON u.id = a.assigned_to
                LEFT JOIN email_sequences s ON s.id = a.sequence_id
                WHERE ($where)";
        if ($assignedTo !== null) {
            $sql .= " AND a.assigned_to = ?";
            $params[] = $assignedTo;
        }
        $sql .= " ORDER BY a.status = 'done', a.due_at ASC, a.id ASC";
        return $this->db->fetchAll($sql, $params);
    }

    /** Abertas até o fim de hoje (atrasadas + de hoje) — contador do menu. */
    public function countOpenUntilToday(?int $assignedTo): int
    {
        $sql = "SELECT COUNT(*) c FROM sales_activities WHERE status = 'open' AND due_at <= ?";
        $params = [date('Y-m-d') . ' 23:59:59'];
        if ($assignedTo !== null) {
            $sql .= " AND assigned_to = ?";
            $params[] = $assignedTo;
        }
        $r = $this->db->fetch($sql, $params);
        return (int) ($r['c'] ?? 0);
    }

    /** Já existe "Responder o cliente" aberta para este lead? */
    public function hasOpenReply(int $contactId): bool
    {
        return (bool) $this->db->fetch(
            "SELECT id FROM sales_activities WHERE contact_id = ? AND activity_type = 'reply' AND status = 'open' LIMIT 1",
            [$contactId]
        );
    }

    /** Já há atividade de resposta criada depois de $replyTs (a mesma resposta). */
    public function hasReplySince(int $contactId, int $replyTs): bool
    {
        return (bool) $this->db->fetch(
            "SELECT id FROM sales_activities WHERE contact_id = ? AND activity_type = 'reply' AND source = ? AND due_at >= ? LIMIT 1",
            [$contactId, SalesActivityRules::SOURCE_REPLY, date('Y-m-d H:i:s', $replyTs)]
        );
    }

    public function markDone(int $id, ?int $userId): void
    {
        $this->db->update('sales_activities', [
            'status' => SalesActivityRules::STATUS_DONE,
            'done_at' => date('Y-m-d H:i:s'),
            'done_by' => $userId,
        ], 'id = ?', [$id]);
    }

    public function reopen(int $id): void
    {
        $this->db->update('sales_activities', [
            'status' => SalesActivityRules::STATUS_OPEN, 'done_at' => null, 'done_by' => null,
        ], 'id = ?', [$id]);
    }

    public function delete(int $id): void
    {
        $this->db->delete('sales_activities', 'id = ?', [$id]);
    }
}
