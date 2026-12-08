<?php

/** Contas Zernio (uma API key por conta, criptografada). */
class ZernioConnection
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function all($onlyActive = false)
    {
        $sql = "SELECT id, name, is_active, last_sync_at, last_error, created_at FROM zernio_connections";
        if ($onlyActive) $sql .= " WHERE is_active = 1";
        return $this->db->fetchAll($sql . " ORDER BY name");
    }

    public function findById($id)
    {
        return $this->db->fetch("SELECT * FROM zernio_connections WHERE id = ?", [$id]);
    }

    public function create($name, $apiKey)
    {
        return $this->db->insert('zernio_connections', [
            'name' => $name,
            'api_key_enc' => CredentialCrypto::encrypt($apiKey),
        ]);
    }

    public function update($id, $data)
    {
        if (array_key_exists('api_key', $data)) {
            $data['api_key_enc'] = CredentialCrypto::encrypt($data['api_key']);
            unset($data['api_key']);
        }
        return $this->db->update('zernio_connections', $data, 'id = ?', [$id]);
    }

    public function delete($id)
    {
        return $this->db->delete('zernio_connections', 'id = ?', [$id]);
    }

    /** Cliente da API para a conta (ou null se a chave não decifra). */
    public function apiFor($id): ?ZernioApi
    {
        $row = $this->findById($id);
        if (!$row) return null;
        $key = CredentialCrypto::decrypt($row['api_key_enc']);
        return $key ? new ZernioApi($key) : null;
    }
}
