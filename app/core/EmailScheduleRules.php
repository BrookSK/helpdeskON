<?php

/**
 * Quantos e-mails das sequências ainda saem hoje (pura, sem banco).
 *
 * Mostrado na Caixa de Entrada: "N e-mails programados até o fim do dia".
 * Para cada sequência, os leads com o próximo e-mail marcado até o fim do dia
 * só saem hoje se:
 *  - a janela de envio da sequência ainda abre hoje (dia permitido e antes do
 *    horário de fim);
 *  - sobra limite diário (o limite conta e-mails e WhatsApps já enviados hoje);
 *  - cabe no ritmo de envio (N e-mails a cada M min) no tempo que resta da janela.
 */
final class EmailScheduleRules
{
    /**
     * @param array $rows cada item: ['id','name','pending'(int),'daily_limit'(int),
     *                    'sent_today'(int),'window_open_today'(bool),
     *                    'pacing_capacity'(int|null, opcional: quantos o ritmo deixa sair hoje)]
     * @return array ['today' => int, 'later' => int, 'sequences' => [...]] em que
     *               cada sequência ganha 'today', 'later' e 'reason' (por que parte
     *               fica para depois; '' se sai tudo hoje).
     */
    public static function summarize(array $rows): array
    {
        $today = 0;
        $later = 0;
        $out = [];
        foreach ($rows as $r) {
            $pending = max(0, (int) ($r['pending'] ?? 0));
            if ($pending === 0) continue;
            $capacity = max(0, (int) ($r['daily_limit'] ?? 0) - (int) ($r['sent_today'] ?? 0));
            $pacing = isset($r['pacing_capacity']) ? max(0, (int) $r['pacing_capacity']) : null;
            $windowOpen = !empty($r['window_open_today']);
            $n = $windowOpen ? min($pending, $capacity, $pacing ?? PHP_INT_MAX) : 0;
            $rest = $pending - $n;
            $reason = '';
            if ($rest > 0) {
                if (!$windowOpen) $reason = 'fora do horário de envio hoje';
                elseif ($pacing !== null && $pacing < $capacity) $reason = 'ritmo de envio da sequência';
                else $reason = 'limite diário da sequência';
            }
            $today += $n;
            $later += $rest;
            $out[] = [
                'id' => (int) ($r['id'] ?? 0),
                'name' => (string) ($r['name'] ?? ''),
                'today' => $n,
                'later' => $rest,
                'reason' => $reason,
            ];
        }
        usort($out, fn($a, $b) => [$b['today'], $b['later']] <=> [$a['today'], $a['later']]);
        return ['today' => $today, 'later' => $later, 'sequences' => $out];
    }

    /**
     * A sequência ainda manda alguma coisa hoje? Recebe o próximo instante
     * válido de envio (SequenceWindowRules::nextSendTime) a partir de agora.
     */
    public static function windowOpenToday(int $nextSendTs, int $now): bool
    {
        return date('Y-m-d', $nextSendTs) === date('Y-m-d', $now);
    }
}
