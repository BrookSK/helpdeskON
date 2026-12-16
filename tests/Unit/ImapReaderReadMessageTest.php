<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ImapReader real com as funções imap_* simuladas (outro processo: a extensão pode não
 * existir na máquina). Confere que todo e-mail vira JSON, que é o que a Caixa de entrada usa.
 */
final class ImapReaderReadMessageTest extends TestCase
{
    private function ler(string $structure, array $parts, string $subject = 'RE: Automação de processos comerciais', string $raw = ''): array
    {
        if (function_exists('imap_open')) $this->markTestSkipped('Extensão imap instalada: não dá para simular as funções.');
        $script = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($script, '<?php error_reporting(E_ALL); ini_set("display_errors", "stderr");
            foreach (["IMAP_OPENTIMEOUT","FT_UID","FT_PEEK","SE_UID","ST_UID","SA_UIDNEXT"] as $i => $c) define($c, 1 << $i);
            class EmailAccount { static function decryptPassword($p) { return $p; } }
            class Config { static function get($k, $d = null) { return $d; } }
            foreach (["MailTextRules","ImapDateRules","EmailThreadRules","ImapReader"] as $c) require ' . var_export(BASE_PATH . '/app/core/', true) . ' . $c . ".php";
            $parts = unserialize(base64_decode(' . var_export(base64_encode(serialize($parts)), true) . '));
            function imap_timeout(...$a) {} function imap_open(...$a) { return true; } function imap_close($c) {} function imap_setflag_full(...$a) { return true; }
            function imap_msgno($c, $u) { return 1; }
            function imap_headerinfo($c, $n) { return (object) ["subject" => ' . var_export($subject, true) . ', "date" => "Tue, 15 Dec 2026 10:00:00 -0300 (BRT)",
                "from" => [(object) ["mailbox" => "denilson", "host" => "empresa.test", "personal" => "Denilson"]], "to" => [(object) ["mailbox" => "evelyn"]]]; }
            function imap_mime_header_decode($t) { return [(object) ["charset" => "default", "text" => $t]]; }
            function imap_fetchstructure(...$a) { return ' . $structure . '; }
            function imap_fetchbody($c, $u, $n, $f) { global $parts; return $parts[$n] ?? ""; }
            function imap_body(...$a) { return base64_decode("' . base64_encode($raw) . '"); }
            $r = new ImapReader(["imap_host" => "x", "smtp_username" => "x", "smtp_password" => "x"]);
            $r->connect();
            echo json_encode(["message" => $r->readMessage(9)]);');
        $p = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($p);
        unlink($script);
        $d = json_decode($out, true);
        $this->assertIsArray($d, "resposta vazia ou inválida: {$out}{$err}");
        $this->assertSame('', $err);
        return $d['message'];
    }

    private static function cp(string $s): string { return mb_convert_encoding($s, 'Windows-1252', 'UTF-8'); }

    public function testRespostaComCodificacaoErradaAbre(): void
    {
        $part = fn($sub, $cs) => '(object)["type"=>0,"subtype"=>"' . $sub . '","encoding"=>1,"parameters"=>[(object)["attribute"=>"charset","value"=>"' . $cs . '"]]]';
        $m = $this->ler('(object)["type"=>1,"subtype"=>"ALTERNATIVE","parts"=>[' . $part('PLAIN', 'us-ascii') . ',' . $part('HTML', 'utf-8') . ']]',
            ['1' => self::cp('Olá, não tenho interesse'), '2' => self::cp('<p>Olá, não tenho interesse</p>')], self::cp('RE: Automação de processos comerciais'));
        $this->assertSame('RE: Automação de processos comerciais', $m['subject']);
        $this->assertSame('Olá, não tenho interesse', $m['body_text']);
        $this->assertSame('<p>Olá, não tenho interesse</p>', $m['body_html']);
        $this->assertSame('2026-12-15 10:00:00', $m['date']);
    }

    public function testEmailQueEhSoUmArquivoViraAnexo(): void
    {
        $m = $this->ler('(object)["type"=>3,"subtype"=>"PDF","encoding"=>3,"bytes"=>10,"parameters"=>[(object)["attribute"=>"name","value"=>"proposta.pdf"]]]', ['1' => base64_encode("%PDF\xFF\xFE")]);
        $this->assertSame('proposta.pdf', $m['attachments'][0]['filename']);
        $this->assertSame('', $m['body_text']);
    }

    public function testSemEstruturaMostraOTextoComoVeio(): void
    {
        $this->assertSame('Olá', $this->ler('false', [], 'x', self::cp('Olá'))['body_text']);
    }
}
