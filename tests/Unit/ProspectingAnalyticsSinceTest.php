<?php

use PHPUnit\Framework\TestCase;

/**
 * Prospecção automática: "últimos N dias" conta N dias corridos com hoje,
 * igual ao Dashboard CRM ("Últimos 30 dias" = hoje-29 até hoje).
 */
class ProspectingAnalyticsSinceTest extends TestCase
{
    public function testTrintaDiasComecaVinteENoveDiasAtras(): void
    {
        $now = strtotime('2031-06-30 15:00:00');
        $this->assertSame('2031-06-01 00:00:00', ProspectingAnalytics::since(30, $now));
    }

    public function testMesmoInicioDoPeriodoDoDashboardCrm(): void
    {
        $now = strtotime('2031-06-30 15:00:00');
        $crm = EmailReportRules::period(['period' => '30d'], $now);
        $this->assertSame($crm['start'] . ' 00:00:00', ProspectingAnalytics::since(30, $now));
        $crm7 = EmailReportRules::period(['period' => '7d'], $now);
        $this->assertSame($crm7['start'] . ' 00:00:00', ProspectingAnalytics::since(7, $now));
    }

    public function testUmDiaEHoje(): void
    {
        $now = strtotime('2031-06-30 15:00:00');
        $this->assertSame('2031-06-30 00:00:00', ProspectingAnalytics::since(1, $now));
        $this->assertSame('2031-06-30 00:00:00', ProspectingAnalytics::since(0, $now), 'valor inválido vira 1 dia');
    }
}
