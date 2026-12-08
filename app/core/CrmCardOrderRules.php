<?php
/**
 * Regra pura da ordem dos cards numa coluna do quadro do CRM.
 *
 * A ordem é a do gestor: o card fica exatamente onde foi solto e os outros mantêm a
 * ordem relativa. A coluna é lida por (position, id); depois de cada movimento as
 * posições ficam 0..n-1, sem empates (empates faziam a ordem "pular" ao recarregar).
 *
 * Como o quadro carrega só parte dos cards de cada coluna, o navegador informa os
 * VIZINHOS do card solto (o card logo abaixo e o logo acima), não um índice: o
 * índice da tela não vale para a coluna inteira.
 */
final class CrmCardOrderRules
{
    /**
     * Em que índice o card entra.
     *
     * @param int[]    $orderedIds ids da coluna de destino na ordem atual, SEM o card movido
     * @param int|null $beforeId   card que ficou logo ABAIXO do solto (o card entra antes dele)
     * @param int|null $afterId    card que ficou logo ACIMA do solto (o card entra depois dele)
     * @param int|null $fallback   índice usado quando os vizinhos não estão na coluna (ex.: 0 = topo)
     */
    public static function dropIndex(array $orderedIds, ?int $beforeId, ?int $afterId, ?int $fallback = null): int
    {
        $ids = array_values(array_map('intval', $orderedIds));
        $n = count($ids);
        if ($beforeId !== null) {
            $i = array_search($beforeId, $ids, true);
            if ($i !== false) return (int) $i;
        }
        if ($afterId !== null) {
            $i = array_search($afterId, $ids, true);
            if ($i !== false) return (int) $i + 1;
        }
        if ($fallback !== null) return max(0, min($n, $fallback));
        return $n;
    }

    /** Ordem final da coluna com o card no índice. @return int[] */
    public static function insertAt(array $orderedIds, int $cardId, int $index): array
    {
        $ids = array_values(array_filter(array_map('intval', $orderedIds), fn($id) => $id !== $cardId));
        $index = max(0, min(count($ids), $index));
        array_splice($ids, $index, 0, [$cardId]);
        return $ids;
    }

    /**
     * Posições que precisam mudar para a coluna ficar 0..n-1 na ordem final.
     *
     * @param int[]           $finalOrder
     * @param array<int,int>  $currentPositions id => position atual (cards de fora da coluna podem faltar)
     * @return array<int,int> id => nova position
     */
    public static function changes(array $finalOrder, array $currentPositions): array
    {
        $out = [];
        foreach (array_values($finalOrder) as $pos => $id) {
            if (!array_key_exists($id, $currentPositions) || (int) $currentPositions[$id] !== $pos) $out[(int) $id] = $pos;
        }
        return $out;
    }

    /** Vizinho vindo do POST: id positivo ou null. */
    public static function neighbor($raw): ?int
    {
        $v = trim((string) ($raw ?? ''));
        return (ctype_digit($v) && (int) $v > 0) ? (int) $v : null;
    }
}
