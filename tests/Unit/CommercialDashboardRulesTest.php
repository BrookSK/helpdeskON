<?php

use PHPUnit\Framework\TestCase;

/**
 * Dashboard Comercial: quem aparece no comparativo e atalhos de período.
 */
class CommercialDashboardRulesTest extends TestCase
{
    private function rows(): array
    {
        return [
            ['user_id' => 28, 'user_name' => 'Evelyn'],
            ['user_id' => 1, 'user_name' => 'Admin'],
            ['user_id' => 11, 'user_name' => 'Campagna'],
            ['user_id' => 24, 'user_name' => 'Amanda'],
        ];
    }

    private function roles(): array
    {
        return [28 => 'comercial', 1 => 'super_admin', 11 => 'super_admin', 24 => 'marketing'];
    }

    public function testPadraoMostraSoAEquipeComercial(): void
    {
        $out = CommercialDashboardRules::visibleRows($this->rows(), $this->roles());
        $this->assertSame([28, 24], array_column($out, 'user_id'));
    }

    public function testAdministradoresEntramQuandoPedido(): void
    {
        $out = CommercialDashboardRules::visibleRows($this->rows(), $this->roles(), null, true);
        $this->assertCount(4, $out);
    }

    public function testPessoaEscolhidaNoFiltroApareceMesmoSendoAdmin(): void
    {
        $out = CommercialDashboardRules::visibleRows($this->rows(), $this->roles(), 11);
        $this->assertSame([11], array_column($out, 'user_id'));
    }

    public function testUsuarioSemPapelConhecidoNaoApareceNoPadrao(): void
    {
        $out = CommercialDashboardRules::visibleRows([['user_id' => 99]], []);
        $this->assertSame([], $out);
    }

    public function testIdsVisiveisAlimentamOGrafico(): void
    {
        $out = CommercialDashboardRules::visibleRows($this->rows(), $this->roles());
        $this->assertSame([28, 24], CommercialDashboardRules::visibleUserIds($out));
    }

    public function testPapeis(): void
    {
        $this->assertTrue(CommercialDashboardRules::isCommercialRole('comercial'));
        $this->assertTrue(CommercialDashboardRules::isCommercialRole('marketing'));
        $this->assertFalse(CommercialDashboardRules::isCommercialRole('super_admin'));
        $this->assertFalse(CommercialDashboardRules::isCommercialRole(null));
    }

    public function testAtalhosDePeriodo(): void
    {
        $p = CommercialDashboardRules::periodPresets('2026-12-15');
        $this->assertSame(['2026-12-01', '2026-12-31'], $p['Mês atual']);
        $this->assertSame(['2026-11-01', '2026-11-30'], $p['Mês passado']);
        $this->assertSame(['2026-11-16', '2026-12-15'], $p['Últimos 30 dias']);
        $this->assertSame(['2000-01-01', '2026-12-15'], $p['Todo o período']);
    }
}
