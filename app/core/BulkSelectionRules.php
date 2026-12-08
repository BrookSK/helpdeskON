<?php

/**
 * Regras PURAS da seleção em massa (marcar vários e agir de uma vez), para as telas
 * que ganham "Selecionar todos" + "Excluir selecionados".
 */
final class BulkSelectionRules
{
    /** Teto de itens numa ação em massa. */
    public const MAX = 500;

    /**
     * Ids válidos (inteiros positivos, sem repetição), de array ou de "1,2,3".
     * @return int[]
     */
    public static function ids($raw, int $max = self::MAX): array
    {
        if (!is_array($raw)) $raw = explode(',', (string) $raw);
        $out = [];
        foreach ($raw as $r) {
            $r = trim((string) $r);
            if (ctype_digit($r) && (int) $r > 0 && !in_array((int) $r, $out, true)) $out[] = (int) $r;
            if (count($out) >= $max) break;
        }
        return $out;
    }

    /** "3 item(ns) excluído(s). 1 sem permissão (só o responsável ou o administrador)." */
    public static function summary(int $done, int $denied, string $what): string
    {
        $msg = $done . ' ' . $what . '.';
        if ($denied > 0) $msg .= ' ' . $denied . ' sem permissão (só o responsável ou o administrador).';
        return $msg;
    }
}
