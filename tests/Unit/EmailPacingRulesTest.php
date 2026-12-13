<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use EmailPacingRules;

/**
 * Ritmo de envio dos e-mails das sequências: no máximo N a cada M minutos por
 * conta (janela deslizante). Padrão 8 a cada 10.
 */
final class EmailPacingRulesTest extends TestCase
{
    public function testPadraoELimites(): void
    {
        $this->assertSame([8, 10], EmailPacingRules::normalize(null, null));
        $this->assertSame([8, 10], EmailPacingRules::normalize('', ' '));
        $this->assertSame([8, 15], EmailPacingRules::normalize('8', '15'));
        $this->assertSame([500, 240], EmailPacingRules::normalize(9999, 9999));
        $this->assertSame([0, 0], EmailPacingRules::normalize(-3, -1));
    }

    public function testZeroDesliga(): void
    {
        $this->assertFalse(EmailPacingRules::isEnabled(0, 10));
        $this->assertFalse(EmailPacingRules::isEnabled(8, 0));
        $this->assertTrue(EmailPacingRules::isEnabled(8, 10));
        $this->assertSame(0, EmailPacingRules::nextAllowedTs(array_fill(0, 50, 1000), 0, 10, 1000));
    }

    public function testMenosQueOLotePodeEnviar(): void
    {
        $now = 100000;
        $sent = array_map(fn($i) => $now - $i * 10, range(1, 7)); // 7 envios agora há pouco
        $this->assertSame(0, EmailPacingRules::nextAllowedTs($sent, 8, 10, $now));
    }

    public function testLoteCheioEsperaOMaisAntigoDoLoteSairDaJanela(): void
    {
        $now = 100000;
        // 8 envios: o mais antigo há 120 s, o mais novo há 10 s
        $sent = [$now - 120, $now - 100, $now - 80, $now - 60, $now - 50, $now - 40, $now - 20, $now - 10];
        $this->assertSame($now - 120 + 600, EmailPacingRules::nextAllowedTs($sent, 8, 10, $now));
    }

    public function testEnviosForaDaJanelaNaoContam(): void
    {
        $now = 100000;
        $sent = array_fill(0, 8, $now - 601); // todos há mais de 10 min
        $this->assertSame(0, EmailPacingRules::nextAllowedTs($sent, 8, 10, $now));
    }

    public function testCapacidadeNoTempoRestante(): void
    {
        $this->assertSame(32, EmailPacingRules::capacity(30 * 60, 8, 10)); // lotes em 0, 10, 20, 30 min
        $this->assertSame(8, EmailPacingRules::capacity(5 * 60, 8, 10));
        $this->assertSame(0, EmailPacingRules::capacity(0, 8, 10));
        $this->assertNull(EmailPacingRules::capacity(3600, 0, 10));
    }

    public function testTextoDoHistorico(): void
    {
        $now = mktime(9, 0, 0, 12, 10, 2026);
        $txt = EmailPacingRules::waitLabel($now + 300, $now, 8, 10);
        $this->assertStringContainsString('8 a cada 10 min', $txt);
        $this->assertStringContainsString('09:05', $txt);
        $this->assertStringContainsString('em 5 min', $txt);
    }
}
