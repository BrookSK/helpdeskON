<?php

use PHPUnit\Framework\TestCase;

/**
 * Conta de WhatsApp da conversa do lead: quando a sequência envia por outra
 * conta, a conversa vai junto (senão aparece na conta padrão e a resposta cai
 * numa conversa separada).
 */
class WhatsappContactBindingRulesTest extends TestCase
{
    private const JID = '5511987654321@s.whatsapp.net';

    public function testJaNaContaCertaNaoMexe(): void
    {
        $this->assertSame(WhatsappContactBindingRules::KEEP,
            WhatsappContactBindingRules::decide(3, self::JID, 3, self::JID, null, false));
    }

    public function testLeadNaContaPadraoVaiParaAContaDaSequencia(): void
    {
        $this->assertSame(WhatsappContactBindingRules::BIND,
            WhatsappContactBindingRules::decide(4, self::JID, 3, self::JID, null, false));
        $this->assertSame(WhatsappContactBindingRules::BIND,
            WhatsappContactBindingRules::decide(null, self::JID, 3, self::JID, null, false), 'sem conta');
        $this->assertSame(WhatsappContactBindingRules::BIND,
            WhatsappContactBindingRules::decide(3, 'lead_abc@s.whatsapp.net', 3, self::JID, null, false), 'mesma conta, número provisório');
    }

    public function testConversaEcoVaziaEJuntada(): void
    {
        $this->assertSame(WhatsappContactBindingRules::MERGE,
            WhatsappContactBindingRules::decide(4, self::JID, 3, self::JID, 99, true));
    }

    public function testOutraConversaDeVerdadeNaoEMexida(): void
    {
        $this->assertSame(WhatsappContactBindingRules::CONFLICT,
            WhatsappContactBindingRules::decide(4, self::JID, 3, self::JID, 99, false));
    }

    public function testSemContaOuNumeroNaoMexe(): void
    {
        $this->assertSame(WhatsappContactBindingRules::KEEP, WhatsappContactBindingRules::decide(4, self::JID, 0, self::JID, null, false));
        $this->assertSame(WhatsappContactBindingRules::KEEP, WhatsappContactBindingRules::decide(4, self::JID, 3, ' ', null, false));
    }

    public function testNumeroDaConversaJuntadaFicaLivre(): void
    {
        $m = WhatsappContactBindingRules::mergedJid(99, self::JID);
        $this->assertNotSame(self::JID, $m);
        $this->assertStringStartsWith('merged_99_', $m);
    }
}
