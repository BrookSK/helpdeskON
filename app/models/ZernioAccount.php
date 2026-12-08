<?php

/** Contas sociais (Instagram, LinkedIn...) conectadas dentro de cada conta Zernio. */
class ZernioAccount
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function all($onlyActive = true)
    {
        $sql = "SELECT za.*, zc.name AS connection_name
                FROM zernio_accounts za
                JOIN zernio_connections zc ON zc.id = za.connection_id
                WHERE zc.is_active = 1";
        if ($onlyActive) $sql .= " AND za.is_active = 1";
        return $this->db->fetchAll($sql . " ORDER BY zc.name, za.platform, za.display_name");
    }

    public function findById($id)
    {
        return $this->db->fetch(
            "SELECT za.*, zc.name AS connection_name FROM zernio_accounts za
             JOIN zernio_connections zc ON zc.id = za.connection_id WHERE za.id = ?",
            [$id]
        );
    }

    /** Cria/atualiza pela chave (connection_id, zernio_account_id). Preserva requires_approval. */
    public function upsertRemote($connectionId, array $acc)
    {
        $existing = $this->db->fetch(
            "SELECT id FROM zernio_accounts WHERE connection_id = ? AND zernio_account_id = ?",
            [$connectionId, $acc['zernio_account_id']]
        );
        if ($existing) {
            $this->db->update('zernio_accounts', $acc, 'id = ?', [$existing['id']]);
            return (int)$existing['id'];
        }
        $acc['connection_id'] = $connectionId;
        return (int)$this->db->insert('zernio_accounts', $acc);
    }

    public function setRequiresApproval($id, $value)
    {
        return $this->db->update('zernio_accounts', ['requires_approval' => $value ? 1 : 0], 'id = ?', [$id]);
    }

    public function saveMetrics($id, $followers, array $metrics)
    {
        return $this->db->update('zernio_accounts', [
            'followers' => $followers,
            'metrics_json' => json_encode($metrics),
            'metrics_updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);
    }

    /** Desativa contas da conexão que não vieram mais da Zernio. */
    public function deactivateMissing($connectionId, array $keepRemoteIds)
    {
        $all = $this->db->fetchAll("SELECT id, zernio_account_id FROM zernio_accounts WHERE connection_id = ?", [$connectionId]);
        foreach ($all as $a) {
            if (!in_array($a['zernio_account_id'], $keepRemoteIds, true)) {
                $this->db->update('zernio_accounts', ['is_active' => 0], 'id = ?', [$a['id']]);
            }
        }
    }
}
