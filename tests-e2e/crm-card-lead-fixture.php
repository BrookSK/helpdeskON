<?php
/**
 * Fixture do E2E "CRM: e-mail no card" (helper, não é teste).
 *   setup → super_admin, quadro, coluna e um card sem lead | teardown '<json>'
 */

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
date_default_timezone_set('America/Sao_Paulo');

spl_autoload_register(function ($class) {
    foreach (['core', 'controllers', 'models'] as $d) {
        $f = APP_PATH . "/{$d}/{$class}.php";
        if (is_file($f)) { require_once $f; return; }
    }
});

try {
    $db = Database::getInstance();
    $cmd = $argv[1] ?? '';

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_cardlead_{$u}@example.test";
        $adminId = (int) $db->insert('users', [
            'name' => "Evelyn E2E {$u}", 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'super_admin', 'is_active' => 1,
        ]);
        $inst = (int) $db->insert('whatsapp_instances', [
            'instance_name' => "e2e_cardlead_{$u}", 'api_url' => 'http://127.0.0.1:1', 'api_key' => 'k', 'is_default' => 0,
        ]);
        $board = new CrmBoard();
        $boardId = (int) $board->create(['name' => "E2E Board Lead {$u}", 'created_by' => $adminId]);
        $columnId = (int) $board->createColumn(['board_id' => $boardId, 'name' => 'Novo Lead']);
        $cardId = (int) $board->createCard(['column_id' => $columnId, 'title' => "Laerte {$u}", 'created_by' => $adminId, 'assigned_to' => $adminId]);
        echo json_encode(['u' => $u, 'boardId' => $boardId, 'cardId' => $cardId, 'inst' => $inst,
            'admin' => ['id' => $adminId, 'email' => $email, 'password' => $password]]);
        exit(0);
    }

    if ($cmd === 'teardown') {
        $fx = json_decode($argv[2] ?? '', true);
        $u = preg_replace('/[^a-f0-9]/', '', (string) ($fx['u'] ?? ''));
        if (strlen($u) !== 8) throw new RuntimeException('json inválido');
        $db->query("DELETE FROM crm_cards WHERE column_id IN (SELECT id FROM crm_columns WHERE board_id = ?)", [(int) $fx['boardId']]);
        foreach ($db->fetchAll("SELECT id FROM whatsapp_contacts WHERE lead_email LIKE ?", ["%.{$u}@example.test"]) as $c) {
            foreach (['lead_timeline', 'lead_score', 'commercial_briefings'] as $t) {
                try { $db->delete($t, 'contact_id = ?', [(int) $c['id']]); } catch (Throwable $e) {}
            }
            $db->delete('whatsapp_contacts', 'id = ?', [(int) $c['id']]);
        }
        $db->delete('crm_columns', 'board_id = ?', [(int) $fx['boardId']]);
        $db->delete('crm_boards', 'id = ?', [(int) $fx['boardId']]);
        $db->delete('whatsapp_instances', 'id = ?', [(int) $fx['inst']]);
        foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $t) {
            try { $db->delete($t, 'user_id = ?', [(int) $fx['admin']['id']]); } catch (Throwable $e) {}
        }
        $db->delete('users', 'id = ?', [(int) $fx['admin']['id']]);
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
