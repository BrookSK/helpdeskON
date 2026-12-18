<?php
/**
 * Fixture do E2E do MCP (helper, não é teste): usuário administrador, um card e uma conversa de WhatsApp.
 * Cria as tabelas da migration 186 (e a coluna da 187) se faltarem no banco local e, nesse caso, apaga no fim.
 *   setup | teardown '<json do setup>'
 */
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('PUBLIC_PATH', BASE_PATH . '/public');
date_default_timezone_set('America/Sao_Paulo');
spl_autoload_register(function ($class) {
    foreach (['core', 'controllers', 'models'] as $d) {
        $f = APP_PATH . "/{$d}/{$class}.php";
        if (is_file($f)) { require_once $f; return; }
    }
});
try {
    $db = Database::getInstance();
    if (($argv[1] ?? '') === 'setup') {
        $created = false;
        if (!(new McpToken())->available()) {
            foreach (explode(';', preg_replace('/^--.*$/m', '', file_get_contents(BASE_PATH . '/migrations/186_helpdesk_mcp.sql'))) as $sql) {
                if (stripos(trim($sql), 'CREATE') === 0) $db->query($sql);
            }
            $created = true;
        }
        $column = false;
        if (!(new McpToken())->writeAvailable()) {
            $db->query(trim(preg_replace('/^--.*$/m', '', explode(';', file_get_contents(BASE_PATH . '/migrations/187_mcp_token_write.sql'))[0])));
            $column = true;
        }
        $u = bin2hex(random_bytes(4));
        $pass = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_mcp_{$u}@example.test";
        $id = (int) $db->insert('users', ['name' => "E2E MCP {$u}", 'email' => $email, 'password' => password_hash($pass, PASSWORD_DEFAULT), 'role' => 'super_admin', 'is_active' => 1]);
        $card = (int) $db->insert('planning_cards', ['title' => "Card MCP {$u}", 'description' => '<p>Regra combinada</p>', 'created_by' => $id, 'status' => 'open', 'priority' => 'medium']);
        $phone = '5599' . random_int(100000000, 999999999);
        $contact = (int) $db->insert('whatsapp_contacts', ['remote_jid' => "{$phone}@s.whatsapp.net", 'phone' => $phone, 'contact_name' => "Contato MCP {$u}", 'assigned_to' => $id, 'is_group' => 0, 'unread_count' => 1, 'last_message_at' => date('Y-m-d H:i:s')]);
        $db->insert('whatsapp_messages', ['contact_id' => $contact, 'remote_jid' => "{$phone}@s.whatsapp.net", 'message_id' => uniqid('e2e_'), 'from_me' => 0, 'message_type' => 'text', 'message_text' => 'Preciso da segunda via do boleto', 'timestamp' => date('Y-m-d H:i:s'), 'is_read' => 0]);
        echo json_encode(compact('u', 'pass', 'email', 'id', 'card', 'created', 'column', 'contact'));
        exit(0);
    }
    $fx = json_decode($argv[2] ?? '', true);
    if (!empty($fx['contact'])) {
        $db->delete('whatsapp_messages', 'contact_id = ?', [$fx['contact']]);
        $db->delete('whatsapp_contacts', 'id = ?', [$fx['contact']]);
    }
    foreach (['planning_tasks', 'planning_comments', 'planning_card_history'] as $t) $db->delete($t, 'card_id = ?', [$fx['card']]);
    $db->delete('planning_cards', 'id = ?', [$fx['card']]);
    $db->delete('mcp_tokens', 'user_id = ?', [$fx['id']]);
    $db->delete('mcp_access_log', 'user_id = ?', [$fx['id']]);
    $db->delete('users', 'id = ?', [$fx['id']]);
    if ($fx['created']) $db->query('DROP TABLE mcp_tokens, mcp_access_log');
    elseif (!empty($fx['column'])) $db->query('ALTER TABLE mcp_tokens DROP COLUMN can_write');
    echo 'ok';
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
