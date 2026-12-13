<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use SocialFormatRules;

/** Formatos de publicação por rede (tela "Nova publicação"). */
final class SocialFormatRulesTest extends TestCase
{
    public function testFormatosPorRede(): void
    {
        $this->assertSame(['feed', 'carousel', 'story', 'reel'], array_keys(SocialFormatRules::formatsFor('instagram')));
        $this->assertSame(['image', 'carousel', 'video', 'document'], array_keys(SocialFormatRules::formatsFor('LinkedIn')));
        $this->assertSame(['video', 'short'], array_keys(SocialFormatRules::formatsFor('youtube')));
        $this->assertSame(['video'], array_keys(SocialFormatRules::formatsFor('tiktok')));
        $this->assertSame(['image', 'carousel', 'video'], array_keys(SocialFormatRules::formatsFor('pinterest')), 'rede sem regra própria: genérico');
        $this->assertSame('feed', SocialFormatRules::defaultFormat('instagram'));
    }

    public function testTamanhosPadrao(): void
    {
        $story = SocialFormatRules::get('instagram', 'story');
        $this->assertSame(['w' => 1080, 'h' => 1920], ['w' => $story['aspects'][0]['w'], 'h' => $story['aspects'][0]['h']]);
        $this->assertSame('story', $story['post_type']);
        $this->assertFalse($story['shows_caption']);
        $feed = SocialFormatRules::get('instagram', 'feed');
        $this->assertSame([1080, 1350], [$feed['aspects'][0]['w'], $feed['aspects'][0]['h']]);
        $li = SocialFormatRules::get('linkedin', 'image');
        $this->assertSame([1200, 627], [$li['aspects'][0]['w'], $li['aspects'][0]['h']]);
        $this->assertSame([], SocialFormatRules::get('pinterest', 'image')['aspects'], 'genérico não ajusta');
    }

    public function testFormatoPeloTipoGravado(): void
    {
        $this->assertSame('reel', SocialFormatRules::formatForPostType('instagram', 'reel'));
        $this->assertSame('short', SocialFormatRules::formatForPostType('youtube', 'short'));
        $this->assertNull(SocialFormatRules::formatForPostType('tiktok', 'story'));
    }

    public function testValidaQuantidadeETipo(): void
    {
        $img = ['kind' => 'image', 'width' => 2000, 'height' => 2000, 'size' => 1000];
        $this->assertSame([], SocialFormatRules::validate('instagram', 'feed', [$img])['errors']);
        $this->assertNotEmpty(SocialFormatRules::validate('instagram', 'feed', [])['errors']);
        $this->assertNotEmpty(SocialFormatRules::validate('instagram', 'feed', [$img, $img])['errors']);
        $this->assertNotEmpty(SocialFormatRules::validate('instagram', 'carousel', [$img])['errors']);
        $this->assertSame([], SocialFormatRules::validate('instagram', 'carousel', [$img, $img])['errors']);
        $this->assertNotEmpty(SocialFormatRules::validate('instagram', 'reel', [$img])['errors'], 'Reel não aceita imagem');
        $this->assertNotEmpty(SocialFormatRules::validate('instagram', 'inexistente', [$img])['errors']);
        $doc = ['kind' => 'document', 'size' => 5 * 1048576];
        $this->assertSame([], SocialFormatRules::validate('linkedin', 'document', [$doc])['errors']);
        $this->assertNotEmpty(SocialFormatRules::validate('linkedin', 'image', [$doc])['errors']);
    }

    public function testLimitesDeVideo(): void
    {
        $v = fn($d, $w = 1080, $h = 1920, $mb = 10) => ['kind' => 'video', 'width' => $w, 'height' => $h, 'duration' => $d, 'size' => $mb * 1048576];
        $this->assertSame([], SocialFormatRules::validate('instagram', 'story', [$v(30)])['errors']);
        $this->assertStringContainsString('no máximo 60 s', implode(' ', SocialFormatRules::validate('instagram', 'story', [$v(90)])['errors']));
        $this->assertStringContainsString('pelo menos 3 s', implode(' ', SocialFormatRules::validate('instagram', 'reel', [$v(2)])['errors']));
        $this->assertStringContainsString('300 MB', implode(' ', SocialFormatRules::validate('instagram', 'reel', [$v(40, 1080, 1920, 301)])['errors']));
        $this->assertNotEmpty(SocialFormatRules::validate('youtube', 'short', [$v(200)])['errors'], 'Short até 3 min');
    }

    public function testVideoComProporcaoErradaPrecisaAjustar(): void
    {
        $horizontal = ['kind' => 'video', 'width' => 1920, 'height' => 1080, 'duration' => 40, 'size' => 1000];
        $vertical = ['kind' => 'video', 'width' => 720, 'height' => 1280, 'duration' => 40, 'size' => 1000];
        $this->assertSame([0], SocialFormatRules::validate('instagram', 'reel', [$horizontal])['needs_reframe']);
        $this->assertSame([], SocialFormatRules::validate('instagram', 'reel', [$vertical])['needs_reframe'], '720×1280 já é 9:16');
        $this->assertSame([], SocialFormatRules::validate('linkedin', 'video', [$horizontal])['needs_reframe'], 'LinkedIn vídeo não exige proporção');
    }

    public function testCatalogoParaONavegador(): void
    {
        $c = SocialFormatRules::catalog(['Instagram', 'instagram', 'linkedin']);
        $this->assertSame(['instagram', 'linkedin'], array_keys($c));
        $this->assertSame(2200, $c['instagram']['caption_limit']);
        $this->assertSame(3000, $c['linkedin']['caption_limit']);
    }
}
