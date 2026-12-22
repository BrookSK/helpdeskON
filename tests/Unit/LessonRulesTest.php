<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use LessonRules;

final class LessonRulesTest extends TestCase
{
    public function testExtensoesAceitas(): void
    {
        $this->assertTrue(LessonRules::isAllowedFile('Aula 01.MP4'));
        $this->assertTrue(LessonRules::isAllowedFile('material.pdf'));
        $this->assertFalse(LessonRules::isAllowedFile('shell.php'));
        $this->assertFalse(LessonRules::isAllowedFile('semextensao'));
        $this->assertFalse(LessonRules::isAllowedFile('x.php.txt.exe'));
    }

    public function testIdDoEnvio(): void
    {
        $this->assertTrue(LessonRules::isValidUploadId(str_repeat('a1', 16)));
        $this->assertFalse(LessonRules::isValidUploadId('../../etc'));
        $this->assertFalse(LessonRules::isValidUploadId('abc'));
        $this->assertFalse(LessonRules::isValidUploadId(null));
    }

    public function testLinkSoHttp(): void
    {
        $this->assertSame('https://drive.google.com/x', LessonRules::normalizeLink(' https://drive.google.com/x '));
        $this->assertNull(LessonRules::normalizeLink('javascript:alert(1)'));
        $this->assertNull(LessonRules::normalizeLink('ftp://x.com'));
        $this->assertNull(LessonRules::normalizeLink(''));
    }

    public function testTipoEInline(): void
    {
        $this->assertSame('video/mp4', LessonRules::mimeFor('a.mp4'));
        $this->assertTrue(LessonRules::isInlineType('a.mp4'));
        $this->assertTrue(LessonRules::isInlineType('a.pdf'));
        $this->assertFalse(LessonRules::isInlineType('a.zip'));
        $this->assertFalse(LessonRules::isInlineType('a.docx'));
    }

    public function testTamanho(): void
    {
        $this->assertSame('3,00 GB', LessonRules::formatSize(3 * 1073741824));
        $this->assertSame('1,5 MB', LessonRules::formatSize((int) (1.5 * 1048576)));
    }

    public function testRange(): void
    {
        $this->assertNull(LessonRules::parseRange(null, 1000));
        $this->assertSame([0, 499], LessonRules::parseRange('bytes=0-499', 1000));
        $this->assertSame([500, 999], LessonRules::parseRange('bytes=500-', 1000));
        $this->assertSame([900, 999], LessonRules::parseRange('bytes=-100', 1000));
        $this->assertSame([0, 999], LessonRules::parseRange('bytes=0-5000', 1000));
        $this->assertFalse(LessonRules::parseRange('bytes=1000-', 1000));
        $this->assertFalse(LessonRules::parseRange('bytes=5-2', 1000));
        $this->assertFalse(LessonRules::parseRange('lixo', 1000));
    }
}
