<?php
/**
 * Fixture do E2E da revisão de posts do Marketing (helper, não é teste).
 *   setup    cria administrador, marketing, conta Zernio falsa e três posts
 *   item     '<id>'            situação atual do post
 *   teardown '<json do setup>'
 * O post que é aprovado não tem conta Zernio: nada é chamado fora.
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
    $items = new MarketingItem();
    $cmd = $argv[1] ?? '';

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $pass = 'E2e!' . bin2hex(random_bytes(6));
        $mk = fn($role) => (int) $db->insert('users', ['name' => "E2E {$role} {$u}", 'email' => "e2e_rev_{$role}_{$u}@example.test",
            'password' => password_hash($pass, PASSWORD_DEFAULT), 'role' => $role, 'is_active' => 1]);
        $admin = $mk('super_admin');
        $mkt = $mk('marketing');
        $conn = (new ZernioConnection())->create("E2E Zernio {$u}", 'sk_e2e_' . $u);
        $acc = (int) (new ZernioAccount())->upsertRemote($conn, ['zernio_account_id' => "ig_{$u}", 'platform' => 'instagram', 'display_name' => "ON Rev {$u}", 'username' => "on_rev_{$u}", 'is_active' => 1]);

        // Arte 1080x1350 gerada sem depender de extensão: PNG montado à mão.
        $png = function (int $w, int $h, string $rgb): string {
            $chunk = fn($t, $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
            $row = "\0" . str_repeat($rgb, $w);
            return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress(str_repeat($row, $h))) . $chunk('IEND', '');
        };
        $new = function (array $o, string $rgb) use ($items, $mkt, $u, $png) {
            $id = (int) $items->create($o + ['created_by' => $mkt, 'assigned_to' => $mkt, 'status' => 'aguardando_aprovacao', 'post_type' => 'image', 'copy' => "Legenda original {$u}"]);
            $rel = 'uploads/marketing/e2erev_' . $id . '.png';
            @mkdir(PUBLIC_PATH . '/uploads/marketing', 0755, true);
            file_put_contents(PUBLIC_PATH . '/' . $rel, $png(1080, 1350, $rgb));
            $items->addAttachment(['item_id' => $id, 'user_id' => $mkt, 'file_name' => 'arte.png', 'file_path' => $rel, 'file_type' => 'image/png', 'file_size' => filesize(PUBLIC_PATH . '/' . $rel)]);
            $items->addHistory($id, $mkt, 'submitted', 'Enviado para aprovação.');
            return $id;
        };
        // Datas antigas: ficam no começo da fila, antes de qualquer dado local.
        $first = $new(['title' => "Primeiro {$u}", 'social_network' => 'Instagram', 'scheduled_at' => '2001-01-01 09:00:00'], "\x15\x65\xc0");
        $second = $new(['title' => "Segundo {$u}", 'zernio_account_id' => $acc, 'scheduled_at' => '2001-01-02 09:00:00'], "\xef\x6c\x00");
        $other = (int) $items->create(['title' => "De outra pessoa {$u}", 'created_by' => $admin, 'assigned_to' => $admin, 'status' => 'aguardando_aprovacao', 'post_type' => 'image', 'copy' => 'x', 'scheduled_at' => '2001-01-03 09:00:00']);
        echo json_encode(['u' => $u, 'pass' => $pass, 'admin' => $admin, 'mkt' => $mkt, 'conn' => (int) $conn, 'first' => $first, 'second' => $second, 'other' => $other]);
        exit(0);
    }
    if ($cmd === 'item') {
        echo json_encode($items->findById((int) $argv[2]));
        exit(0);
    }
    if ($cmd === 'teardown') {
        $fx = json_decode($argv[2], true);
        foreach (['first', 'second', 'other'] as $k) {
            foreach ($items->getAttachments($fx[$k]) as $a) @unlink(PUBLIC_PATH . '/' . $a['file_path']);
            $db->delete('marketing_items', 'id = ?', [$fx[$k]]);
        }
        $db->delete('zernio_connections', 'id = ?', [$fx['conn']]);
        $db->query("DELETE FROM notifications WHERE message LIKE ?", ['%' . $fx['u'] . '%']);
        foreach (['admin', 'mkt'] as $k) {
            $db->delete('notifications', 'user_id = ?', [$fx[$k]]);
            $db->delete('users', 'id = ?', [$fx[$k]]);
        }
        echo 'ok';
        exit(0);
    }
    fwrite(STDERR, "comando inválido\n");
    exit(1);
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
