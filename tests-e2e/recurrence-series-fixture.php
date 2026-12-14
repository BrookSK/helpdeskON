<?php
/**
 * Fixture do E2E "Séries recorrentes no Planejamento" (helper, não é teste).
 *
 * Uso:
 *   php tests-e2e/recurrence-series-fixture.php setup
 *       Cria um super_admin, uma série mensal de 4 cards "Pagar boleto" e uma série
 *       semanal de 3 reuniões (a 1ª amanhã às 10h). Imprime JSON.
 *   php tests-e2e/recurrence-series-fixture.php rows '<json>'
 *       Imprime JSON {cards:[{id,status,title}], meetings:[{id,title,status}]} das séries.
 *   php tests-e2e/recurrence-series-fixture.php teardown '<json>'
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
    $data = in_array($cmd, ['rows', 'teardown'], true) ? json_decode($argv[2] ?? '', true) : null;
    if ($cmd !== 'setup' && !is_array($data)) throw new RuntimeException('json inválido');

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_rec_{$u}@example.test";
        $userId = (int) $db->insert('users', [
            'name' => "E2E Recorrência {$u}", 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'super_admin', 'is_active' => 1,
        ]);

        // Série mensal de cards (dia 3), como o "Repetir: todo mês" gera.
        $cardGroup = RecurrenceRules::newGroup();
        $cardTitle = "Pagar boleto {$u}";
        foreach (RecurrenceRules::occurrences('2099-01-03 18:00:00', ['unit' => 'month', 'interval' => 1, 'count' => 4, 'until' => null]) as $due) {
            $db->insert('planning_cards', [
                'title' => $cardTitle, 'description' => '', 'assigned_to' => $userId, 'created_by' => $userId,
                'priority' => 'medium', 'status' => 'open', 'due_date' => $due, 'position' => 0, 'recurrence_group' => $cardGroup,
            ]);
        }

        // Série semanal de reuniões internas (aparecem em "Suas próximas reuniões").
        $agenda = new AgendaMeeting();
        $meetingGroup = RecurrenceRules::newGroup();
        $meetingTitle = "Alinhamento semanal {$u}";
        $first = date('Y-m-d 10:00:00', strtotime('+1 day'));
        foreach (RecurrenceRules::occurrences($first, ['unit' => 'week', 'interval' => 1, 'count' => 3, 'until' => null]) as $at) {
            $id = (int) $agenda->create([
                'title' => $meetingTitle, 'meeting_type' => 'interno', 'assigned_to' => $userId, 'created_by' => $userId,
                'urgency' => 'media', 'status' => 'agendada', 'meeting_at' => $at, 'position' => 0,
                'recurrence_group' => $meetingGroup,
            ]);
            $agenda->setParticipants($id, [$userId]);
        }

        echo json_encode([
            'u' => $u, 'userId' => $userId, 'email' => $email, 'password' => $password,
            'cardGroup' => $cardGroup, 'cardTitle' => $cardTitle,
            'meetingGroup' => $meetingGroup, 'meetingTitle' => $meetingTitle,
        ]);
        exit(0);
    }

    if ($cmd === 'rows') {
        echo json_encode([
            'cards' => $db->fetchAll("SELECT id, status, title FROM planning_cards WHERE recurrence_group = ? ORDER BY id", [$data['cardGroup']]),
            'meetings' => $db->fetchAll("SELECT id, title, status FROM agenda_meetings WHERE recurrence_group = ? ORDER BY id", [$data['meetingGroup']]),
        ]);
        exit(0);
    }

    if ($cmd === 'teardown') {
        $uid = (int) $data['userId'];
        $db->query("DELETE FROM planning_cards WHERE recurrence_group = ? OR created_by = ?", [$data['cardGroup'], $uid]);
        foreach ($db->fetchAll("SELECT id FROM agenda_meetings WHERE recurrence_group = ? OR created_by = ?", [$data['meetingGroup'], $uid]) as $m) {
            foreach (['agenda_meeting_participants', 'agenda_meeting_clients'] as $t) {
                try { $db->delete($t, 'meeting_id = ?', [(int) $m['id']]); } catch (\Throwable $e) {}
            }
            $db->delete('agenda_meetings', 'id = ?', [(int) $m['id']]);
        }
        foreach (['notifications', 'login_attempts', 'user_sessions'] as $t) {
            try { $db->query("DELETE FROM {$t} WHERE user_id = ?", [$uid]); } catch (\Throwable $e) {}
        }
        $db->delete('users', 'id = ?', [$uid]);
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido');
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
