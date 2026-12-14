<?php

use PHPUnit\Framework\TestCase;

/** Métricas Sociais: período, variação, soma dos dashboards e série diária. */
final class SocialMetricsRulesTest extends TestCase
{
    public function testPadraoSaoOsUltimos7Dias(): void
    {
        $p = SocialMetricsRules::period(null, null, null, '2026-12-13');
        $this->assertSame('2026-12-07', $p['from']);
        $this->assertSame('2026-12-13', $p['to']);
        $this->assertSame(7, $p['days']);
        $this->assertSame(7, $p['preset']);
        $this->assertSame('2026-11-30', $p['prevFrom']);
        $this->assertSame('2026-12-06', $p['prevTo']);
    }

    public function testAtalhoEPeriodoPersonalizado(): void
    {
        $p = SocialMetricsRules::period('2026-01-01', '2026-01-31', 30, '2026-12-13');
        $this->assertSame('2026-11-14', $p['from'], 'o atalho vale mais que as datas');

        $p = SocialMetricsRules::period('2026-03-10', '2026-03-01', null, '2026-12-13');
        $this->assertSame(['2026-03-01', '2026-03-10', 10, null], [$p['from'], $p['to'], $p['days'], $p['preset']]);
        $this->assertSame(['2026-02-19', '2026-02-28'], [$p['prevFrom'], $p['prevTo']]);

        // Fim no futuro vira hoje; atalho inválido cai no personalizado.
        $p = SocialMetricsRules::period('2026-12-10', '2027-01-10', 45, '2026-12-13');
        $this->assertSame(['2026-12-10', '2026-12-13'], [$p['from'], $p['to']]);
    }

    public function testPeriodoLimitadoA366Dias(): void
    {
        $p = SocialMetricsRules::period('2024-01-01', '2026-12-13', null, '2026-12-13');
        $this->assertTrue($p['clamped']);
        $this->assertSame(366, $p['days']);
        $this->assertSame('2025-12-13', $p['from']);
    }

    public function testVariacao(): void
    {
        $this->assertSame(25.0, SocialMetricsRules::delta(125, 100));
        $this->assertSame(-50.0, SocialMetricsRules::delta(50, 100));
        $this->assertNull(SocialMetricsRules::delta(10, 0));
        $this->assertNull(SocialMetricsRules::delta(null, 10));
    }

    public function testSomaDosDashboards(): void
    {
        $sum = SocialMetricsRules::sumTotals([
            ['impressions' => 1000, 'reach' => 800, 'likes' => 50, 'comments' => 5, 'shares' => 2, 'saves' => 3, 'engagementRate' => 6.0],
            ['impressions' => 3000, 'reach' => 2000, 'likes' => 100, 'comments' => 10, 'shares' => null, 'saves' => null, 'engagementRate' => 2.0],
        ]);
        $this->assertSame(4000.0, $sum['impressions']);
        $this->assertSame(2.0 + 3.0, $sum['shares'] + $sum['saves']);
        $this->assertSame(170.0, $sum['interactions']);
        $this->assertSame(3.0, $sum['engagementRate'], 'média ponderada pelas impressões');
        $this->assertNull($sum['clicks']);

        $one = SocialMetricsRules::sumTotals([['reach' => 10, 'engagementRate' => 4.5]]);
        $this->assertSame(4.5, $one['engagementRate']);
        $this->assertNull($one['interactions']);
    }

    public function testSerieDiariaPreencheDiasESoma(): void
    {
        $daily = SocialMetricsRules::mergeDaily([
            [['date' => '2026-12-01', 'reach' => 10, 'engagement' => 2], ['date' => '2026-12-03', 'reach' => 5]],
            [['date' => '2026-12-01', 'reach' => 4], ['date' => '2026-11-20', 'reach' => 999]],
        ], '2026-12-01', '2026-12-03');
        $this->assertCount(3, $daily);
        $this->assertSame(14.0, $daily[0]['reach']);
        $this->assertSame(2.0, $daily[0]['engagement']);
        $this->assertSame(0, $daily[1]['reach']);
        $this->assertSame('vs. 7 dias anteriores', SocialMetricsRules::compareLabel(7));
    }
}
