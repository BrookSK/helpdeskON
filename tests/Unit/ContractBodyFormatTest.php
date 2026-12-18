<?php

use PHPUnit\Framework\TestCase;

class ContractBodyFormatTest extends TestCase
{
    public function testTextoPuroViraHtmlFormatado(): void
    {
        $html = ContractRules::formatBody('CONTRATO DE SERVIÇOS **CLÁUSULA 1 – DO OBJETO** 1.1. Texto. 1.2. Outro. **CLÁUSULA 2** 2.1. Valores: - Pontual: R$ 10 - Mensal: R$ 5 2.2. Fim');
        $this->assertStringContainsString('<h1', $html);
        $this->assertStringContainsString('<h3 style="margin:14pt 0 6pt;">CLÁUSULA 1 – DO OBJETO</h3>', $html);
        $this->assertStringNotContainsString('**', $html);
        $this->assertStringContainsString('<li>Pontual: R$ 10</li>', $html);
        $this->assertSame(1, substr_count($html, '1.2. Outro.'));
    }

    public function testHtmlExistenteNaoMuda(): void
    {
        $this->assertSame('<p>ok</p>', ContractRules::formatBody('<p>ok</p>'));
    }

    public function testTabelaDeItensEPreservada(): void
    {
        $html = ContractRules::formatBody('1.1. Itens: <table><tr><td>a</td></tr></table> 1.2. Fim');
        $this->assertStringContainsString('<table><tr><td>a</td></tr></table>', $html);
    }

    public function testPdfSemLogoUsaNomeDaEmpresa(): void
    {
        $this->assertStringContainsString('ON Solutions', ContractRules::pdfDocument('<p>x</p>', null, 'ON Solutions'));
    }
}
