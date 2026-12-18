<?php

/**
 * Tokens pessoais do MCP e o registro das consultas (tabelas da migration 186).
 * O token só existe em claro no momento da criação; o banco guarda o SHA-256.
 * A migration 187 acrescenta can_write: sem ela, todo token só consulta.
 */
class McpToken
{
    public const PREFIX = 'hdmcp_';

    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** A migration 186 já foi aplicada? */
    public function available(): bool
    {
        try {
            $this->db->fetch('SELECT 1 FROM mcp_tokens LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** A migration 187 (permissão de alteração) já foi aplicada? */
    public function writeAvailable(): bool
    {
        try {
            return (bool) $this->db->fetch("SHOW COLUMNS FROM mcp_tokens LIKE 'can_write'");
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Só a equipe com cards ou gravações; o cliente não tem acesso. */
    public static function roleAllowed(?string $role): bool
    {
        return TicketAccess::isTeam($role)
            && (Permissions::canAccess($role, 'planning') || Permissions::canAccess($role, 'videocall'));
    }

    /** Cria o token e devolve o valor em claro (única vez em que ele aparece). */
    public function issue(int $userId, string $name, ?int $days = null, bool $canWrite = false): string
    {
        $plain = self::PREFIX . bin2hex(random_bytes(32));
        $extra = $canWrite && $this->writeAvailable() ? ['can_write' => 1] : [];
        $this->db->insert('mcp_tokens', $extra + [
            'user_id' => $userId,
            'name' => mb_substr($name, 0, 80),
            'token_hash' => hash('sha256', $plain),
            'token_hint' => substr($plain, -4),
            'expires_at' => $days ? date('Y-m-d H:i:s', strtotime("+{$days} days")) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return $plain;
    }

    /**
     * Usuário dono de um token válido, ou null (inexistente, vencido, revogado,
     * usuário inativo ou sem papel de equipe). Retorna ['token_id', 'id', 'name', 'role', 'can_write'].
     */
    public function resolve(string $plain): ?array
    {
        if (strpos($plain, self::PREFIX) !== 0) return null;
        $row = $this->db->fetch(
            "SELECT t.*, t.id AS token_id, u.id, u.name, u.role
             FROM mcp_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > ?) AND u.is_active = 1",
            [hash('sha256', $plain), date('Y-m-d H:i:s')]
        );
        if (!$row || !self::roleAllowed($row['role'])) return null;
        $this->db->update('mcp_tokens', ['last_used_at' => date('Y-m-d H:i:s')], 'id = ?', [$row['token_id']]);
        return ['token_id' => (int) $row['token_id'], 'id' => (int) $row['id'], 'name' => $row['name'], 'role' => $row['role'],
            'can_write' => !empty($row['can_write'])];
    }

    /** Revoga um token do próprio usuário. */
    public function revoke(int $id, int $userId): bool
    {
        return $this->db->update('mcp_tokens', ['revoked_at' => date('Y-m-d H:i:s')], 'id = ? AND user_id = ? AND revoked_at IS NULL', [$id, $userId]) > 0;
    }

    /** Liga ou desliga a permissão de alteração de um token do próprio usuário. */
    public function setWrite(int $id, int $userId, bool $on): bool
    {
        if (!$this->writeAvailable()) return false;
        $this->db->update('mcp_tokens', ['can_write' => $on ? 1 : 0], 'id = ? AND user_id = ? AND revoked_at IS NULL', [$id, $userId]);
        return (bool) $this->db->fetch('SELECT 1 FROM mcp_tokens WHERE id = ? AND user_id = ? AND revoked_at IS NULL', [$id, $userId]);
    }

    /** Tokens ativos do usuário (sem o hash). */
    public function listFor(int $userId): array
    {
        $write = $this->writeAvailable() ? 'can_write' : '0 AS can_write';
        return $this->db->fetchAll(
            "SELECT id, name, token_hint, {$write}, expires_at, last_used_at, created_at FROM mcp_tokens WHERE user_id = ? AND revoked_at IS NULL ORDER BY id DESC",
            [$userId]
        );
    }

    public function log(array $user, string $tool, array $args, int $results, bool $ok): void
    {
        $this->db->insert('mcp_access_log', [
            'token_id' => $user['token_id'], 'user_id' => $user['id'], 'tool' => mb_substr($tool, 0, 60),
            'arguments' => mb_substr((string) json_encode($args, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 0, 2000),
            'results' => $results, 'status' => $ok ? 'ok' : 'error', 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function recentFor(int $userId, int $limit = 15): array
    {
        return $this->db->fetchAll(
            'SELECT l.tool, l.arguments, l.results, l.status, l.created_at, t.name AS token_name
             FROM mcp_access_log l LEFT JOIN mcp_tokens t ON t.id = l.token_id
             WHERE l.user_id = ? ORDER BY l.id DESC LIMIT ' . (int) $limit,
            [$userId]
        );
    }
}
