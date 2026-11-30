<?php

use PHPUnit\Framework\TestCase;

/**
 * Bloco de WhatsApp com lead da prospecção automática ainda sem telefone:
 * espera o telefone pedido à Apollo (chega por webhook), por até 24h.
 */
class SequencePhoneWaitRulesTest extends TestCase
{
    public function testComTelefoneEnvia(): void
    {
        $now = time();
        $this->assertSame(SequencePhoneWaitRules::SEND, SequencePhoneWaitRules::decide(true, true, null, $now));
        $this->assertSame(SequencePhoneWaitRules::SEND, SequencePhoneWaitRules::decide(true, false, $now - 999999, $now));
    }

    public function testTelefoneACaminhoEspera(): void
    {
        $now = strtotime('2026-11-25 10:00:00');
        $this->assertSame(SequencePhoneWaitRules::WAIT, SequencePhoneWaitRules::decide(false, true, null, $now), 'começou a esperar agora');
        $this->assertSame(SequencePhoneWaitRules::WAIT, SequencePhoneWaitRules::decide(false, true, $now - 23 * 3600, $now));
        $this->assertSame($now + 600, SequencePhoneWaitRules::nextCheckTs($now), 'confere de novo em 10 min');
    }

    public function testDesisteDepoisDe24h(): void
    {
        $now = strtotime('2026-11-25 10:00:00');
        $this->assertSame(SequencePhoneWaitRules::SKIP, SequencePhoneWaitRules::decide(false, true, $now - 24 * 3600, $now));
    }

    public function testSemTelefoneESemPedidoPula(): void
    {
        $this->assertSame(SequencePhoneWaitRules::SKIP, SequencePhoneWaitRules::decide(false, false, null, time()));
    }

    public function testTextosDoHistorico(): void
    {
        $this->assertStringContainsString('Apollo', SequencePhoneWaitRules::waitLabel());
        $this->assertStringContainsString('24h', SequencePhoneWaitRules::skipLabel(SequencePhoneWaitRules::REASON_TIMEOUT));
        $this->assertStringContainsString('não encontrou', SequencePhoneWaitRules::skipLabel(SequencePhoneWaitRules::REASON_NOT_FOUND));
        $this->assertStringContainsString('Revelar telefone', SequencePhoneWaitRules::skipLabel(SequencePhoneWaitRules::REASON_NOT_REQUESTED));
    }
}
