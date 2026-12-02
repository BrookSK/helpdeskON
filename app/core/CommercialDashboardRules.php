<?php

/**
 * Regras do Dashboard Comercial (puras, sem banco).
 *
 * Decide QUEM aparece na tabela "Comparativo por Pessoa" e nos totais. Por
 * padrão só a equipe comercial (comercial e marketing). Administradores e a
 * equipe técnica só entram quando o gestor pede (incluir_equipe=1) ou quando
 * escolhe a pessoa no filtro, senão o time de desenvolvimento aparece no
 * ranking comercial só porque é dono de algum lead.
 */
final class CommercialDashboardRules
{
    /** Papéis que formam a equipe comercial. */
    public const COMMERCIAL_ROLES = ['comercial', 'marketing'];

    /** Papéis oferecidos no filtro "Usuário" (equipe comercial + administradores). */
    public const FILTER_ROLES = ['super_admin', 'comercial', 'marketing'];

    /**
     * @param array<int,array> $rows       linhas do comparativo (cada uma com 'user_id')
     * @param array<int,string> $rolesById user_id => papel (role)
     * @param int|null $filterUserId       pessoa escolhida no filtro (ou o próprio usuário, não-admin)
     * @param bool $includeTeam            incluir administradores e demais papéis
     * @return array<int,array>
     */
    public static function visibleRows(array $rows, array $rolesById, $filterUserId = null, bool $includeTeam = false): array
    {
        $filterUserId = (int) $filterUserId;
        $out = [];
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($filterUserId > 0) {
                if ($uid === $filterUserId) $out[] = $row;
                continue;
            }
            if ($includeTeam || self::isCommercialRole($rolesById[$uid] ?? null)) {
                $out[] = $row;
            }
        }
        return array_values($out);
    }

    public static function isCommercialRole($role): bool
    {
        return in_array((string) $role, self::COMMERCIAL_ROLES, true);
    }

    /** IDs das pessoas contadas nos totais/gráfico (null = sem restrição de pessoa). */
    public static function visibleUserIds(array $rows): array
    {
        return array_values(array_unique(array_map(fn($r) => (int) ($r['user_id'] ?? 0), $rows)));
    }

    /** Atalhos de período do filtro: [rótulo => [início, fim]]. */
    public static function periodPresets(?string $today = null): array
    {
        $t = $today ? strtotime($today) : time();
        return [
            'Mês atual'      => [date('Y-m-01', $t), date('Y-m-t', $t)],
            'Mês passado'    => [date('Y-m-01', strtotime('first day of last month', $t)), date('Y-m-t', strtotime('last day of last month', $t))],
            'Últimos 30 dias' => [date('Y-m-d', strtotime('-29 days', $t)), date('Y-m-d', $t)],
            'Todo o período' => ['2000-01-01', date('Y-m-d', $t)],
        ];
    }
}
