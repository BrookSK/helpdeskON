<?php
/**
 * Dados do E2E "convite ao cliente do CRM" no banco LOCAL (helper, não é teste).
 *   setup                cria um comercial e dois leads (com e sem contato); imprime JSON
 *   meeting '<json>'     última reunião do comercial, com os clientes gravados
 *   teardown '<json>'    remove tudo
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
$db = Database::getInstance();
$cmd = $argv[1] ?? '';
$fx = json_decode($argv[2] ?? '', true);

if ($cmd === 'setup') {
    $u = 'inv' . bin2hex(random_bytes(3));
    $pass = 'E2e-' . bin2hex(random_bytes(6));
    $id = (int) $db->insert('users', ['name' => "E2E {$u}", 'email' => "{$u}@example.test", 'password' => password_hash($pass, PASSWORD_DEFAULT), 'role' => 'comercial', 'is_active' => 1]);
    $mk = fn($n, $d) => (int) $db->insert('whatsapp_contacts', $d + ['remote_jid' => "lead_{$u}_{$n}", 'contact_name' => "{$n} — {$u}", 'is_group' => 0, 'assigned_to' => $id]);
    echo json_encode(['u' => $u, 'id' => $id, 'email' => "{$u}@example.test", 'password' => $pass,
        'full' => $mk('Frederico', ['lead_email' => "fred_{$u}@example.test", 'phone' => '(11) 98888-7777']), 'empty' => $mk('Vazio', [])]);
} elseif ($cmd === 'meeting') {
    $m = $db->fetch("SELECT id, client_email FROM agenda_meetings WHERE created_by = ? ORDER BY id DESC LIMIT 1", [(int) $fx['id']]);
    echo json_encode(['meeting' => $m, 'clients' => $m ? (new AgendaMeeting())->getClients($m['id']) : []]);
} elseif ($cmd === 'teardown') {
    foreach ($db->fetchAll("SELECT id FROM agenda_meetings WHERE created_by = ?", [(int) $fx['id']]) as $m) $db->delete('agenda_meetings', 'id = ?', [$m['id']]);
    foreach ([$fx['full'], $fx['empty']] as $c) {
        foreach (['commercial_briefings', 'lead_timeline'] as $t) { try { $db->query("DELETE FROM {$t} WHERE contact_id = ?", [(int) $c]); } catch (Throwable $e) {} }
        $db->delete('whatsapp_contacts', 'id = ?', [(int) $c]);
    }
    $db->delete('users', 'id = ?', [(int) $fx['id']]);
    echo 'ok';
}
