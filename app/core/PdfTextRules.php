<?php

/**
 * Regras PURAS do texto que entra no PDF da proposta (dompdf + fonte Poppins).
 *
 * Texto vindo da reunião (minuta da IA, transcrição) traz caracteres que a Poppins
 * não tem: emoji, setas, ✓, tabulação, espaços especiais e caracteres invisíveis.
 * No PDF eles viram glifo vazio e podem estragar a fonte embutida. Aqui cada
 * caractere fora da Poppins vira o equivalente simples ou sai.
 */
class PdfTextRules
{
    /** Faixas de código que a Poppins (Regular/SemiBold/Bold/Italic) cobre. */
    private const RANGES = [
        [0x0020, 0x007E], [0x00A0, 0x0107], [0x010A, 0x011B], [0x011E, 0x0123], [0x0128, 0x0131],
        [0x0136, 0x0137], [0x0139, 0x0148], [0x014C, 0x015B], [0x015E, 0x0165], [0x0168, 0x017E],
        [0x018F, 0x018F], [0x0192, 0x0192], [0x01FC, 0x01FD], [0x0218, 0x021B], [0x0259, 0x0259],
        [0x02BC, 0x02BC], [0x02C6, 0x02C7], [0x02C9, 0x02C9], [0x02D8, 0x02DD], [0x03C0, 0x03C0],
        [0x1E80, 0x1E85], [0x1EBC, 0x1EBD], [0x1EF2, 0x1EF3], [0x1EF8, 0x1EF9],
        [0x2013, 0x2014], [0x2018, 0x201A], [0x201C, 0x201E], [0x2020, 0x2022], [0x2026, 0x2026],
        [0x2030, 0x2030], [0x2039, 0x203A], [0x2044, 0x2044], [0x20AC, 0x20AC], [0x2122, 0x2122],
        [0x2126, 0x2126], [0x2206, 0x2206], [0x2211, 0x2212], [0x2219, 0x221A], [0x221E, 0x221E],
        [0x2248, 0x2248], [0x2260, 0x2260], [0x2264, 0x2265],
    ];

    /** Troca direta de caracteres comuns em texto de IA/transcrição. */
    private const MAP = [
        "\t" => ' ',
        "\u{2010}" => '-', "\u{2011}" => '-', "\u{2012}" => '-', "\u{2015}" => '—', "\u{2043}" => '-',
        "\u{2192}" => '->', "\u{2190}" => '<-', "\u{2194}" => '<->', "\u{21D2}" => '=>', "\u{27A1}" => '->', "\u{279C}" => '->',
        "\u{25CF}" => '•', "\u{25AA}" => '•', "\u{25AB}" => '•', "\u{25E6}" => '•', "\u{25A0}" => '•', "\u{25A1}" => '•',
        "\u{2023}" => '•',
        "\u{2032}" => "'", "\u{2033}" => '"', "\u{201B}" => "'", "\u{201F}" => '"', "\u{00B4}" => "'",
        "\u{2713}" => '', "\u{2714}" => '', "\u{2705}" => '', "\u{2611}" => '', "\u{2717}" => '', "\u{2718}" => '', "\u{274C}" => '',
        "\u{2002}" => ' ', "\u{2003}" => ' ', "\u{2004}" => ' ', "\u{2005}" => ' ', "\u{2006}" => ' ', "\u{2007}" => ' ',
        "\u{2008}" => ' ', "\u{2009}" => ' ', "\u{200A}" => ' ', "\u{2000}" => ' ', "\u{2001}" => ' ',
        "\u{202F}" => ' ', "\u{205F}" => ' ', "\u{3000}" => ' ', "\u{00A0}" => ' ',
        "\u{200B}" => '', "\u{200C}" => '', "\u{200D}" => '', "\u{2060}" => '', "\u{FEFF}" => '', "\u{00AD}" => '',
        "\u{FE0F}" => '', "\u{FE0E}" => '',
    ];

    /** O caractere (código Unicode) tem desenho na Poppins? */
    public static function supported(int $code): bool
    {
        foreach (self::RANGES as [$a, $b]) {
            if ($code < $a) return false;
            if ($code <= $b) return true;
        }
        return false;
    }

    /**
     * Texto pronto para o PDF: mantém quebras de linha, troca o que tem equivalente
     * simples e remove o que a fonte não desenha (emoji, símbolos, controles).
     */
    public static function clean(string $text): string
    {
        if ($text === '') return '';
        if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = strtr($text, self::MAP);
        // Já é tudo coberto (o caso comum): devolve sem percorrer letra a letra.
        if (preg_match('/^[\x{0020}-\x{007E}\x{00A0}-\x{00FF}\n]*$/u', $text)) return $text;

        $out = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            if ($ch === "\n") { $out .= $ch; continue; }
            $code = mb_ord($ch, 'UTF-8');
            if ($code !== false && self::supported($code)) { $out .= $ch; continue; }
            // Letra de outro alfabeto latino (ex.: "ő"): tenta a versão sem acento.
            $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $ch) : '';
            if (is_string($ascii) && $ascii !== '' && preg_match('/^[\x20-\x7E]+$/', $ascii) && $ascii !== '?') $out .= $ascii;
        }
        // Sobra de emoji/símbolo removido: um espaço só, e nenhum no fim da linha.
        $out = preg_replace('/[ ]{2,}/', ' ', $out) ?? $out;
        return preg_replace('/[ ]+(?=\n|$)/', '', $out) ?? $out;
    }
}
