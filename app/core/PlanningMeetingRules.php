<?php

/**
 * Reuniões da Agenda dentro do Planejamento (regras puras, sem banco).
 *
 * A Agenda não guarda duração; o Planejamento desenha cada reunião com 60 min
 * (mesmo padrão que o Google Agenda usa no sistema). Reunião cancelada não
 * aparece. Cada pessoa vê as reuniões em que é responsável ou participante.
 */
final class PlanningMeetingRules
{
    public const DEFAULT_DURATION_MIN = 60;

    private const WEEKDAYS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

    private const STATUS_LABELS = [
        'a_agendar' => 'A agendar', 'agendada' => 'Agendada', 'confirmada' => 'Confirmada',
        'realizada' => 'Realizada', 'convertida' => 'Convertida', 'remarcada' => 'Remarcada',
    ];

    private const TYPE_LABELS = [
        'comercial' => 'Comercial', 'operacional' => 'Operacional', 'externo' => 'Externo', 'interno' => 'Interno',
    ];

    /** A reunião deve aparecer no Planejamento? (tem horário e não foi cancelada) */
    public static function isShown(array $meeting): bool
    {
        return !empty($meeting['meeting_at']) && ($meeting['status'] ?? '') !== 'cancelada';
    }

    /** Fim previsto (início + duração padrão), formato Y-m-d H:i:s. */
    public static function endAt(string $meetingAt, int $minutes = self::DEFAULT_DURATION_MIN): string
    {
        return date('Y-m-d H:i:s', strtotime($meetingAt) + max(1, $minutes) * 60);
    }

    /**
     * De quem são as reuniões mostradas, conforme o filtro "Responsável" do Planejamento.
     *
     * @param string $role         papel de quem olha
     * @param int    $userId       quem olha
     * @param array  $assignedFilter valores do filtro (ids e/ou 'none')
     * @return int[]|null ids de usuários (null = todas as reuniões; [] = nenhuma)
     */
    public static function scopeUserIds(string $role, int $userId, array $assignedFilter): ?array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_filter($assignedFilter, fn($v) => $v !== 'none')))));
        if ($ids) {
            // Quem não é super_admin só enxerga as próprias reuniões.
            return $role === 'super_admin' ? $ids : [$userId];
        }
        if (in_array('none', $assignedFilter, true)) {
            return [];
        }
        return $role === 'super_admin' ? null : [$userId];
    }

    /**
     * Linha do banco + nomes dos participantes -> evento do Planejamento.
     *
     * @param string[] $participantNames
     */
    public static function toEvent(array $m, array $participantNames = []): array
    {
        $at = (string) $m['meeting_at'];
        $client = trim((string) ($m['crm_contact_name'] ?? ''));
        if ($client === '') $client = trim((string) ($m['client_name'] ?? ''));

        return [
            'id'            => (int) $m['id'],
            'title'         => (string) $m['title'],
            'meeting_at'    => $at,
            'end_at'        => self::endAt($at),
            'status'        => (string) ($m['status'] ?? ''),
            'status_label'  => self::STATUS_LABELS[$m['status'] ?? ''] ?? (string) ($m['status'] ?? ''),
            'type'          => (string) ($m['meeting_type'] ?? 'comercial'),
            'type_label'    => self::TYPE_LABELS[$m['meeting_type'] ?? ''] ?? 'Reunião',
            'client'        => $client,
            'assigned_name' => (string) ($m['assigned_name'] ?? ''),
            'participants'  => array_values(array_filter(array_map('strval', $participantNames), fn($n) => $n !== '')),
            'meet_link'     => trim((string) ($m['meet_link'] ?? '')),
            // Para o Excluir pelo Planejamento: série e evento do Google.
            'recurrence_group' => !empty($m['recurrence_group']) ? (string) $m['recurrence_group'] : null,
            'has_google'    => !empty($m['google_event_id']),
        ];
    }

    /** "Hoje", "Amanhã" ou "qui 12/09". */
    public static function dayLabel(string $meetingAt, ?string $today = null): string
    {
        $ts = strtotime($meetingAt);
        $t0 = strtotime(($today ?? date('Y-m-d')) . ' 00:00:00');
        $d0 = strtotime(date('Y-m-d', $ts) . ' 00:00:00');
        $diff = (int) round(($d0 - $t0) / 86400);
        if ($diff === 0) return 'Hoje';
        if ($diff === 1) return 'Amanhã';
        return self::WEEKDAYS[(int) date('w', $ts)] . ' ' . date('d/m', $ts);
    }

    public static function timeLabel(string $meetingAt): string
    {
        return date('H:i', strtotime($meetingAt));
    }
}
