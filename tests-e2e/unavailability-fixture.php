<?php
/**
 * Fixture do E2E "Indisponibilidade" (helper, não é teste).
 *
 * Uso:
 *   php tests-e2e/unavailability-fixture.php setup
 *       Cria no banco local um super_admin e um analyst (senhas aleatórias). Imprime JSON.
 *   php tests-e2e/unavailability-fixture.php seed '<json>' <userId> '<start_at>' '<end_at>' '<motivo>' ['<dias 1,2,3>' ['<ate Y-m-d>']]
 *       Grava uma indisponibilidade (ex.: de outra pessoa), opcionalmente repetindo. Imprime o id.
 *   php tests-e2e/unavailability-fixture.php rows '<json>'
 *       Imprime JSON com as indisponibilidades dos dois usuários (id, user_id, all_day, start_at, end_at, reason, repeat_days, repeat_until).
 *   php tests-e2e/unavailability-fixture.php clear '<json>'
 *       Apaga as indisponibilidades dos dois usuários.
 *   php tests-e2e/unavailability-fixture.php teardown '<json>'
 *       Remove indisponibilidades, usuários e rastros de login criados no setup.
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

function unavUser(Database $db, string $u, string $kind, string $role): array
{
    $password = 'E2e!' . bin2hex(random_bytes(6));
    $email = "e2e_unav_{$kind}_{$u}@example.test";
    $id = (int) $db->insert('users', [
        'name' => "E2E Indisp {$kind} {$u}",
        'email' => $email,
        'password' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role,
        'is_active' => 1,
    ]);
    return ['id' => $id, 'email' => $email, 'password' => $password, 'name' => "E2E Indisp {$kind} {$u}"];
}

$cmd = $argv[1] ?? '';

try {
    $db = Database::getInstance();
    $data = in_array($cmd, ['seed', 'rows', 'clear', 'teardown'], true) ? json_decode($argv[2] ?? '', true) : null;
    if (in_array($cmd, ['seed', 'rows', 'clear', 'teardown'], true) && !is_array($data)) {
        throw new RuntimeException('json inválido');
    }
    $ids = $data ? [(int) $data['admin']['id'], (int) $data['analyst']['id']] : [];

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        echo json_encode([
            'u' => $u,
            'admin' => unavUser($db, $u, 'admin', 'super_admin'),
            'analyst' => unavUser($db, $u, 'analista', 'analyst'),
        ]);
        exit(0);
    }

    if ($cmd === 'seed') {
        $id = (int) $db->insert('user_unavailabilities', [
            'user_id' => (int) ($argv[3] ?? 0),
            'start_at' => $argv[4] ?? '',
            'end_at' => $argv[5] ?? '',
            'all_day' => 0,
            'reason' => $argv[6] ?? null,
            'created_by' => (int) ($argv[3] ?? 0),
            // Opcionais: dias da semana ("1,2,3,4,5") e data final da repetição.
            'repeat_days' => (($argv[7] ?? '') !== '') ? $argv[7] : null,
            'repeat_until' => (($argv[8] ?? '') !== '') ? $argv[8] : null,
        ]);
        echo $id;
        exit(0);
    }

    if ($cmd === 'rows') {
        $in = implode(',', array_fill(0, count($ids), '?'));
        echo json_encode($db->fetchAll(
            "SELECT id, user_id, all_day, start_at, end_at, reason, repeat_days, repeat_until FROM user_unavailabilities WHERE user_id IN ($in) ORDER BY id", $ids
        ));
        exit(0);
    }

    if ($cmd === 'clear' || $cmd === 'teardown') {
        foreach ($ids as $id) {
            $db->delete('user_unavailabilities', 'user_id = ?', [$id]);
        }
        if ($cmd === 'teardown') {
            foreach ($ids as $id) {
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
