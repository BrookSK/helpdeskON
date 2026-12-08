<?php
/**
 * Fixture do E2E "Menu lateral mantém as subabas abertas" (helper, não é teste).
 *
 *   php tests-e2e/sidebar-fixture.php setup              cria um super_admin e imprime JSON
 *   php tests-e2e/sidebar-fixture.php teardown '<json>'  remove o usuário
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
$cmd = $argv[1] ?? '';
try {
    $db = Database::getInstance();
    if ($cmd === 'setup') {
        $u = 'sb' . bin2hex(random_bytes(3));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_sidebar_{$u}@example.test";
        $userId = (int) $db->insert('users', [
            'name' => "E2E Menu {$u}", 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'super_admin', 'is_active' => 1,
        ]);
        echo json_encode(['u' => $u, 'user' => ['id' => $userId, 'email' => $email, 'password' => $password]]);
        exit(0);
    }
    if ($cmd === 'teardown') {
        $fx = json_decode($argv[2] ?? '', true);
        if (!is_array($fx)) throw new RuntimeException('json inválido');
        foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $t) {
            try { $db->delete($t, 'user_id = ?', [(int) $fx['user']['id']]); } catch (Throwable $e) {}
        }
        $db->delete('users', 'id = ?', [(int) $fx['user']['id']]);
        echo 'ok';
        exit(0);
    }
    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
