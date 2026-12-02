<?php
/**
 * Regras puras (sem banco/HTTP) para decidir se um número pode receber
 * notificações do sistema por WhatsApp.
 *
 * Motivo: quem sai da empresa e é desativado (users.is_active = 0) não pode mais
 * receber nenhum aviso. Os envios saem de dezenas de pontos do sistema; esta
 * regra é usada num ponto central (WhatsappNotifier) para barrar todos.
 */
class WhatsappRecipientRules
{
    /**
     * Chave de comparação de um telefone brasileiro: só dígitos, sem o DDI 55 e
     * sem o 9º dígito (celular). Assim "+55 17 99703-5214", "17997035214" e
     * "1797035214" resultam na mesma chave. Vazio quando não há dígitos.
     */
    public static function phoneKey($phone): string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if ($d === '') return '';
        $d = ltrim($d, '0');
        if (strlen($d) >= 12 && strpos($d, '55') === 0) $d = substr($d, 2);
        if (strlen($d) === 11 && $d[2] === '9') $d = substr($d, 0, 2) . substr($d, 3);
        return $d;
    }

    /**
     * O número está bloqueado? Sim quando pertence a algum usuário INATIVO e a
     * nenhum usuário ativo (se um ativo usa o mesmo número, continua liberado).
     *
     * @param array<int,array{phone:mixed,is_active:mixed}> $users usuários com telefone
     */
    public static function isBlocked($phone, array $users): bool
    {
        $key = self::phoneKey($phone);
        if ($key === '') return false;
        $inactive = false;
        foreach ($users as $u) {
            if (self::phoneKey($u['phone'] ?? '') !== $key) continue;
            if (!empty($u['is_active'])) return false;
            $inactive = true;
        }
        return $inactive;
    }
}
