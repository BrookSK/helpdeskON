<?php

use PHPUnit\Framework\TestCase;

/**
 * Números de WhatsApp do Dashboard CRM.
 */
class WhatsappReportRulesTest extends TestCase
{
    public function testTotaisETaxaDeResposta(): void
    {
        $t = WhatsappReportRules::totals(['seq_sent' => 5, 'team_sent' => 1, 'reached' => 5, 'replied' => 2, 'received' => 3, 'failed' => 1], 11);
        $this->assertSame(6, $t['sent']);
        $this->assertSame(5, $t['seq_sent']);
        $this->assertSame(1, $t['team_sent']);
        $this->assertSame(40.0, $t['reply_rate']);
        $this->assertSame(3, $t['received']);
        $this->assertSame(1, $t['failed']);
        $this->assertSame(11, $t['emails_sent']);
        $this->assertSame(17, $t['all_sent'], 'e-mails + WhatsApp');
    }

    public function testSemEnviosNaoDivide(): void
    {
        $t = WhatsappReportRules::totals([]);
        $this->assertSame(0, $t['sent']);
        $this->assertSame(0.0, $t['reply_rate']);
        $this->assertSame(0, $t['all_sent']);
    }

    public function testTaxaNuncaPassaDe100(): void
    {
        $t = WhatsappReportRules::totals(['reached' => 2, 'replied' => 5]);
        $this->assertSame(2, $t['replied']);
        $this->assertSame(100.0, $t['reply_rate']);
    }

    public function testValoresNegativosOuTextoViramZero(): void
    {
        $t = WhatsappReportRules::totals(['seq_sent' => -3, 'team_sent' => '2'], -5);
        $this->assertSame(2, $t['sent']);
        $this->assertSame(0, $t['emails_sent']);
    }
}
