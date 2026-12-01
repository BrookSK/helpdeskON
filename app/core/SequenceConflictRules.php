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
}
