<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use VideoReframer;

/** Montagem do comando FFmpeg que ajusta a proporção do vídeo. */
final class VideoReframerTest extends TestCase
{
    public function testPreencherCortaNaPosicaoEscolhida(): void
    {
        $f = VideoReframer::filter(1080, 1920, 'fill');
        $this->assertSame('scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920:(in_w-1080)*0.5:(in_h-1920)*0.5,setsar=1', $f);
        $this->assertStringContainsString('(in_w-1080)*0:', VideoReframer::filter(1080, 1920, 'fill', -3, 2));
        $this->assertStringContainsString('(in_h-1920)*1,', VideoReframer::filter(1080, 1920, 'fill', -3, 2));
    }

    public function testEncaixarPoeBordas(): void
    {
        $f = VideoReframer::filter(1080, 1920, 'fit');
        $this->assertStringContainsString('force_original_aspect_ratio=decrease', $f);
        $this->assertStringContainsString('pad=1080:1920:(ow-iw)/2:(oh-ih)/2:color=black', $f);
    }

    public function testDimensoesPares(): void
    {
        $this->assertStringStartsWith('scale=1080:626:', VideoReframer::filter(1081, 627, 'fill'));
    }

    public function testComandoEscapaCaminhos(): void
    {
        $cmd = VideoReframer::command('/srv/storage/ffmpeg/ffmpeg', '/tmp/in put.mov', '/tmp/out.mp4', 1080, 1920);
        $this->assertStringStartsWith(escapeshellarg('/srv/storage/ffmpeg/ffmpeg') . ' -y', $cmd);
        $this->assertStringContainsString('-i ' . escapeshellarg('/tmp/in put.mov'), $cmd);
        $this->assertStringContainsString('-c:v libx264', $cmd);
        $this->assertStringContainsString('+faststart ' . escapeshellarg('/tmp/out.mp4'), $cmd);
        $this->assertStringStartsWith('ffmpeg -y', VideoReframer::command('ffmpeg', 'a', 'b', 1080, 1920));
    }
}
