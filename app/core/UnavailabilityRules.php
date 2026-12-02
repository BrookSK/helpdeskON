<?php

/**
 * Indisponibilidade por pessoa (regras puras, sem banco).
 *
 * Uma indisponibilidade é um intervalo [start_at, end_at] em que alguém não está
 * disponível. Pode ser "dia inteiro" (all_day = 1), caso em que vale do início do
 * primeiro dia ao fim do último. Aparece no calendário do Planejamento e no mural
 * "Quem está indisponível".
 *
 * Quem pode mexer: cada pessoa nas próprias; super_admin nas de qualquer um.
 * Quem pode ver: todos os papéis internos do Planejamento.
 */
final class UnavailabilityRules
{
    /** Duração máxima de um registro, em dias (evita digitar o ano errado). */
    public const MAX_SPAN_DAYS = 90;
    public const REASON_MAX = 255;
    /** Dias exibidos no mural (hoje + os próximos). */
    public const BOARD_DAYS = 7;

    /** Papéis que usam o Planejamento (mesma lista do controller). */
    public const ROLES = ['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial'];

    /** Teto de dias percorridos ao expandir uma repetição (o calendário pede no máximo ~42). */
    public const EXPAND_MAX_DAYS = 400;

    private const WEEKDAYS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
    /** Dias da semana na numeração ISO (1 = segunda ... 7 = domingo). */
    private const ISO_NAMES = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];

    /**
     * Lê o formulário.
     *
     * Campos: start_date (Y-m-d), start_time (H:i), end_date (Y-m-d, opcional =
     * start_date), end_time (H:i), all_day (1/on), reason.
     * Repetição (opcional): repeat (weekdays|daily|custom), repeat_days[] (1 a 7,
     * só no custom), repeat_until (Y-m-d, vazio = sem fim). Com repetição, cada dia
     * é de um único período: start_date é o primeiro dia e a data de fim fica em branco.
     *
     * @return array{data:?array{start_at:string,end_at:string,all_day:int,reason:?string,repeat_days:?string,repeat_until:?string},error:?string}
     */
    public static function parse(array $in): array
    {
        $startDate = trim((string) ($in['start_date'] ?? ''));
        if (!self::isDate($startDate)) {
            return self::fail('Informe a data de início.');
        }
        $endDate = trim((string) ($in['end_date'] ?? ''));
        if ($endDate === '') $endDate = $startDate;
        if (!self::isDate($endDate)) {
            return self::fail('Data de fim inválida.');
        }

        // Repetição: dias da semana e data final.
        $repeatDays = null;
        $repeatUntil = null;
        $repeat = trim((string) ($in['repeat'] ?? ''));
        if ($repeat !== '' && $repeat !== 'none') {
            $repeatDays = self::repeatDaysFromForm($repeat, $in['repeat_days'] ?? []);
            if ($repeatDays === null) {
                return self::fail($repeat === 'custom' ? 'Escolha ao menos um dia da semana.' : 'Tipo de repetição inválido.');
            }
            if ($endDate !== $startDate) {
                return self::fail('Quando repete, cada dia é de um único período: deixe a data de fim em branco.');
            }
            $until = trim((string) ($in['repeat_until'] ?? ''));
            if ($until !== '') {
                if (!self::isDate($until)) return self::fail('Data final da repetição inválida.');
                if ($until < $startDate) return self::fail('A repetição não pode terminar antes da data de início.');
                $repeatUntil = $until;
            }
        }

        $allDay = self::truthy($in['all_day'] ?? null);
        if ($allDay) {
            $startAt = $startDate . ' 00:00:00';
            $endAt = $endDate . ' 23:59:59';
        } else {
            $startTime = trim((string) ($in['start_time'] ?? ''));
            $endTime = trim((string) ($in['end_time'] ?? ''));
            if (!self::isTime($startTime)) return self::fail('Informe o horário de início.');
            if (!self::isTime($endTime)) return self::fail('Informe o horário de fim.');
            $startAt = $startDate . ' ' . substr($startTime, 0, 5) . ':00';
            $endAt = $endDate . ' ' . substr($endTime, 0, 5) . ':00';
        }

        $startTs = strtotime($startAt);
        $endTs = strtotime($endAt);
        if ($endTs <= $startTs) {
            return self::fail($allDay
                ? 'O último dia não pode ser antes do primeiro.'
                : 'O fim precisa ser depois do início.');
        }
        if (($endTs - $startTs) > self::MAX_SPAN_DAYS * 86400) {
            return self::fail('O período não pode passar de ' . self::MAX_SPAN_DAYS . ' dias.');
        }

        $reason = trim((string) ($in['reason'] ?? ''));
        if (function_exists('mb_strlen') ? mb_strlen($reason) > self::REASON_MAX : strlen($reason) > self::REASON_MAX) {
            return self::fail('O motivo pode ter no máximo ' . self::REASON_MAX . ' caracteres.');
        }

        return [
            'data' => [
                'start_at' => $startAt,
                'end_at'   => $endAt,
                'all_day'  => $allDay ? 1 : 0,
                'reason'   => $reason === '' ? null : $reason,
                'repeat_days'  => $repeatDays,
                'repeat_until' => $repeatUntil,
            ],
            'error' => null,
        ];
    }

    /** O registro repete? */
    public static function isRecurring(array $row): bool
    {
        return trim((string) ($row['repeat_days'] ?? '')) !== '';
    }

    /** "1,2,3" -> [1, 2, 3] (só 1 a 7, sem repetidos, em ordem). */
    public static function repeatDaysList($days): array
    {
        $out = [];
        foreach (explode(',', (string) $days) as $d) {
            $n = (int) trim($d);
            if ($n >= 1 && $n <= 7) $out[$n] = $n;
        }
        ksort($out);
        return array_values($out);
    }

    /** Texto da repetição: "todo dia", "seg a sex", "sáb e dom", "seg, qua e sex", "toda sex". */
    public static function repeatLabel($days): string
    {
        $list = self::repeatDaysList($days);
        if (!$list) return '';
        if ($list === [1, 2, 3, 4, 5, 6, 7]) return 'todo dia';
        if ($list === [1, 2, 3, 4, 5]) return 'seg a sex';
        if ($list === [6, 7]) return 'sáb e dom';
        $names = array_map(fn($n) => self::ISO_NAMES[$n], $list);
        if (count($names) === 1) return (in_array($list[0], [6, 7], true) ? 'todo ' : 'toda ') . $names[0];
        $last = array_pop($names);
        return implode(', ', $names) . ' e ' . $last;
    }

    /**
     * Ocorrências do registro que tocam a faixa [$from, $to] ("Y-m-d H:i:s").
     * Sem repetição: o próprio registro, se tocar a faixa. Com repetição: uma por
     * dia válido (dia da semana escolhido, entre a data de início e a data final),
     * sempre com o mesmo horário.
     *
     * @return array<int,array{start_at:string,end_at:string}>
     */
    public static function occurrences(array $row, string $from, string $to): array
    {
        if (!self::isRecurring($row)) {
            return ($row['end_at'] >= $from && $row['start_at'] <= $to)
                ? [['start_at' => (string) $row['start_at'], 'end_at' => (string) $row['end_at']]]
                : [];
        }

        $days = self::repeatDaysList($row['repeat_days']);
        $firstDay = substr((string) $row['start_at'], 0, 10);
        $day = max($firstDay, substr($from, 0, 10));
        $lastDay = substr($to, 0, 10);
        if (!empty($row['repeat_until'])) $lastDay = min($lastDay, substr((string) $row['repeat_until'], 0, 10));

        $allDay = !empty($row['all_day']);
        $startTime = $allDay ? '00:00:00' : substr((string) $row['start_at'], 11, 8);
        $endTime = $allDay ? '23:59:59' : substr((string) $row['end_at'], 11, 8);

        $out = [];
        for ($i = 0; $i < self::EXPAND_MAX_DAYS && $day <= $lastDay; $i++, $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
            if (!in_array((int) date('N', strtotime($day)), $days, true)) continue;
            $s = $day . ' ' . $startTime;
            $e = $day . ' ' . $endTime;
            if ($e >= $from && $s <= $to) $out[] = ['start_at' => $s, 'end_at' => $e];
        }
        return $out;
    }

    // Converte a escolha do formulário em "1,2,3" (null = inválido).
    private static function repeatDaysFromForm(string $repeat, $posted): ?string
    {
        if ($repeat === 'daily') return '1,2,3,4,5,6,7';
        if ($repeat === 'weekdays') return '1,2,3,4,5';
        if ($repeat !== 'custom') return null;
        $list = self::repeatDaysList(implode(',', array_map('strval', (array) $posted)));
        return $list ? implode(',', $list) : null;
    }

    /** Quem pode ver a indisponibilidade dos outros (mural e calendário). */
    public static function canView(string $role): bool
    {
        return in_array($role, self::ROLES, true);
    }

    /**
     * De quem é o registro que está sendo criado: super_admin pode escolher
     * outra pessoa; os demais sempre registram para si.
     */
    public static function resolveOwner(string $role, int $actorId, $postedUserId): int
    {
        $posted = (int) $postedUserId;
        if ($role === 'super_admin' && $posted > 0) return $posted;
        return $actorId;
    }

    /** Pode excluir/alterar o registro de $ownerId? */
    public static function canManage(string $role, int $actorId, int $ownerId): bool
    {
        if (!self::canView($role)) return false;
        return $role === 'super_admin' || $actorId === $ownerId;
    }

    /** O registro cobre o instante $at ("Y-m-d H:i:s")? Início inclusivo, fim exclusivo. */
    public static function isActiveAt(array $row, string $at): bool
    {
        $t = strtotime($at);
        return strtotime($row['start_at']) <= $t && $t < strtotime($row['end_at']);
    }

    /** Texto do período ("16:30–20:00", "dia todo", "08/12 a 11/12"...). */
    public static function rangeLabel(array $row): string
    {
        $s = strtotime($row['start_at']);
        $e = strtotime($row['end_at']);
        $sameDay = date('Y-m-d', $s) === date('Y-m-d', $e);

        if (!empty($row['all_day'])) {
            return $sameDay ? 'dia todo' : date('d/m', $s) . ' a ' . date('d/m', $e);
        }
        if ($sameDay) {
            return date('H:i', $s) . '–' . date('H:i', $e);
        }
        return date('d/m H:i', $s) . ' a ' . date('d/m H:i', $e);
    }

    /** "Hoje", "Amanhã" ou "qui 12/09". */
    public static function dayLabel(string $ymd, string $today): string
    {
        $diff = (int) round((strtotime($ymd . ' 00:00:00') - strtotime($today . ' 00:00:00')) / 86400);
        if ($diff === 0) return 'Hoje';
        if ($diff === 1) return 'Amanhã';
        return self::WEEKDAYS[(int) date('w', strtotime($ymd))] . ' ' . date('d/m', strtotime($ymd));
    }

    /**
     * Itens do mural "Quem está indisponível": registros que ainda não acabaram e
     * começam até $days dias a partir de hoje, ordenados por início. Um registro
     * de vários dias aparece uma vez só.
     *
     * @param array[] $rows linhas com id, user_id, user_name, start_at, end_at, all_day, reason
     * @param string  $now  "Y-m-d H:i:s"
     * @return array[] id, user_id, user_name, reason, all_day, is_now, day_label, range_label
     */
    public static function boardItems(array $rows, string $now, int $days = self::BOARD_DAYS): array
    {
        $nowTs = strtotime($now);
        $today = date('Y-m-d', $nowTs);
        $limit = strtotime($today . ' 00:00:00') + max(1, $days) * 86400;
        $windowStart = $today . ' 00:00:00';
        $windowEnd = date('Y-m-d H:i:s', $limit - 1);

        $items = [];
        foreach ($rows as $r) {
            // Quem repete aparece uma vez só, pela próxima ocorrência que ainda não acabou.
            $occ = null;
            foreach (self::occurrences($r, $windowStart, $windowEnd) as $o) {
                if (strtotime($o['end_at']) > $nowTs) { $occ = $o; break; }
            }
            if ($occ === null) continue;

            $shown = array_merge($r, $occ);
            $s = strtotime($occ['start_at']);
            $isNow = self::isActiveAt($shown, $now);
            $firstDay = $isNow ? $today : date('Y-m-d', $s);
            $items[] = [
                'id'           => (int) $r['id'],
                'user_id'      => (int) $r['user_id'],
                'user_name'    => (string) ($r['user_name'] ?? ''),
                'reason'       => (string) ($r['reason'] ?? ''),
                'all_day'      => !empty($r['all_day']),
                'is_now'       => $isNow,
                'day_label'    => self::dayLabel($firstDay, $today),
                'range_label'  => self::rangeLabel($shown),
                'repeat_label' => self::repeatLabel($r['repeat_days'] ?? ''),
                '_start'       => $s,
            ];
        }

        usort($items, function ($a, $b) {
            return [$a['_start'], $a['user_name']] <=> [$b['_start'], $b['user_name']];
        });
        foreach ($items as &$it) unset($it['_start']);
        unset($it);
        return $items;
    }

    /**
     * Registro do banco -> evento do calendário. Para quem repete, passe a ocorrência
     * ($occurrence: start_at/end_at do dia): o evento sai com o horário daquele dia, mas
     * com o mesmo id e com os dados da série (raw_*), usados para editar.
     */
    public static function toEvent(array $row, bool $canManage, ?array $occurrence = null): array
    {
        $shown = $occurrence ? array_merge($row, $occurrence) : $row;
        return [
            'id'           => (int) $row['id'],
            'user_id'      => (int) $row['user_id'],
            'user_name'    => (string) ($row['user_name'] ?? ''),
            'start_at'     => (string) $shown['start_at'],
            'end_at'       => (string) $shown['end_at'],
            'raw_start_at' => (string) $row['start_at'],
            'raw_end_at'   => (string) $row['end_at'],
            'all_day'      => !empty($row['all_day']),
            'reason'       => (string) ($row['reason'] ?? ''),
            'range_label'  => self::rangeLabel($shown),
            'is_recurring' => self::isRecurring($row),
            'repeat_days'  => (string) ($row['repeat_days'] ?? ''),
            'repeat_until' => (string) ($row['repeat_until'] ?? ''),
            'repeat_label' => self::repeatLabel($row['repeat_days'] ?? ''),
            'can_manage'   => $canManage,
        ];
    }

    // ---- helpers ----

    private static function fail(string $msg): array
    {
        return ['data' => null, 'error' => $msg];
    }

    private static function isDate(string $v): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4));
    }

    private static function isTime(string $v): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v);
    }

    private static function truthy($v): bool
    {
        return in_array($v, [1, '1', true, 'on', 'true', 'yes'], true);
    }
}
