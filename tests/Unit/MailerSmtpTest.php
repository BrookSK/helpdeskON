<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * O Mailer do sistema contra um servidor SMTP falso. Roda em outro processo porque no
 * ambiente de teste o Mailer não envia (aqui as configurações são dublês, sem banco).
 */
final class MailerSmtpTest extends TestCase
{
    /** @return array{result:array, data:string} */
    private function enviar(string $rcptReply, string $subject, string $body, string $to = 'cliente@empresa.test'): array
    {
        $srv = stream_socket_server('tcp://127.0.0.1:0');
        $port = substr(strrchr(stream_socket_get_name($srv, false), ':'), 1);
        $script = tempnam(sys_get_temp_dir(), 'mlr');
        file_put_contents($script, '<?php
            class Config { static function get($k, $d = null) { return ["smtp_host" => "127.0.0.1", "smtp_port" => ' . $port . ', "smtp_encryption" => "none", "smtp_from_email" => "sistema@on.test", "smtp_from_name" => "ON Soluções"][$k] ?? $d; } }
            class TicketNotificationService { static function externalAlertsDisabled() { return false; } }
            class Logger { static function error($m, $c = []) {} }
            class EmailMessageService { static function signatureHtml() { return ""; } }
            require ' . var_export(BASE_PATH . '/app/core/Mailer.php', true) . ';
            $a = json_decode(base64_decode($argv[1]), true);
            $ok = Mailer::send($a[0], $a[1], $a[2]);
            echo json_encode(["ok" => $ok, "error" => Mailer::lastError()]);');
        $p = proc_open([PHP_BINARY, $script, base64_encode(json_encode([$to, $subject, $body]))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $data = '';
        if ($c = @stream_socket_accept($srv, $to === 'invalido' ? 1 : 10)) {
            fwrite($c, "220 falso\r\n");
            while (($l = fgets($c)) !== false) {
                if (stripos($l, 'RCPT') === 0) fwrite($c, $rcptReply . "\r\n");
                elseif (stripos($l, 'DATA') === 0) {
                    fwrite($c, "354 ok\r\n");
                    while (($d = fgets($c)) !== false && rtrim($d, "\r\n") !== '.') $data .= $d;
                    fwrite($c, "250 ok\r\n");
                } else fwrite($c, "250 ok\r\n");
            }
            fclose($c);
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($p);
        unlink($script);
        $r = json_decode($out, true);
        $this->assertIsArray($r, $out . $err);
        return ['result' => $r, 'data' => $data];
    }

    public function testConviteChegaInteiroComAcentosELinhaLonga(): void
    {
        $body = "<p>Olá, reunião confirmada</p>\r\n.\r\n" . str_repeat('ã', 2000) . '<p>fim</p>';
        $r = $this->enviar('250 ok', 'Convite de Reunião — Diagnóstico de automação comercial', $body);
        $this->assertSame(['ok' => true, 'error' => ''], $r['result']);
        [$head, $enc] = explode("\r\n\r\n", $r['data'], 2);
        $this->assertSame($body, base64_decode($enc));
        $this->assertDoesNotMatchRegularExpression('/[^\x00-\x7F]/', $r['data'], 'só ASCII na conexão');
        $this->assertLessThanOrEqual(998, max(array_map('strlen', explode("\r\n", $r['data']))));
        $this->assertStringContainsString('Message-ID: <', $head);
        $this->assertSame('Convite de Reunião — Diagnóstico de automação comercial', iconv_mime_decode_headers($head, 0, 'UTF-8')['Subject']);
    }

    public function testDestinatarioRecusadoDevolveOMotivo(): void
    {
        $r = $this->enviar('550 5.7.1 relay denied', 'x', 'y');
        $this->assertSame(['ok' => false, 'error' => 'o servidor de e-mail recusou o destinatário'], $r['result']);
        $this->assertSame('', $r['data'], 'não manda o conteúdo');
    }

    public function testEnderecoInvalidoNemConecta(): void
    {
        $r = $this->enviar('250 ok', 'x', 'y', 'invalido');
        $this->assertSame('endereço de e-mail inválido', $r['result']['error']);
    }
}
