<?php
/**
 * Fixture do E2E "RDO: visões Calendário/Kanban/Lista" (helper, não é teste).
 *
 *   php tests-e2e/rdo-views-fixture.php setup              cria super_admin + empresa + 1 RDO de hoje e imprime JSON
 *   php tests-e2e/rdo-views-fixture.php teardown '<json>'  remove tudo o que foi criado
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
        $u = 'rv' . bin2hex(random_bytes(3));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_rdo_{$u}@example.test";
        $userId = (int) $db->insert('users', [
            'name' => "E2E RDO {$u}", 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'super_admin', 'is_active' => 1,
        ]);
        $companyId = (int) $db->insert('companies', ['name' => "E2E RDO {$u}"]);
        $title = "Relatorio E2E {$u}";
        $reportId = (int) $db->insert('daily_reports', [
            'user_id' => $userId, 'company_id' => $companyId, 'report_date' => date('Y-m-d'),
            'title' => $title, 'activities' => 'Atividades do teste E2E', 'status' => 'em_andamento',
        ]);
        echo json_encode([
            'u' => $u, 'title' => $title, 'company' => "E2E RDO {$u}",
            'companyId' => $companyId, 'reportId' => $reportId,
            'user' => ['id' => $userId, 'email' => $email, 'password' => $password],
        ]);
        exit(0);
    }
    if ($cmd === 'teardown') {
        $fx = json_decode($argv[2] ?? '', true);
        if (!is_array($fx)) throw new RuntimeException('json inválido');
        $uid = (int) $fx['user']['id'];
        $reports = $db->fetchAll('SELECT id FROM daily_reports WHERE user_id = ?', [$uid]);
        foreach ($reports as $r) {
            foreach (['daily_report_history', 'daily_report_reviews', 'daily_report_attachments', 'daily_report_collaborators'] as $t) {
                try { $db->delete($t, 'report_id = ?', [(int) $r['id']]); } catch (Throwable $e) {}
            }
        }
        $db->delete('daily_reports', 'user_id = ?', [$uid]);
        try { $db->delete('companies', 'id = ?', [(int) $fx['companyId']]); } catch (Throwable $e) {}
        foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $t) {
            try { $db->delete($t, 'user_id = ?', [$uid]); } catch (Throwable $e) {}
        }
        $db->delete('users', 'id = ?', [$uid]);
        echo 'ok';
        exit(0);
    }
    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
