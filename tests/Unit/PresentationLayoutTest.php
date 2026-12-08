<?php

use PHPUnit\Framework\TestCase;

/** Layout da apresentação pública (modelo apresentacao-on-solutions.html). */
class PresentationLayoutTest extends TestCase
{
    public function testParagrafos(): void
    {
        $this->assertSame(['Primeiro.', "Segundo\ncom quebra."], PresentationLayout::paragraphs("Primeiro.\n\n  Segundo\ncom quebra.\n\n\n"));
        $this->assertSame([], PresentationLayout::paragraphs("  \n "));
        $this->assertSame(['A', 'B'], PresentationLayout::paragraphs("A\r\n\r\nB"));
    }

    public function testCardDoClienteSeparaOsResultados(): void
    {
        $cp = PresentationLayout::cardParts("Branding e site institucional.\n+66% público   +73% faturamento   2 meses");
        $this->assertSame('Branding e site institucional.', $cp['text']);
        $this->assertSame(['+66% público', '+73% faturamento', '2 meses'], $cp['metrics']);

        // Sem linha de resultados: tudo é texto
        $this->assertSame(['text' => 'Só descrição.', 'metrics' => []], PresentationLayout::cardParts('Só descrição.'));
        $cp = PresentationLayout::cardParts("Linha 1\nLinha 2 sem número");
        $this->assertSame("Linha 1\nLinha 2 sem número", $cp['text']);
        $this->assertSame([], $cp['metrics']);
        // Uma linha só, mesmo começando com número, continua sendo o texto
        $this->assertSame([], PresentationLayout::cardParts('50 clientes ativos')['metrics']);
    }

    public function testIniciaisDoClienteSemLogo(): void
    {
        $this->assertSame('BC', PresentationLayout::initials('Brooks Construtora'));
        $this->assertSame('CR', PresentationLayout::initials('CrossHR'));
        $this->assertSame('ÁG', PresentationLayout::initials('água gelada'));
        $this->assertSame('', PresentationLayout::initials('  '));
    }

    public function testListaCurtaViraCartoesELongaViraPaineis(): void
    {
        $this->assertSame('pillars', PresentationLayout::listStyle('list', 3));
        $this->assertSame('pillars', PresentationLayout::listStyle('list', 1));
        $this->assertSame('sides', PresentationLayout::listStyle('list', 4));
        $this->assertSame('panel', PresentationLayout::listStyle('dont', 2));

        [$l, $r] = PresentationLayout::halves(range(1, 15));
        $this->assertSame(range(1, 8), $l);
        $this->assertSame(range(9, 15), $r);
        [$l, $r] = PresentationLayout::halves([1]);
        $this->assertSame([[1], []], [$l, $r]);
    }
}
