<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Indisponibilidade por pessoa: leitura do formulário, permissões, rótulos e
 * itens do mural "Quem está indisponível".
 */
class UnavailabilityRulesTest extends TestCase
{
    private function row(array $over = []): array
    {
        return array_merge([
            'id' => 1, 'user_id' => 12, 'user_name' => 'Lucas Vacari',
            'start_at' => '2026-12-02 16:30:00', 'end_at' => '2026-12-02 20:00:00',
            'all_day' => 0, 'reason' => 'Compromisso pessoal',
        ], $over);
    }

    // ---- parse ----

    public function testParseComHorarioNoMesmoDia(): void
    {
        $r = UnavailabilityRules::parse([
            'start_date' => '2026-12-02', 'start_time' => '16:30', 'end_time' => '20:00', 'reason' => '  Compromisso pessoal ',
        ]);
        $this->assertNull($r['error']);
        $this->assertSame([
            'start_at' => '2026-12-02 16:30:00', 'end_at' => '2026-12-02 20:00:00', 'all_day' => 0, 'reason' => 'Compromisso pessoal',
        ], $r['data']);
    }

    public function testParseComFimEmOutroDia(): void
    {
        $r = UnavailabilityRules::parse([
            'start_date' => '2026-12-02', 'start_time' => '18:00', 'end_date' => '2026-12-03', 'end_time' => '09:00',
        ]);
        $this->assertNull($r['error']);
        $this->assertSame('2026-12-03 09:00:00', $r['data']['end_at']);
        $this->assertNull($r['data']['reason']);
    }

    public function testParseDiaInteiroIgnoraHorasEUsaDiaTodo(): void
    {
        $r = UnavailabilityRules::parse([
            'start_date' => '2026-12-21', 'end_date' => '2026-12-23', 'all_day' => '1', 'start_time' => '10:00', 'end_time' => '11:00',
        ]);
        $this->assertNull($r['error']);
        $this->assertSame('2026-12-21 00:00:00', $r['data']['start_at']);
        $this->assertSame('2026-12-23 23:59:59', $r['data']['end_at']);
        $this->assertSame(1, $r['data']['all_day']);
    }

    public function testParseDiaInteiroSemDataDeFimValeUmDia(): void
    {
        $r = UnavailabilityRules::parse(['start_date' => '2026-12-21', 'all_day' => 'on']);
        $this->assertNull($r['error']);
        $this->assertSame('2026-12-21 23:59:59', $r['data']['end_at']);
    }

    #[DataProvider('entradasInvalidas')]
    public function testParseRejeitaEntradasInvalidas(array $in, string $trecho): void
    {
        $r = UnavailabilityRules::parse($in);
        $this->assertNull($r['data']);
        $this->assertStringContainsString($trecho, $r['error']);
    }

    public static function entradasInvalidas(): array
    {
        return [
            'sem data'               => [['start_time' => '10:00', 'end_time' => '11:00'], 'data de início'],
            'data inexistente'       => [['start_date' => '2026-02-30', 'start_time' => '10:00', 'end_time' => '11:00'], 'data de início'],
            'fim com data inválida'  => [['start_date' => '2026-12-02', 'end_date' => 'amanhã', 'start_time' => '10:00', 'end_time' => '11:00'], 'Data de fim'],
            'sem hora de início'     => [['start_date' => '2026-12-02', 'end_time' => '11:00'], 'horário de início'],
            'hora inválida'          => [['start_date' => '2026-12-02', 'start_time' => '25:00', 'end_time' => '11:00'], 'horário de início'],
            'sem hora de fim'        => [['start_date' => '2026-12-02', 'start_time' => '10:00'], 'horário de fim'],
            'fim igual ao início'    => [['start_date' => '2026-12-02', 'start_time' => '10:00', 'end_time' => '10:00'], 'depois do início'],
            'fim antes do início'    => [['start_date' => '2026-12-02', 'start_time' => '10:00', 'end_time' => '09:00'], 'depois do início'],
            'dia inteiro invertido'  => [['start_date' => '2026-12-05', 'end_date' => '2026-12-03', 'all_day' => '1'], 'último dia'],
            'período longo demais'   => [['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'all_day' => '1'], '90 dias'],
            'motivo longo demais'    => [['start_date' => '2026-12-02', 'start_time' => '10:00', 'end_time' => '11:00', 'reason' => str_repeat('a', 256)], 'no máximo 255'],
        ];
    }

    public function testParseAceitaOsLimites(): void
    {
        // 90 dias exatos e motivo de 255 caracteres passam.
        $r = UnavailabilityRules::parse([
            'start_date' => '2026-01-01', 'end_date' => '2026-03-31', 'all_day' => '1', 'reason' => str_repeat('a', 255),
        ]);
        $this->assertNull($r['error']);
        // Hora com segundos também é aceita.
        $r2 = UnavailabilityRules::parse(['start_date' => '2026-12-02', 'start_time' => '10:00:00', 'end_time' => '10:30:00']);
        $this->assertNull($r2['error']);
        $this->assertSame('2026-12-02 10:30:00', $r2['data']['end_at']);
    }

    // ---- permissões ----

    public function testTodosOsPapeisDoPlanejamentoVeemEClienteNao(): void
    {
        foreach (['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial'] as $role) {
            $this->assertTrue(UnavailabilityRules::canView($role), $role);
        }
        $this->assertFalse(UnavailabilityRules::canView('client'));
        $this->assertFalse(UnavailabilityRules::canView(''));
    }

    public function testSuperAdminEscolheDeQuemEOutrosSempreSaoDeSiMesmos(): void
    {
        $this->assertSame(7, UnavailabilityRules::resolveOwner('super_admin', 1, 7));
        $this->assertSame(7, UnavailabilityRules::resolveOwner('super_admin', 1, '7'));
        $this->assertSame(1, UnavailabilityRules::resolveOwner('super_admin', 1, 0));
        $this->assertSame(1, UnavailabilityRules::resolveOwner('super_admin', 1, ''));
        $this->assertSame(5, UnavailabilityRules::resolveOwner('developer', 5, 7), 'developer não registra por outra pessoa');
        $this->assertSame(5, UnavailabilityRules::resolveOwner('attendant', 5, 7));
    }

    public function testQuemPodeExcluir(): void
    {
        $this->assertTrue(UnavailabilityRules::canManage('super_admin', 1, 99), 'super_admin exclui de qualquer um');
        $this->assertTrue(UnavailabilityRules::canManage('developer', 5, 5), 'cada um exclui a própria');
        $this->assertFalse(UnavailabilityRules::canManage('developer', 5, 6), 'não exclui a dos outros');
        $this->assertFalse(UnavailabilityRules::canManage('attendant', 5, 6));
        $this->assertFalse(UnavailabilityRules::canManage('client', 5, 5), 'cliente não tem acesso');
    }

    // ---- instante ativo ----

    public function testInicioInclusivoEFimExclusivo(): void
    {
        $row = $this->row();
        $this->assertFalse(UnavailabilityRules::isActiveAt($row, '2026-12-02 16:29:59'));
        $this->assertTrue(UnavailabilityRules::isActiveAt($row, '2026-12-02 16:30:00'));
        $this->assertTrue(UnavailabilityRules::isActiveAt($row, '2026-12-02 19:59:59'));
        $this->assertFalse(UnavailabilityRules::isActiveAt($row, '2026-12-02 20:00:00'));
    }

    // ---- rótulos ----

    public function testRotuloDoPeriodo(): void
    {
        $this->assertSame('16:30–20:00', UnavailabilityRules::rangeLabel($this->row()));
        $this->assertSame('dia todo', UnavailabilityRules::rangeLabel($this->row([
            'all_day' => 1, 'start_at' => '2026-12-21 00:00:00', 'end_at' => '2026-12-21 23:59:59',
        ])));
        $this->assertSame('21/12 a 23/12', UnavailabilityRules::rangeLabel($this->row([
            'all_day' => 1, 'start_at' => '2026-12-21 00:00:00', 'end_at' => '2026-12-23 23:59:59',
        ])));
        $this->assertSame('02/12 18:00 a 03/12 09:00', UnavailabilityRules::rangeLabel($this->row([
            'start_at' => '2026-12-02 18:00:00', 'end_at' => '2026-12-03 09:00:00',
        ])));
    }

    public function testRotuloDoDia(): void
    {
        $this->assertSame('Hoje', UnavailabilityRules::dayLabel('2026-12-02', '2026-12-02'));
        $this->assertSame('Amanhã', UnavailabilityRules::dayLabel('2026-12-03', '2026-12-02'));
        $this->assertSame('sex 04/12', UnavailabilityRules::dayLabel('2026-12-04', '2026-12-02'));
        $this->assertSame('seg 07/12', UnavailabilityRules::dayLabel('2026-12-07', '2026-12-02'));
    }

    // ---- mural ----

    public function testMuralMarcaQuemEstaIndisponivelAgoraEOrdenaPorInicio(): void
    {
        $rows = [
            $this->row(['id' => 3, 'user_name' => 'Isaac', 'start_at' => '2026-12-04 09:00:00', 'end_at' => '2026-12-04 10:00:00']),
            $this->row(['id' => 1]),
            $this->row(['id' => 2, 'user_name' => 'Ruan', 'start_at' => '2026-12-03 12:00:00', 'end_at' => '2026-12-03 15:00:00']),
        ];
        $items = UnavailabilityRules::boardItems($rows, '2026-12-02 17:00:00');

        $this->assertSame([1, 2, 3], array_column($items, 'id'));
        $this->assertTrue($items[0]['is_now']);
        $this->assertSame('Hoje', $items[0]['day_label']);
        $this->assertSame('16:30–20:00', $items[0]['range_label']);
        $this->assertFalse($items[1]['is_now']);
        $this->assertSame('Amanhã', $items[1]['day_label']);
        $this->assertSame('sex 04/12', $items[2]['day_label']);
    }

    public function testMuralEscondeOQueJaTerminouEOQueEstaLongeDemais(): void
    {
        $rows = [
            $this->row(['id' => 1, 'start_at' => '2026-12-02 08:00:00', 'end_at' => '2026-12-02 09:00:00']),   // já terminou
            $this->row(['id' => 2, 'start_at' => '2026-12-09 10:00:00', 'end_at' => '2026-12-09 11:00:00']),   // 8º dia: fora
            $this->row(['id' => 3, 'start_at' => '2026-12-08 10:00:00', 'end_at' => '2026-12-08 11:00:00']),   // 7º dia: dentro
        ];
        $items = UnavailabilityRules::boardItems($rows, '2026-12-02 17:00:00');
        $this->assertSame([3], array_column($items, 'id'));
    }

    public function testMuralMostraRegistroDeVariosDiasUmaVezSoEEmAndamentoComoAgora(): void
    {
        $rows = [$this->row([
            'id' => 5, 'all_day' => 1, 'user_name' => 'Evelyn', 'reason' => 'Férias',
            'start_at' => '2026-12-01 00:00:00', 'end_at' => '2026-12-10 23:59:59',
        ])];
        $items = UnavailabilityRules::boardItems($rows, '2026-12-02 09:00:00');
        $this->assertCount(1, $items);
        $this->assertTrue($items[0]['is_now']);
        $this->assertSame('Hoje', $items[0]['day_label']);
        $this->assertSame('01/12 a 10/12', $items[0]['range_label']);
        $this->assertSame('Férias', $items[0]['reason']);
        $this->assertTrue($items[0]['all_day']);
    }

    public function testMuralVazioQuandoNaoHaRegistros(): void
    {
        $this->assertSame([], UnavailabilityRules::boardItems([], '2026-12-02 09:00:00'));
    }

    // ---- evento do calendário ----

    public function testEventoDoCalendario(): void
    {
        $ev = UnavailabilityRules::toEvent($this->row(['all_day' => 0]), true);
        $this->assertSame(1, $ev['id']);
        $this->assertSame(12, $ev['user_id']);
        $this->assertSame('Lucas Vacari', $ev['user_name']);
        $this->assertSame('2026-12-02 16:30:00', $ev['start_at']);
        $this->assertFalse($ev['all_day']);
        $this->assertSame('16:30–20:00', $ev['range_label']);
        $this->assertTrue($ev['can_manage']);
        $this->assertFalse(UnavailabilityRules::toEvent($this->row(), false)['can_manage']);
    }
}
