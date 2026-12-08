<?php

use PHPUnit\Framework\TestCase;

/** Cache de fontes do dompdf: chave por versão/fontes e lista de fontes pela metade. */
class PdfFontCacheTest extends TestCase
{
    public function testChaveMudaComVersaoOuFonte(): void
    {
        $fonts = ['/p/assets/fonts/poppins/Poppins-Regular.ttf' => ['size' => 160316, 'mtime' => 100]];
        $a = PdfFontCache::key('dompdf/dompdf@3.1.6;', $fonts);
        $this->assertSame($a, PdfFontCache::key('dompdf/dompdf@3.1.6;', $fonts), 'mesma entrada, mesma pasta');
        $this->assertNotSame($a, PdfFontCache::key('dompdf/dompdf@3.1.7;', $fonts), 'outra versão do dompdf');
        $this->assertNotSame($a, PdfFontCache::key('dompdf/dompdf@3.1.6;', ['/p/assets/fonts/poppins/Poppins-Regular.ttf' => ['size' => 160316, 'mtime' => 200]]), 'fonte trocada');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{12}$/', $a);
    }

    public function testListaDeFontesComArquivoQueSumiu(): void
    {
        $dir = '/cache';
        $files = [
            '/cache/poppins_normal_abc.ttf' => true, '/cache/poppins_normal_abc.ufm' => true,
            '/cache/poppins_bold_def.ufm' => true, // a fonte (.ttf) sumiu
        ];
        $exists = fn($p) => isset($files[str_replace('\\', '/', $p)]);
        $installed = [
            'poppins' => ['normal' => '/cache/poppins_normal_abc', 'bold' => '/cache/poppins_bold_def'],
        ];
        $this->assertSame(['/cache/poppins_bold_def'], PdfFontCache::brokenEntries($installed, $dir, $exists));
    }

    public function testCaminhoRelativoOuComExtensao(): void
    {
        $files = ['/cache/poppins_normal_abc.ttf' => true, '/cache/poppins_normal_abc.ufm.json' => true];
        $exists = fn($p) => isset($files[str_replace('\\', '/', $p)]);
        $installed = ['poppins' => ['normal' => 'poppins_normal_abc', 'italic' => '/outro/lugar/poppins_normal_abc.ttf']];
        $this->assertSame([], PdfFontCache::brokenEntries($installed, '/cache', $exists));
        $this->assertSame([], PdfFontCache::brokenEntries([], '/cache', $exists), 'lista vazia está ok');
    }
}
