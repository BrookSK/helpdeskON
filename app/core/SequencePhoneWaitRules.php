<?php

/**
 * Bloco de WhatsApp com lead ainda sem telefone (pura, sem banco).
 *
 * Na prospecção automática a Apollo quase nunca traz o telefone na busca: ele
 * é pedido pelo bloco "Revelar telefone" e chega minutos depois, por webhook.
 * Antes o bloco de WhatsApp vinha logo em seguida, via o lead sem telefone e
 * era pulado — por isso os leads da prospecção automática ficavam sem a
 * mensagem. Agora, enquanto o telefone estiver a caminho, o bloco espera.
 */
final class SequencePhoneWaitRules
{
    /** Quanto tempo esperar o telefone da Apollo antes de desistir. */
    public const MAX_WAIT_HOURS = 24;
    /** De quanto em quanto tempo conferir se o telefone chegou. */
    public const RECHECK_MINUTES = 10;

    public const SEND = 'send';
    public const WAIT = 'wait';
    public const SKIP = 'skip';

    /** Motivos de pular o bloco sem telefone. */
    public const REASON_NOT_REQUESTED = 'not_requested';
    public const REASON_TIMEOUT = 'timeout';
    public const REASON_NOT_FOUND = 'not_found';

    /**
     * @param bool     $hasPhone       o lead já tem telefone
     * @param bool     $revealPending  o telefone foi pedido à Apollo e ainda não voltou
     * @param int|null $waitingSince   desde quando o bloco está esperando (null = começou agora)
     */
    public static function decide(bool $hasPhone, bool $revealPending, ?int $waitingSince, int $now): string
    {
        if ($hasPhone) return self::SEND;
        if (!$revealPending) return self::SKIP;
        $since = $waitingSince ?: $now;
        return ($now - $since) < self::MAX_WAIT_HOURS * 3600 ? self::WAIT : self::SKIP;
    }

    public static function nextCheckTs(int $now): int
    {
        return $now + self::RECHECK_MINUTES * 60;
    }

    /** Texto do histórico na primeira espera. */
    public static function waitLabel(): string
    {
        return 'Aguardando o telefone pedido à Apollo para enviar o WhatsApp (confere a cada '
            . self::RECHECK_MINUTES . ' min, por até ' . self::MAX_WAIT_HOURS . 'h).';
    }

    /** Texto do histórico quando o bloco é pulado sem telefone. */
    public static function skipLabel(string $reason): string
    {
        if ($reason === self::REASON_TIMEOUT) {
            return 'Lead sem telefone: a Apollo não devolveu o telefone em ' . self::MAX_WAIT_HOURS . 'h. Bloco de WhatsApp pulado.';
        }
        if ($reason === self::REASON_NOT_FOUND) {
            return 'Lead sem telefone: a Apollo não encontrou o telefone deste lead. Bloco de WhatsApp pulado.';
        }
        return 'Lead sem telefone: bloco de WhatsApp pulado. Na prospecção automática, coloque o bloco "Revelar telefone (Apollo)" antes do WhatsApp.';
    }
}
