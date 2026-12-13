<?php
/**
 * Fixture do E2E "Nova publicação" do Marketing (helper, não é teste).
 *
 *   php tests-e2e/marketing-compose-fixture.php setup
 *       Cria usuário marketing, uma conexão Zernio (chave falsa) com uma conta
 *       Instagram e uma LinkedIn. Imprime JSON.
 *   php tests-e2e/marketing-compose-fixture.php items '<json do setup>'
 *       Itens criados pelo usuário, com anexos e o tamanho real de cada imagem.
 *   php tests-e2e/marketing-compose-fixture.php teardown '<json do setup>'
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

$cmd = $argv[1] ?? '';
$fx = isset($argv[2]) ? json_decode($argv[2], true) : null;

try {
    $db = Database::getInstance();

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_mkt_{$u}@example.test";
        $userId = (int) $db->insert('users', [
            'name' => "E2E Marketing {$u}", 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'marketing', 'is_active' => 1,
        ]);
        $connId = (new ZernioConnection())->create("E2E Zernio {$u}", 'sk_e2e_' . $u);
        $acc = new ZernioAccount();
        $ig = $acc->upsertRemote($connId, ['zernio_account_id' => "ig_{$u}", 'platform' => 'instagram', 'display_name' => "ON E2E {$u}", 'username' => "on_e2e_{$u}", 'is_active' => 1]);
        $li = $acc->upsertRemote($connId, ['zernio_account_id' => "li_{$u}", 'platform' => 'linkedin', 'display_name' => "ON LinkedIn {$u}", 'is_active' => 1]);
        echo json_encode(['userId' => $userId, 'email' => $email, 'password' => $password, 'connId' => $connId, 'ig' => (int) $ig, 'li' => (int) $li, 'u' => $u]);
        exit(0);
    }

    if ($cmd === 'items') {
        $items = $db->fetchAll("SELECT id, title, status, post_type, zernio_account_id, copy, scheduled_at FROM marketing_items WHERE created_by = ? ORDER BY id", [(int) $fx['userId']]);
        foreach ($items as &$it) {
            $it['attachments'] = array_map(function ($a) {
                $full = PUBLIC_PATH . '/' . $a['file_path'];
                $size = is_file($full) ? @getimagesize($full) : false;
                return ['name' => $a['file_name'], 'type' => $a['file_type'], 'w' => $size ? $size[0] : null, 'h' => $size ? $size[1] : null];
            }, $db->fetchAll("SELECT * FROM marketing_attachments WHERE item_id = ? ORDER BY id", [$it['id']]));
        }
        echo json_encode($items);
        exit(0);
    }

    if ($cmd === 'teardown') {
        foreach ($db->fetchAll("SELECT id FROM marketing_items WHERE created_by = ?", [(int) $fx['userId']]) as $it) {
            foreach ($db->fetchAll("SELECT file_path FROM marketing_attachments WHERE item_id = ?", [$it['id']]) as $a) @unlink(PUBLIC_PATH . '/' . $a['file_path']);
            foreach (['marketing_attachments', 'marketing_history'] as $t) { try { $db->delete($t, 'item_id = ?', [$it['id']]); } catch (\Throwable $e) {} }
            $db->delete('marketing_items', 'id = ?', [$it['id']]);
        }
        try { $db->delete('notifications', 'user_id = ?', [(int) $fx['userId']]); } catch (\Throwable $e) {}
        $db->delete('zernio_connections', 'id = ?', [(int) $fx['connId']]);
        $db->delete('users', 'id = ?', [(int) $fx['userId']]);
        echo 'ok';
        exit(0);
    }

    fwrite(STDERR, "comando inválido\n");
    exit(1);
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
