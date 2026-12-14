<?php

/**
 * Séries recorrentes (regras puras): qual ocorrência aparece no Kanban, o que
 * "Excluir" apaga e como descrever o ritmo da série.
 *
 * As ocorrências são geradas na criação (RecurrenceRules) e ligadas pelo
 * recurrence_group. A ordem da série é a do id: as ocorrências nascem em ordem
 * de data.
 */
final class RecurrenceSeriesRules
{
    /** Status de card que encerram a ocorrência. */
    public const CARD_DONE = ['completed', 'denied', 'archived'];
    /** Status de card que entram no recorte (o "Aberto" é recortado). */
    public const CARD_WAITING = 'open';
    /** Status de reunião que encerram a ocorrência. */
    public const MEETING_DONE = ['realizada', 'convertida', 'cancelada'];

    public const SCOPES = ['this', 'following', 'all'];

    /**
     * Id da ocorrência atual de um card recorrente: a primeira não finalizada;
     * se todas estiverem finalizadas, a última.
     *
     * @param array $series linhas com id e status
     */
    public static function currentCardId(array $series): ?int
    {
        if (!$series) return null;
        $rows = self::sortById($series);
        foreach ($rows as $r) {
            if (!in_array((string) $r['status'], self::CARD_DONE, true)) return (int) $r['id'];
        }
        return (int) end($rows)['id'];
    }

    /**
     * O card aparece no Kanban? Fora de série, sempre. Em série: a ocorrência
     * atual, e as que já saíram do "Aberto" sem finalizar (alguém já mexeu nelas).
     */
    public static function cardIsShown(array $card, array $series): bool
    {
        if (empty($card['recurrence_group'])) return true;
        $status = (string) $card['status'];
        if ($status !== self::CARD_WAITING && !in_array($status, self::CARD_DONE, true)) return true;
        return (int) $card['id'] === self::currentCardId($series);
    }

    /**
     * Id da reunião atual de uma série: a primeira não finalizada a partir de
     * hoje; senão a última não finalizada; senão a última.
     *
     * @param array $series linhas com id, status e meeting_at
     */
    public static function currentMeetingId(array $series, ?string $today = null): ?int
    {
        if (!$series) return null;
        $rows = self::sortById($series);
        $todayStart = ($today ?? date('Y-m-d')) . ' 00:00:00';
        $open = array_values(array_filter($rows, fn($r) => !in_array((string) $r['status'], self::MEETING_DONE, true)));
        foreach ($open as $r) {
            if (!empty($r['meeting_at']) && (string) $r['meeting_at'] >= $todayStart) return (int) $r['id'];
        }
        if ($open) return (int) end($open)['id'];
        return (int) end($rows)['id'];
    }

    /**
     * Tira do Kanban da Agenda as reuniões de série que não são a atual. Mantém a ordem.
     */
    public static function collapseMeetings(array $rows, ?string $today = null): array
    {
        $groups = [];
        foreach ($rows as $r) {
            if (!empty($r['recurrence_group'])) $groups[(string) $r['recurrence_group']][] = $r;
        }
        $current = [];
        foreach ($groups as $g => $series) $current[$g] = self::currentMeetingId($series, $today);

        return array_values(array_filter($rows, function ($r) use ($current) {
            if (empty($r['recurrence_group'])) return true;
            return (int) $r['id'] === $current[(string) $r['recurrence_group']];
        }));
    }

    /**
     * Ids que a exclusão apaga.
     *
     * @param array  $series ocorrências da série (com id); vazio = fora de série
     * @param string $scope  this | following | all
     * @return int[]
     */
    public static function scopeIds(array $series, int $id, string $scope): array
    {
        if (!$series || !in_array($scope, self::SCOPES, true) || $scope === 'this') return [$id];
        $ids = array_map(fn($r) => (int) $r['id'], self::sortById($series));
        if (!in_array($id, $ids, true)) return [$id];
        if ($scope === 'all') return $ids;
        return array_values(array_filter($ids, fn($x) => $x >= $id));
    }

    /**
     * Ritmo da série pelo intervalo entre as duas primeiras datas:
     * "todo dia", "toda semana", "a cada 2 semanas", "todo mês", "a cada 3 meses"...
     *
     * @param string[] $dates datas (Y-m-d ou Y-m-d H:i:s) em ordem
     */
    public static function rhythm(array $dates): string
    {
        $dates = array_values(array_filter($dates, fn($d) => !empty($d)));
        if (count($dates) < 2) return 'recorrente';
        $a = new DateTime(substr((string) $dates[0], 0, 10));
        $b = new DateTime(substr((string) $dates[1], 0, 10));
        $diff = $a->diff($b);
        if ($diff->invert) return 'recorrente';
        $days = (int) $diff->days;

        // Mesmo dia do mês, ou o dia foi limitado ao fim do mês (31/01 → 28/02).
        $calMonths = ((int) $b->format('Y') * 12 + (int) $b->format('n')) - ((int) $a->format('Y') * 12 + (int) $a->format('n'));
        $sameDay = $a->format('j') === $b->format('j');
        $clamped = $b->format('j') === $b->format('t') && (int) $a->format('j') > (int) $b->format('j');
        if ($calMonths > 0 && ($sameDay || $clamped)) {
            return $calMonths === 1 ? 'todo mês' : "a cada {$calMonths} meses";
        }
        if ($days > 0 && $days % 7 === 0) {
            $w = intdiv($days, 7);
            return $w === 1 ? 'toda semana' : "a cada {$w} semanas";
        }
        if ($days === 1) return 'todo dia';
        return $days > 0 ? "a cada {$days} dias" : 'recorrente';
    }

    /**
     * Quantas ocorrências já foram finalizadas e o total.
     *
     * @return array{done:int,total:int}
     */
    public static function progress(array $series, array $doneStatuses): array
    {
        $done = 0;
        foreach ($series as $r) {
            if (in_array((string) $r['status'], $doneStatuses, true)) $done++;
        }
        return ['done' => $done, 'total' => count($series)];
    }

    /** Texto do botão/opção de escopo. */
    public static function scopeLabel(string $scope): string
    {
        return ['this' => 'Só esta', 'following' => 'Esta e as próximas', 'all' => 'Toda a série'][$scope] ?? 'Só esta';
    }

    private static function sortById(array $rows): array
    {
        usort($rows, fn($a, $b) => (int) $a['id'] <=> (int) $b['id']);
        return $rows;
    }
}
