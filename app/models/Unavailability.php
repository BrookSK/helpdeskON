<?php

/**
 * Indisponibilidades por pessoa (tabela user_unavailabilities, migration 178).
 * Regras de validação, permissão e exibição ficam em UnavailabilityRules.
 */
class Unavailability
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function create(array $data)
    {
        return $this->db->insert('user_unavailabilities', $data);
    }

    public function findById($id)
    {
        return $this->db->fetch(
            "SELECT ua.*, u.name AS user_name
             FROM user_unavailabilities ua
             JOIN users u ON u.id = ua.user_id
             WHERE ua.id = ?",
            [(int) $id]
        );
    }

    public function delete($id)
    {
        return $this->db->delete('user_unavailabilities', 'id = ?', [(int) $id]);
    }

    /**
     * Registros que tocam a faixa [$start, $end], ordenados por início.
     *
     * @param int[]|null $userIds null = todas as pessoas; [] = ninguém.
     */
    public function getForRange($start, $end, ?array $userIds = null): array
    {
        if ($userIds !== null && count($userIds) === 0) return [];

        $sql = "SELECT ua.*, u.name AS user_name
                FROM user_unavailabilities ua
                JOIN users u ON u.id = ua.user_id
                WHERE ua.start_at <= ? AND ua.end_at >= ?";
        $params = [$end, $start];
        if ($userIds !== null) {
            $sql .= ' AND ua.user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')';
            foreach ($userIds as $id) $params[] = (int) $id;
        }
        $sql .= ' ORDER BY ua.start_at ASC, ua.id ASC';
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Registros que ainda não terminaram (a partir de $now), para a lista do modal.
     *
     * @param int|null $userId null = de todas as pessoas.
     */
    public function getUpcoming($now, ?int $userId = null, int $limit = 100): array
    {
        $sql = "SELECT ua.*, u.name AS user_name
                FROM user_unavailabilities ua
                JOIN users u ON u.id = ua.user_id
                WHERE ua.end_at > ?";
        $params = [$now];
        if ($userId !== null) {
            $sql .= ' AND ua.user_id = ?';
            $params[] = $userId;
        }
        $sql .= ' ORDER BY ua.start_at ASC, ua.id ASC LIMIT ' . max(1, (int) $limit);
        return $this->db->fetchAll($sql, $params);
    }
}
