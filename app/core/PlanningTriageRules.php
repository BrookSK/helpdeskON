<?php

/**
 * Regras da "triagem" de cards criados por clientes (puras, sem banco).
 *
 * Um card criado pelo cliente nasce sem responsável e sem data. Ele fica em
 * destaque (Dashboard e Planejamento) até alguém da equipe definir quem cuida
 * e colocar no cronograma, e a equipe técnica é avisada na hora da criação.
 */
final class PlanningTriageRules
{
    /** Status que saíram do fluxo ativo: não precisam de triagem. */
    public const INACTIVE_STATUSES = ['completed', 'denied', 'archived'];

    /** Quem é avisado quando o cliente cria um card (além do atendente com acesso à empresa). */
    public const TEAM_ROLES = ['super_admin', 'attendant', 'developer', 'analyst'];

    /** Quem vê o destaque no Dashboard/Planejamento. */
    public const VIEWER_ROLES = ['super_admin', 'attendant', 'developer', 'analyst'];

    public static function isClientCreator($role): bool
    {
        return (string) $role === 'client';
    }

    public static function canSeeHighlight($role): bool
    {
        return in_array((string) $role, self::VIEWER_ROLES, true);
    }

    /**
     * Escopo de empresas do destaque/aviso. Equipe técnica (desenvolvedor e
     * analista) vê e é avisada de todos os cards de cliente, para não sobrar
     * card sem dono por falta de acesso cadastrado; atendente respeita o acesso.
     *
     * @param array|null $allowedCompanies resultado de PlanningCard::getUserAllowedCompanies()
     * @return array|null null = todas as empresas
     */
    public static function companyScope($role, $allowedCompanies)
    {
        if (in_array((string) $role, ['developer', 'analyst'], true)) return null;
        return $allowedCompanies;
    }

    /** Motivos pelos quais o card ainda precisa de triagem (vazio = não precisa). */
    public static function pendingReasons(array $card): array
    {
        if (in_array((string) ($card['status'] ?? ''), self::INACTIVE_STATUSES, true)) {
            return [];
        }
        $reasons = [];
        if (empty($card['assigned_to'])) {
            $reasons[] = 'Sem responsável';
        }
        if (empty($card['due_date']) && empty($card['start_date']) && empty($card['end_date'])) {
            $reasons[] = 'Sem data';
        }
        return $reasons;
    }

    public static function isPending(array $card): bool
    {
        return self::pendingReasons($card) !== [];
    }

    /** "agora", "há 25 min", "há 3 h", "há 2 dias". */
    public static function ageLabel($createdAt, ?int $now = null): string
    {
        $ts = is_numeric($createdAt) ? (int) $createdAt : strtotime((string) $createdAt);
        if (!$ts) return '';
        $now = $now ?? time();
        $diff = max(0, $now - $ts);
        if ($diff < 120) return 'agora';
        if ($diff < 3600) return 'há ' . (int) floor($diff / 60) . ' min';
        if ($diff < 86400) return 'há ' . (int) floor($diff / 3600) . ' h';
        $days = (int) floor($diff / 86400);
        return 'há ' . $days . ($days === 1 ? ' dia' : ' dias');
    }

    /** Há mais de 24 h sem triagem? (destaca como atrasado na lista) */
    public static function isStale($createdAt, ?int $now = null): bool
    {
        $ts = is_numeric($createdAt) ? (int) $createdAt : strtotime((string) $createdAt);
        if (!$ts) return false;
        return (($now ?? time()) - $ts) >= 86400;
    }

    /**
     * Título e texto da notificação enviada à equipe.
     * @return array{0:string,1:string}
     */
    public static function notificationText(string $cardTitle, string $clientName, ?string $companyName = null): array
    {
        $who = trim($clientName) !== '' ? trim($clientName) : 'Um cliente';
        if ($companyName !== null && trim($companyName) !== '') {
            $who .= ' (' . trim($companyName) . ')';
        }
        return [
            'Cliente criou um card: ' . $cardTitle,
            $who . ' criou o card "' . $cardTitle . '". Revise: defina o responsável e coloque no cronograma.',
        ];
    }
}
