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

    private const WEEKDAYS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

    /**
     * Lê o formulário.
     *
     * Campos: start_date (Y-m-d), start_time (H:i), end_date (Y-m-d, opcional =
     * start_date), end_time (H:i), all_day (1/on), reason.
     *
     * @return array{data:?array{start_at:string,end_at:string,all_day:int,reason:?string},error:?string}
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
            ],
            'error' => null,
        ];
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

        $items = [];
        foreach ($rows as $r) {
            $s = strtotime($r['start_at']);
            $e = strtotime($r['end_at']);
            if ($e <= $nowTs || $s >= $limit) continue;

            $isNow = self::isActiveAt($r, $now);
            $firstDay = $isNow ? $today : date('Y-m-d', $s);
            $items[] = [
                'id'          => (int) $r['id'],
                'user_id'     => (int) $r['user_id'],
                'user_name'   => (string) ($r['user_name'] ?? ''),
                'reason'      => (string) ($r['reason'] ?? ''),
                'all_day'     => !empty($r['all_day']),
                'is_now'      => $isNow,
                'day_label'   => self::dayLabel($firstDay, $today),
                'range_label' => self::rangeLabel($r),
                '_start'      => $s,
            ];
        }

        usort($items, function ($a, $b) {
            return [$a['_start'], $a['user_name']] <=> [$b['_start'], $b['user_name']];
        });
        foreach ($items as &$it) unset($it['_start']);
        unset($it);
        return $items;
    }

    /** Registro do banco -> evento do calendário. */
    public static function toEvent(array $row, bool $canManage): array
    {
        return [
            'id'          => (int) $row['id'],
            'user_id'     => (int) $row['user_id'],
            'user_name'   => (string) ($row['user_name'] ?? ''),
            'start_at'    => (string) $row['start_at'],
            'end_at'      => (string) $row['end_at'],
            'all_day'     => !empty($row['all_day']),
            'reason'      => (string) ($row['reason'] ?? ''),
            'range_label' => self::rangeLabel($row),
            'can_manage'  => $canManage,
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
