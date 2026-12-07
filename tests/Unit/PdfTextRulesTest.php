<?php

use PHPUnit\Framework\TestCase;

/**
 * Texto do PDF da proposta: só caracteres que a fonte Poppins desenha.
 * Texto vindo da reunião (IA/transcrição) trazia emoji, setas e tabulação.
 */
class PdfTextRulesTest extends TestCase
{
    public function testTextoComumFicaIgual(): void
    {
        $txt = "Implantação White Label — R$ 7.200 (50% na assinatura)\nPrazo: 30 dias • “ok”";
        $this->assertSame($txt, PdfTextRules::clean($txt));
        $this->assertSame('', PdfTextRules::clean(''));
    }

    public function testEmojiSetaETabulacaoDaMinuta(): void
    {
        $this->assertSame('Reunião -> próximos passos ok', PdfTextRules::clean("Reunião ✅ → próximos passos 🚀\tok"));
        $this->assertSame('Melhorar a integração do WhatsApp', PdfTextRules::clean("Melhorar a integração do WhatsApp 📱"));
        $this->assertSame('• Ajustes no CRM', PdfTextRules::clean('● Ajustes no CRM'));
    }

    public function testEspacosEspeciaisEInvisiveis(): void
    {
        // espaço fino, espaço estreito sem quebra, zero-width e BOM
        $this->assertSame('10 horas de ajuste', PdfTextRules::clean("10\u{2009}horas\u{202F}de\u{200B} ajuste\u{FEFF}"));
        $this->assertSame('pré-venda', PdfTextRules::clean("pré\u{2011}venda"));
    }

    public function testQuebraDeLinhaSeMantem(): void
    {
        $this->assertSame("Necessidades do cliente:\n- CRM\n- WhatsApp", PdfTextRules::clean("Necessidades do cliente:\r\n- CRM\r\n- WhatsApp"));
    }

    public function testCoberturaDaFonte(): void
    {
        $this->assertTrue(PdfTextRules::supported(ord('A')));
        $this->assertTrue(PdfTextRules::supported(0x00E7)); // ç
        $this->assertTrue(PdfTextRules::supported(0x2022)); // •
        $this->assertTrue(PdfTextRules::supported(0x20AC)); // €
        $this->assertFalse(PdfTextRules::supported(0x2192)); // →
        $this->assertFalse(PdfTextRules::supported(0x1F680)); // 🚀
        $this->assertFalse(PdfTextRules::supported(0x09)); // tabulação
    }
}
