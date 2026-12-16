<?php
/**
 * Texto de e-mail recebido → sempre UTF-8 válido.
 *
 * Há programas que declaram uma codificação e mandam outra (ou nenhuma, ou uma que o
 * servidor não conhece). Um único byte inválido fazia o json_encode falhar e a Caixa de
 * entrada mostrar "Erro ao carregar o e-mail.".
 */
final class MailTextRules
{
    /** @param string|null $charset codificação declarada na mensagem */
    public static function toUtf8($text, ?string $charset = null): string
    {
        $text = (string) $text;
        if ($text === '') return '';
        $cs = strtoupper(trim((string) $charset, " \t\r\n\"'"));

        if (!in_array($cs, ['', 'DEFAULT', 'UTF-8', 'UTF8', 'US-ASCII', 'ASCII'], true)) {
            // ISO-8859-1 declarado costuma ser Windows-1252 de fato (aspas, travessão, €).
            $from = in_array($cs, ['ISO-8859-1', 'ISO8859-1', 'LATIN1', 'WINDOWS-1252', 'CP1252'], true) ? 'WINDOWS-1252' : $cs;
            $out = @iconv($from, 'UTF-8', $text);
            if ($out === false) $out = @iconv($from, 'UTF-8//IGNORE', $text);
            if ($out !== false && $out !== '' && mb_check_encoding($out, 'UTF-8')) return $out;
        }

        if (mb_check_encoding($text, 'UTF-8')) return $text;
        $out = @mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        return mb_scrub(is_string($out) ? $out : $text, 'UTF-8');
    }
}
