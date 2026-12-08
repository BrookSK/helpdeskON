<?php
/**
 * Regra pura: o número que vai para o WhatsApp.
 *
 * Planilhas trazem o número do jeito que a pessoa digita: "(11) 91755-2726",
 * "011 91755-2726", "6799995426" (sem o 9). O WhatsApp só reconhece com o código
 * do país (55 no Brasil). Sem isso a consulta "tem WhatsApp?" responde que não
 * existe, mesmo o número sendo válido.
 *
 *  - 10 ou 11 dígitos (DDD + número) é número brasileiro: ganha o 55. Vale também
 *    para o DDD 55 (RS): "55999998888" tem 11 dígitos, então é DDD 55, não o país.
 *  - 12 ou 13 dígitos começando com 55 já tem o código do país.
 *  - Zero na frente ("011...", "0 55 11...") é prefixo de discagem: sai.
 *  - Outros tamanhos (exterior) ficam como estão.
 *
 * Celular brasileiro com e sem o 9 extra: contas antigas do WhatsApp ainda estão
 * no número de 8 dígitos. candidates() devolve as duas formas para consultar.
 */
final class WhatsappNumberRules
{
    /**
     * Só dígitos, com o código do país: se já tem o 55, fica como está; se não tem
     * (DDD + número), acrescenta. '' se não há número.
     */
    public static function normalize(?string $raw): string
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        $d = ltrim($d, '0');
        if ($d === '') return '';
        if (self::hasCountryCode($d)) return $d;
        $len = strlen($d);
        if ($len === 10 || $len === 11) return '55' . $d;
        return $d;
    }

    /**
     * Já tem o código do Brasil? 55 + DDD + número = 12 (fixo/celular antigo) ou 13 dígitos.
     * Com 10/11 dígitos, um "55" na frente é o DDD 55 (RS), não o país.
     */
    public static function hasCountryCode(string $digits): bool
    {
        $d = preg_replace('/\D/', '', $digits);
        $len = strlen($d);
        return strpos($d, '55') === 0 && ($len === 12 || $len === 13);
    }

    /**
     * Formas do número para consultar no WhatsApp, a principal primeiro.
     * Celular BR: com 9 (13 dígitos) também tenta sem o 9; sem 9 (12 dígitos,
     * começando em 6-9) também tenta com o 9.
     *
     * @return string[]
     */
    public static function candidates(string $normalized): array
    {
        $d = preg_replace('/\D/', '', $normalized);
        if ($d === '') return [];
        $out = [$d];
        if (strpos($d, '55') === 0) {
            $ddd = substr($d, 2, 2);
            $local = substr($d, 4);
            if (strlen($d) === 13 && $local[0] === '9' && strpos('6789', $local[1]) !== false) {
                $out[] = '55' . $ddd . substr($local, 1);
            } elseif (strlen($d) === 12 && strpos('6789', $local[0]) !== false) {
                $out[] = '55' . $ddd . '9' . $local;
            }
        }
        return array_values(array_unique($out));
    }

    /** O número consultado estava sem o código do país (consulta errada, não número errado)? */
    public static function lacksCountryCode(string $checkedDigits): bool
    {
        $len = strlen(preg_replace('/\D/', '', $checkedDigits));
        return $len === 10 || $len === 11;
    }
}
