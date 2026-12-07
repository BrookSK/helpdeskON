<?php

/**
 * Regras PURAS de layout da apresentação pública (commercial/presentation_public.php).
 * Só decidem COMO o conteúdo já salvo aparece; não mudam o conteúdo nem o editor.
 */
class PresentationLayout
{
    /** Lista com até este número de itens vira cartões lado a lado; acima, painéis. */
    public const PILLAR_MAX = 3;

    /** Parágrafos do texto (separados por linha em branco). */
    public static function paragraphs(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R[ \t]*\R/u', trim($text)) ?: [] as $p) {
            $p = trim($p);
            if ($p !== '') $out[] = $p;
        }
        return $out;
    }

    /**
     * Texto do cliente (card) separado da linha de resultados.
     * "Descrição...\n+62% público   +54% faturamento   6 meses" =>
     * ['text' => 'Descrição...', 'metrics' => ['+62% público', '+54% faturamento', '6 meses']].
     * A última linha só vira resultados quando começa com número, sinal ou %.
     */
    public static function cardParts(string $text): array
    {
        $lines = preg_split('/\R/u', trim($text)) ?: [];
        $metrics = [];
        if (count($lines) > 1) {
            $last = trim((string) end($lines));
            if (preg_match('/^[+\-−]?\s?\d/u', $last)) {
                array_pop($lines);
                $metrics = array_values(array_filter(array_map('trim', preg_split('/\s{2,}|\s+[·|]\s+/u', $last) ?: []), 'strlen'));
            }
        }
        return ['text' => trim(implode("\n", $lines)), 'metrics' => $metrics];
    }

    /** Iniciais para o círculo do cliente sem logo: "Brooks Construtora" => "BC". */
    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $words = array_values(array_filter($words, fn($w) => preg_match('/^[\p{L}\p{N}]/u', $w)));
        if (!$words) return '';
        $first = mb_strtoupper(mb_substr($words[0], 0, 1));
        if (count($words) === 1) return $first . mb_strtoupper(mb_substr($words[0], 1, 1));
        return $first . mb_strtoupper(mb_substr($words[1], 0, 1));
    }

    /** Divide os itens de uma lista longa entre os dois painéis (o primeiro fica com o extra). */
    public static function halves(array $items): array
    {
        $items = array_values($items);
        $cut = (int) ceil(count($items) / 2);
        return [array_slice($items, 0, $cut), array_slice($items, $cut)];
    }

    /** Lista curta vira cartões (como "Quem somos"); longa vira os dois painéis ("O que fazemos"). */
    public static function listStyle(string $type, int $count): string
    {
        if ($type === 'dont') return 'panel';
        return $count <= self::PILLAR_MAX ? 'pillars' : 'sides';
    }
}
