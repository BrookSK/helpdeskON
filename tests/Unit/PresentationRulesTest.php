<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PresentationRules;

/**
 * Testes unitários das regras puras da Apresentação comercial: modelo padrão,
 * sanitização do conteúdo do editor, status e variáveis.
 */
final class PresentationRulesTest extends TestCase
{
    public function testModeloPadraoTemSecoesValidas(): void
    {
        $sections = PresentationRules::defaultSections();
        $this->assertNotEmpty($sections);
        $this->assertSame('hero', $sections[0]['type']);
        foreach ($sections as $s) {
            $this->assertTrue(PresentationRules::isValidType($s['type']));
        }
        // O modelo sobrevive à própria sanitização sem perder seções.
        $this->assertCount(count($sections), PresentationRules::sanitizeSections($sections));
    }

    public function testSanitizeDescartaTipoInvalidoEItensVazios(): void
    {
        $out = PresentationRules::sanitizeSections([
            ['type' => 'hack', 'title' => 'x'],
            'lixo',
            ['type' => 'list', 'title' => '  Lista  ', 'items' => [['title' => 'A'], ['title' => '', 'text' => ''], 'x']],
        ]);
        $this->assertCount(1, $out);
        $this->assertSame('Lista', $out[0]['title']);
        $this->assertSame([['title' => 'A', 'text' => '', 'image' => '']], $out[0]['items']);
        $this->assertTrue($out[0]['visible']);
    }

    public function testSanitizeRespeitaVisibilidadeELimites(): void
    {
        $out = PresentationRules::sanitizeSections([
            ['type' => 'text', 'title' => str_repeat('a', 500), 'visible' => false],
        ]);
        $this->assertFalse($out[0]['visible']);
        $this->assertSame(200, mb_strlen($out[0]['title']));

        $many = array_fill(0, PresentationRules::MAX_SECTIONS + 10, ['type' => 'text', 'title' => 't']);
        $this->assertCount(PresentationRules::MAX_SECTIONS, PresentationRules::sanitizeSections($many));
        $this->assertSame([], PresentationRules::sanitizeSections('nao-e-array'));
    }

    public function testModeloPadraoEApresentacaoCurtaAoCliente(): void
    {
        $sections = PresentationRules::defaultSections();
        $titles = array_column($sections, 'title');
        $this->assertLessThanOrEqual(10, count($sections));
        foreach (['ON Solutions', 'Quem somos', 'Clientes'] as $t) {
            $this->assertContains($t, $titles);
        }
        $joined = implode("\n", $titles);
        $this->assertMatchesRegularExpression('/O que fazemos/u', $joined);
        $this->assertMatchesRegularExpression('/Como fazemos/u', $joined);
        $this->assertFalse(in_array('divider', array_column($sections, 'type'), true));
        foreach ($titles as $title) {
            $this->assertStringNotContainsString('—', $title);
            $this->assertStringNotContainsString(' - ', $title);
        }
        $clients = null;
        foreach ($sections as $s) {
            if ($s['title'] === 'Clientes') { $clients = $s; break; }
        }
        $this->assertNotNull($clients);
        $this->assertSame('50+', $clients['items'][7]['title']);
        $this->assertNotSame('', $clients['items'][0]['image']);
        foreach (['PARTE I — BASE COMERCIAL', 'Compliance', 'Planos de Hospedagem Cloud & VPS', 'Contato e Handoff'] as $t) {
            $this->assertNotContains($t, $titles);
        }
    }

    public function testSafeImageSoAceitaCaminhoLocalDeAsset(): void
    {
        $this->assertSame('assets/proposal/clients/inpasa.jpg', PresentationRules::safeImage('assets/proposal/clients/inpasa.jpg'));
        $this->assertSame('', PresentationRules::safeImage('https://evil.test/x.png'));
        $this->assertSame('', PresentationRules::safeImage('../secret.png'));
        $this->assertSame('', PresentationRules::safeImage('assets/../config/x.png'));
    }

    public function testSafeImageAceitaLogoEnviadaPelaTela(): void
    {
        $this->assertSame('uploads/presentation/pres_1_2.png', PresentationRules::safeImage('uploads/presentation/pres_1_2.png'));
        $this->assertSame('uploads/presentation/pres_1_2.webp', PresentationRules::safeImage('uploads\\presentation\\pres_1_2.webp'));
        // Só a pasta de apresentações; sem SVG, sem subpasta, sem outras pastas de upload.
        $this->assertSame('', PresentationRules::safeImage('uploads/presentation/x.svg'));
        $this->assertSame('', PresentationRules::safeImage('uploads/presentation/../brand/x.png'));
        $this->assertSame('', PresentationRules::safeImage('uploads/brand/x.png'));
        $this->assertSame('', PresentationRules::safeImage('uploads/presentation/a/b.png'));
        $this->assertSame('', PresentationRules::safeImage('uploads/presentation/x.php'));
    }

    public function testSafeLinkAceitaWhatsappAgendaEmailETelefone(): void
    {
        $this->assertSame('https://wa.me/5517999999999', PresentationRules::safeLink('https://wa.me/5517999999999'));
        $this->assertSame('https://calendly.com/on/reuniao', PresentationRules::safeLink('calendly.com/on/reuniao'));
        $this->assertSame('https://wa.me/5517999999999?text=Ol%C3%A1', PresentationRules::safeLink('  wa.me/5517999999999?text=Ol%C3%A1 '));
        $this->assertSame('mailto:comercial@onsolutionsbrasil.com.br', PresentationRules::safeLink('mailto:comercial@onsolutionsbrasil.com.br'));
        $this->assertSame('tel:+5517999999999', PresentationRules::safeLink('tel:+5517999999999'));
    }

    public function testSafeLinkRecusaEsquemasPerigososEEntradaInvalida(): void
    {
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,<b>x</b>', 'vbscript:x', 'ftp://x.com/a', '', '   ', 'texto sem link', 'https://a.com/"onclick="x', "https://a.com/\nx"] as $bad) {
            $this->assertSame('', PresentationRules::safeLink($bad), 'deveria recusar: ' . $bad);
        }
    }

    public function testSanitizeGuardaBotaoDaChamadaFinal(): void
    {
        $out = PresentationRules::sanitizeSections([
            ['type' => 'cta', 'title' => 'Vamos conversar ?', 'button_text' => '  Agendar reunião  ', 'button_url' => 'wa.me/5517999999999'],
            ['type' => 'cta', 'title' => 'B', 'button_text' => 'Clique', 'button_url' => 'javascript:alert(1)'],
            ['type' => 'text', 'title' => 'C'],
        ]);
        $this->assertSame('Agendar reunião', $out[0]['button_text']);
        $this->assertSame('https://wa.me/5517999999999', $out[0]['button_url']);
        $this->assertSame('', $out[1]['button_url']);
        $this->assertSame('', $out[2]['button_url']);
        $this->assertSame('', $out[2]['button_text']);
    }

    public function testSafeVideoSoAceitaVideoEnviadoPelaTela(): void
    {
        $this->assertSame('uploads/presentation/presvid_1_2.mp4', PresentationRules::safeVideo('uploads/presentation/presvid_1_2.mp4'));
        $this->assertSame('uploads/presentation/presvid_1_2.webm', PresentationRules::safeVideo('uploads\\presentation\\presvid_1_2.webm'));
        $this->assertSame('uploads/presentation/presvid_1_2.mov', PresentationRules::safeVideo('uploads/presentation/presvid_1_2.mov'));
        foreach (['', 'https://evil.test/v.mp4', 'uploads/presentation/../brand/v.mp4', 'uploads/brand/v.mp4',
                  'uploads/presentation/a/v.mp4', 'uploads/presentation/v.php', 'uploads/presentation/v.png', 'javascript:alert(1)'] as $bad) {
            $this->assertSame('', PresentationRules::safeVideo($bad), 'deveria recusar: ' . $bad);
        }
    }

    public function testVideoAceitaSoFormatosQueONavegadorToca(): void
    {
        $this->assertSame('mp4', PresentationRules::videoExtensionForMime('video/mp4'));
        $this->assertSame('webm', PresentationRules::videoExtensionForMime(' VIDEO/WEBM '));
        $this->assertSame('mov', PresentationRules::videoExtensionForMime('video/quicktime'));
        $this->assertNull(PresentationRules::videoExtensionForMime('video/x-msvideo'));
        $this->assertNull(PresentationRules::videoExtensionForMime('application/x-php'));
        $this->assertNull(PresentationRules::videoExtensionForMime(null));
    }

    public function testLimiteDeTamanhoDoVideo(): void
    {
        $this->assertTrue(PresentationRules::isVideoSizeAllowed(1));
        $this->assertTrue(PresentationRules::isVideoSizeAllowed(PresentationRules::MAX_VIDEO_BYTES));
        $this->assertFalse(PresentationRules::isVideoSizeAllowed(PresentationRules::MAX_VIDEO_BYTES + 1));
        $this->assertFalse(PresentationRules::isVideoSizeAllowed(0));
        $this->assertFalse(PresentationRules::isVideoSizeAllowed('abc'));
    }

    public function testSanitizeGuardaVideoSoEmSecaoDeTexto(): void
    {
        $v = 'uploads/presentation/presvid_1_2.mp4';
        $out = PresentationRules::sanitizeSections([
            ['type' => 'list', 'title' => 'Quem somos', 'video' => $v],
            ['type' => 'text', 'title' => 'T', 'video' => $v],
            ['type' => 'cards', 'title' => 'Clientes', 'video' => $v],
            ['type' => 'list', 'title' => 'Sem vídeo'],
            ['type' => 'list', 'title' => 'Inválido', 'video' => 'https://evil.test/v.mp4'],
        ]);
        $this->assertSame($v, $out[0]['video']);
        $this->assertSame($v, $out[1]['video']);
        $this->assertSame('', $out[2]['video']);
        $this->assertSame('', $out[3]['video']);
        $this->assertSame('', $out[4]['video']);
    }

    public function testQuemSomosJaNasceComEspacoDoVideo(): void
    {
        // Conteúdo antigo (sem a escolha salva): liga sozinho só em "Quem somos".
        $this->assertTrue(PresentationRules::wantsVideoLayout(['type' => 'list', 'title' => 'Quem somos']));
        $this->assertTrue(PresentationRules::wantsVideoLayout(['type' => 'text', 'title' => '  QUEM SOMOS?']));
        $this->assertFalse(PresentationRules::wantsVideoLayout(['type' => 'list', 'title' => 'O que fazemos']));
        $this->assertFalse(PresentationRules::wantsVideoLayout(['type' => 'cards', 'title' => 'Quem somos']));
        // Escolha salva no editor vale mais que o título.
        $this->assertFalse(PresentationRules::wantsVideoLayout(['type' => 'list', 'title' => 'Quem somos', 'video_layout' => false]));
        $this->assertTrue(PresentationRules::wantsVideoLayout(['type' => 'list', 'title' => 'O que fazemos', 'video_layout' => true]));
    }

    public function testSanitizeGuardaEscolhaDeDuasColunas(): void
    {
        $out = PresentationRules::sanitizeSections([
            ['type' => 'list', 'title' => 'Quem somos'],
            ['type' => 'list', 'title' => 'Quem somos', 'video_layout' => false],
            ['type' => 'list', 'title' => 'O que fazemos'],
            ['type' => 'list', 'title' => 'Com vídeo', 'video_layout' => false, 'video' => 'uploads/presentation/presvid_1_2.mp4'],
            ['type' => 'cards', 'title' => 'Clientes', 'video_layout' => true],
        ]);
        $this->assertTrue($out[0]['video_layout']);
        $this->assertFalse($out[1]['video_layout']);
        $this->assertFalse($out[2]['video_layout']);
        $this->assertTrue($out[3]['video_layout']);   // vídeo enviado sempre usa as duas colunas
        $this->assertFalse($out[4]['video_layout']);  // tipo que não aceita vídeo
        // O modelo padrão já traz o espaço do vídeo em "Quem somos".
        $default = PresentationRules::sanitizeSections(PresentationRules::defaultSections());
        $quem = array_values(array_filter($default, fn($s) => $s['title'] === 'Quem somos'));
        $this->assertNotEmpty($quem);
        $this->assertTrue($quem[0]['video_layout']);
    }

    public function testSanitizeMantemDestaque(): void
    {
        $out = PresentationRules::sanitizeSections([['type' => 'table', 'title' => 'T', 'note' => '  Atenção  ']]);
        $this->assertSame('Atenção', $out[0]['note']);
    }

    public function testDecodeCaiNoModeloQuandoInvalido(): void
    {
        $this->assertSame(PresentationRules::defaultSections(), PresentationRules::decode(null));
        $this->assertSame(PresentationRules::defaultSections(), PresentationRules::decode('{quebrado'));

        // Conteúdo antigo (playbook ou modelo v3) volta ao padrão atual.
        $legacy = json_encode(['version' => 3, 'sections' => [['type' => 'text', 'title' => 'Antigo']]]);
        $this->assertSame(PresentationRules::defaultSections(), PresentationRules::decode($legacy));

        $json = PresentationRules::encode([['type' => 'text', 'title' => 'Olá']]);
        $this->assertSame('Olá', PresentationRules::decode($json)[0]['title']);
    }

    public function testVisibleSections(): void
    {
        $visible = PresentationRules::visibleSections([
            ['type' => 'text', 'visible' => true],
            ['type' => 'text', 'visible' => false],
        ]);
        $this->assertCount(1, $visible);
    }

    public function testStatusEPublicacao(): void
    {
        $this->assertSame('published', PresentationRules::normalizeStatus('published'));
        $this->assertSame('draft', PresentationRules::normalizeStatus('qualquer'));
        $this->assertTrue(PresentationRules::isPublished(['status' => 'published']));
        $this->assertFalse(PresentationRules::isPublished(['status' => 'draft']));
        $this->assertFalse(PresentationRules::isPublished(null));
    }

    public function testApplyVars(): void
    {
        $this->assertSame(
            'Proposta para ACME por ON',
            PresentationRules::applyVars('Proposta para {{cliente}} por {{empresa}}', ['cliente' => 'ACME', 'empresa' => 'ON'])
        );
    }

    public function testLinkifyEnderecosDeSiteOrcamentoEHospedagem(): void
    {
        $site = PresentationRules::linkify('Site: lrvweb.com.br');
        $this->assertStringContainsString('href="https://lrvweb.com.br"', $site);
        $this->assertStringContainsString('>lrvweb.com.br</a>', $site);

        $orcamento = PresentationRules::linkify('Orçamento: lrvweb.com.br/pt/contato');
        $this->assertStringContainsString('href="https://lrvweb.com.br/pt/contato"', $orcamento);

        $hospedagem = PresentationRules::linkify('Portal de planos de hospedagem: cloud.lrvweb.com.br');
        $this->assertStringContainsString('href="https://cloud.lrvweb.com.br"', $hospedagem);
        $this->assertStringContainsString('target="_blank"', $hospedagem);

        $nota = PresentationRules::linkify('A LRV Web (lrvweb.com.br) — hospedagem.');
        $this->assertStringContainsString('href="https://lrvweb.com.br"', $nota);
        $this->assertStringContainsString('>lrvweb.com.br</a>)', $nota);
        $this->assertStringNotContainsString('href=', PresentationRules::linkify('contato@lrvweb.com.br'));
    }

    public function testMensagensAoClienteContemLink(): void
    {
        $link = 'https://exemplo.test/presentation/show/abc';
        $this->assertStringContainsString($link, PresentationRules::clientWhatsapp('Ana', $link, 'ON'));
        $this->assertStringContainsString($link, PresentationRules::clientEmailBody('Ana', $link));
    }
}
