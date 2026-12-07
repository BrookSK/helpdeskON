<?php
/**
 * Fixture do E2E "Quadro do CRM: arrastar cards entre colunas" (helper, não é teste).
 *
 * Uso:
 *   php tests-e2e/crm-board-drag-fixture.php setup
 *       Cria no banco local: um super_admin, um quadro (Novo Lead / Contato Feito / Fechado),
 *       1000 cards de volume em "Novo Lead" (reproduz a coluna grande que travava o arraste),
 *       um lead com card no topo de "Novo Lead" e 3 cards em "Contato Feito". Imprime JSON.
 *   php tests-e2e/crm-board-drag-fixture.php state '<json>'
 *       Imprime JSON {column, outcome, novo_index, novo_first[], contato[]} (ordem gravada).
 *   php tests-e2e/crm-board-drag-fixture.php reset '<json>'
 *       Volta o card do lead para o topo de "Novo Lead", em aberto, e "Contato Feito" à ordem do setup.
 *   php tests-e2e/crm-board-drag-fixture.php teardown '<json>'
 *       Remove tudo que o setup criou.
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

const BULK_CARDS = 1000;

$cmd = $argv[1] ?? '';

try {
    $db = Database::getInstance();
    $needsJson = in_array($cmd, ['state', 'reset', 'teardown'], true);
    $fx = $needsJson ? json_decode($argv[2] ?? '', true) : null;
    if ($needsJson && !is_array($fx)) throw new RuntimeException('json inválido');

    if ($cmd === 'setup') {
        $u = 'bd' . bin2hex(random_bytes(3));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $admin = [
            'email' => "e2e_bd_admin_{$u}@example.test", 'password' => $password, 'name' => "E2E Board Admin {$u}",
        ];
        $admin['id'] = (int) $db->insert('users', [
            'name' => $admin['name'], 'email' => $admin['email'], 'password' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'super_admin', 'is_active' => 1,
        ]);
        $inst = (int) $db->insert('whatsapp_instances', [
            'instance_name' => "e2e_bd_{$u}", 'display_name' => "E2E Conexão {$u}", 'api_url' => 'http://127.0.0.1:1', 'api_key' => 'x',
            'connection_status' => 'open',
        ]);
        $board = (int) $db->insert('crm_boards', ['name' => "E2E Quadro Arraste {$u}", 'created_by' => $admin['id']]);
        $cols = [];
        foreach (['Novo Lead' => 0, 'Contato Feito' => 1, 'Fechado' => 2] as $n => $pos) {
            $cols[$n] = (int) $db->insert('crm_columns', ['board_id' => $board, 'name' => $n, 'position' => $pos]);
        }
        $contact = (int) $db->insert('whatsapp_contacts', [
            'instance_id' => $inst, 'remote_jid' => "5511920000001{$u}@s.whatsapp.net", 'contact_name' => "E2E Lead Arraste {$u}",
            'phone' => '5511920000001', 'is_group' => 0, 'assigned_to' => $admin['id'],
        ]);
        $card = (int) $db->insert('crm_cards', [
            'column_id' => $cols['Novo Lead'], 'title' => "E2E Lead Arraste {$u}", 'contact_id' => $contact, 'position' => 0,
        ]);
        // "Contato Feito" com 3 cards na ordem CF1, CF2, CF3 (para soltar ENTRE cards).
        $cf = [];
        foreach ([1, 2, 3] as $i) {
            $cf[] = (int) $db->insert('crm_cards', ['column_id' => $cols['Contato Feito'], 'title' => "E2E CF{$i} {$u}", 'position' => $i - 1]);
        }
        // Volume: mesma ordem de grandeza da coluna "Novo Lead" que travava.
        for ($i = 1; $i <= BULK_CARDS; $i++) {
            $db->insert('crm_cards', ['column_id' => $cols['Novo Lead'], 'title' => "E2E Volume {$i} {$u}", 'position' => $i]);
        }
        echo json_encode(['u' => $u, 'admin' => $admin, 'inst' => $inst, 'board' => $board, 'cols' => $cols,
                          'contact' => $contact, 'card' => $card, 'cf' => $cf, 'bulk' => BULK_CARDS]);
        exit(0);
    }

    if ($cmd === 'state') {
        $r = $db->fetch(
            "SELECT col.name AS col, cc.lead_outcome FROM crm_cards cc JOIN crm_columns col ON col.id = cc.column_id WHERE cc.id = ?",
            [(int) $fx['card']]
        );
        // Ordem gravada (a mesma que o quadro usa: position, id) das colunas pequenas
        // e o índice do card do lead em "Novo Lead".
        $order = function (int $colId) use ($db) {
            return array_map('intval', array_column($db->fetchAll(
                "SELECT id FROM crm_cards WHERE column_id = ? ORDER BY position ASC, id ASC", [$colId]
            ), 'id'));
        };
        $novo = $order((int) $fx['cols']['Novo Lead']);
        $idx = array_search((int) $fx['card'], $novo, true);
        echo json_encode([
            'column' => $r['col'] ?? null, 'outcome' => $r['lead_outcome'] ?? null,
            'novo_index' => $idx === false ? null : $idx,
            'novo_first' => array_slice($novo, 0, 6),
            'contato' => $order((int) $fx['cols']['Contato Feito']),
        ]);
        exit(0);
    }

    if ($cmd === 'reset') {
        // Pelo model: reabrir o desfecho também acerta a comissão pendente.
        $board = new CrmBoard();
        $board->updateCard((int) $fx['card'], [
            'lead_outcome' => 'open', 'outcome_at' => null, 'converted_by' => null, 'prospected_by' => null,
        ]);
        // Card do lead no topo de "Novo Lead"; "Contato Feito" volta a CF1, CF2, CF3.
        $board->moveCard((int) $fx['card'], (int) $fx['cols']['Novo Lead'], 0);
        foreach ($fx['cf'] as $i => $id) {
            $db->update('crm_cards', ['column_id' => (int) $fx['cols']['Contato Feito'], 'position' => $i], 'id = ?', [(int) $id]);
        }
        $db->query("DELETE FROM crm_card_activities WHERE card_id = ?", [(int) $fx['card']]);
        echo 'ok';
        exit(0);
    }

    if ($cmd === 'teardown') {
        $cardIds = array_column($db->fetchAll(
            "SELECT cc.id FROM crm_cards cc JOIN crm_columns col ON col.id = cc.column_id WHERE col.board_id = ?", [(int) $fx['board']]
        ), 'id');
        foreach ($cardIds as $id) {
            try { $db->query("DELETE FROM crm_card_activities WHERE card_id = ?", [(int) $id]); } catch (Throwable $e) {}
            try { $db->query("DELETE FROM fin_transactions WHERE crm_card_id = ?", [(int) $id]); } catch (Throwable $e) {}
        }
        $db->query("DELETE FROM crm_cards WHERE column_id IN (SELECT id FROM crm_columns WHERE board_id = ?)", [(int) $fx['board']]);
        $db->delete('crm_columns', 'board_id = ?', [(int) $fx['board']]);
        $db->delete('crm_boards', 'id = ?', [(int) $fx['board']]);
        try { $db->query("DELETE FROM lead_timeline WHERE contact_id = ?", [(int) $fx['contact']]); } catch (Throwable $e) {}
        $db->delete('whatsapp_contacts', 'id = ?', [(int) $fx['contact']]);
        $db->delete('whatsapp_instances', 'id = ?', [(int) $fx['inst']]);
        foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $table) {
            try { $db->delete($table, 'user_id = ?', [(int) $fx['admin']['id']]); } catch (Throwable $e) {}
        }
        $db->delete('users', 'id = ?', [(int) $fx['admin']['id']]);
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
