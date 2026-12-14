<?php

/**
 * Métricas Sociais (regras puras): período, variação contra o período anterior,
 * soma dos dashboards da Zernio (um por perfil+rede) e série dia a dia.
 */
final class SocialMetricsRules
{
    public const DEFAULT_DAYS = 7;
    public const PRESETS = [7, 14, 30, 90];
    /** Limite da Zernio para o dashboard. */
    public const MAX_DAYS = 366;

    /** Métricas somáveis do dashboard (totals/previousTotals). */
    public const SUM_KEYS = ['impressions', 'reach', 'likes', 'comments', 'shares', 'saves', 'clicks', 'views'];
    /** Métricas da série diária. */
    public const DAILY_KEYS = ['impressions', 'reach', 'engagement', 'views', 'followersGained'];

    /**
     * Período pedido. $days de um atalho tem prioridade; senão from/to (Y-m-d).
     * Sem nada válido: últimos 7 dias. Até MAX_DAYS dias (corta o início e marca clamped).
     *
     * @return array{from:string,to:string,days:int,preset:?int,clamped:bool,prevFrom:string,prevTo:string}
     */
    public static function period(?string $from, ?string $to, $days = null, ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $days = (int) $days;
        $clamped = false;
        $preset = null;

        $valid = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
        if (in_array($days, self::PRESETS, true) || (!$valid($from) || !$valid($to))) {
            $n = in_array($days, self::PRESETS, true) ? $days : self::DEFAULT_DAYS;
            $preset = $n;
            $to = $today;
            $from = date('Y-m-d', strtotime($today . ' -' . ($n - 1) . ' days'));
        } else {
            if ($from > $to) [$from, $to] = [$to, $from];
            if ($to > $today) $to = $today;
            if ($from > $to) $from = $to;
        }

        $span = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
        if ($span > self::MAX_DAYS) {
            $from = date('Y-m-d', strtotime($to . ' -' . (self::MAX_DAYS - 1) . ' days'));
            $span = self::MAX_DAYS;
            $clamped = true;
        }
        $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
        $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($span - 1) . ' days'));

        return ['from' => $from, 'to' => $to, 'days' => $span, 'preset' => $preset, 'clamped' => $clamped,
            'prevFrom' => $prevFrom, 'prevTo' => $prevTo];
    }

    /** Variação % (1 casa). null quando não há base de comparação. */
    public static function delta($current, $previous): ?float
    {
        if ($current === null || $previous === null) return null;
        $p = (float) $previous;
        if ($p == 0.0) return null;
        return round(((float) $current - $p) / $p * 100, 1);
    }

    /** Interações = curtidas + comentários + compartilhamentos + salvos. */
    public static function interactions(array $totals): ?float
    {
        $keys = ['likes', 'comments', 'shares', 'saves'];
        $has = false;
        $sum = 0.0;
        foreach ($keys as $k) {
            if (isset($totals[$k]) && $totals[$k] !== null) { $has = true; $sum += (float) $totals[$k]; }
        }
        return $has ? $sum : null;
    }

    /**
     * Soma os totais de vários dashboards. engagementRate: o próprio quando há um só;
     * com vários, média ponderada pelas impressões (ou simples, sem impressões).
     */
    public static function sumTotals(array $list): array
    {
        $out = [];
        foreach (self::SUM_KEYS as $k) {
            $has = false; $sum = 0.0;
            foreach ($list as $t) {
                if (isset($t[$k]) && $t[$k] !== null) { $has = true; $sum += (float) $t[$k]; }
            }
            $out[$k] = $has ? $sum : null;
        }
        $rates = array_values(array_filter($list, fn($t) => isset($t['engagementRate']) && $t['engagementRate'] !== null));
        if (count($rates) === 1) {
            $out['engagementRate'] = (float) $rates[0]['engagementRate'];
        } elseif ($rates) {
            $w = 0.0; $acc = 0.0;
            foreach ($rates as $t) { $wi = (float) ($t['impressions'] ?? 0); $w += $wi; $acc += $wi * (float) $t['engagementRate']; }
            $out['engagementRate'] = $w > 0 ? round($acc / $w, 2) : round(array_sum(array_map(fn($t) => (float) $t['engagementRate'], $rates)) / count($rates), 2);
        } else {
            $out['engagementRate'] = null;
        }
        $out['interactions'] = self::interactions($out);
        return $out;
    }

    /**
     * Série diária somada por data, com todos os dias do período (dia sem dado = 0).
     *
     * @param array $dailyLists lista de arrays `daily` dos dashboards
     * @return array<int,array> [{date, impressions, reach, engagement, views, followersGained}]
     */
    public static function mergeDaily(array $dailyLists, string $from, string $to): array
    {
        $byDate = [];
        for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $byDate[$d] = ['date' => $d] + array_fill_keys(self::DAILY_KEYS, 0);
        }
        foreach ($dailyLists as $daily) {
            foreach ((array) $daily as $row) {
                $date = substr((string) ($row['date'] ?? ''), 0, 10);
                if (!isset($byDate[$date])) continue;
                foreach (self::DAILY_KEYS as $k) $byDate[$date][$k] += (float) ($row[$k] ?? 0);
            }
        }
        return array_values($byDate);
    }

    /** Texto da comparação ("vs. 7 dias anteriores"). */
    public static function compareLabel(int $days): string
    {
        return $days === 1 ? 'vs. dia anterior' : "vs. {$days} dias anteriores";
    }
}
