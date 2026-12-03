<?php
/**
 * Fixture do E2E "Teste de envio do WhatsApp" (helper, não é teste).
 *
 * Uso:
 *   php tests-e2e/whatsapp-send-tests-fixture.php setup
 *       Cria um super_admin, um analyst e duas conexões falsas (nada sai de verdade). Imprime JSON.
 *   php tests-e2e/whatsapp-send-tests-fixture.php rows '<json>'
 *       Imprime JSON com os testes criados pelo super_admin do fixture.
 *   php tests-e2e/whatsapp-send-tests-fixture.php logs '<json>' <testId>
 *       Imprime JSON com o histórico do teste.
 *   php tests-e2e/whatsapp-send-tests-fixture.php age '<json>' <testId>
 *       Deixa o próximo envio do teste vencido (1 minuto atrás).
 *   php tests-e2e/whatsapp-send-tests-fixture.php token
 *       Imprime o cron_token configurado (vazio = sem token).
 *   php tests-e2e/whatsapp-send-tests-fixture.php clear '<json>'
 *       Apaga os testes do fixture.
 *   php tests-e2e/whatsapp-send-tests-fixture.php teardown '<json>'
 *       Remove testes, conexões, usuários e rastros de login.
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

function wstUser(Database $db, string $u, string $kind, string $role): array
{
    $password = 'E2e!' . bin2hex(random_bytes(6));
    $email = "e2e_wst_{$kind}_{$u}@example.test";
    $id = (int) $db->insert('users', [
        'name' => "E2E Envio {$kind} {$u}",
        'email' => $email,
        'password' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role,
        'is_active' => 1,
    ]);
    return ['id' => $id, 'email' => $email, 'password' => $password, 'name' => "E2E Envio {$kind} {$u}"];
}

$cmd = $argv[1] ?? '';
$needsJson = ['rows', 'logs', 'age', 'clear', 'teardown'];

try {
    $db = Database::getInstance();
    $fx = in_array($cmd, $needsJson, true) ? json_decode($argv[2] ?? '', true) : null;
    if (in_array($cmd, $needsJson, true) && !is_array($fx)) throw new RuntimeException('json inválido');

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $instances = [];
        foreach (['Alfa', 'Beta'] as $label) {
            $id = (int) $db->insert('whatsapp_instances', [
                'instance_name' => "e2e_wst_{$label}_{$u}",
                'display_name' => "E2E Conexão {$label} {$u}",
                'api_url' => 'http://127.0.0.1:1',
                'api_key' => 'x',
                'connection_status' => $label === 'Alfa' ? 'open' : 'close',
            ]);
            $instances[] = ['id' => $id, 'label' => "E2E Conexão {$label} {$u}"];
        }
        echo json_encode([
            'u' => $u,
            'admin' => wstUser($db, $u, 'admin', 'super_admin'),
            'analyst' => wstUser($db, $u, 'analista', 'analyst'),
            'instances' => $instances,
        ]);
        exit(0);
    }

    if ($cmd === 'token') {
        echo (string) Config::get('cron_token');
        exit(0);
    }

    if ($cmd === 'rows') {
        echo json_encode($db->fetchAll(
            "SELECT id, name, phone, message, instance_ids, mode, interval_minutes, is_active, next_run_at, last_run_at, last_instance_id, sent_count, fail_count
             FROM whatsapp_send_tests WHERE created_by = ? ORDER BY id", [(int) $fx['admin']['id']]
        ));
        exit(0);
    }

    if ($cmd === 'logs') {
        echo json_encode($db->fetchAll(
            "SELECT l.id, l.instance_id, l.instance_label, l.phone, l.message, l.ok, l.error, l.source
             FROM whatsapp_send_test_logs l JOIN whatsapp_send_tests t ON t.id = l.test_id
             WHERE t.created_by = ? AND l.test_id = ? ORDER BY l.id", [(int) $fx['admin']['id'], (int) ($argv[3] ?? 0)]
        ));
        exit(0);
    }

    if ($cmd === 'age') {
        $db->query(
            "UPDATE whatsapp_send_tests SET next_run_at = ? WHERE id = ? AND created_by = ?",
            [date('Y-m-d H:i:s', time() - 60), (int) ($argv[3] ?? 0), (int) $fx['admin']['id']]
        );
        echo 'ok';
        exit(0);
    }

    if ($cmd === 'clear' || $cmd === 'teardown') {
        $adminId = (int) $fx['admin']['id'];
        foreach ($db->fetchAll("SELECT id FROM whatsapp_send_tests WHERE created_by = ?", [$adminId]) as $t) {
            $db->delete('whatsapp_send_test_logs', 'test_id = ?', [(int) $t['id']]);
            $db->delete('whatsapp_send_tests', 'id = ?', [(int) $t['id']]);
        }
        if ($cmd === 'teardown') {
            foreach ($fx['instances'] as $i) $db->delete('whatsapp_instances', 'id = ?', [(int) $i['id']]);
            foreach ([$adminId, (int) $fx['analyst']['id']] as $id) {
                foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $table) {
                    try { $db->delete($table, 'user_id = ?', [$id]); } catch (Throwable $e) {}
                }
                $db->delete('users', 'id = ?', [$id]);
            }
        }
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
