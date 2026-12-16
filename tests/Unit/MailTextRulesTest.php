<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use MailTextRules;

final class MailTextRulesTest extends TestCase
{
    public static function casos(): array
    {
        $cp = fn($s) => mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return [
            'utf-8 correto' => ['Automação', 'UTF-8', 'Automação'],
            'declara utf-8 e manda windows-1252' => [$cp('Automação de processos'), 'utf-8', 'Automação de processos'],
            'declara us-ascii e manda 8 bits' => [$cp('Olá'), 'us-ascii', 'Olá'],
            'sem codificação' => [$cp('Reunião'), null, 'Reunião'],
            'iso-8859-1 com aspas do Windows' => [$cp('“Olá” – €'), 'iso-8859-1', '“Olá” – €'],
            'codificação desconhecida' => [$cp('Atenção'), 'x-unknown', 'Atenção'],
            'codificação default do cabeçalho' => ['José', 'default', 'José'],
            'vazio' => ['', 'utf-8', ''],
        ];
    }

    /** @dataProvider casos */
    #[\PHPUnit\Framework\Attributes\DataProvider('casos')]
    public function testConverte(string $bytes, ?string $charset, string $esperado): void
    {
        $this->assertSame($esperado, MailTextRules::toUtf8($bytes, $charset));
    }

    public function testQualquerSequenciaDeBytesViraJsonValido(): void
    {
        $all = implode('', array_map('chr', range(0, 255)));
        foreach (['utf-8', 'us-ascii', 'iso-8859-1', 'utf-7', 'big5', 'nao-existe', null] as $cs) {
            $this->assertNotFalse(json_encode(['b' => MailTextRules::toUtf8($all, $cs)]), (string) $cs);
        }
    }
}
