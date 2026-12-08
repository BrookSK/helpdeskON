<?php

use PHPUnit\Framework\TestCase;

/**
 * HTML do PDF da proposta (commercial/proposal_pdf.php), antes do dompdf.
 * - "Serviços pontuais" não repete os itens e valores da página de Investimento.
 * - Texto da reunião com emoji/seta/tabulação chega limpo ao PDF.
 */
class ProposalPdfTemplateTest extends TestCase
{
    /** Item com as mesmas colunas de proposal_items. */
    private function item(array $over): array
    {
        return $over + [
            'id' => 0, 'service_id' => null, 'description' => 'Serviço', 'scope' => '', 'quantity' => 1,
            'hours' => null, 'hourly_rate' => null, 'amount' => 0, 'billing' => 'once',
            'schedule_start' => null, 'schedule_end' => null, 'renewal' => 'none', 'recurrence_period' => null,
            'is_hosting' => 0, 'sort_order' => 0,
        ];
    }

    private function html(array $items, array $content = [], array $proposalOver = []): string
    {
        $items = array_map(fn($it) => $this->item($it), $items);
        $proposal = $proposalOver + [
            'id' => 1, 'title' => 'Proposta - Sala rápida', 'client_name' => '', 'client_email' => '', 'client_phone' => '',
            'created_at' => '2026-12-01 10:00:00', 'validity_date' => null, 'observations' => '',
            'content' => json_encode($content), 'discounts' => null,
        ];
        $data = ProposalRules::buildPresentationData($proposal, $items);
        $vars = [
            'proposal' => $proposal, 'items' => $data['items'], 'blocks' => [], 'content' => $data['content'],
            'timeline' => $data['timeline'], 'totals' => $data['totals_gross'], 'commercial' => $data['commercial'],
            'discounts' => $data['discounts'], 'hasDiscount' => $data['has_discount'], 'projection' => $data['projection'],
            'projectionMonths' => $data['projection_months'], 'showProjection' => $data['show_projection'],
            'vars' => $data['vars'], 'acceptLink' => 'https://exemplo.test/proposal/show/abc',
            'brand' => ProposalPdf::BRAND, 'modelPages' => [], 'fontDir' => '/fonts', 'emblemPath' => null,
        ];
        return (function () use ($vars) {
            extract($vars);
            ob_start();
            include APP_PATH . '/views/commercial/proposal_pdf.php';
            return (string) ob_get_clean();
        })();
    }

    private function between(string $html, string $from, string $to): string
    {
        $a = strpos($html, $from);
        $this->assertNotFalse($a, "trecho '{$from}' não encontrado");
        $b = strpos($html, $to, $a);
        return substr($html, $a, ($b === false ? strlen($html) : $b) - $a);
    }

    public function testSoPontualNaoTemPaginaQueRepeteOInvestimento(): void
    {
        $html = $this->html([
            ['amount' => 7200, 'billing' => 'once', 'description' => 'Implantação White Label', 'quantity' => 1, 'hours' => 40, 'hourly_rate' => 180,
             'scope' => "- Instalação da plataforma\n- Configuração da marca"],
            ['amount' => 2880, 'billing' => 'once', 'description' => 'Banco de Dados', 'quantity' => 1, 'hours' => 16, 'hourly_rate' => 180,
             'scope' => 'Estruturação, ajustes, consultas e organização do banco de dados.'],
        ]);
        $this->assertStringNotContainsString('<th>Serviço pontual</th>', $html, 'a lista de pontuais com valor só fica no Investimento');
        $this->assertStringNotContainsString('Renovações e serviços pontuais', $html);
        // O que ficava só naquela página continua no Investimento
        $invest = $this->between($html, '<h2>Investimento</h2>', '<h2>Resumo final</h2>');
        $this->assertStringContainsString('Implantação White Label', $invest);
        $this->assertStringContainsString('Banco de Dados', $invest);
        $this->assertStringContainsString('Novas demandas além do escopo contratado: sob orçamento.', $invest);
        // Sem o "Detalhamento por serviço": cada serviço e o total aparecem uma vez
        $this->assertStringNotContainsString('Detalhamento por serviço', $html);
        $this->assertSame(1, substr_count($invest, '<td>Implantação White Label</td>'));
        $this->assertSame(1, substr_count($invest, '<td>Banco de Dados</td>'));
        $this->assertSame(1, substr_count($invest, 'R$ 10.080'));
        $this->assertSame(1, substr_count($invest, '<table class="grid"'), 'só a tabela da implantação');
    }

    public function testComMensalidadeCadaServicoApareceUmaVezNoInvestimento(): void
    {
        $html = $this->html([
            ['amount' => 15000, 'billing' => 'once', 'description' => 'Implantação do CRM'],
            ['amount' => 1000, 'billing' => 'monthly', 'description' => 'Gestão mensal', 'renewal' => 'auto', 'recurrence_period' => 'monthly'],
        ], ['discount_6' => 20, 'discount_12' => 30]);
        $this->assertStringNotContainsString('Detalhamento por serviço', $html);
        $invest = $this->between($html, '<h2>Investimento</h2>', 'Renovações e serviços pontuais');
        $this->assertSame(1, substr_count($invest, '<td>Implantação do CRM</td>'));
        $this->assertSame(1, substr_count($invest, '<td>Gestão mensal</td>'));
        $this->assertStringContainsString('Total da implantação</td><td class="r">R$ 15.000', $invest);
        $this->assertStringContainsString('Total da mensalidade</td><td class="r">R$ 1.000', $invest);
        // O total do primeiro ano continua, sem listar os serviços de novo
        $this->assertMatchesRegularExpression('#id="invest-total"[^>]*>\s*<tr class="total"><td class="lbl">Investimento no primeiro ano \(implantação \+ 12 mensalidades\)</td><td class="r">R\$ 27\.000</td>#', $invest);
    }

    public function testSoPontualComDescontoMostraSubtotalDescontoETotal(): void
    {
        $items = [['amount' => 10000, 'billing' => 'once', 'description' => 'Site institucional']];
        $proposal = ['discounts' => json_encode([['scope' => 'once', 'type' => 'percent', 'value' => 10, 'label' => '']])];
        $html = $this->html($items, [], $proposal);
        $invest = $this->between($html, '<h2>Investimento</h2>', '<h2>Resumo final</h2>');
        $this->assertSame(1, substr_count($invest, '<td>Site institucional</td>'));
        $this->assertStringContainsString('<td class="lbl">Subtotal</td><td class="r">R$ 10.000</td>', $invest);
        $this->assertStringContainsString('<td>Desconto comercial</td><td class="r">- R$ 1.000</td>', $invest);
        $this->assertStringContainsString('Total da implantação com desconto</td><td class="r">R$ 9.000</td>', $invest);
    }

    public function testComMensalidadeARenovacaoNaoRepeteOsPontuais(): void
    {
        $html = $this->html([
            ['amount' => 15000, 'billing' => 'once', 'description' => 'Implantação do CRM'],
            ['amount' => 1000, 'billing' => 'monthly', 'description' => 'Gestão mensal', 'renewal' => 'auto', 'recurrence_period' => 'monthly'],
        ], ['discount_6' => 20, 'discount_12' => 30]);
        $page = $this->between($html, 'Renovações e serviços pontuais', '<h2>Resumo final</h2>');
        $this->assertStringContainsString('<th>Serviço pontual</th>', $page);
        $this->assertStringContainsString('Novas demandas além do escopo contratado', $page);
        $this->assertStringNotContainsString('Implantação do CRM', $page, 'o valor do pontual está no Investimento');
        $this->assertStringContainsString('Implantação do CRM', $this->between($html, '<h2>Investimento</h2>', 'Renovações e serviços pontuais'));
    }

    public function testTextoDaReuniaoChegaLimpo(): void
    {
        $html = $this->html(
            [['amount' => 1000, 'billing' => 'once', 'description' => 'Ajustes 🚀']],
            ['business_profile' => "Reunião ✅ → próximos passos\tok", 'business_opportunity' => "Necessidades do cliente:\n- Integrar WhatsApp 📱"]
        );
        $this->assertStringContainsString('Reunião -&gt; próximos passos ok', $html);
        $this->assertStringContainsString('Integrar WhatsApp', $html);
        $this->assertStringNotContainsString('🚀', $html);
        $this->assertStringNotContainsString('📱', $html);
        $this->assertStringNotContainsString("\t", strip_tags($this->between($html, '<body>', '</body>')));
    }
}
