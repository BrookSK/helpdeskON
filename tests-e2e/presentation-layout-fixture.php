<?php
/**
 * Fixture do E2E "Layout da apresentação pública" (helper, não é teste).
 *
 *   php tests-e2e/presentation-layout-fixture.php setup
 *       Cria um super_admin e uma apresentação com o modelo padrão (capa, Quem somos,
 *       indicadores, O que fazemos, Clientes, Como fazemos x2) + chamada final e uma
 *       seção oculta. Imprime JSON.
 *   php tests-e2e/presentation-layout-fixture.php teardown '<json>'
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
$cmd = $argv[1] ?? '';
try {
    $db = Database::getInstance();
    if ($cmd === 'setup') {
        $u = 'ly' . bin2hex(random_bytes(3));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_layout_{$u}@example.test";
        $userId = (int) $db->insert('users', [
            'name' => "E2E Layout {$u}", 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'super_admin', 'is_active' => 1,
        ]);
        $sections = PresentationRules::defaultSections();
        $sections[] = [
            'type' => 'cta', 'title' => 'Vamos conversar?', 'subtitle' => 'Clique no botão abaixo para agendar sua reunião',
            'body' => '', 'note' => '', 'visible' => true, 'button_text' => 'Quero agendar', 'button_url' => 'https://exemplo.test/agenda',
            'items' => [['title' => 'E-mail', 'text' => 'contato@exemplo.test', 'image' => '']],
        ];
        $sections[] = [
            'type' => 'text', 'title' => "Seção oculta {$u}", 'subtitle' => '', 'body' => 'Não aparece para o cliente.',
            'note' => '', 'visible' => false, 'items' => [],
        ];
        $presId = (int) (new Presentation())->create([
            'title' => "E2E Layout {$u}", 'status' => PresentationRules::STATUS_DRAFT,
            'created_by' => $userId, 'content' => PresentationRules::encode($sections),
        ]);
        echo json_encode(['u' => $u, 'user' => ['id' => $userId, 'email' => $email, 'password' => $password], 'presentation' => $presId]);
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
