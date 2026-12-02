<?php

use PHPUnit\Framework\TestCase;

/**
 * Recorrência de cards e reuniões: leitura do formulário, datas das
 * ocorrências (diário, semanal, quinzenal, mensal, personalizado) e deslocamento
 * de datas preservando o horário.
 */
class RecurrenceRulesTest extends TestCase
{
    public function testSemRepeticaoNaoGeraConfig(): void
    {
        $this->assertSame(['config' => null, 'error' => null], RecurrenceRules::parse([]));
        $this->assertSame(['config' => null, 'error' => null], RecurrenceRules::parse(['repeat' => '']));
        $this->assertSame(['config' => null, 'error' => null], RecurrenceRules::parse(['repeat' => 'none']));
    }

    public function testPredefinidos(): void
    {
        $q = RecurrenceRules::parse(['repeat' => 'biweekly', 'repeat_end' => 'count', 'repeat_count' => '4']);
        $this->assertNull($q['error']);
        $this->assertSame(['unit' => 'week', 'interval' => 2, 'count' => 4, 'until' => null], $q['config']);

        $m = RecurrenceRules::parse(['repeat' => 'monthly', 'repeat_end' => 'until', 'repeat_until' => '2027-03-31']);
        $this->assertSame(['unit' => 'month', 'interval' => 1, 'count' => null, 'until' => '2027-03-31'], $m['config']);
    }

    public function testPersonalizado(): void
    {
        $r = RecurrenceRules::parse(['repeat' => 'custom', 'repeat_interval' => '3', 'repeat_unit' => 'day', 'repeat_count' => '5']);
        $this->assertSame(['unit' => 'day', 'interval' => 3, 'count' => 5, 'until' => null], $r['config']);
    }

    public function testErrosDeValidacao(): void
    {
        $this->assertNotNull(RecurrenceRules::parse(['repeat' => 'xyz'])['error']);
        $this->assertNotNull(RecurrenceRules::parse(['repeat' => 'custom', 'repeat_interval' => '0', 'repeat_unit' => 'day', 'repeat_count' => '3'])['error']);
        $this->assertNotNull(RecurrenceRules::parse(['repeat' => 'custom', 'repeat_interval' => '2', 'repeat_unit' => 'ano', 'repeat_count' => '3'])['error']);
        $this->assertNotNull(RecurrenceRules::parse(['repeat' => 'weekly', 'repeat_count' => '1'])['error'], 'mínimo 2 ocorrências');
        $this->assertNotNull(RecurrenceRules::parse(['repeat' => 'weekly', 'repeat_count' => '61'])['error'], 'máximo 60');
        $this->assertNotNull(RecurrenceRules::parse(['repeat' => 'weekly', 'repeat_end' => 'until', 'repeat_until' => ''])['error']);
        $this->assertNotNull(RecurrenceRules::parse(['repeat' => 'weekly', 'repeat_end' => 'until', 'repeat_until' => '31/12/2026'])['error']);
    }

    public function testQuinzenalGeraDatasACada14Dias(): void
    {
        $cfg = ['unit' => 'week', 'interval' => 2, 'count' => 4, 'until' => null];
        $this->assertSame(
            ['2026-12-01 14:00:00', '2026-12-15 14:00:00', '2026-12-29 14:00:00', '2027-01-12 14:00:00'],
            RecurrenceRules::occurrences('2026-12-01 14:00:00', $cfg)
        );
    }

    public function testDiarioESemanalMantemOHorario(): void
    {
        $this->assertSame(
            ['2026-12-01 09:30:00', '2026-12-02 09:30:00', '2026-12-03 09:30:00'],
            RecurrenceRules::occurrences('2026-12-01T09:30', ['unit' => 'day', 'interval' => 1, 'count' => 3, 'until' => null])
        );
        $this->assertSame(
            ['2026-12-01 09:30:00', '2026-12-08 09:30:00'],
            RecurrenceRules::occurrences('2026-12-01 09:30:00', ['unit' => 'week', 'interval' => 1, 'count' => 2, 'until' => null])
        );
    }

    public function testMensalNoDia31UsaOUltimoDiaDoMes(): void
    {
        $dates = RecurrenceRules::occurrences('2027-01-31 10:00:00', ['unit' => 'month', 'interval' => 1, 'count' => 4, 'until' => null]);
        $this->assertSame(['2027-01-31 10:00:00', '2027-02-28 10:00:00', '2027-03-31 10:00:00', '2027-04-30 10:00:00'], $dates);
    }

    public function testTerminaNaDataFinalInclusive(): void
    {
        $dates = RecurrenceRules::occurrences('2026-12-01 08:00:00', ['unit' => 'week', 'interval' => 1, 'count' => null, 'until' => '2026-12-15']);
        $this->assertSame(['2026-12-01 08:00:00', '2026-12-08 08:00:00', '2026-12-15 08:00:00'], $dates);
    }

    public function testRespeitaOTetoDeOcorrenciasEDeDuracao(): void
    {
        $semFim = RecurrenceRules::occurrences('2026-01-01 08:00:00', ['unit' => 'day', 'interval' => 1, 'count' => null, 'until' => '2030-01-01']);
        $this->assertCount(RecurrenceRules::MAX_OCCURRENCES, $semFim);

        $longo = RecurrenceRules::occurrences('2026-01-01 08:00:00', ['unit' => 'month', 'interval' => 12, 'count' => 10, 'until' => null]);
        $this->assertLessThanOrEqual(3, count($longo), 'a série não passa de ~2 anos');
    }

    public function testDeslocamentoDeDatas(): void
    {
        $this->assertSame(14, RecurrenceRules::dayDelta('2026-12-01 14:00:00', '2026-12-15 09:00:00'));
        $this->assertSame('2026-12-15 18:00:00', RecurrenceRules::shift('2026-12-01T18:00', 14));
        $this->assertSame('2026-12-15', RecurrenceRules::shift('2026-12-01', 14), 'data sem horário continua sem horário');
        $this->assertNull(RecurrenceRules::shift(null, 14));
        $this->assertSame('', RecurrenceRules::shift('', 14));
    }

    public function testDescricao(): void
    {
        $this->assertSame('quinzenalmente (a cada 2 semanas)', RecurrenceRules::describe(['unit' => 'week', 'interval' => 2]));
        $this->assertSame('a cada mês', RecurrenceRules::describe(['unit' => 'month', 'interval' => 1]));
        $this->assertSame('a cada 3 dias', RecurrenceRules::describe(['unit' => 'day', 'interval' => 3]));
    }

    public function testGrupoEUnico(): void
    {
        $a = RecurrenceRules::newGroup();
        $this->assertMatchesRegularExpression('/^rec_[0-9a-f]{16}$/', $a);
        $this->assertNotSame($a, RecurrenceRules::newGroup());
    }
}
