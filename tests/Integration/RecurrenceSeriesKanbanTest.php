<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use AgendaMeeting;
use Database;
use PlanningCard;
use PlanningController;
use RecurrenceRules;
use RecurrenceSeriesRules;
use ReflectionMethod;
use SchemaInfo;

/**
 * Séries recorrentes no Kanban: uma ocorrência por série, a próxima entra ao
 * finalizar, e a exclusão por escopo (só esta, esta e as próximas, toda a série).
 */
final class RecurrenceSeriesKanbanTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $user;
    /** @var int[] */
    private array $meetingIds = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        if (!SchemaInfo::hasColumn('planning_cards', 'recurrence_group')) $this->markTestSkipped('Migração 177 não aplicada.');
        $this->u = uniqid();
        $this->user = (int) $this->db->insert('users', [
            'name' => "Rec {$this->u}", 'email' => "rec_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'developer',
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        $this->db->query("DELETE FROM planning_cards WHERE created_by = ?", [$this->user]);
        foreach ($this->meetingIds as $id) {
            foreach (['agenda_meeting_participants', 'agenda_meeting_clients'] as $t) {
                try { $this->db->delete($t, 'meeting_id = ?', [$id]); } catch (\Throwable $e) {}
            }
            try { $this->db->delete('agenda_meetings', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        try { $this->db->delete('users', 'id = ?', [$this->user]); } catch (\Throwable $e) {}
    }

    /** Série "Pagar boleto" mensal de $count cards; devolve os ids em ordem. */
    private function boletoSeries(int $count = 4): array
    {
        $cards = new PlanningCard();
        $data = [
            'title' => "Pagar boleto {$this->u}", 'description' => '', 'company_id' => null, 'assigned_to' => $this->user,
            'technical_responsible_id' => null, 'analyst_id' => null, 'created_by' => $this->user, 'priority' => 'medium',
            'status' => 'open', 'due_date' => '2033-01-03 18:00:00', 'start_date' => null, 'end_date' => null,
            'client_start_date' => null, 'client_end_date' => null, 'predecessor_id' => null, 'predecessor_lag_days' => 0, 'position' => 0,
        ];
        $first = (int) $cards->create($data);
        $m = new ReflectionMethod(PlanningController::class, 'createRecurringCards');
        $m->invoke(new PlanningController(), $first, $data, ['unit' => 'month', 'interval' => 1, 'count' => $count, 'until' => null], $data['due_date']);
        return array_map('intval', array_column(
            $this->db->fetchAll("SELECT id FROM planning_cards WHERE created_by = ? ORDER BY id", [$this->user]), 'id'
        ));
    }

    private function kanban(): array
    {
        return (new PlanningCard())->getGroupedByStatus(['assigned_to' => [$this->user], 'collapse_recurrence' => true]);
    }

    private function idsIn(array $grouped, string $status): array
    {
        return array_map(fn($c) => (int) $c['id'], $grouped[$status] ?? []);
    }

    public function testKanbanMostraUmCardPorSerieComOSelo(): void
    {
        $ids = $this->boletoSeries(4);
        $this->assertCount(4, $ids);

        $grouped = $this->kanban();
        $this->assertSame([$ids[0]], $this->idsIn($grouped, 'open'));
        $card = $grouped['open'][0];
        $this->assertSame(4, (int) $card['rec_total']);
        $this->assertSame(0, (int) $card['rec_done']);
        $this->assertSame('todo mês', $card['rec_label']);

        $counts = (new PlanningCard())->getColumnCounts(['assigned_to' => [$this->user], 'collapse_recurrence' => true]);
        $this->assertSame(1, $counts['open']);
        $this->assertSame(1, (new PlanningCard())->countCards(['assigned_to' => [$this->user], 'collapse_recurrence' => true]));

        // Sem o recorte (calendário, cronograma), todas continuam lá.
        $this->assertSame(4, (new PlanningCard())->getColumnCounts(['assigned_to' => [$this->user]])['open']);
    }

    public function testFinalizarMostraAProximaEDevolveElaAoKanban(): void
    {
        $ids = $this->boletoSeries(3);
        $model = new PlanningCard();
        $card = $model->findById($ids[0]);
        $model->updatePosition($ids[0], 0, 'completed');

        $grouped = $this->kanban();
        $this->assertSame([$ids[1]], $this->idsIn($grouped, 'open'));
        $this->assertSame([], $this->idsIn($grouped, 'completed'), 'a ocorrência feita sai do quadro');
        $this->assertSame(1, (int) $grouped['open'][0]['rec_done']);

        $advance = new ReflectionMethod(PlanningController::class, 'seriesAdvance');
        $out = $advance->invoke(new PlanningController(), $card, 'completed');
        $this->assertTrue($out['series_done']);
        $this->assertSame($ids[1], (int) $out['next_card']['id']);
        $this->assertSame(3, (int) $out['next_card']['rec_total']);

        // Status que não finaliza não avança a série.
        $this->assertSame([], $advance->invoke(new PlanningController(), $card, 'in_progress'));
    }

    public function testOcorrenciaJaEmAndamentoTambemAparece(): void
    {
        $ids = $this->boletoSeries(3);
        (new PlanningCard())->updatePosition($ids[2], 0, 'in_progress');
        $grouped = $this->kanban();
        $this->assertSame([$ids[0]], $this->idsIn($grouped, 'open'));
        $this->assertSame([$ids[2]], $this->idsIn($grouped, 'in_progress'));
    }

    public function testSerieTodaFeitaMostraAUltimaEmConcluido(): void
    {
        $ids = $this->boletoSeries(3);
        foreach ($ids as $id) (new PlanningCard())->updatePosition($id, 0, 'completed');
        $grouped = $this->kanban();
        $this->assertSame([], $this->idsIn($grouped, 'open'));
        $this->assertSame([$ids[2]], $this->idsIn($grouped, 'completed'));
        $this->assertNull((new PlanningCard())->nextOpenInSeries($grouped['completed'][0]['recurrence_group'], $ids[2]));
    }

    public function testExcluirEstaEAsProximasEDepoisASerie(): void
    {
        $ids = $this->boletoSeries(4);
        $model = new PlanningCard();
        $group = $model->findById($ids[0])['recurrence_group'];

        foreach (RecurrenceSeriesRules::scopeIds($model->getSeries($group), $ids[2], 'following') as $id) $model->delete($id);
        $this->assertSame([$ids[0], $ids[1]], array_map(fn($r) => (int) $r['id'], $model->getSeries($group)));

        foreach (RecurrenceSeriesRules::scopeIds($model->getSeries($group), $ids[1], 'all') as $id) $model->delete($id);
        $this->assertSame([], $model->getSeries($group));
    }

    public function testKanbanDaAgendaMostraAProximaReuniaoDaSerie(): void
    {
        $agenda = new AgendaMeeting();
        $group = RecurrenceRules::newGroup();
        $dates = ['2020-01-07 10:00:00', '2020-01-14 10:00:00', '2099-01-06 10:00:00', '2099-01-13 10:00:00'];
        foreach ($dates as $at) {
            $this->meetingIds[] = (int) $agenda->create([
                'title' => "Semanal {$this->u}", 'meeting_type' => 'operacional', 'assigned_to' => $this->user,
                'created_by' => $this->user, 'urgency' => 'media', 'status' => 'agendada', 'meeting_at' => $at,
                'position' => 0, 'recurrence_group' => $group,
            ]);
        }
        $avulsa = (int) $agenda->create([
            'title' => "Avulsa {$this->u}", 'meeting_type' => 'operacional', 'assigned_to' => $this->user,
            'created_by' => $this->user, 'urgency' => 'media', 'status' => 'agendada', 'meeting_at' => '2099-02-01 10:00:00', 'position' => 0,
        ]);
        $this->meetingIds[] = $avulsa;

        $grouped = $agenda->getGroupedByStatus(['assigned_to' => $this->user]);
        $ids = array_map(fn($m) => (int) $m['id'], $grouped['agendada']);
        $this->assertSame([$this->meetingIds[2], $avulsa], $ids, 'a série aparece pela próxima; a avulsa continua');
        $first = $grouped['agendada'][0];
        $this->assertSame(4, (int) $first['rec_total']);
        $this->assertSame('toda semana', $first['rec_label']);

        // Excluir "esta e as próximas" a partir da 3ª deixa as duas primeiras.
        foreach (RecurrenceSeriesRules::scopeIds($agenda->getSeries($group), $this->meetingIds[2], 'following') as $id) $agenda->delete($id);
        $this->assertSame([$this->meetingIds[0], $this->meetingIds[1]], array_map(fn($r) => (int) $r['id'], $agenda->getSeries($group)));
    }
}
