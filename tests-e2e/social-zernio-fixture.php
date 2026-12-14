<?php
/**
 * Fixture do E2E de Métricas Sociais e Comentários e DMs (helper, não é teste).
 *
 *   php tests-e2e/social-zernio-fixture.php setup
 *       Usuário marketing, conexão Zernio (chave falsa) com uma conta Instagram e
 *       o cache das métricas (7 e 14 dias) já preenchido: a tela não chama a Zernio.
 *   php tests-e2e/social-zernio-fixture.php rules '<json do setup>'
 *   php tests-e2e/social-zernio-fixture.php teardown '<json do setup>'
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

function seedCache(Database $db, string $key, array $payload): void
{
    $db->query(
        "INSERT INTO social_metrics_cache (cache_key, payload, fetched_at) VALUES (?, ?, NOW())
         ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at)",
        ['z:' . sha1($key), json_encode($payload)]
    );
}

try {
    $db = Database::getInstance();

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_social_{$u}@example.test";
        $userId = (int) $db->insert('users', [
            'name' => "E2E Social {$u}", 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'marketing', 'is_active' => 1,
        ]);
        $connId = (int) (new ZernioConnection())->create("E2E Zernio {$u}", 'sk_e2e_' . $u);
        $accId = (int) (new ZernioAccount())->upsertRemote($connId, [
            'zernio_account_id' => "ig_{$u}", 'zernio_profile_id' => "prof_{$u}", 'platform' => 'instagram',
            'display_name' => "ON Social {$u}", 'username' => "on_social_{$u}", 'avatar' => 'http://127.0.0.1:1/quebrada.jpg', 'is_active' => 1,
        ]);

        foreach ([7 => 1.0, 14 => 2.0] as $days => $mult) {
            $p = SocialMetricsRules::period(null, null, $days);
            $daily = [];
            for ($d = $p['from']; $d <= $p['to']; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
                $daily[] = ['date' => $d, 'impressions' => 100 * $mult, 'reach' => 50 * $mult, 'engagement' => 10, 'views' => 20, 'followersGained' => 1];
            }
            seedCache($db, implode('|', ['dash', $connId, "prof_{$u}", 'instagram', $p['from'], $p['to']]), [
                'totals' => ['impressions' => 2000 * $mult, 'reach' => 1500 * $mult, 'likes' => 90, 'comments' => 6, 'shares' => 3, 'saves' => 1, 'clicks' => 4, 'views' => 700, 'engagementRate' => 5],
                'previousTotals' => ['impressions' => 1000, 'reach' => 1000 * $mult, 'likes' => 50, 'comments' => 5, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0, 'engagementRate' => 4],
                'followers' => ['current' => 3210, 'gained' => 12, 'byAccount' => [['accountId' => "ig_{$u}", 'current' => 3210, 'gained' => 12]]],
                'daily' => $daily,
                'topPosts' => [['postId' => "zp_{$u}", 'platform' => 'instagram', 'publishedAt' => gmdate('Y-m-d\TH:i:s\Z', strtotime('-2 days')), 'metrics' => ['likes' => 80, 'comments' => 5, 'reach' => 900, 'impressions' => 1200]]],
                'dataAsOf' => $p['to'],
            ]);
        }
        seedCache($db, "post|{$connId}|zp_{$u}", ['content' => "Post campeão {$u}", 'thumbnailUrl' => null, 'platformAnalytics' => [['platformPostUrl' => 'https://instagram.com/p/e2e']]]);

        echo json_encode(['userId' => $userId, 'email' => $email, 'password' => $password, 'connId' => $connId, 'acc' => $accId, 'u' => $u]);
        exit(0);
    }

    if ($cmd === 'rules') {
        echo json_encode($db->fetchAll("SELECT id, name, keywords, match_type, reply_text, dm_text, account_id, is_active FROM social_comment_rules WHERE created_by = ? ORDER BY id", [(int) $fx['userId']]));
        exit(0);
    }

    if ($cmd === 'teardown') {
        $db->delete('social_comment_rules', 'created_by = ?', [(int) $fx['userId']]);
        $db->query("DELETE FROM social_metrics_cache");
        $db->delete('zernio_accounts', 'connection_id = ?', [(int) $fx['connId']]);
        $db->delete('zernio_connections', 'id = ?', [(int) $fx['connId']]);
        try { $db->delete('notifications', 'user_id = ?', [(int) $fx['userId']]); } catch (\Throwable $e) {}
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
