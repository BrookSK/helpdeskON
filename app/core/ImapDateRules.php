<?php

/**
 * Data de uma mensagem lida por IMAP.
 *
 * Alguns servidores (Postfix, provedores brasileiros) mandam o cabeçalho Date
 * com um comentário que o strtotime não entende, ex.:
 *   "Thu, 10 Dec 2026 15:53:01 +0000 (GMT+00:00)"
 * Antes a data virava 0 e a Caixa de entrada mostrava "31/12 21:00".
 * Aqui o comentário é removido e, se ainda assim não der, usa a data de
 * chegada informada pelo servidor IMAP (udate).
 */
final class ImapDateRules
{
    /**
     * @param string|null $header valor do cabeçalho Date
     * @param int|null    $udate  data de chegada no servidor (timestamp)
     * @return string|null 'Y-m-d H:i:s' no fuso do sistema; null se nada for legível
     */
    public static function toSql(?string $header, ?int $udate = null): ?string
    {
        $ts = self::parse($header);
        if ($ts === null && $udate) $ts = $udate;
        return $ts === null ? null : date('Y-m-d H:i:s', $ts);
    }

    public static function parse(?string $header): ?int
    {
        $h = trim((string) $header);
        if ($h === '') return null;
        $ts = strtotime($h);
        if ($ts === false || $ts <= 0) {
            $clean = trim(preg_replace('/\s*\([^)]*\)/', '', $h));
            $ts = $clean !== '' ? strtotime($clean) : false;
        }
        return ($ts === false || $ts <= 0) ? null : $ts;
    }
}
