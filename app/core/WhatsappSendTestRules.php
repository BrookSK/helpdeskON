<?php

/**
 * Regras puras do "Teste de envio" do WhatsApp: uma mensagem repetida a cada N
 * minutos para um número, saindo de uma ou mais conexões (instâncias).
 *
 * Modos:
 *  - alternate: a cada intervalo sai UMA mensagem, e a conexão muda a cada envio
 *    (rodízio na ordem escolhida). Com uma só conexão, sai sempre por ela.
 *  - all: a cada intervalo sai uma mensagem de CADA conexão escolhida.
 *
 * Sem banco e sem rede: validação, rodízio, horários e texto da mensagem.
 */
final class WhatsappSendTestRules
{
    public const MODE_ALTERNATE = 'alternate';
    public const MODE_ALL = 'all';
    public const MODES = [self::MODE_ALTERNATE, self::MODE_ALL];

    public const DEFAULT_INTERVAL = 15;
    public const MIN_INTERVAL = 1;
    public const MAX_INTERVAL = 1440; // 24 h
    public const MAX_MESSAGE = 1000;
    public const MAX_NAME = 120;
    public const DEFAULT_NAME = 'Teste de envio';

    /** Mensagem usada quando o campo fica em branco. */
    public static function defaultMessage(): string
    {
        return 'Teste de envio {data_hora} - conexão {conexao} (nº {numero})';
    }

    /** Só os dígitos do telefone (ex.: "+55 (51) 99999-1234" vira "5551999991234"). */
    public static function normalizePhone($phone): string
    {
        return preg_replace('/\D+/', '', (string)$phone) ?? '';
    }

    /** Telefone com DDI/DDD: entre 10 e 15 dígitos. */
    public static function isValidPhone($phone): bool
    {
        $len = strlen(self::normalizePhone($phone));
        return $len >= 10 && $len <= 15;
    }

    /**
     * Lista de ids de conexões a partir de array ou texto "1,2,3": só inteiros
     * positivos, sem repetir, na ordem em que vieram.
     *
     * @param array|string|null $raw
     * @return int[]
     */
    public static function parseInstanceIds($raw): array
    {
        if ($raw === null || $raw === '') return [];
        $parts = is_array($raw) ? $raw : explode(',', (string)$raw);
        $out = [];
        foreach ($parts as $p) {
            $p = trim((string)$p);
            if ($p === '' || !ctype_digit($p)) continue;
            $n = (int)$p;
            if ($n > 0 && !in_array($n, $out, true)) $out[] = $n;
        }
        return $out;
    }

    /**
     * Valida e normaliza o formulário.
     *
     * @param array $in               name, phone, message, instance_ids, mode, interval_minutes
     * @param int[] $validInstanceIds ids de conexões que existem
     * @return array{ok:bool, error:?string, data:array}
     */
    public static function validate(array $in, array $validInstanceIds): array
    {
        $fail = fn(string $e) => ['ok' => false, 'error' => $e, 'data' => []];

        $name = trim((string)($in['name'] ?? ''));
        if ($name === '') $name = self::DEFAULT_NAME;
        if (mb_strlen($name) > self::MAX_NAME) return $fail('O nome pode ter no máximo ' . self::MAX_NAME . ' caracteres.');

        $phone = self::normalizePhone($in['phone'] ?? '');
        if (!self::isValidPhone($phone)) {
            return $fail('Informe o número com DDI e DDD (de 10 a 15 dígitos). Ex.: 5551999991234.');
        }

        $message = trim((string)($in['message'] ?? ''));
        if ($message === '') $message = self::defaultMessage();
        if (mb_strlen($message) > self::MAX_MESSAGE) return $fail('A mensagem pode ter no máximo ' . self::MAX_MESSAGE . ' caracteres.');

        $ids = self::parseInstanceIds($in['instance_ids'] ?? []);
        if (!$ids) return $fail('Escolha pelo menos uma conexão de WhatsApp.');
        foreach ($ids as $id) {
            if (!in_array($id, $validInstanceIds, true)) return $fail('Uma das conexões escolhidas não existe mais.');
        }

        $mode = (string)($in['mode'] ?? self::MODE_ALTERNATE);
        if (!in_array($mode, self::MODES, true)) return $fail('Modo de envio inválido.');

        $rawInterval = trim((string)($in['interval_minutes'] ?? ''));
        if ($rawInterval === '') $rawInterval = (string)self::DEFAULT_INTERVAL;
        if (!ctype_digit($rawInterval)) return $fail('O intervalo precisa ser um número inteiro de minutos.');
        $interval = (int)$rawInterval;
        if ($interval < self::MIN_INTERVAL || $interval > self::MAX_INTERVAL) {
            return $fail('O intervalo deve ficar entre ' . self::MIN_INTERVAL . ' e ' . self::MAX_INTERVAL . ' minutos.');
        }

        return ['ok' => true, 'error' => null, 'data' => [
            'name' => $name,
            'phone' => $phone,
            'message' => $message,
            'instance_ids' => implode(',', $ids),
            'mode' => $mode,
            'interval_minutes' => $interval,
        ]];
    }

    /**
     * Conexões que enviam neste disparo.
     *  - all: todas, na ordem escolhida.
     *  - alternate: a próxima depois de $lastInstanceId (volta à primeira no fim da
     *    lista); se a última não está mais na lista, ou ainda não houve envio, a primeira.
     *
     * @param int[] $ids
     * @return int[]
     */
    public static function pickInstances(array $ids, string $mode, ?int $lastInstanceId): array
    {
        $ids = array_values($ids);
        if (!$ids) return [];
        if ($mode === self::MODE_ALL) return $ids;
        $pos = $lastInstanceId === null ? false : array_search($lastInstanceId, $ids, true);
        if ($pos === false) return [$ids[0]];
        return [$ids[($pos + 1) % count($ids)]];
    }

    /** Próximo disparo: agora + intervalo (não acumula atrasos se o cron ficou parado). */
    public static function nextRunAt(\DateTimeInterface $now, int $intervalMinutes): string
    {
        $minutes = max(self::MIN_INTERVAL, $intervalMinutes);
        return \DateTimeImmutable::createFromInterface($now)->modify("+{$minutes} minutes")->format('Y-m-d H:i:s');
    }

    /** O disparo já venceu? Sem horário definido conta como vencido. */
    public static function isDue(?string $nextRunAt, \DateTimeInterface $now): bool
    {
        if ($nextRunAt === null || $nextRunAt === '') return true;
        $t = strtotime($nextRunAt);
        return $t === false || $t <= $now->getTimestamp();
    }

    /**
     * Troca {data_hora}, {conexao} e {numero} no texto. {numero} é o contador de
     * envios do teste (1, 2, 3...), útil para a mensagem nunca sair repetida.
     *
     * @param array{data_hora?:string, conexao?:string, numero?:int|string} $vars
     */
    public static function renderMessage(string $template, array $vars): string
    {
        return strtr($template, [
            '{data_hora}' => (string)($vars['data_hora'] ?? ''),
            '{conexao}' => (string)($vars['conexao'] ?? ''),
            '{numero}' => (string)($vars['numero'] ?? ''),
        ]);
    }

    /** "a cada 15 min", "a cada 1 h", "a cada 1 h 30 min". */
    public static function intervalLabel(int $minutes): string
    {
        $minutes = max(1, $minutes);
        if ($minutes < 60) return "a cada {$minutes} min";
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return $m === 0 ? "a cada {$h} h" : "a cada {$h} h {$m} min";
    }
}
