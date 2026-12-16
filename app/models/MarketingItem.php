<?php

class MarketingItem
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function findById($id)
    {
        return $this->db->fetch(
            "SELECT mi.*, u.name AS assigned_name, c.name AS created_by_name, h.title AS holiday_title,
                    ap.name AS approver_name, ab.name AS approved_by_name,
                    za.display_name AS zernio_account_name, za.platform AS zernio_platform,
                    za.requires_approval AS zernio_requires_approval
             FROM marketing_items mi
             LEFT JOIN users u ON mi.assigned_to = u.id
             LEFT JOIN users c ON mi.created_by = c.id
             LEFT JOIN users ap ON mi.approver_id = ap.id
             LEFT JOIN users ab ON mi.approved_by = ab.id
             LEFT JOIN zernio_accounts za ON mi.zernio_account_id = za.id
             LEFT JOIN marketing_holidays h ON mi.holiday_id = h.id
             WHERE mi.id = ?",
            [$id]
        );
    }

    // ===== Histórico da demanda =====
    public function addHistory($itemId, $userId, $action, $notes = null)
    {
        return $this->db->insert('marketing_item_history', [
            'item_id' => (int)$itemId,
            'user_id' => $userId ? (int)$userId : null,
            'action' => $action,
            'notes' => $notes ?: null,
        ]);
    }

    public function getHistory($itemId)
    {
        return $this->db->fetchAll(
            "SELECT h.*, u.name AS user_name
             FROM marketing_item_history h
             LEFT JOIN users u ON h.user_id = u.id
             WHERE h.item_id = ?
             ORDER BY h.created_at DESC, h.id DESC",
            [$itemId]
        );
    }

    /**
     * Lista itens para o calendário dentro de um período.
     * $filters: assigned_to, status.
     */
    public function getForCalendar($start, $end, $filters = [])
    {
        $sql = "SELECT mi.*, u.name AS assigned_name
                FROM marketing_items mi
                LEFT JOIN users u ON mi.assigned_to = u.id
                WHERE mi.scheduled_at BETWEEN ? AND ?
                  AND mi.status NOT IN ('rejeitado', 'arquivado')";
        $params = [$start, $end];

        if (!empty($filters['assigned_to'])) {
            $sql .= " AND mi.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        if (!empty($filters['status'])) {
            $sql .= " AND mi.status = ?";
            $params[] = $filters['status'];
        }
        $sql .= " ORDER BY mi.scheduled_at ASC";
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Lista itens por status (para Pendências e Aprovações).
     * $filters: assigned_to, status (array ou string).
     */
    public function getList($filters = [])
    {
        $sql = "SELECT mi.*, u.name AS assigned_name, c.name AS created_by_name,
                       za.display_name AS zernio_account_name, za.platform AS zernio_platform
                FROM marketing_items mi
                LEFT JOIN users u ON mi.assigned_to = u.id
                LEFT JOIN users c ON mi.created_by = c.id
                LEFT JOIN zernio_accounts za ON mi.zernio_account_id = za.id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['assigned_to'])) {
            $sql .= " AND mi.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        if (!empty($filters['status'])) {
            $statuses = (array) $filters['status'];
            $ph = implode(',', array_fill(0, count($statuses), '?'));
            $sql .= " AND mi.status IN ($ph)";
            $params = array_merge($params, $statuses);
        }
        $sql .= " ORDER BY mi.scheduled_at IS NULL, mi.scheduled_at ASC, mi.created_at DESC";
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Itens de "Pendências": em fase de ideia OU com ajustes solicitados
     * (em produção com observação de revisão preenchida).
     * $filters: assigned_to.
     */
    public function getPendencias($filters = [])
    {
        $sql = "SELECT mi.*, u.name AS assigned_name, c.name AS created_by_name
                FROM marketing_items mi
                LEFT JOIN users u ON mi.assigned_to = u.id
                LEFT JOIN users c ON mi.created_by = c.id
                WHERE (mi.status = 'ideia'
                       OR mi.status = 'rascunho'
                       OR (mi.status = 'em_producao' AND mi.review_notes IS NOT NULL AND mi.review_notes <> ''))";
        $params = [];
        if (!empty($filters['assigned_to'])) {
            $sql .= " AND mi.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        $sql .= " ORDER BY mi.scheduled_at IS NULL, mi.scheduled_at ASC, mi.created_at DESC";
        return $this->db->fetchAll($sql, $params);
    }

    /** Itens do painel: tudo menos arquivados; publicados só dos últimos 60 dias. */
    public function getBoard($filters = [])
    {
        $sql = "SELECT mi.*, u.name AS assigned_name, c.name AS created_by_name,
                       za.display_name AS zernio_account_name, za.platform AS zernio_platform
                FROM marketing_items mi
                LEFT JOIN users u ON mi.assigned_to = u.id
                LEFT JOIN users c ON mi.created_by = c.id
                LEFT JOIN zernio_accounts za ON mi.zernio_account_id = za.id
                WHERE mi.status <> 'arquivado'
                  AND (mi.status <> 'publicado' OR COALESCE(mi.published_at, mi.updated_at) >= DATE_SUB(NOW(), INTERVAL 60 DAY))";
        $params = [];
        if (!empty($filters['assigned_to'])) {
            $sql .= " AND mi.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        return $this->db->fetchAll($sql . " ORDER BY mi.scheduled_at IS NULL, mi.scheduled_at ASC, mi.created_at DESC", $params);
    }

    /** Linhas do relatório de aprovações. $f: start, end (datas), account_id. */
    public function getReportRows($f = [])
    {
        $sql = "SELECT mi.id, mi.title, mi.status, mi.post_type, mi.scheduled_at, mi.approval_type,
                       mi.approved_at, mi.review_notes, mi.zernio_error, mi.created_at,
                       u.name AS assigned_name, ab.name AS approved_by_name,
                       za.display_name AS zernio_account_name, za.platform AS zernio_platform,
                       (SELECT h.created_at FROM marketing_item_history h WHERE h.item_id = mi.id AND h.action IN ('rejected','changes_requested') ORDER BY h.id DESC LIMIT 1) AS reviewed_at,
                       (SELECT hu.name FROM marketing_item_history h2 LEFT JOIN users hu ON hu.id = h2.user_id WHERE h2.item_id = mi.id AND h2.action IN ('rejected','changes_requested') ORDER BY h2.id DESC LIMIT 1) AS reviewed_by_name
                FROM marketing_items mi
                LEFT JOIN users u ON mi.assigned_to = u.id
                LEFT JOIN users ab ON mi.approved_by = ab.id
                LEFT JOIN zernio_accounts za ON mi.zernio_account_id = za.id
                WHERE mi.zernio_account_id IS NOT NULL
                  AND DATE(COALESCE(mi.scheduled_at, mi.created_at)) BETWEEN ? AND ?";
        $params = [$f['start'], $f['end']];
        if (!empty($f['account_id'])) {
            $sql .= " AND mi.zernio_account_id = ?";
            $params[] = (int)$f['account_id'];
        }
        return $this->db->fetchAll($sql . " ORDER BY COALESCE(mi.scheduled_at, mi.created_at) DESC", $params);
    }

    /** Aguardando aprovação com publicação no intervalo, com o último envio e o último lembrete. */
    public function getAwaitingApproval(string $from, string $to): array
    {
        return $this->db->fetchAll(
            "SELECT mi.*, za.display_name AS zernio_account_name,
                    (SELECT MAX(h.created_at) FROM marketing_item_history h WHERE h.item_id = mi.id AND h.action = 'submitted') AS submitted_at,
                    (SELECT MAX(h.created_at) FROM marketing_item_history h WHERE h.item_id = mi.id AND h.action = 'reminded') AS reminded_at
             FROM marketing_items mi
             LEFT JOIN zernio_accounts za ON mi.zernio_account_id = za.id
             WHERE mi.status = 'aguardando_aprovacao' AND mi.scheduled_at > ? AND mi.scheduled_at <= ?
             ORDER BY mi.scheduled_at, mi.id",
            [$from, $to]
        );
    }

    /** Aprovados antes de $approvedBefore, com data futura, que não chegaram à Zernio. */
    public function getStuckApproved(string $approvedBefore, string $now): array
    {
        return $this->db->fetchAll(
            "SELECT id, approved_by FROM marketing_items
             WHERE status = 'aprovado' AND zernio_account_id IS NOT NULL AND zernio_post_id IS NULL
               AND approved_at IS NOT NULL AND approved_at < ? AND scheduled_at > ?
             ORDER BY scheduled_at LIMIT 5",
            [$approvedBefore, $now]
        );
    }

    /**
     * Aprova de forma atômica: só altera se ainda não foi aprovado (dois cliques, duas
     * abas). Retorna false quando outra aprovação chegou antes.
     */
    public function approveOnce($id, array $data): bool
    {
        return $this->db->update('marketing_items', $data,
            "id = ? AND status NOT IN ('aprovado','agendado','publicado','arquivado')", [$id]) > 0;
    }

    /** Próximo post da fila de aprovação, fora $exceptId. */
    public function nextAwaiting(int $exceptId): ?int
    {
        $r = $this->db->fetch("SELECT id FROM marketing_items WHERE status = 'aguardando_aprovacao' AND id <> ?
            ORDER BY scheduled_at IS NULL, scheduled_at, created_at DESC LIMIT 1", [$exceptId]);
        return $r ? (int) $r['id'] : null;
    }

    public function create($data)
    {
        return $this->db->insert('marketing_items', $data);
    }

    public function update($id, $data)
    {
        return $this->db->update('marketing_items', $data, 'id = ?', [$id]);
    }

    public function delete($id)
    {
        return $this->db->delete('marketing_items', 'id = ?', [$id]);
    }

    // ===== Anexos =====
    public function getAttachments($itemId)
    {
        return $this->db->fetchAll(
            "SELECT * FROM marketing_attachments WHERE item_id = ? ORDER BY created_at ASC, id ASC",
            [$itemId]
        );
    }

    public function addAttachment($data)
    {
        return $this->db->insert('marketing_attachments', $data);
    }

    public function findAttachment($id)
    {
        return $this->db->fetch("SELECT * FROM marketing_attachments WHERE id = ?", [$id]);
    }

    public function deleteAttachment($id)
    {
        return $this->db->delete('marketing_attachments', 'id = ?', [$id]);
    }

    // ===== Datas comemorativas =====
    public function getHolidays($start, $end)
    {
        return $this->db->fetchAll(
            "SELECT * FROM marketing_holidays WHERE holiday_date BETWEEN ? AND ? ORDER BY holiday_date ASC",
            [$start, $end]
        );
    }

    public function holidayExists($date, $title)
    {
        return $this->db->fetch(
            "SELECT id FROM marketing_holidays WHERE holiday_date = ? AND title = ?",
            [$date, $title]
        );
    }

    public function addHoliday($data)
    {
        return $this->db->insert('marketing_holidays', $data);
    }

    public function findHoliday($id)
    {
        return $this->db->fetch("SELECT * FROM marketing_holidays WHERE id = ?", [$id]);
    }
}

