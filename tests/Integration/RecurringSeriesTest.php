<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use AgendaController;
use AgendaMeeting;
use Database;
use PlanningCard;
use PlanningController;
use ReflectionMethod;
use SchemaInfo;

/**
 * Geração das repetições (a mesma rotina que os controllers usam ao salvar):
 * reuniões quinzenais com participantes, clientes e link copiados e sem copiar o
 * evento do Google; cards semanais com datas deslocadas e sem predecessor.
 */
final class RecurringSeriesTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $user;
    private int $other;
    /** @var int[] */
    private array $meetingIds = [];
    /** @var int[] */
    private array $cardIds = [];
    private ?int $predecessor = null;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        $this->u = uniqid();
        $this->user = $this->newUser('A');
        $this->other = $this->newUser('B');
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->meetingIds as $id) {
            foreach (['agenda_meeting_participants', 'agenda_meeting_clients'] as $t) {
                try { $this->db->delete($t, 'meeting_id = ?', [$id]); } catch (\Throwable $e) {}
            }
            try { $this->db->delete('agenda_meetings', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        foreach ($this->cardIds as $id) { try { $this->db->delete('planning_cards', 'id = ?', [$id]); } catch (\Throwable $e) {} }
        if ($this->predecessor) { try { $this->db->delete('planning_cards', 'id = ?', [$this->predecessor]); } catch (\Throwable $e) {} }
        foreach ([$this->user, $this->other] as $id) { try { $this->db->delete('users', 'id = ?', [$id]); } catch (\Throwable $e) {} }
    }

    private function newUser(string $n): int
    {
        return (int) $this->db->insert('users', [
            'name' => "{$n} {$this->u}", 'email' => strtolower($n) . "_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'developer',
        ]);
    }

    private function invoke(object $obj, string $method, array $args)
    {
        $m = new ReflectionMethod($obj, $method);
        return $m->invokeArgs($obj, $args);
    }

    public function testReunioesQuinzenaisCopiamParticipantesLinkEGrupoMasNaoOEventoDoGoogle(): void
    {
        $agenda = new AgendaMeeting();
        $first = (int) $agenda->create([
            'title' => "Reunião série {$this->u}", 'meeting_type' => 'operacional', 'assigned_to' => $this->user,
            'created_by' => $this->user, 'urgency' => 'media', 'status' => 'agendada', 'meeting_at' => '2032-09-01 14:00:00',
            'position' => 0, 'meet_link' => 'https://meet.example.test/abc', 'google_event_id' => 'evt_123', 'notes' => 'Pauta',
        ]);
        $this->meetingIds[] = $first;
        $agenda->setParticipants($first, [$this->user, $this->other]);

        $total = $this->invoke(new AgendaController(), 'createRecurringMeetings', [
            $first, ['unit' => 'week', 'interval' => 2, 'count' => 3, 'until' => null], [$this->user, $this->other], [],
        ]);
        $this->assertSame(3, $total);

        $rows = $this->db->fetchAll(
            "SELECT * FROM agenda_meetings WHERE title = ? ORDER BY meeting_at", ["Reunião série {$this->u}"]
        );
        foreach ($rows as $r) $this->meetingIds[] = (int) $r['id'];
        $this->assertSame(['2032-09-01 14:00:00', '2032-09-15 14:00:00', '2032-09-29 14:00:00'], array_column($rows, 'meeting_at'));
        $this->assertCount(1, array_unique(array_column($rows, 'recurrence_group')), 'mesma série');
        $this->assertNotEmpty($rows[0]['recurrence_group']);
        foreach ($rows as $r) {
            $this->assertSame('https://meet.example.test/abc', $r['meet_link']);
            $this->assertSame('Pauta', $r['notes']);
            $this->assertCount(2, $agenda->getParticipants((int) $r['id']));
        }
        $this->assertSame('evt_123', $rows[0]['google_event_id']);
        $this->assertNull($rows[1]['google_event_id'], 'o evento do Google é só da primeira');
        $this->assertSame('agendada', $rows[2]['status']);
    }

    public function testCardsSemanaisDeslocamDatasESemPredecessor(): void
    {
        $this->predecessor = (int) (new PlanningCard())->create([
            'title' => "Pred {$this->u}", 'created_by' => $this->user, 'priority' => 'medium', 'status' => 'open', 'position' => 0,
        ]);
        $cards = new PlanningCard();
        $data = [
            'title' => "Card série {$this->u}", 'description' => '', 'company_id' => null, 'assigned_to' => $this->user,
            'technical_responsible_id' => null, 'analyst_id' => null, 'created_by' => $this->user, 'priority' => 'high',
            'status' => 'in_progress', 'due_date' => '2032-10-05T18:00', 'start_date' => '2032-10-04T09:00', 'end_date' => '2032-10-04T12:00',
            'client_start_date' => '2032-10-04', 'client_end_date' => '2032-10-05',
            'predecessor_id' => $this->predecessor, 'predecessor_lag_days' => 2, 'position' => 0,
        ];
        $firstId = (int) $cards->create($data);
        $this->cardIds[] = $firstId;

        $total = $this->invoke(new PlanningController(), 'createRecurringCards', [
            $firstId, $data, ['unit' => 'week', 'interval' => 1, 'count' => 3, 'until' => null], $data['start_date'],
        ]);
        $this->assertSame(3, $total);

        $rows = $this->db->fetchAll("SELECT * FROM planning_cards WHERE title = ? ORDER BY start_date", ["Card série {$this->u}"]);
        foreach ($rows as $r) $this->cardIds[] = (int) $r['id'];
        $this->assertCount(3, $rows);
        $this->assertSame(['2032-10-04 09:00:00', '2032-10-11 09:00:00', '2032-10-18 09:00:00'], array_column($rows, 'start_date'));
        $this->assertSame(['2032-10-04 12:00:00', '2032-10-11 12:00:00', '2032-10-18 12:00:00'], array_column($rows, 'end_date'));
        $this->assertSame(['2032-10-05 18:00:00', '2032-10-12 18:00:00', '2032-10-19 18:00:00'], array_column($rows, 'due_date'));
        $this->assertSame(['2032-10-04', '2032-10-11', '2032-10-18'], array_column($rows, 'client_start_date'));
        $this->assertCount(1, array_unique(array_column($rows, 'recurrence_group')));
        $this->assertSame($this->predecessor, (int) $rows[0]['predecessor_id'], 'a primeira mantém o predecessor');
        $this->assertNull($rows[1]['predecessor_id']);
        $this->assertNull($rows[2]['predecessor_id']);
        $this->assertSame('open', $rows[1]['status'], 'repetições começam como Aberto');
        $this->assertSame($this->user, (int) $rows[2]['assigned_to']);
    }
}
