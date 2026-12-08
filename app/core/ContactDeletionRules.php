<?php

/**
 * Regras PURAS da exclusão lógica de leads/contatos.
 *
 * - Quem pode excluir: o administrador sempre; os demais usuários internos só com a
 *   permissão "Pode excluir leads e contatos" (users.can_delete_leads). Cliente nunca.
 * - A exclusão é lógica: o contato fica guardado, mas some das listas e não recebe
 *   envios. Volta a ser usado só quando é importado ou captado de novo.
 */
final class ContactDeletionRules
{
    public const ORIGIN_MEUS_LEADS = 'meus_leads';
    public const ORIGIN_CHAT = 'chat';

    public const ORIGINS = [
        self::ORIGIN_MEUS_LEADS => 'Meus Leads (ação em massa)',
        self::ORIGIN_CHAT => 'Chat do WhatsApp',
    ];

    /** Como o contato voltou a ser usado. */
    public const RESTORED_VIA = [
        'import' => 'Importação de planilha',
        'apollo' => 'Captação (Apollo)',
        'capture' => 'Captação',
        'manual' => 'Cadastro manual',
    ];

    /** Papéis que nunca excluem leads (área do cliente). */
    private const NEVER = ['client'];

    public static function canDelete(?string $role, $flag): bool
    {
        if ($role === 'super_admin') return true;
        if ($role === null || $role === '' || in_array($role, self::NEVER, true)) return false;
        return (bool) (int) $flag;
    }

    /** A permissão aparece no cadastro do usuário? (o admin já pode; cliente não tem) */
    public static function permissionApplies(?string $role): bool
    {
        return $role !== null && $role !== '' && $role !== 'super_admin' && !in_array($role, self::NEVER, true);
    }

    /** Como o contato voltou a ser usado, a partir da origem do LeadResolver. */
    public static function restoredVia(?string $source): string
    {
        $s = (string) $source;
        if ($s === 'import' || $s === 'planilha') return 'import';
        if ($s === 'apollo') return 'apollo';
        if ($s === 'manual' || $s === 'manual_email') return 'manual';
        return 'capture';
    }

    /** Nome do lead para o histórico. */
    public static function displayName(array $contact): string
    {
        foreach (['contact_name', 'push_name', 'lead_email', 'phone'] as $k) {
            $v = trim((string) ($contact[$k] ?? ''));
            if ($v !== '') return $v;
        }
        return 'Contato #' . (int) ($contact['id'] ?? 0);
    }
}
