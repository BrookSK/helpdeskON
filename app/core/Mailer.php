<?php

class Mailer
{
    /** Por que o último send() não enviou, em português ('' = enviou). */
    private static $lastError = '';

    public static function lastError(): string
    {
        return self::$lastError;
    }

    /** Registra o motivo (antes o envio falhava sem nenhum rastro) e devolve false. */
    private static function fail(string $reason, $to, string $detail = ''): bool
    {
        self::$lastError = $reason;
        Logger::error('[Mailer] ' . $reason, ['to' => $to, 'resposta' => trim($detail)]);
        return false;
    }

    /**
     * Envia email usando SMTP configurado no sistema.
     * Usa fsockopen para conexão SMTP direta (sem dependências externas).
     */
    /**
     * Anexa a assinatura padrão ao corpo, de forma idempotente. Não adiciona se:
     *  - o corpo já contém o marcador da assinatura (data-onsolu-signature); ou
     *  - o corpo já é o template institucional (self::template), que tem rodapé próprio.
     */
    public static function withSignature($htmlBody)
    {
        $body = (string) $htmlBody;
        if (strpos($body, 'data-onsolu-signature') !== false) return $body;
        if (strpos($body, 'ON Solutions Helpdesk') !== false || strpos($body, 'data-onsolu-template') !== false) return $body; // template institucional
        try {
            return $body . EmailMessageService::signatureHtml();
        } catch (\Throwable $e) {
            return $body;
        }
    }

    /**
     * @param array $attachments lista de anexos: cada item ['name','content','mime'].
     *                           'content' é o conteúdo binário do arquivo.
     */
    public static function send($to, $subject, $htmlBody, array $attachments = [])
    {
        self::$lastError = '';
        $to = trim((string) $to);
        if (TicketNotificationService::externalAlertsDisabled()) {
            self::$lastError = 'envio desligado no ambiente de teste';
            return false;
        }
        $host = Config::get('smtp_host');
        $port = Config::get('smtp_port', '587');
        $user = Config::get('smtp_username');
        $pass = Config::get('smtp_password');
        $encryption = Config::get('smtp_encryption', 'tls');
        $fromName = Config::get('smtp_from_name') ?: (Brand::current()->name() . ' Helpdesk');
        $fromEmail = Config::get('smtp_from_email');

        if (empty($host) || empty($fromEmail)) {
            return self::fail('servidor de e-mail do sistema não configurado', $to);
        }
        // Endereço vira comando SMTP: só aceita um endereço válido.
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return self::fail('endereço de e-mail inválido', $to);
        }

        // Assinatura padrão em todo e-mail. Idempotente: não duplica se já houver
        // o marcador da assinatura nem quando o corpo já é o template institucional
        // (self::template), que traz identidade e rodapé próprios.
        $htmlBody = self::withSignature($htmlBody);

        // Tentar enviar via SMTP nativo com fsockopen
        try {
            $prefix = ($encryption === 'ssl') ? 'ssl://' : '';
            $socket = @fsockopen($prefix . $host, (int)$port, $errno, $errstr, 10);

            if (!$socket) {
                // Fallback para mail() nativo
                Logger::error('[Mailer] não conectou ao SMTP; usando mail()', ['host' => $host, 'erro' => "{$errno} {$errstr}"]);
                return self::sendViaMail($to, $subject, $htmlBody, $fromName, $fromEmail, $attachments);
            }

            $response = fgets($socket, 512);
            if (substr($response, 0, 3) !== '220') {
                fclose($socket);
                return self::sendViaMail($to, $subject, $htmlBody, $fromName, $fromEmail, $attachments);
            }

            // EHLO
            fwrite($socket, "EHLO localhost\r\n");
            self::readResponse($socket);

            // STARTTLS se necessário
            if ($encryption === 'tls') {
                fwrite($socket, "STARTTLS\r\n");
                self::readResponse($socket);
                stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                fwrite($socket, "EHLO localhost\r\n");
                self::readResponse($socket);
            }

            // AUTH LOGIN
            if ($user && $pass) {
                fwrite($socket, "AUTH LOGIN\r\n");
                self::readResponse($socket);
                fwrite($socket, base64_encode($user) . "\r\n");
                self::readResponse($socket);
                fwrite($socket, base64_encode($pass) . "\r\n");
                $authResponse = self::readResponse($socket);
                if (substr($authResponse, 0, 3) !== '235') {
                    fclose($socket);
                    return self::fail('o servidor de e-mail recusou o usuário ou a senha', $to, $authResponse);
                }
            }

            // MAIL FROM
            fwrite($socket, "MAIL FROM:<{$fromEmail}>\r\n");
            $r = self::readResponse($socket);
            if (substr($r, 0, 1) !== '2') {
                fclose($socket);
                return self::fail('o servidor de e-mail recusou o remetente', $to, $r);
            }

            // RCPT TO
            fwrite($socket, "RCPT TO:<{$to}>\r\n");
            $r = self::readResponse($socket);
            if (substr($r, 0, 1) !== '2') {
                fclose($socket);
                return self::fail('o servidor de e-mail recusou o destinatário', $to, $r);
            }

            // DATA
            fwrite($socket, "DATA\r\n");
            self::readResponse($socket);

            // Headers e body
            $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
            $headers = "From: " . self::encodeHeader($fromName) . " <{$fromEmail}>\r\n";
            $headers .= "To: {$to}\r\n";
            $headers .= "Subject: " . self::encodeHeader($subject) . "\r\n";
            $headers .= "Message-ID: <" . bin2hex(random_bytes(16)) . "@{$domain}>\r\n";
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Date: " . date('r') . "\r\n";
            if (!empty($attachments)) {
                $boundary = 'onbnd_' . bin2hex(random_bytes(8));
                $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n\r\n";
                $headers .= self::multipartBody($htmlBody, $attachments, $boundary);
            } else {
                // Base64: sem linha longa demais, sem linha só com "." e sem byte de 8 bits.
                $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                $headers .= "Content-Transfer-Encoding: base64\r\n\r\n";
                $headers .= chunk_split(base64_encode($htmlBody));
            }

            fwrite($socket, $headers . ".\r\n");
            $dataResponse = self::readResponse($socket);

            fwrite($socket, "QUIT\r\n");
            fclose($socket);

            if (substr($dataResponse, 0, 3) !== '250') {
                return self::fail('o servidor de e-mail recusou a mensagem', $to, $dataResponse);
            }
            return true;

        } catch (Exception $e) {
            return self::sendViaMail($to, $subject, $htmlBody, $fromName, $fromEmail, $attachments);
        }
    }

    /** Cabeçalho com acento vai codificado (RFC 2047) e nunca com quebra de linha. */
    private static function encodeHeader($value): string
    {
        $v = trim(preg_replace('/[\r\n]+/', ' ', (string) $value));
        if (!preg_match('/[^\x20-\x7E]/', $v)) return $v;
        $parts = [];
        foreach (mb_str_split($v, 15, 'UTF-8') as $p) $parts[] = '=?UTF-8?B?' . base64_encode($p) . '?=';
        return implode("\r\n ", $parts);
    }

    /** Monta o corpo multipart/mixed (HTML + anexos em base64). */
    private static function multipartBody(string $htmlBody, array $attachments, string $boundary): string
    {
        $nl = "\r\n";
        $body = "--{$boundary}{$nl}";
        $body .= "Content-Type: text/html; charset=UTF-8{$nl}";
        $body .= "Content-Transfer-Encoding: base64{$nl}{$nl}";
        $body .= chunk_split(base64_encode($htmlBody)) . $nl;
        foreach ($attachments as $att) {
            $name = (string)($att['name'] ?? 'arquivo');
            $mime = (string)($att['mime'] ?? 'application/octet-stream');
            $content = (string)($att['content'] ?? '');
            if ($content === '') continue;
            $body .= "--{$boundary}{$nl}";
            $body .= "Content-Type: {$mime}; name=\"{$name}\"{$nl}";
            $body .= "Content-Transfer-Encoding: base64{$nl}";
            $body .= "Content-Disposition: attachment; filename=\"{$name}\"{$nl}{$nl}";
            $body .= chunk_split(base64_encode($content)) . $nl;
        }
        $body .= "--{$boundary}--{$nl}";
        return $body;
    }

    private static function readResponse($socket)
    {
        $response = '';
        while ($line = fgets($socket, 512)) {
            $response .= $line;
            if (substr($line, 3, 1) === ' ') break;
        }
        return $response;
    }

    private static function sendViaMail($to, $subject, $htmlBody, $fromName, $fromEmail, array $attachments = [])
    {
        if (!empty($attachments)) {
            $boundary = 'onbnd_' . bin2hex(random_bytes(8));
            $headers = implode("\r\n", [
                "MIME-Version: 1.0",
                "Content-Type: multipart/mixed; boundary=\"{$boundary}\"",
                "From: {$fromName} <{$fromEmail}>",
                "Reply-To: {$fromEmail}",
            ]);
            return @mail($to, self::encodeHeader($subject), self::multipartBody($htmlBody, $attachments, $boundary), $headers)
                ?: self::fail('não foi possível conectar ao servidor de e-mail', $to);
        }
        $headers = implode("\r\n", [
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "From: {$fromName} <{$fromEmail}>",
            "Reply-To: {$fromEmail}",
        ]);
        return @mail($to, self::encodeHeader($subject), $htmlBody, $headers)
            ?: self::fail('não foi possível conectar ao servidor de e-mail', $to);
    }

    /**
     * Gera o HTML padrão de email do sistema
     */
    public static function template($title, $bodyContent)
    {
        // Logo configurada nas Settings (exibida acima do nome, quando disponível)
        $logoHtml = '';
        $brand = Brand::current();
        $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        try {
            $logoUrl = $brand->logoUrl();
            if ($logoUrl !== '') {
                $logoHtml = "<div style='margin-bottom:10px;'><img src='{$logoUrl}' alt='" . $h($brand->name()) . "' style='max-height:56px;max-width:200px;'></div>";
            }
        } catch (\Exception $e) {
            $logoHtml = '';
        }
        [$wm1, $wm2] = $brand->wordmark();
        $wm1 = $h($wm1); $wm2 = $h($wm2);
        $footerName = $h($brand->name());

        $font = "'Poppins', Arial, sans-serif";
        $year = date('Y');

        return "
        <html>
        <head>
            <meta charset='UTF-8'>
            <link href='https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap' rel='stylesheet'>
        </head>
        <body data-onsolu-template='1' style='font-family:{$font};background:#f5f7fa;padding:20px;margin:0;'>
            <div style='max-width:560px;margin:0 auto;background:#fff;border-radius:12px;padding:30px;box-shadow:0 2px 10px rgba(0,0,0,0.05);'>
                <div style='text-align:center;margin-bottom:20px;'>
                    {$logoHtml}
                    <div>
                        <span style='font-family:{$font};color:#00BFA6;font-weight:700;font-size:1.4rem;'>{$wm1}</span>
                        <span style='font-family:{$font};font-weight:600;font-size:1.1rem;color:#000;'> {$wm2}</span>
                    </div>
                    <div style='font-family:{$font};font-size:0.8rem;color:#999;margin-top:4px;'>Helpdesk</div>
                </div>
                <h2 style='font-family:{$font};color:#333;font-size:1.2rem;margin-bottom:15px;'>{$title}</h2>
                <div style='font-family:{$font};color:#555;line-height:1.7;font-size:0.9rem;'>
                    {$bodyContent}
                </div>
                <hr style='border:none;border-top:1px solid #eee;margin:25px 0 15px;'>
                <p style='font-family:{$font};color:#aaa;font-size:0.75rem;text-align:center;margin:0;'>{$footerName} Helpdesk &copy; {$year}</p>
            </div>
        </body>
        </html>";
    }
}
