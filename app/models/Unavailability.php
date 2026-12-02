<?php

/**
 * Indisponibilidades por pessoa (tabela user_unavailabilities, migrations 178 e 179).
 * Regras de validação, permissão, repetição e exibição ficam em UnavailabilityRules.
 */
class Unavailability
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** A migration 179 (repeat_days / repeat_until) já foi aplicada neste banco? */
    public function supportsRepeat(): bool
    {
        return SchemaInfo::hasColumn('user_unavailabilities', 'repeat_days');
    }

    public function create(array $data)
    {
        return $this->db->insert('user_unavailabilities', $this->fit($data));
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

    public function update($id, array $data)
    {
        return $this->db->update('user_unavailabilities', $this->fit($data), 'id = ?', [(int) $id]);
    }

    public function delete($id)
    {
        return $this->db->delete('user_unavailabilities', 'id = ?', [(int) $id]);
    }

    /**
     * Registros que tocam a faixa [$start, $end], ordenados por início. Quem repete
     * entra enquanto a repetição não tiver acabado antes da faixa; use
     * UnavailabilityRules::occurrences() para saber em quais dias cai.
     *
     * @param int[]|null $userIds null = todas as pessoas; [] = ninguém.
     */
    public function getForRange($start, $end, ?array $userIds = null): array
    {
        if ($userIds !== null && count($userIds) === 0) return [];

        if ($this->supportsRepeat()) {
            $sql = "SELECT ua.*, u.name AS user_name
                    FROM user_unavailabilities ua
                    JOIN users u ON u.id = ua.user_id
                    WHERE ua.start_at <= ?
                      AND (ua.end_at >= ?
                           OR (ua.repeat_days IS NOT NULL AND (ua.repeat_until IS NULL OR ua.repeat_until >= DATE(?))))";
            $params = [$end, $start, $start];
        } else {
            $sql = "SELECT ua.*, u.name AS user_name
                    FROM user_unavailabilities ua
                    JOIN users u ON u.id = ua.user_id
                    WHERE ua.start_at <= ? AND ua.end_at >= ?";
            $params = [$end, $start];
        }
        if ($userIds !== null) {
            $sql .= ' AND ua.user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')';
            foreach ($userIds as $id) $params[] = (int) $id;
        }
        $sql .= ' ORDER BY ua.start_at ASC, ua.id ASC';
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Registros que ainda não terminaram (a partir de $now), para a lista do modal.
     * Quem repete continua na lista até a data final da repetição.
     *
     * @param int|null $userId null = de todas as pessoas.
     */
    public function getUpcoming($now, ?int $userId = null, int $limit = 100): array
    {
        if ($this->supportsRepeat()) {
            $sql = "SELECT ua.*, u.name AS user_name
                    FROM user_unavailabilities ua
                    JOIN users u ON u.id = ua.user_id
                    WHERE (ua.end_at > ?
                           OR (ua.repeat_days IS NOT NULL AND (ua.repeat_until IS NULL OR ua.repeat_until >= DATE(?))))";
            $params = [$now, $now];
        } else {
            $sql = "SELECT ua.*, u.name AS user_name
                    FROM user_unavailabilities ua
                    JOIN users u ON u.id = ua.user_id
                    WHERE ua.end_at > ?";
            $params = [$now];
        }
        if ($userId !== null) {
            $sql .= ' AND ua.user_id = ?';
            $params[] = $userId;
        }
        $sql .= ' ORDER BY ua.start_at ASC, ua.id ASC LIMIT ' . max(1, (int) $limit);
        return $this->db->fetchAll($sql, $params);
    }

    /** Sem a migration 179, descarta as colunas de repetição vazias (o controller já barra as preenchidas). */
    private function fit(array $data): array
    {
        if (!$this->supportsRepeat()) {
            unset($data['repeat_days'], $data['repeat_until']);
        }
        return $data;
    }
}
