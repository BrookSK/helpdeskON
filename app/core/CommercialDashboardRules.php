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

    /**
     * Papéis oferecidos no filtro "Usuário": todos os usuários internos (administrador,
     * comercial, marketing, suporte/atendimento, desenvolvimento, analista, WhatsApp),
     * para ver as métricas individuais de qualquer pessoa. Clientes ficam de fora.
     */
    public const FILTER_ROLES = ['super_admin', 'comercial', 'marketing', 'attendant', 'whatsapp_agent', 'analyst', 'developer'];

    /**
     * Pessoa escolhida no filtro dos dashboards. Só o administrador escolhe; os demais
     * não filtram (cada tela decide o que eles veem). Valor inválido = sem filtro.
     */
    public static function ownerFilter(array $get, ?string $viewerRole): ?int
    {
        if ($viewerRole !== 'super_admin') return null;
        $v = trim((string) ($get['user_id'] ?? ''));
        return (ctype_digit($v) && (int) $v > 0) ? (int) $v : null;
    }

    /**
     * Usuários do filtro agrupados por papel, na ordem de FILTER_ROLES (para o select).
     * @param array<int,array{id:int|string,name:string,role:string}> $users
     * @return array<string,array<int,array>> papel => usuários
     */
    public static function groupForFilter(array $users): array
    {
        $out = [];
        foreach (self::FILTER_ROLES as $r) $out[$r] = [];
        foreach ($users as $u) {
            $r = (string) ($u['role'] ?? '');
            if (isset($out[$r])) $out[$r][] = $u;
        }
        return array_filter($out);
    }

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

    /** user_id da linha "Outros" (administradores, equipe técnica e leads sem responsável). */
    public const OTHERS_ID = 0;

    /** Métricas somáveis do comparativo (entram nos totais e na linha "Outros"). */
    public const SUM_KEYS = [
        'total_meetings', 'agendada', 'confirmada', 'realizada', 'convertida', 'remarcada', 'cancelada',
        'unique_contacts', 'messages_sent', 'messages_received', 'contacts_messaged',
        'contacts_contacted', 'contacts_replied', 'contacts_no_reply',
        'emails_sent', 'emails_sent_sequence', 'emails_sent_manual', 'emails_untracked',
        'emails_replied', 'emails_failed', 'emails_total', 'emails_unique_contacts',
        'leads_captured', 'seq_enrolled', 'leads_new',
        'closed_self', 'closed_by_others', 'closed_for_others',
    ];

    /**
     * Linha "Outros": tudo que existe no período mas não está nas linhas visíveis
     * (administradores, equipe técnica e e-mails/leads sem responsável). Com ela,
     * a soma da tabela fecha com o Dashboard CRM, Sequências e Prospecção
     * automática, sem colocar o time técnico no ranking.
     *
     * Só existe na visão "Equipe comercial": com uma pessoa escolhida no filtro
     * a tela mostra só ela. Sem nada fora das linhas visíveis, devolve null.
     *
     * @param array<int,array> $allRows     todas as linhas (inclusive user_id 0 = sem responsável)
     * @param array<int,array> $visibleRows linhas que aparecem na tabela
     */
    public static function othersRow(array $allRows, array $visibleRows, $filterUserId = null): ?array
    {
        if ((int) $filterUserId > 0) return null;
        $visible = [];
        foreach ($visibleRows as $r) $visible[(int) ($r['user_id'] ?? 0)] = true;

        $out = array_fill_keys(self::SUM_KEYS, 0);
        $any = false;
        foreach ($allRows as $r) {
            if (isset($visible[(int) ($r['user_id'] ?? 0)])) continue;
            foreach (self::SUM_KEYS as $k) {
                $v = (int) ($r[$k] ?? 0);
                if ($v !== 0) $any = true;
                $out[$k] += $v;
            }
        }
        if (!$any) return null;
        return ['user_id' => self::OTHERS_ID, 'user_name' => 'Outros (administradores e sem responsável)', 'is_others' => true] + $out;
    }

    /**
     * Totais dos cartões: soma das linhas visíveis + linha "Outros" (quando houver).
     * É o mesmo número das outras telas para o mesmo período.
     */
    public static function totals(array $visibleRows, ?array $othersRow = null): array
    {
        $t = array_fill_keys(self::SUM_KEYS, 0);
        $rows = $othersRow ? array_merge($visibleRows, [$othersRow]) : $visibleRows;
        foreach ($rows as $r) {
            foreach (self::SUM_KEYS as $k) $t[$k] += (int) ($r[$k] ?? 0);
        }
        return $t;
    }

    /**
     * Endereço do Dashboard CRM com o mesmo período (e a mesma pessoa), para conferir os números.
     */
    public static function crmDashboardQuery(string $start, string $end, ?int $userId = null): string
    {
        $q = ['period' => 'custom', 'start' => $start, 'end' => $end];
        if ($userId) $q['user_id'] = (int) $userId;
        return 'crm/dashboard?' . http_build_query($q) . '#email-report';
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

    /**
     * Largura (0–100%) da barrinha de uma linha do painel: o valor da linha em relação
     * ao número principal do painel (ex.: realizadas sobre o total de reuniões).
     */
    public static function barPercent($value, $base): int
    {
        $v = max(0, (float) $value);
        $b = (float) $base;
        if ($b <= 0) return 0;
        return (int) min(100, round($v * 100 / $b));
    }

    /** Taxa de resposta do WhatsApp: responderam ÷ (responderam + sem resposta), em %. */
    public static function replyRate($replied, $noReply): float
    {
        $r = max(0, (int) $replied);
        $base = $r + max(0, (int) $noReply);
        return $base > 0 ? round($r * 100 / $base, 1) : 0.0;
    }

    /** Rótulo do atalho de período que bate com as datas escolhidas (ou null). */
    public static function activePreset(array $presets, string $start, string $end): ?string
    {
        foreach ($presets as $label => $range) {
            if (($range[0] ?? null) === $start && ($range[1] ?? null) === $end) return (string) $label;
        }
        return null;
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

    /**
     * Período dos blocos do CRM (e-mails e WhatsApp) na Performance Comercial, a partir
     * do filtro da tela. Dias depois de hoje não entram (o "Mês atual" vai até o fim do
     * mês); o relatório de e-mails vai até EmailReportRules::MAX_DAYS dias, contados do fim.
     * @return array EmailReportRules::period + 'clipped' (true quando o período ficou menor)
     */
    public static function crmPeriod(string $start, string $end, string $today): array
    {
        $realEnd = ($end > $today && $start <= $today) ? $today : $end;
        $p = EmailReportRules::period(['period' => 'custom', 'start' => $start, 'end' => $realEnd], strtotime($today));
        $p['clipped'] = $p['start'] > min($start, $end);
        return $p;
    }
}
