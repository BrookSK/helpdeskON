<?php

/**
 * Ritmo de envio dos e-mails das sequências (proteção contra spam).
 *
 * Cada sequência define "no máximo N e-mails a cada M minutos". O limite vale
 * por CONTA de e-mail (o risco de spam é da conta), somando os e-mails de
 * sequência de todas as sequências que usam a conta. Janela deslizante: pode
 * enviar se a conta mandou menos de N nos últimos M minutos; senão, o próximo
 * sai quando o N-ésimo envio mais recente completar M minutos. Na prática saem
 * 8, espera 10 min, saem mais 8.
 *
 * Não grava "próxima hora": tudo vem dos envios já registrados, então o cron
 * pode reconferir quantas vezes quiser sem encurtar a espera.
 */
final class EmailPacingRules
{
    public const DEFAULT_SIZE = 8;
    public const DEFAULT_INTERVAL = 10;
    public const MAX_SIZE = 500;
    public const MAX_INTERVAL = 240;

    /**
     * Normaliza o ritmo vindo do formulário ou do banco.
     * Vazio/null usa o padrão (8 a cada 10). Valores fora dos limites são ajustados.
     * @return int[] [tamanho do lote, intervalo em minutos]
     */
    public static function normalize($size, $interval): array
    {
        $blank = fn($v) => $v === null || (is_string($v) && trim($v) === '');
        $s = $blank($size) ? self::DEFAULT_SIZE : max(0, min(self::MAX_SIZE, (int) $size));
        $i = $blank($interval) ? self::DEFAULT_INTERVAL : max(0, min(self::MAX_INTERVAL, (int) $interval));
        return [$s, $i];
    }

    /** 0 em qualquer um desliga o ritmo. */
    public static function isEnabled(int $size, int $interval): bool
    {
        return $size > 0 && $interval > 0;
    }

    /**
     * Quando a conta pode mandar o próximo e-mail de sequência.
     * @param int[] $sentTs momentos dos envios da conta nos últimos M minutos (qualquer ordem)
     * @return int timestamp liberado (0 = já pode)
     */
    public static function nextAllowedTs(array $sentTs, int $size, int $interval, int $now): int
    {
        if (!self::isEnabled($size, $interval)) return 0;
        $window = $interval * 60;
        $recent = array_values(array_filter(array_map('intval', $sentTs), fn($t) => $t > $now - $window));
        if (count($recent) < $size) return 0;
        rsort($recent);
        $allowed = $recent[$size - 1] + $window; // o N-ésimo mais recente sai da janela
        return $allowed > $now ? $allowed : 0;
    }

    /**
     * Quantos e-mails o ritmo deixa sair em $seconds de janela de envio
     * (o primeiro lote sai na hora, depois um lote a cada intervalo).
     * null = sem limite (ritmo desligado).
     */
    public static function capacity(int $seconds, int $size, int $interval): ?int
    {
        if (!self::isEnabled($size, $interval)) return null;
        if ($seconds <= 0) return 0;
        return (intdiv($seconds, $interval * 60) + 1) * $size;
    }

    /** Texto para o histórico do lead. */
    public static function waitLabel(int $allowedTs, int $now, int $size, int $interval): string
    {
        $mins = (int) ceil(max(0, $allowedTs - $now) / 60);
        return "Aguardando o ritmo de envio de e-mail ({$size} a cada {$interval} min, proteção contra spam): envia por volta de "
            . date('H:i', $allowedTs) . ($mins > 0 ? " (em {$mins} min)." : '.');
    }
}
