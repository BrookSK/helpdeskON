<?php

use PHPUnit\Framework\TestCase;

/**
 * Grupos de leads da sequência de WhatsApp (sem sobreposição) e previsão da fila.
 */
class SequenceBucketsTest extends TestCase
{
    private function row(array $over = []): array
    {
        return $over + [
            'status' => 'active', 'stop_reason' => null, 'has_phone' => true,
            'wa_done' => false, 'wa_failed' => false, 'wa_retry' => false, 'wa_skipped_nophone' => false, 'phone_status' => null,
        ];
    }

    public function testQuemRecebeuFicaEmEnviado(): void
    {
        $this->assertSame('sent', SequenceBuckets::classify($this->row(['wa_done' => true])));
        $this->assertSame('sent', SequenceBuckets::classify($this->row(['wa_done' => true, 'status' => 'finished', 'stop_reason' => 'replied', 'has_phone' => false])));
    }

    public function testComTelefoneEAtivoVaiParaAFila(): void
    {
        $this->assertSame('queued', SequenceBuckets::classify($this->row()));
    }

    public function testFalhaVenceERetentativaEhGrupoPropio(): void
    {
        $this->assertSame('problem', SequenceBuckets::classify($this->row(['wa_failed' => true, 'wa_retry' => true])));
        $this->assertSame('retrying', SequenceBuckets::classify($this->row(['wa_retry' => true])));
    }

    public function testSemTelefone(): void
    {
        $this->assertSame('no_phone', SequenceBuckets::classify($this->row(['has_phone' => false])));
        $this->assertSame('phone_waiting', SequenceBuckets::classify($this->row(['has_phone' => false, 'phone_status' => 'pending'])));
        $this->assertSame('no_phone', SequenceBuckets::classify($this->row(['has_phone' => false, 'phone_status' => 'received'])));
        $this->assertSame('no_phone', SequenceBuckets::classify($this->row(['has_phone' => false, 'wa_skipped_nophone' => true, 'status' => 'finished', 'stop_reason' => 'completed'])));
    }

    public function testGanhouTelefoneDepoisDeTerSidoPulado(): void
    {
        $this->assertSame('phone_late', SequenceBuckets::classify($this->row(['wa_skipped_nophone' => true])));
        // Quem já terminou foi para "Sem resposta" e precisa ser reinscrito à mão: não entra em "refazer".
        $this->assertSame('stopped', SequenceBuckets::classify($this->row(['wa_skipped_nophone' => true, 'status' => 'finished', 'stop_reason' => 'completed'])));
        $this->assertFalse(SequenceBuckets::canRequeueStatus('finished', 'completed'));
        $this->assertFalse(SequenceBuckets::canRequeueStatus('stopped', null));
        $this->assertTrue(SequenceBuckets::canRequeueStatus('active', null));
    }

    public function testQuemSaiuAntesFicaParado(): void
    {
        foreach ([['finished', 'replied'], ['finished', 'unsubscribed'], ['stopped', 'manual'], ['paused', null], ['failed', 'error']] as [$st, $why]) {
            $this->assertSame('stopped', SequenceBuckets::classify($this->row(['status' => $st, 'stop_reason' => $why])), "$st/$why");
        }
    }

    public function testTodoLeadCaiEmUmGrupoConhecido(): void
    {
        $flags = [true, false];
        $statuses = ['active', 'paused', 'finished', 'stopped', 'failed'];
        foreach ($statuses as $st) foreach ($flags as $phone) foreach ($flags as $done) foreach ($flags as $fail) foreach ($flags as $retry) foreach ($flags as $skip) foreach ([null, 'pending', 'received'] as $ps) {
            $b = SequenceBuckets::classify($this->row([
                'status' => $st, 'has_phone' => $phone, 'wa_done' => $done, 'wa_failed' => $fail, 'wa_retry' => $retry, 'wa_skipped_nophone' => $skip, 'phone_status' => $ps,
            ]));
            $this->assertContains($b, SequenceBuckets::ORDER);
        }
    }

    public function testToDosOsGruposTemNomeEExplicacao(): void
    {
        foreach (SequenceBuckets::ORDER as $b) {
            $this->assertNotSame('', SequenceBuckets::LABELS[$b] ?? '', $b);
            $this->assertGreaterThan(30, mb_strlen(SequenceBuckets::HELP[$b] ?? ''), $b);
        }
    }

    public function testMotivoDeSaida(): void
    {
        $this->assertSame('Respondeu antes do WhatsApp', SequenceBuckets::stopReasonLabel('finished', 'replied'));
        $this->assertStringContainsString('Sem resposta', SequenceBuckets::stopReasonLabel('finished', 'completed'));
        $this->assertSame('Pausado', SequenceBuckets::stopReasonLabel('paused', null));
    }

    public function testPrevisaoDaFila(): void
    {
        $f = SequenceBuckets::forecast(43, ['window_start' => '09:00:00', 'window_end' => '18:00:00', 'gap_min' => 2, 'gap_max' => 10, 'daily_limit' => 100]);
        $this->assertSame(10, $f['per_hour']);
        $this->assertSame(90, $f['per_day']);
        $this->assertSame(1, $f['days']);
        $this->assertSame(4.3, $f['hours']);

        $f = SequenceBuckets::forecast(300, ['window_start' => '09:00:00', 'window_end' => '18:00:00', 'gap_min' => 2, 'gap_max' => 10, 'daily_limit' => 50]);
        $this->assertSame(50, $f['per_day'], 'o limite diário manda');
        $this->assertSame(6, $f['days']);

        $this->assertNull(SequenceBuckets::forecast(0, ['window_start' => '09:00:00', 'window_end' => '18:00:00']));
        $this->assertNull(SequenceBuckets::forecast(10, ['window_start' => '18:00:00', 'window_end' => '09:00:00']), 'janela inválida');
        $this->assertNull(SequenceBuckets::forecast(10, []));
    }
}
