<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use ImapDateRules;

/**
 * Data das mensagens IMAP: comentário entre parênteses não pode virar data 0
 * ("31/12 21:00" na Caixa de entrada).
 */
final class ImapDateRulesTest extends TestCase
{
    private string $tz;

    protected function setUp(): void
    {
        $this->tz = date_default_timezone_get();
        date_default_timezone_set('America/Sao_Paulo');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->tz);
    }

    public function testDataComum(): void
    {
        $this->assertSame('2026-12-10 12:53:01', ImapDateRules::toSql('Thu, 10 Dec 2026 12:53:01 -0300'));
        $this->assertSame('2026-12-10 12:53:01', ImapDateRules::toSql('Thu, 10 Dec 2026 15:53:01 +0000 (UTC)'));
    }

    public function testComentarioQueOStrtotimeNaoLe(): void
    {
        $this->assertSame('2026-12-10 12:53:01', ImapDateRules::toSql('Thu, 10 Dec 2026 15:53:01 +0000 (GMT+00:00)'));
        $this->assertSame('2026-12-10 12:53:01', ImapDateRules::toSql('Thu, 10 Dec 2026 12:53:01 -0300 (-03)'));
        $this->assertSame('2026-12-10 12:53:01', ImapDateRules::toSql('Thu, 10 Dec 2026 12:53:01 -0300 (Hora oficial do Brasil)'));
    }

    public function testSemDataLegivelUsaAChegadaNoServidor(): void
    {
        $udate = mktime(8, 30, 0, 12, 11, 2026);
        $this->assertSame('2026-12-11 08:30:00', ImapDateRules::toSql('lixo', $udate));
        $this->assertSame('2026-12-11 08:30:00', ImapDateRules::toSql(null, $udate));
        $this->assertNull(ImapDateRules::toSql('lixo'));
        $this->assertNull(ImapDateRules::toSql(''));
    }
}
