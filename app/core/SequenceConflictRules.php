<?php
/**
 * Regra pura: dois canais de sequência conflitam (o lead receberia a mesma
 * abordagem duas vezes) quando são iguais ou quando um deles é "mixed".
 */
final class SequenceConflictRules
{
    public static function channelsOverlap(?string $a, ?string $b): bool
    {
        $a = $a ?: 'email';
        $b = $b ?: 'email';
        return $a === $b || $a === 'mixed' || $b === 'mixed';
    }

    /**
     * Quem já tem participação registrada na sequência (ativa, pausada ou
     * encerrada por remoção, resposta, conclusão etc.) NUNCA volta para a
     * abordagem 1 por inscrição automática. Só o reinício manual explícito
     * (forceRestart) pode reiniciar a cadência.
     */
    public static function mayRestartExisting(?string $existingStatus, bool $forceRestart): bool
    {
        if ($existingStatus === null || $existingStatus === '') return true; // não existe: é inscrição nova
        return $forceRestart;
    }
}
