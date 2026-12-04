<?php
/**
 * Regras puras para encontrar leads duplicados no CRM (sem banco).
 *
 * Duas conversas/contatos são a MESMA pessoa quando têm o mesmo telefone
 * (comparado pelos últimos 8 dígitos, o que cobre com/sem DDI 55 e com/sem o
 * 9º dígito) ou o mesmo e-mail (sem diferenciar maiúsculas/espaços).
 */
final class CrmDuplicateRules
{
    /** Chave de comparação do telefone, ou null se não der para comparar com segurança. */
    public static function phoneKey($phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        // Menos de 10 dígitos (DDD + número) não identifica uma pessoa com segurança.
        if (strlen($digits) < 10) return null;
        return substr($digits, -8);
    }

    public static function emailKey($email): ?string
    {
        $e = strtolower(trim((string) $email));
        if ($e === '' || strpos($e, '@') === false || stripos($e, 'email_not_unlocked') !== false) return null;
        return $e;
    }

    /**
     * Agrupa contatos que são a mesma pessoa (telefone OU e-mail, transitivo).
     * @param array<int,array{id:int,phone?:?string,lead_email?:?string}> $contacts
     * @return array<int,array<int>> grupos com 2+ IDs de contato, em ordem crescente
     */
    public static function groupDuplicates(array $contacts): array
    {
        $parent = [];
        $find = function ($x) use (&$parent, &$find) {
            if ($parent[$x] !== $x) $parent[$x] = $find($parent[$x]);
            return $parent[$x];
        };
        $byKey = [];
        foreach ($contacts as $c) {
            $id = (int) $c['id'];
            $parent[$id] = $id;
            foreach (['p:' . self::phoneKey($c['phone'] ?? null), 'e:' . self::emailKey($c['lead_email'] ?? null)] as $k) {
                if ($k === 'p:' || $k === 'e:') continue;
                $byKey[$k][] = $id;
            }
        }
        foreach ($byKey as $ids) {
            $root = $find($ids[0]);
            foreach (array_slice($ids, 1) as $id) {
                $r = $find($id);
                if ($r !== $root) $parent[$r] = $root;
            }
        }
        $groups = [];
        foreach (array_keys($parent) as $id) $groups[$find($id)][] = $id;
        $out = [];
        foreach ($groups as $ids) {
            if (count($ids) < 2) continue;
            sort($ids);
            $out[] = $ids;
        }
        usort($out, fn($a, $b) => $a[0] <=> $b[0]);
        return $out;
    }
}
