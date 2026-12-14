<?php

use PHPUnit\Framework\TestCase;

/**
 * Séries recorrentes: qual ocorrência aparece no Kanban, o que a exclusão apaga
 * e o texto do ritmo.
 */
final class RecurrenceSeriesRulesTest extends TestCase
{
    private function card(int $id, string $status, ?string $group = 'rec_a'): array
    {
        return ['id' => $id, 'status' => $status, 'recurrence_group' => $group];
    }

    public function testCardAtualEhOPrimeiroNaoFinalizado(): void
    {
        $series = [$this->card(12, 'open'), $this->card(10, 'completed'), $this->card(11, 'open')];
        $this->assertSame(11, RecurrenceSeriesRules::currentCardId($series));
    }

    public function testSerieTodaFinalizadaMostraAUltima(): void
    {
        $series = [$this->card(10, 'completed'), $this->card(11, 'archived'), $this->card(12, 'denied')];
        $this->assertSame(12, RecurrenceSeriesRules::currentCardId($series));
        $this->assertNull(RecurrenceSeriesRules::currentCardId([]));
    }

    public function testKanbanMostraSoAAtualEAsQueJaAndaram(): void
    {
        $series = [$this->card(10, 'completed'), $this->card(11, 'open'), $this->card(12, 'in_progress'), $this->card(13, 'open')];
        $shown = array_values(array_map(fn($c) => $c['id'], array_filter($series, fn($c) => RecurrenceSeriesRules::cardIsShown($c, $series))));
        $this->assertSame([11, 12], $shown);
        $this->assertTrue(RecurrenceSeriesRules::cardIsShown($this->card(99, 'open', null), []));
    }

    public function testReuniaoAtualEhAProximaAPartirDeHoje(): void
    {
        $m = fn($id, $at, $st = 'agendada') => ['id' => $id, 'meeting_at' => $at, 'status' => $st, 'recurrence_group' => 'rec_m'];
        $series = [
            $m(1, '2026-12-01 10:00:00'),
            $m(2, '2026-12-08 10:00:00', 'realizada'),
            $m(3, '2026-12-15 10:00:00'),
            $m(4, '2026-12-22 10:00:00'),
        ];
        $this->assertSame(3, RecurrenceSeriesRules::currentMeetingId($series, '2026-12-10'));
        $this->assertSame(3, RecurrenceSeriesRules::currentMeetingId($series, '2026-12-15'));
        // Nada a partir de hoje: a última não finalizada.
        $this->assertSame(4, RecurrenceSeriesRules::currentMeetingId($series, '2027-01-10'));
        // Tudo finalizado: a última.
        $done = array_map(fn($r) => ['status' => 'realizada'] + $r, $series);
        $this->assertSame(4, RecurrenceSeriesRules::currentMeetingId($done, '2026-12-10'));
    }

    public function testRecorteDaAgendaMantemAvulsasEOrdem(): void
    {
        $rows = [
            ['id' => 7, 'meeting_at' => '2026-12-11 09:00:00', 'status' => 'agendada', 'recurrence_group' => null],
            ['id' => 1, 'meeting_at' => '2026-12-01 10:00:00', 'status' => 'agendada', 'recurrence_group' => 'rec_m'],
            ['id' => 2, 'meeting_at' => '2026-12-15 10:00:00', 'status' => 'agendada', 'recurrence_group' => 'rec_m'],
            ['id' => 3, 'meeting_at' => '2026-12-22 10:00:00', 'status' => 'agendada', 'recurrence_group' => 'rec_m'],
        ];
        $ids = array_map(fn($r) => $r['id'], RecurrenceSeriesRules::collapseMeetings($rows, '2026-12-10'));
        $this->assertSame([7, 2], $ids);
    }

    public function testEscopoDaExclusao(): void
    {
        $series = [['id' => 10], ['id' => 12], ['id' => 11], ['id' => 13]];
        $this->assertSame([11], RecurrenceSeriesRules::scopeIds($series, 11, 'this'));
        $this->assertSame([11, 12, 13], RecurrenceSeriesRules::scopeIds($series, 11, 'following'));
        $this->assertSame([10, 11, 12, 13], RecurrenceSeriesRules::scopeIds($series, 11, 'all'));
        // Fora de série, escopo inválido ou id que não é da série: só a própria.
        $this->assertSame([11], RecurrenceSeriesRules::scopeIds([], 11, 'all'));
        $this->assertSame([11], RecurrenceSeriesRules::scopeIds($series, 11, 'tudo'));
        $this->assertSame([99], RecurrenceSeriesRules::scopeIds($series, 99, 'all'));
    }

    public function testRitmoPelasDatas(): void
    {
        $this->assertSame('todo dia', RecurrenceSeriesRules::rhythm(['2026-01-03', '2026-01-04']));
        $this->assertSame('toda semana', RecurrenceSeriesRules::rhythm(['2026-01-03 09:00:00', '2026-01-10 09:00:00']));
        $this->assertSame('a cada 2 semanas', RecurrenceSeriesRules::rhythm(['2026-01-03', '2026-01-17']));
        $this->assertSame('a cada 4 semanas', RecurrenceSeriesRules::rhythm(['2026-01-03', '2026-01-31']));
        $this->assertSame('todo mês', RecurrenceSeriesRules::rhythm(['2026-01-03', '2026-02-03']));
        $this->assertSame('todo mês', RecurrenceSeriesRules::rhythm(['2026-02-03', '2026-03-03']));
        $this->assertSame('todo mês', RecurrenceSeriesRules::rhythm(['2026-01-31', '2026-02-28']));
        $this->assertSame('a cada 3 meses', RecurrenceSeriesRules::rhythm(['2026-01-03', '2026-04-03']));
        $this->assertSame('a cada 3 dias', RecurrenceSeriesRules::rhythm(['2026-01-03', '2026-01-06']));
        $this->assertSame('recorrente', RecurrenceSeriesRules::rhythm(['2026-01-03']));
        $this->assertSame('recorrente', RecurrenceSeriesRules::rhythm(['2026-01-03', null]));
    }

    public function testProgresso(): void
    {
        $series = [$this->card(1, 'completed'), $this->card(2, 'archived'), $this->card(3, 'open')];
        $this->assertSame(['done' => 2, 'total' => 3], RecurrenceSeriesRules::progress($series, RecurrenceSeriesRules::CARD_DONE));
    }
}
