<?php
/**
 * Regra pura: o que fazer quando o envio de WhatsApp da sequência falha.
 *
 * Falha TEMPORÁRIA (instância desconectada, Evolution fora do ar, timeout,
 * HTTP 5xx) não pode fazer o lead pular a mensagem: tenta de novo mais tarde,
 * até MAX_ATTEMPTS vezes. Falha DEFINITIVA (número sem WhatsApp, mensagem
 * vazia) segue o fluxo, como antes.
 */
final class WhatsappSendRetryRules
{
    public const MAX_ATTEMPTS = 6;      // ~6 tentativas
    public const RETRY_MINUTES = 30;    // a cada 30 min

    public static function isTransient(string $error): bool
    {
        $e = mb_strtolower($error);
        if (strpos($e, 'sem whatsapp') !== false || strpos($e, 'mensagem vazia') !== false) return false;
        foreach (['não está conectada', 'nao esta conectada', 'nenhuma instância', 'nenhuma instancia', 'indisponível', 'indisponivel',
                  'connection closed', 'timeout', 'timed out', 'could not resolve', 'curl', 'http 5', 'http 0', 'erro interno'] as $k) {
            if (strpos($e, $k) !== false) return true;
        }
        return false;
    }

    /** @param int $failedAttempts falhas já registradas neste bloco para o lead (sem contar a atual) */
    public static function shouldRetry(string $error, int $failedAttempts): bool
    {
        return self::isTransient($error) && $failedAttempts < self::MAX_ATTEMPTS - 1;
    }
}
