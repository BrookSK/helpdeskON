<?php
/**
 * Regra pura: o que fazer quando o e-mail de uma sequência não sai.
 *
 * Objetivo: nenhum lead perde e-mail e todos recebem na ordem da sequência.
 *  - Falha TEMPORÁRIA (limite de envio do servidor, 4xx, conexão, autenticação,
 *    erro desconhecido): o lead NÃO avança; o mesmo e-mail é reenviado depois e
 *    tem prioridade sobre os envios novos da mesma conta.
 *  - Falha DEFINITIVA do destinatário (endereço inexistente/recusado): não adianta
 *    reenviar; registra a falha e segue o fluxo (o bounce trata o resto).
 *  - Envio BLOQUEADO por regra (descadastrado, sem interesse, bounce): não é falha
 *    de envio; segue como antes.
 *  - Depois de MAX_RETRIES tentativas, o lead para com status de falha (visível),
 *    em vez de pular o e-mail em silêncio.
 */
final class EmailSendRetryRules
{
    public const MAX_RETRIES = 72;            // 72 x 60 min = 3 dias tentando
    public const RATE_LIMIT_MINUTES = 60;     // limite de envio: espera a cota voltar
    public const RETRY_MINUTES = 30;          // demais falhas temporárias

    public const KIND_RATE_LIMIT = 'rate_limit';
    public const KIND_ACCOUNT = 'account';    // conexão/autenticação da conta de envio
    public const KIND_TEMPORARY = 'temporary';
    public const KIND_RECIPIENT = 'recipient';
    public const KIND_BLOCKED = 'blocked';

    public const ACTION_RETRY = 'retry';
    public const ACTION_GIVE_UP = 'give_up';
    public const ACTION_FAIL = 'fail';

    /** Marca usada no detalhe do registro para identificar a espera da cota da conta. */
    public const ACCOUNT_WAIT_LABEL = 'Conta de envio no limite';

    private const RATE_LIMIT = [
        'limit on the number of allowed outgoing', 'sending limit', 'rate limit', 'ratelimit', 'too many',
        'quota', 'exceeded', 'throttl', 'try again later', 'temporarily deferred', 'conta de envio no limite',
    ];
    private const ACCOUNT = [
        'smtp connect', 'could not connect', 'connection refused', 'connection timed out', 'connection closed',
        'timed out', 'timeout', 'could not authenticate', 'authentication', '535', 'getaddrinfo', 'could not resolve',
        'network is unreachable', 'ssl', 'tls',
    ];
    private const BLOCKED = ['descadastrado', 'sem interesse', 'bounce definitivo', 'envio bloqueado'];
    private const RECIPIENT = [
        'user unknown', 'unknown user', 'no such user', 'does not exist', 'mailbox not found', 'mailbox unavailable',
        'recipient address rejected', 'invalid recipient', 'address rejected', 'invalid address', 'recipient rejected',
        'account disabled', 'mailbox disabled',
    ];

    /** @return array{kind:string, account_wide:bool} */
    public static function classify(string $error): array
    {
        $e = mb_strtolower($error);
        $has = static function (array $needles) use ($e): bool {
            foreach ($needles as $n) if (strpos($e, $n) !== false) return true;
            return false;
        };

        if ($has(self::BLOCKED)) return ['kind' => self::KIND_BLOCKED, 'account_wide' => false];
        // Limite de envio vem até como 5xx (ex.: Microsoft "554 5.7.0 ... Try again later"): é temporário.
        if ($has(self::RATE_LIMIT)) return ['kind' => self::KIND_RATE_LIMIT, 'account_wide' => true];
        if ($has(self::ACCOUNT)) return ['kind' => self::KIND_ACCOUNT, 'account_wide' => true];
        // Código SMTP 4xx (ou status estendido 4.x.x) = temporário do destinatário.
        if (preg_match('/(^|\D)4\d\d(\D|$)|(^|\D)4\.\d{1,3}\.\d{1,3}/', $e)) return ['kind' => self::KIND_TEMPORARY, 'account_wide' => false];
        if ($has(self::RECIPIENT) || preg_match('/(^|\D)5\.1\.\d{1,3}/', $e)) return ['kind' => self::KIND_RECIPIENT, 'account_wide' => false];
        // Desconhecido: na dúvida, reenvia (o pior caso é tentar de novo, não perder o e-mail).
        return ['kind' => self::KIND_TEMPORARY, 'account_wide' => false];
    }

    /**
     * @param int $previousRetries reenvios já agendados para este e-mail (sem contar a falha atual)
     * @return array{action:string, kind:string, account_wide:bool, delay_minutes:int}
     */
    public static function decide(string $error, int $previousRetries): array
    {
        $c = self::classify($error);
        if (in_array($c['kind'], [self::KIND_BLOCKED, self::KIND_RECIPIENT], true)) {
            return $c + ['action' => self::ACTION_FAIL, 'delay_minutes' => 0];
        }
        if ($previousRetries >= self::MAX_RETRIES) {
            return $c + ['action' => self::ACTION_GIVE_UP, 'delay_minutes' => 0];
        }
        $delay = $c['kind'] === self::KIND_RATE_LIMIT ? self::RATE_LIMIT_MINUTES : self::RETRY_MINUTES;
        return $c + ['action' => self::ACTION_RETRY, 'delay_minutes' => $delay];
    }

    /** Texto do registro de execução para um reenvio agendado. */
    public static function retryLabel(int $attempt, int $delayMinutes, string $error): string
    {
        return 'Não enviado (tentativa ' . $attempt . '). Reenvio em ' . $delayMinutes . ' min, antes dos envios novos: ' . $error;
    }
}
