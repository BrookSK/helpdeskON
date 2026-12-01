<?php
/**
 * Regras puras sobre quem assina/envia os e-mails: domínio do remetente e
 * escolha da conta de envio (a da sequência, a comercial padrão da marca, uma
 * conta do domínio da marca, ou a primeira ativa como último recurso).
 */
final class EmailSenderRules
{
    /** Domínio (minúsculo) de um e-mail; '' se não houver. */
    public static function domainOf(?string $email): string
    {
        $email = trim((string) $email);
        return strpos($email, '@') !== false ? strtolower(substr(strrchr($email, '@'), 1)) : '';
    }

    /**
     * Escolhe a conta de envio.
     *
     * @param int|null $requestedId   conta definida na sequência
     * @param int|null $defaultId     conta comercial padrão (Configurações → Marca)
     * @param array    $activeAccounts contas ativas, na ordem de id: cada item com id e email
     * @param string   $brandDomain   domínio da marca
     * @return int|null id da conta escolhida
     */
    public static function pickAccountIdStrict(?int $requestedId, ?int $defaultId, array $activeAccounts, string $brandDomain): ?int
    {
        if ($requestedId) {
            foreach ($activeAccounts as $a) {
                if ((int) $a['id'] === $requestedId) return $requestedId;
            }
            return null; // conta da sequência inativa/removida: nunca envia como outra pessoa
        }
        return self::pickAccountId(null, $defaultId, $activeAccounts, $brandDomain);
    }

    public static function pickAccountId(?int $requestedId, ?int $defaultId, array $activeAccounts, string $brandDomain): ?int
    {
        $ids = [];
        foreach ($activeAccounts as $a) $ids[(int) $a['id']] = (string) ($a['email'] ?? '');

        if ($requestedId && isset($ids[$requestedId])) return $requestedId;
        if ($defaultId && isset($ids[$defaultId])) return $defaultId;
        foreach ($ids as $id => $email) {
            if ($brandDomain !== '' && self::domainOf($email) === $brandDomain) return $id;
        }
        return $ids ? array_key_first($ids) : null;
    }
}
