<?php

/**
 * Recorrência de cards do Planejamento e de reuniões da Agenda (regras puras).
 *
 * O usuário escolhe "Repetir" ao criar. As ocorrências são geradas na criação
 * (cada uma é um registro independente, ligadas pelo recurrence_group). Isso
 * dispensa cron e permite editar ou excluir uma ocorrência sem mexer nas outras.
 *
 * Intervalos: todo dia, toda semana, quinzenal (a cada 2 semanas), todo mês ou
 * personalizado (a cada N dias/semanas/meses). Termina após N ocorrências ou em
 * uma data.
 */
final class RecurrenceRules
{
    /** Máximo de ocorrências por série (contando a primeira). */
    public const MAX_OCCURRENCES = 60;
    /** Teto de duração da série, em dias (aprox. 2 anos). */
    public const MAX_SPAN_DAYS = 740;

    public const PRESETS = [
        'daily'    => ['day', 1],
        'weekly'   => ['week', 1],
        'biweekly' => ['week', 2],
        'monthly'  => ['month', 1],
    ];

    public const UNITS = ['day', 'week', 'month'];

    /**
     * Lê os campos do formulário.
     *
     * @param array $in repeat, repeat_interval, repeat_unit, repeat_end (count|until),
     *                  repeat_count, repeat_until
     * @return array {config: ?array, error: ?string}  config null = não repete
     */
    public static function parse(array $in): array
    {
        $repeat = trim((string) ($in['repeat'] ?? ''));
        if ($repeat === '' || $repeat === 'none') {
            return ['config' => null, 'error' => null];
        }

        if ($repeat === 'custom') {
            $unit = (string) ($in['repeat_unit'] ?? 'day');
            if (!in_array($unit, self::UNITS, true)) {
                return ['config' => null, 'error' => 'Escolha dias, semanas ou meses na repetição personalizada.'];
            }
            $interval = (int) ($in['repeat_interval'] ?? 0);
            if ($interval < 1 || $interval > 365) {
                return ['config' => null, 'error' => 'O intervalo da repetição deve ser de 1 a 365.'];
            }
        } elseif (isset(self::PRESETS[$repeat])) {
            [$unit, $interval] = self::PRESETS[$repeat];
        } else {
            return ['config' => null, 'error' => 'Tipo de repetição inválido.'];
        }

        $end = (string) ($in['repeat_end'] ?? 'count');
        $count = null;
        $until = null;
        if ($end === 'until') {
            $until = trim((string) ($in['repeat_until'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) || !strtotime($until)) {
                return ['config' => null, 'error' => 'Informe até que dia a repetição vai.'];
            }
        } else {
            $count = (int) ($in['repeat_count'] ?? 0);
            if ($count < 2 || $count > self::MAX_OCCURRENCES) {
                return ['config' => null, 'error' => 'Informe de 2 a ' . self::MAX_OCCURRENCES . ' ocorrências.'];
            }
        }

        return ['config' => ['unit' => $unit, 'interval' => $interval, 'count' => $count, 'until' => $until], 'error' => null];
    }

    /**
     * Datas de TODAS as ocorrências (a primeira inclusive), formato Y-m-d H:i:s.
     * Para na quantidade pedida, na data final, em MAX_OCCURRENCES ou em MAX_SPAN_DAYS.
     *
     * @return string[]
     */
    public static function occurrences(string $first, array $config): array
    {
        $firstTs = strtotime($first);
        if (!$firstTs) return [];
        $unit = $config['unit'];
        $interval = max(1, (int) $config['interval']);
        $limit = !empty($config['count']) ? min((int) $config['count'], self::MAX_OCCURRENCES) : self::MAX_OCCURRENCES;
        $untilTs = !empty($config['until']) ? strtotime($config['until'] . ' 23:59:59') : null;
        $spanLimit = $firstTs + self::MAX_SPAN_DAYS * 86400;

        $origin = new DateTime(date('Y-m-d H:i:s', $firstTs));
        $day = (int) $origin->format('j');
        $out = [date('Y-m-d H:i:s', $firstTs)];

        for ($n = 1; count($out) < $limit; $n++) {
            if ($unit === 'month') {
                $d = new DateTime($origin->format('Y-m-01 H:i:s'));
                $d->modify('+' . ($n * $interval) . ' months');
                $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, (int) $d->format('t')));
            } else {
                $days = $n * $interval * ($unit === 'week' ? 7 : 1);
                $d = (clone $origin)->modify('+' . $days . ' days');
            }
            $ts = $d->getTimestamp();
            if ($ts > $spanLimit) break;
            if ($untilTs !== null && $ts > $untilTs) break;
            $out[] = $d->format('Y-m-d H:i:s');
        }
        return $out;
    }

    /** Dias inteiros entre o dia da primeira ocorrência e o da ocorrência. */
    public static function dayDelta(string $first, string $occurrence): int
    {
        $a = new DateTime(substr($first, 0, 10));
        $b = new DateTime(substr($occurrence, 0, 10));
        return (int) $a->diff($b)->format('%r%a');
    }

    /** Desloca uma data/hora por N dias, mantendo o horário. Vazio continua vazio. */
    public static function shift($value, int $days)
    {
        if ($value === null || $value === '') return $value;
        $str = (string) $value;
        $hasTime = strlen($str) > 10;
        $d = new DateTime($str);
        $d->modify(($days >= 0 ? '+' : '') . $days . ' days');
        return $d->format($hasTime ? 'Y-m-d H:i:s' : 'Y-m-d');
    }

    /** Texto da repetição para mensagens ("a cada 2 semanas"). */
    public static function describe(array $config): string
    {
        $n = (int) $config['interval'];
        $names = ['day' => ['dia', 'dias'], 'week' => ['semana', 'semanas'], 'month' => ['mês', 'meses']];
        [$sing, $plur] = $names[$config['unit']];
        if ($config['unit'] === 'week' && $n === 2) return 'quinzenalmente (a cada 2 semanas)';
        if ($n === 1) return 'a cada ' . $sing;
        return 'a cada ' . $n . ' ' . $plur;
    }

    /** Identificador curto da série. */
    public static function newGroup(): string
    {
        return 'rec_' . bin2hex(random_bytes(8));
    }
}
