<?php

use PHPUnit\Framework\TestCase;

/**
 * Caixa de Entrada: quantos e-mails das sequências ainda saem até o fim do
 * dia, respeitando o horário de envio e o limite diário de cada sequência.
 */
class EmailScheduleRulesTest extends TestCase
{
    public function testSomaOQueSaiHojeEOQueFicaParaDepois(): void
    {
        $r = EmailScheduleRules::summarize([
            ['id' => 1, 'name' => 'Seq A', 'pending' => 12, 'daily_limit' => 100, 'sent_today' => 20, 'window_open_today' => true],
            ['id' => 2, 'name' => 'Seq B', 'pending' => 30, 'daily_limit' => 50, 'sent_today' => 40, 'window_open_today' => true],
            ['id' => 3, 'name' => 'Seq C', 'pending' => 5, 'daily_limit' => 100, 'sent_today' => 0, 'window_open_today' => false],
            ['id' => 4, 'name' => 'Seq D', 'pending' => 0, 'daily_limit' => 100, 'sent_today' => 0, 'window_open_today' => true],
        ]);
        $this->assertSame(22, $r['today'], '12 da A + 10 da B (sobra de limite)');
        $this->assertSame(25, $r['later'], '20 da B + 5 da C');
        $this->assertCount(3, $r['sequences'], 'sequência sem pendentes não aparece');
        $byId = array_column($r['sequences'], null, 'id');
        $this->assertSame(['today' => 12, 'later' => 0, 'reason' => ''], array_intersect_key($byId[1], ['today' => 0, 'later' => 0, 'reason' => 0]));
        $this->assertSame('limite diário da sequência', $byId[2]['reason']);
        $this->assertSame(0, $byId[3]['today']);
        $this->assertSame('fora do horário de envio hoje', $byId[3]['reason']);
        $this->assertSame(1, $r['sequences'][0]['id'], 'mais e-mails hoje primeiro');
    }

    public function testLimiteJaEstouradoNaoMandaNada(): void
    {
        $r = EmailScheduleRules::summarize([['id' => 1, 'name' => 'A', 'pending' => 3, 'daily_limit' => 10, 'sent_today' => 15, 'window_open_today' => true]]);
        $this->assertSame(0, $r['today']);
        $this->assertSame(3, $r['later']);
    }

    public function testRitmoDeEnvioLimitaOQueSaiHoje(): void
    {
        // 30 min de janela com 8 a cada 10 min = 32; limite diário sobraria 100.
        $r = EmailScheduleRules::summarize([['id' => 1, 'name' => 'A', 'pending' => 100, 'daily_limit' => 100, 'sent_today' => 0, 'window_open_today' => true, 'pacing_capacity' => 32]]);
        $this->assertSame(32, $r['today']);
        $this->assertSame(68, $r['later']);
        $this->assertSame('ritmo de envio da sequência', $r['sequences'][0]['reason']);
        // Sem ritmo (null): só o limite diário conta, como antes.
        $r = EmailScheduleRules::summarize([['id' => 1, 'name' => 'A', 'pending' => 100, 'daily_limit' => 50, 'sent_today' => 0, 'window_open_today' => true, 'pacing_capacity' => null]]);
        $this->assertSame(50, $r['today']);
        $this->assertSame('limite diário da sequência', $r['sequences'][0]['reason']);
    }

    public function testVazio(): void
    {
        $this->assertSame(['today' => 0, 'later' => 0, 'sequences' => []], EmailScheduleRules::summarize([]));
    }

    public function testJanelaAbreHoje(): void
    {
        $now = strtotime('2026-11-25 19:00:00');
        $this->assertTrue(EmailScheduleRules::windowOpenToday(strtotime('2026-11-25 19:00:00'), $now));
        $this->assertFalse(EmailScheduleRules::windowOpenToday(strtotime('2026-11-26 08:00:00'), $now), 'janela já fechou: só amanhã');
        // Com a regra de janela real: depois das 18h a sequência 08–18 só volta amanhã
        $next = SequenceWindowRules::nextSendTime('08:00:00', '18:00:00', null, false, $now);
        $this->assertFalse(EmailScheduleRules::windowOpenToday($next, $now));
        $morning = strtotime('2026-11-25 07:00:00');
        $this->assertTrue(EmailScheduleRules::windowOpenToday(SequenceWindowRules::nextSendTime('08:00:00', '18:00:00', null, false, $morning), $morning));
    }
}
