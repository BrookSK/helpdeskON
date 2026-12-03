<?php

use PHPUnit\Framework\TestCase;

/**
 * Frases do resumo de andamento da sequência (sem banco).
 */
class SequenceStatsTextTest extends TestCase
{
    private function stats(array $over = []): array
    {
        return $over + [
            'total' => 68, 'active' => 54, 'wa_sent' => 0, 'wa_pending' => 54, 'wa_ready_now' => 0, 'wa_waiting' => 54,
            'wa_failed' => 0, 'no_phone' => 0, 'in_chat' => 0, 'replied' => 0,
            'config' => ['is_active' => 1, 'instance_status' => 'open', 'instance' => 'Comercial', 'gap_min' => 2, 'gap_max' => 10],
        ];
    }

    public function testFraseCurtaDoCartao(): void
    {
        $s = $this->stats(['wa_sent' => 40, 'wa_waiting' => 14, 'wa_failed' => 3, 'no_phone' => 2]);
        $this->assertSame('40 WhatsApps enviados · 14 esperando a vez · 3 falhas · 2 sem telefone', SequenceStats::headline($s));
        $this->assertSame('1 WhatsApp enviado', SequenceStats::headline($this->stats(['wa_sent' => 1, 'wa_waiting' => 0])));
        $this->assertSame('0 WhatsApps enviados · 5 prontos para enviar', SequenceStats::headline($this->stats(['wa_waiting' => 0, 'wa_ready_now' => 5])));
    }

    public function testDicaQuandoNadaFoiEnviado(): void
    {
        $h = SequenceStats::hints($this->stats());
        $this->assertStringContainsString('Nenhum WhatsApp foi enviado ainda', implode(' ', $h));
        $this->assertStringContainsString('de 2 a 10 min', implode(' ', $h));
    }

    public function testDicasDeSequenciaInativaEConexaoCaida(): void
    {
        $h = implode(' ', SequenceStats::hints($this->stats(['config' => ['is_active' => 0, 'instance_status' => 'close', 'instance' => 'Comercial', 'gap_min' => 2, 'gap_max' => 10]])));
        $this->assertStringContainsString('INATIVA', $h);
        $this->assertStringContainsString('desconectada', $h);
        $this->assertStringContainsString('Comercial', $h);
    }

    public function testDicaDeSemTelefoneEFalhas(): void
    {
        $h = implode(' ', SequenceStats::hints($this->stats(['wa_sent' => 10, 'no_phone' => 4, 'wa_failed' => 2])));
        $this->assertStringContainsString('4 lead(s) estão sem telefone', $h);
        $this->assertStringContainsString('2 lead(s) tiveram falha', $h);
        $this->assertStringNotContainsString('Nenhum WhatsApp foi enviado', $h);
    }

    public function testSemDicasQuandoTudoCerto(): void
    {
        $this->assertSame([], SequenceStats::hints($this->stats(['wa_sent' => 68, 'wa_waiting' => 0, 'wa_pending' => 0, 'active' => 0, 'in_chat' => 68])));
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
