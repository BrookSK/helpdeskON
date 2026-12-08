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

    /** Linhas com números: 2 comerciais, 1 admin e o "sem responsável" (user_id 0). */
    private function numberRows(): array
    {
        return [
            ['user_id' => 28, 'emails_sent' => 10, 'leads_captured' => 4, 'seq_enrolled' => 5, 'convertida' => 1],
            ['user_id' => 24, 'emails_sent' => 3, 'leads_captured' => 1, 'seq_enrolled' => 1],
            ['user_id' => 1, 'emails_sent' => 2, 'seq_enrolled' => 2, 'convertida' => 1],
            ['user_id' => 0, 'emails_sent' => 5, 'leads_captured' => 2, 'seq_enrolled' => 2],
        ];
    }

    public function testOutrosJuntaAdministradoresESemResponsavel(): void
    {
        $all = $this->numberRows();
        $visible = CommercialDashboardRules::visibleRows($all, $this->roles());
        $others = CommercialDashboardRules::othersRow($all, $visible);

        $this->assertSame([28, 24], array_column($visible, 'user_id'));
        $this->assertNotNull($others);
        $this->assertTrue($others['is_others']);
        $this->assertSame(CommercialDashboardRules::OTHERS_ID, $others['user_id']);
        $this->assertSame(7, $others['emails_sent']);     // admin 2 + sem responsável 5
        $this->assertSame(2, $others['leads_captured']);
        $this->assertSame(4, $others['seq_enrolled']);
        $this->assertSame(1, $others['convertida']);
    }

    public function testTotalFechaComASomaDeTodasAsFontes(): void
    {
        $all = $this->numberRows();
        $visible = CommercialDashboardRules::visibleRows($all, $this->roles());
        $t = CommercialDashboardRules::totals($visible, CommercialDashboardRules::othersRow($all, $visible));

        // Mesmo total que o Dashboard CRM / Sequências / Prospecção mostram (todas as linhas).
        $this->assertSame(20, $t['emails_sent']);
        $this->assertSame(7, $t['leads_captured']);
        $this->assertSame(10, $t['seq_enrolled']);
        $this->assertSame(2, $t['convertida']);
    }

    public function testComPessoaEscolhidaNaoTemOutros(): void
    {
        $all = $this->numberRows();
        $visible = CommercialDashboardRules::visibleRows($all, $this->roles(), 28);
        $this->assertNull(CommercialDashboardRules::othersRow($all, $visible, 28));
        $this->assertSame(10, CommercialDashboardRules::totals($visible)['emails_sent']);
    }

    public function testSemNadaForaDaTabelaNaoMostraOutros(): void
    {
        $all = [['user_id' => 28, 'emails_sent' => 3], ['user_id' => 0, 'emails_sent' => 0, 'leads_captured' => 0]];
        $visible = CommercialDashboardRules::visibleRows($all, $this->roles());
        $this->assertNull(CommercialDashboardRules::othersRow($all, $visible));
    }

    public function testIncluirAdministradoresDeixaSoOSemResponsavelEmOutros(): void
    {
        $all = $this->numberRows();
        $visible = CommercialDashboardRules::visibleRows(array_slice($all, 0, 3), $this->roles(), null, true);
        $others = CommercialDashboardRules::othersRow($all, $visible);
        $this->assertSame(5, $others['emails_sent']);
        $this->assertSame(20, CommercialDashboardRules::totals($visible, $others)['emails_sent']);
    }

    public function testLinkDoCrmUsaOMesmoPeriodo(): void
    {
        $this->assertSame(
            'crm/dashboard?period=custom&start=2031-06-01&end=2031-06-30#email-report',
            CommercialDashboardRules::crmDashboardQuery('2031-06-01', '2031-06-30')
        );
    }

    public function testAtalhosDePeriodo(): void
    {
        $p = CommercialDashboardRules::periodPresets('2026-12-15');
        $this->assertSame(['2026-12-01', '2026-12-31'], $p['Mês atual']);
        $this->assertSame(['2026-11-01', '2026-11-30'], $p['Mês passado']);
        $this->assertSame(['2026-11-16', '2026-12-15'], $p['Últimos 30 dias']);
        $this->assertSame(['2000-01-01', '2026-12-15'], $p['Todo o período']);
    }

    public function testFiltroDePessoaTemTodosOsPapeisInternos(): void
    {
        foreach (['super_admin', 'comercial', 'marketing', 'attendant', 'whatsapp_agent', 'analyst', 'developer'] as $r) {
            $this->assertContains($r, CommercialDashboardRules::FILTER_ROLES, $r);
        }
        $this->assertNotContains('client', CommercialDashboardRules::FILTER_ROLES, 'cliente não é pessoa da equipe');
    }

    public function testSoOAdministradorEscolhePessoa(): void
    {
        $this->assertSame(7, CommercialDashboardRules::ownerFilter(['user_id' => '7'], 'super_admin'));
        $this->assertNull(CommercialDashboardRules::ownerFilter(['user_id' => '7'], 'comercial'), 'comercial não vê outra pessoa');
        $this->assertNull(CommercialDashboardRules::ownerFilter(['user_id' => '7'], 'attendant'));
        $this->assertNull(CommercialDashboardRules::ownerFilter([], 'super_admin'));
        foreach (['', '0', '-3', 'abc', '1 OR 1=1'] as $bad) {
            $this->assertNull(CommercialDashboardRules::ownerFilter(['user_id' => $bad], 'super_admin'), $bad);
        }
    }

    public function testPessoasDoFiltroAgrupadasPorPapel(): void
    {
        $g = CommercialDashboardRules::groupForFilter([
            ['id' => 1, 'name' => 'Ana', 'role' => 'comercial'],
            ['id' => 2, 'name' => 'Beto', 'role' => 'attendant'],
            ['id' => 3, 'name' => 'Caio', 'role' => 'super_admin'],
            ['id' => 4, 'name' => 'Cliente', 'role' => 'client'],
        ]);
        $this->assertSame(['super_admin', 'comercial', 'attendant'], array_keys($g), 'na ordem dos papéis, sem grupo vazio nem cliente');
        $this->assertSame('Beto', $g['attendant'][0]['name']);
    }

    public function testLinkDoCrmLevaAPessoaEscolhida(): void
    {
        $this->assertSame(
            'crm/dashboard?period=custom&start=2031-06-01&end=2031-06-30&user_id=9#email-report',
            CommercialDashboardRules::crmDashboardQuery('2031-06-01', '2031-06-30', 9)
        );
    }

    public function testAtalhoAtivoBateComAsDatas(): void
    {
        $p = CommercialDashboardRules::periodPresets('2026-12-15');
        $this->assertSame('Mês atual', CommercialDashboardRules::activePreset($p, '2026-12-01', '2026-12-31'));
        $this->assertSame('Últimos 30 dias', CommercialDashboardRules::activePreset($p, '2026-11-16', '2026-12-15'));
        $this->assertNull(CommercialDashboardRules::activePreset($p, '2026-12-02', '2026-12-31'), 'datas soltas: nenhum atalho');
    }

    public function testBarraDoPainelEhOValorSobreONumeroPrincipal(): void
    {
        // Contatos alcançados 63 de 119 reuniões; recebidas 79 de 511 mensagens
        $this->assertSame(53, CommercialDashboardRules::barPercent(63, 119));
        $this->assertSame(15, CommercialDashboardRules::barPercent(79, 511));
        $this->assertSame(0, CommercialDashboardRules::barPercent(5, 0), 'sem base: barra vazia');
        $this->assertSame(100, CommercialDashboardRules::barPercent(300, 119), 'nunca passa de 100%');
        $this->assertSame(0, CommercialDashboardRules::barPercent(-3, 10));
    }

    public function testTaxaDeRespostaDoWhatsapp(): void
    {
        // 17 ÷ (17 + 46) = 27%
        $this->assertSame(27.0, CommercialDashboardRules::replyRate(17, 46));
        $this->assertSame(0.0, CommercialDashboardRules::replyRate(0, 0));
        $this->assertSame(100.0, CommercialDashboardRules::replyRate(4, 0));
    }
    public function testPeriodoDosBlocosDoCrmNaPerformance(): void
    {
        // "Mês atual" vai até o fim do mês: os e-mails param em hoje
        $p = CommercialDashboardRules::crmPeriod('2026-12-01', '2026-12-31', '2026-12-15');
        $this->assertSame(['2026-12-01', '2026-12-15'], [$p['start'], $p['end']]);
        $this->assertFalse($p['clipped']);
        $this->assertSame('01/12/2026 a 15/12/2026', $p['label']);

        // Mês passado: fica como veio
        $p = CommercialDashboardRules::crmPeriod('2026-11-01', '2026-11-30', '2026-12-15');
        $this->assertSame(['2026-11-01', '2026-11-30'], [$p['start'], $p['end']]);
        $this->assertFalse($p['clipped']);

        // "Todo o período": últimos 366 dias, com aviso
        $p = CommercialDashboardRules::crmPeriod('2000-01-01', '2026-12-15', '2026-12-15');
        $this->assertSame('2026-12-15', $p['end']);
        $this->assertSame('2025-12-15', $p['start']);
        $this->assertTrue($p['clipped']);

        // Período todo no futuro: não corta o fim (o relatório sai zerado)
        $p = CommercialDashboardRules::crmPeriod('2027-01-01', '2027-01-31', '2026-12-15');
        $this->assertSame(['2027-01-01', '2027-01-31'], [$p['start'], $p['end']]);
        $this->assertFalse($p['clipped']);

        // Um dia só
        $p = CommercialDashboardRules::crmPeriod('2026-12-15', '2026-12-15', '2026-12-15');
        $this->assertSame(['2026-12-15', '2026-12-15'], [$p['start'], $p['end']]);
        $this->assertSame('15/12/2026', $p['label']);
    }
}
