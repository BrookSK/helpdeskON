<?php
/**
 * Fixture do E2E "Apresentação: baixar a logo dos clientes" (helper, não é teste).
 *
 *   php tests-e2e/presentation-logo-download-fixture.php setup
 *       Cria um super_admin e uma apresentação com uma seção de Clientes (cards):
 *       um cliente com logo (arquivo que existe em public/assets) e um sem logo. Imprime JSON.
 *   php tests-e2e/presentation-logo-download-fixture.php teardown '<json>'
 *       Remove o que o setup criou.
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

const LOGO = 'assets/proposal/clients/brooks.jpg';

$cmd = $argv[1] ?? '';
try {
    $db = Database::getInstance();
    if ($cmd === 'setup') {
        if (!is_file(BASE_PATH . '/public/' . LOGO)) throw new RuntimeException('logo de exemplo não encontrada: ' . LOGO);
        $u = 'pl' . bin2hex(random_bytes(3));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_pres_{$u}@example.test";
        $userId = (int) $db->insert('users', [
            'name' => "E2E Apresentação {$u}", 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'super_admin', 'is_active' => 1,
        ]);
        $content = PresentationRules::encode([[
            'type' => 'cards', 'title' => "Clientes {$u}", 'visible' => true,
            'items' => [
                ['title' => "Brooks {$u}", 'text' => 'Com logo', 'image' => LOGO],
                ['title' => "Sem Logo {$u}", 'text' => 'Sem logo', 'image' => ''],
            ],
        ]]);
        $presId = (int) (new Presentation())->create([
            'title' => "E2E Apresentação {$u}", 'status' => PresentationRules::STATUS_DRAFT,
            'created_by' => $userId, 'content' => $content,
        ]);
        echo json_encode(['u' => $u, 'user' => ['id' => $userId, 'email' => $email, 'password' => $password],
                          'presentation' => $presId, 'logo' => LOGO]);
        exit(0);
    }
    if ($cmd === 'teardown') {
        $fx = json_decode($argv[2] ?? '', true);
        if (!is_array($fx)) throw new RuntimeException('json inválido');
        $db->delete('presentations', 'id = ?', [(int) $fx['presentation']]);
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
