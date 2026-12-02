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
        // Sem repetição, os campos de repetição saem nulos (é o que limpa uma série ao editar).
        $this->assertSame([
            'start_at' => '2026-12-02 16:30:00', 'end_at' => '2026-12-02 20:00:00', 'all_day' => 0, 'reason' => 'Compromisso pessoal',
            'repeat_days' => null, 'repeat_until' => null,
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

    // ---- repetição: leitura do formulário ----

    public function testRepeteDeSegundaASexta(): void
    {
        $r = UnavailabilityRules::parse([
            'start_date' => '2026-12-02', 'start_time' => '16:30', 'end_time' => '17:30',
            'repeat' => 'weekdays', 'reason' => 'Fisioterapia',
        ]);
        $this->assertNull($r['error']);
        $this->assertSame('1,2,3,4,5', $r['data']['repeat_days']);
        $this->assertNull($r['data']['repeat_until']);
        $this->assertSame('2026-12-02 16:30:00', $r['data']['start_at']);
        $this->assertSame('2026-12-02 17:30:00', $r['data']['end_at']);
    }

    public function testRepeteTodoDiaEAteUmaData(): void
    {
        $r = UnavailabilityRules::parse([
            'start_date' => '2026-12-02', 'start_time' => '16:30', 'end_time' => '17:30',
            'repeat' => 'daily', 'repeat_until' => '2026-12-31',
        ]);
        $this->assertNull($r['error']);
        $this->assertSame('1,2,3,4,5,6,7', $r['data']['repeat_days']);
        $this->assertSame('2026-12-31', $r['data']['repeat_until']);
    }

    public function testRepeteEmDiasEscolhidosSemRepetidosEmOrdem(): void
    {
        $r = UnavailabilityRules::parse([
            'start_date' => '2026-12-02', 'start_time' => '09:00', 'end_time' => '10:00',
            'repeat' => 'custom', 'repeat_days' => ['5', '1', '3', '3', '9', 'x', '0'],
        ]);
        $this->assertNull($r['error']);
        $this->assertSame('1,3,5', $r['data']['repeat_days'], 'valores fora de 1 a 7 são ignorados');
    }

    public function testRepeteDiaInteiro(): void
    {
        $r = UnavailabilityRules::parse(['start_date' => '2026-12-02', 'all_day' => '1', 'repeat' => 'custom', 'repeat_days' => ['5']]);
        $this->assertNull($r['error']);
        $this->assertSame('2026-12-02 00:00:00', $r['data']['start_at']);
        $this->assertSame('2026-12-02 23:59:59', $r['data']['end_at']);
        $this->assertSame('5', $r['data']['repeat_days']);
    }

    public function testRepeticaoVaziaOuNoneNaoRepete(): void
    {
        foreach (['', 'none'] as $v) {
            $r = UnavailabilityRules::parse(['start_date' => '2026-12-02', 'start_time' => '09:00', 'end_time' => '10:00', 'repeat' => $v, 'repeat_days' => ['1'], 'repeat_until' => '2026-12-31']);
            $this->assertNull($r['error']);
            $this->assertNull($r['data']['repeat_days'], "repeat='{$v}'");
            $this->assertNull($r['data']['repeat_until'], 'a data final só vale quando repete');
        }
    }

    #[DataProvider('repeticoesInvalidas')]
    public function testRepeticaoInvalida(array $extra, string $trecho): void
    {
        $r = UnavailabilityRules::parse($extra + ['start_date' => '2026-12-02', 'start_time' => '16:30', 'end_time' => '17:30']);
        $this->assertNull($r['data']);
        $this->assertStringContainsString($trecho, $r['error']);
    }

    public static function repeticoesInvalidas(): array
    {
        return [
            'escolher sem marcar dia'      => [['repeat' => 'custom'], 'ao menos um dia'],
            'escolher só com dias inválidos' => [['repeat' => 'custom', 'repeat_days' => ['8', '0']], 'ao menos um dia'],
            'tipo desconhecido'            => [['repeat' => 'mensal'], 'Tipo de repetição'],
            'com data de fim diferente'    => [['repeat' => 'weekdays', 'end_date' => '2026-12-03'], 'único período'],
            'data final inválida'          => [['repeat' => 'weekdays', 'repeat_until' => 'amanhã'], 'Data final da repetição'],
            'termina antes de começar'     => [['repeat' => 'weekdays', 'repeat_until' => '2026-12-01'], 'não pode terminar antes'],
        ];
    }

    public function testDataFimIgualAoInicioEhAceitaNaRepeticao(): void
    {
        $r = UnavailabilityRules::parse(['start_date' => '2026-12-02', 'end_date' => '2026-12-02', 'start_time' => '16:30', 'end_time' => '17:30', 'repeat' => 'weekdays']);
        $this->assertNull($r['error']);
    }

    // ---- repetição: rótulos e ocorrências ----

    public function testRotuloDaRepeticao(): void
    {
        $this->assertSame('', UnavailabilityRules::repeatLabel(null));
        $this->assertSame('', UnavailabilityRules::repeatLabel(''));
        $this->assertSame('todo dia', UnavailabilityRules::repeatLabel('1,2,3,4,5,6,7'));
        $this->assertSame('seg a sex', UnavailabilityRules::repeatLabel('1,2,3,4,5'));
        $this->assertSame('sáb e dom', UnavailabilityRules::repeatLabel('6,7'));
        $this->assertSame('seg, qua e sex', UnavailabilityRules::repeatLabel('5,1,3'));
        $this->assertSame('seg e qua', UnavailabilityRules::repeatLabel('1,3'));
        $this->assertSame('toda sex', UnavailabilityRules::repeatLabel('5'));
        $this->assertSame('todo sáb', UnavailabilityRules::repeatLabel('6'));
        $this->assertSame([1, 3, 5], UnavailabilityRules::repeatDaysList('5, 1,3,3,9'));
    }

    private function fisio(array $over = []): array
    {
        // Quarta 02/12/2026, 16:30–17:30, de segunda a sexta.
        return $this->row(array_merge([
            'id' => 7, 'reason' => 'Fisioterapia',
            'start_at' => '2026-12-02 16:30:00', 'end_at' => '2026-12-02 17:30:00',
            'repeat_days' => '1,2,3,4,5', 'repeat_until' => null,
        ], $over));
    }

    private function days(array $occ): array
    {
        return array_map(fn($o) => substr($o['start_at'], 0, 10), $occ);
    }

    public function testOcorrenciasSoNosDiasUteisEComecamNaDataDeInicio(): void
    {
        $occ = UnavailabilityRules::occurrences($this->fisio(), '2026-11-30 00:00:00', '2026-12-13 23:59:59');
        // Seg 30/11 e ter 01/12 vêm antes do início (02/12); sáb 05 e dom 06, sáb 12 e dom 13 não são dias úteis.
        $this->assertSame(['2026-12-02', '2026-12-03', '2026-12-04', '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'], $this->days($occ));
        $this->assertSame('2026-12-07 16:30:00', $occ[3]['start_at']);
        $this->assertSame('2026-12-07 17:30:00', $occ[3]['end_at']);
    }

    public function testOcorrenciasParamNaDataFinal(): void
    {
        $occ = UnavailabilityRules::occurrences($this->fisio(['repeat_until' => '2026-12-08']), '2026-12-01 00:00:00', '2026-12-31 23:59:59');
        $this->assertSame(['2026-12-02', '2026-12-03', '2026-12-04', '2026-12-07', '2026-12-08'], $this->days($occ), 'inclui o último dia');
    }

    public function testOcorrenciasEmDiasEscolhidosETodoDia(): void
    {
        $seg_qua_sex = UnavailabilityRules::occurrences($this->fisio(['repeat_days' => '1,3,5']), '2026-12-07 00:00:00', '2026-12-13 23:59:59');
        $this->assertSame(['2026-12-07', '2026-12-09', '2026-12-11'], $this->days($seg_qua_sex));
        $todoDia = UnavailabilityRules::occurrences($this->fisio(['repeat_days' => '1,2,3,4,5,6,7']), '2026-12-07 00:00:00', '2026-12-13 23:59:59');
        $this->assertCount(7, $todoDia);
    }

    public function testOcorrenciaDeDiaInteiroOcupaODiaTodo(): void
    {
        $row = $this->fisio(['all_day' => 1, 'start_at' => '2026-12-04 00:00:00', 'end_at' => '2026-12-04 23:59:59', 'repeat_days' => '5']);
        $occ = UnavailabilityRules::occurrences($row, '2026-12-01 00:00:00', '2026-12-31 23:59:59');
        $this->assertSame(['2026-12-04', '2026-12-11', '2026-12-18', '2026-12-25'], $this->days($occ));
        $this->assertSame('2026-12-11 00:00:00', $occ[1]['start_at']);
        $this->assertSame('2026-12-11 23:59:59', $occ[1]['end_at']);
    }

    public function testOcorrenciaSoContaSeTocarAFaixaDeHorario(): void
    {
        // Faixa que começa depois do fim da ocorrência do dia (17:30) não pega esse dia.
        $occ = UnavailabilityRules::occurrences($this->fisio(), '2026-12-07 17:31:00', '2026-12-08 08:00:00');
        $this->assertSame([], $occ);
        // Faixa no meio da ocorrência pega.
        $occ = UnavailabilityRules::occurrences($this->fisio(), '2026-12-07 17:00:00', '2026-12-07 18:00:00');
        $this->assertSame(['2026-12-07'], $this->days($occ));
    }

    public function testSemRepeticaoAsOcorrenciasSaoOProprioRegistro(): void
    {
        $row = $this->row();
        $this->assertSame([['start_at' => '2026-12-02 16:30:00', 'end_at' => '2026-12-02 20:00:00']],
            UnavailabilityRules::occurrences($row, '2026-12-02 00:00:00', '2026-12-02 23:59:59'));
        $this->assertSame([], UnavailabilityRules::occurrences($row, '2026-12-03 00:00:00', '2026-12-03 23:59:59'));
    }

    public function testRepeticaoSemFimNaoTravaComFaixaGrande(): void
    {
        // Uma faixa de 10 anos não pode percorrer tudo: o teto de dias protege a tela.
        $occ = UnavailabilityRules::occurrences($this->fisio(['repeat_days' => '1,2,3,4,5,6,7']), '2026-12-01 00:00:00', '2036-12-01 00:00:00');
        $this->assertLessThanOrEqual(UnavailabilityRules::EXPAND_MAX_DAYS, count($occ));
        $this->assertGreaterThan(300, count($occ));
    }

    // ---- repetição: mural e evento ----

    public function testMuralMostraQuemRepeteUmaVezSoPelaOcorrenciaDeAgora(): void
    {
        // Quarta 17:00 está dentro de 16:30–17:30.
        $items = UnavailabilityRules::boardItems([$this->fisio()], '2026-12-02 17:00:00');
        $this->assertCount(1, $items, 'uma linha só, não uma por dia');
        $this->assertSame(7, $items[0]['id']);
        $this->assertTrue($items[0]['is_now']);
        $this->assertSame('Hoje', $items[0]['day_label']);
        $this->assertSame('16:30–17:30', $items[0]['range_label']);
        $this->assertSame('seg a sex', $items[0]['repeat_label']);
    }

    public function testMuralDepoisDoHorarioMostraAProximaOcorrencia(): void
    {
        // Quarta 18:00: a de hoje acabou; a próxima é quinta.
        $items = UnavailabilityRules::boardItems([$this->fisio()], '2026-12-02 18:00:00');
        $this->assertFalse($items[0]['is_now']);
        $this->assertSame('Amanhã', $items[0]['day_label']);
        // Sexta 18:00: pula o fim de semana e cai na segunda.
        $items = UnavailabilityRules::boardItems([$this->fisio()], '2026-12-04 18:00:00');
        $this->assertSame('seg 07/12', $items[0]['day_label']);
        // Sábado: segunda.
        $items = UnavailabilityRules::boardItems([$this->fisio()], '2026-12-05 10:00:00');
        $this->assertSame('seg 07/12', $items[0]['day_label']);
    }

    public function testMuralEscondeRepeticaoQueJaAcabouOuQueAindaNaoComecou(): void
    {
        $this->assertSame([], UnavailabilityRules::boardItems([$this->fisio(['repeat_until' => '2026-12-01'])], '2026-12-02 10:00:00'));
        $this->assertSame([], UnavailabilityRules::boardItems([$this->fisio(['start_at' => '2026-12-20 16:30:00', 'end_at' => '2026-12-20 17:30:00'])], '2026-12-02 10:00:00'),
            'começa depois da janela de 7 dias');
        // Só aos sábados e domingos: na quarta 10:00 a janela de 7 dias ainda pega o sábado.
        $items = UnavailabilityRules::boardItems([$this->fisio(['repeat_days' => '6,7', 'start_at' => '2026-11-01 16:30:00', 'end_at' => '2026-11-01 17:30:00'])], '2026-12-02 10:00:00');
        $this->assertSame('sáb 05/12', $items[0]['day_label']);
    }

    public function testEventoDeUmaOcorrenciaTemOHorarioDoDiaEOsDadosDaSerie(): void
    {
        $occ = ['start_at' => '2026-12-09 16:30:00', 'end_at' => '2026-12-09 17:30:00'];
        $ev = UnavailabilityRules::toEvent($this->fisio(['repeat_until' => '2026-12-31']), true, $occ);
        $this->assertSame(7, $ev['id']);
        $this->assertSame('2026-12-09 16:30:00', $ev['start_at']);
        $this->assertSame('2026-12-02 16:30:00', $ev['raw_start_at']);
        $this->assertTrue($ev['is_recurring']);
        $this->assertSame('1,2,3,4,5', $ev['repeat_days']);
        $this->assertSame('2026-12-31', $ev['repeat_until']);
        $this->assertSame('seg a sex', $ev['repeat_label']);
        $this->assertSame('16:30–17:30', $ev['range_label']);

        $simple = UnavailabilityRules::toEvent($this->row(), true);
        $this->assertFalse($simple['is_recurring']);
        $this->assertSame('', $simple['repeat_label']);
        $this->assertSame($simple['start_at'], $simple['raw_start_at']);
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
