<?php

use PHPUnit\Framework\TestCase;

/**
 * Frases do resumo de andamento da sequência (sem banco): título do cartão, avisos e janela de envio.
 */
class SequenceStatsTextTest extends TestCase
{
    private function stats(array $buckets = [], array $over = []): array
    {
        return $over + [
            'total' => 68, 'active' => 54,
            'buckets' => $buckets + array_fill_keys(SequenceBuckets::ORDER, 0),
            'forecast' => null,
            'config' => ['is_active' => 1, 'instance_status' => 'open', 'instance' => 'Comercial', 'gap_min' => 2, 'gap_max' => 10],
        ];
    }

    public function testFraseDoCartaoSomaTudoEmPortugues(): void
    {
        $s = $this->stats(['sent' => 23, 'queued' => 43, 'problem' => 7, 'no_phone' => 38]);
        $this->assertSame('23 já receberam o WhatsApp · 43 na fila para enviar · 38 sem telefone · 7 com problema', SequenceStats::headline($s));
        $this->assertSame('1 já recebeu o WhatsApp', SequenceStats::headline($this->stats(['sent' => 1])));
        $this->assertSame('0 já receberam o WhatsApp · 2 tentando de novo · 5 ganharam telefone depois',
            SequenceStats::headline($this->stats(['phone_late' => 5, 'retrying' => 2])));
    }

    public function testNaoUsaMaisOTermoEsperandoAVez(): void
    {
        $s = $this->stats(['sent' => 3, 'queued' => 9, 'phone_waiting' => 4]);
        $this->assertStringNotContainsString('vez', SequenceStats::headline($s));
        $this->assertStringNotContainsString('vez', implode(' ', SequenceStats::hints($s)));
        foreach (SequenceBuckets::HELP as $text) $this->assertStringNotContainsString('esperando a vez', $text);
    }

    public function testAvisoQuandoNadaFoiEnviado(): void
    {
        $h = implode(' ', SequenceStats::hints($this->stats(['queued' => 54])));
        $this->assertStringContainsString('Nenhum WhatsApp saiu ainda', $h);
    }

    public function testAvisoDeSequenciaInativaEConexaoCaida(): void
    {
        $h = implode(' ', SequenceStats::hints($this->stats(['sent' => 1], ['config' => ['is_active' => 0, 'instance_status' => 'close', 'instance' => 'Comercial']])));
        $this->assertStringContainsString('INATIVA', $h);
        $this->assertStringContainsString('desconectada', $h);
        $this->assertStringContainsString('Comercial', $h);
    }

    public function testPrevisaoDaFilaApareceNosAvisos(): void
    {
        $forecast = SequenceBuckets::forecast(43, ['window_start' => '09:00:00', 'window_end' => '18:00:00', 'gap_min' => 2, 'gap_max' => 10, 'daily_limit' => 100]);
        $h = implode(' ', SequenceStats::hints($this->stats(['sent' => 23, 'queued' => 43], ['forecast' => $forecast])));
        $this->assertStringContainsString('cerca de 10 por hora', $h);
        $this->assertStringContainsString('1 dia de envio', $h);
    }

    public function testAvisoDeQuemGanhouTelefoneDepois(): void
    {
        $h = implode(' ', SequenceStats::hints($this->stats(['sent' => 5, 'phone_late' => 6])));
        $this->assertStringContainsString('6 lead(s) ganharam telefone depois', $h);
        $this->assertStringContainsString('Enviar o WhatsApp para quem ganhou telefone depois', $h);
    }

    public function testSemAvisosQuandoTudoCerto(): void
    {
        $this->assertSame([], SequenceStats::hints($this->stats(['sent' => 68], ['active' => 0])));
    }

    public function testMotivosDeFaltaDeTelefone(): void
    {
        $this->assertSame('not_yet', SequenceStats::noPhoneReason(null)['code']);
        $this->assertSame('not_found', SequenceStats::noPhoneReason(SequencePhoneWaitRules::skipLabel(SequencePhoneWaitRules::REASON_NOT_FOUND))['code']);
        $this->assertSame('timeout', SequenceStats::noPhoneReason(SequencePhoneWaitRules::skipLabel(SequencePhoneWaitRules::REASON_TIMEOUT))['code']);
        $r = SequenceStats::noPhoneReason(SequencePhoneWaitRules::skipLabel(SequencePhoneWaitRules::REASON_NOT_REQUESTED));
        $this->assertSame('not_requested', $r['code']);
        $this->assertStringContainsString('Revelar telefone', $r['fix']);
    }

    public function testJanelaDeEnvio(): void
    {
        $this->assertSame('seg a sex, 09:00 às 18:00', SequenceStats::windowLabel(['days_of_week' => '1,2,3,4,5', 'window_start' => '09:00:00', 'window_end' => '18:00:00']));
        $this->assertSame('seg, qua, sex', SequenceStats::windowLabel(['days_of_week' => '5,1,3', 'window_start' => null, 'window_end' => null]));
        $this->assertSame('todos os dias', SequenceStats::windowLabel(['days_of_week' => '1,2,3,4,5,6,7']));
        $this->assertSame('seg a sex', SequenceStats::windowLabel(['days_of_week' => null, 'send_weekends' => 0]));
        $this->assertSame('todos os dias, 08:00 às 20:00', SequenceStats::windowLabel(['days_of_week' => '', 'send_weekends' => 1, 'window_start' => '08:00:00', 'window_end' => '20:00:00']));
    }
}
