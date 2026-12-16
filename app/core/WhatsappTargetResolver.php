<?php
/**
 * Para qual JID enviar, conferido no WhatsApp: telefone (e o número do JID guardado)
 * com o código do país e com/sem o 9. Usado pelas sequências e pelos avisos do sistema.
 */
final class WhatsappTargetResolver
{
    /**
     * @param object $api EvolutionApi (checkIsWhatsapp, extractPhone, normalizeJid)
     * @return array{jid:string, exists:?bool, checked:string[]} exists: null = não deu para conferir
     */
    public static function resolve($api, string $existingJid, ?string $phone): array
    {
        $synthetic = $existingJid === '' || preg_match('/^(lead_|manual_)/i', $existingJid);
        $phoneJid = !$synthetic && preg_match('/@s\.whatsapp\.net$/i', $existingJid);

        $numbers = [];
        foreach ([$phone, $phoneJid ? $api->extractPhone($existingJid) : null] as $raw) {
            foreach (WhatsappNumberRules::candidates(WhatsappNumberRules::normalize($raw)) as $n) $numbers[] = $n;
        }
        $numbers = array_values(array_unique($numbers));

        if (!$numbers) {
            // Sem número de telefone para conferir: comportamento anterior (JID como está).
            $jid = $existingJid;
            $exists = null;
            try {
                $check = $api->checkIsWhatsapp([$api->extractPhone($jid)]);
                foreach (is_array($check) ? $check : [] as $item) {
                    if (!is_array($item)) continue;
                    if (array_key_exists('exists', $item)) $exists = !empty($item['exists']);
                    if (!empty($item['exists']) && !empty($item['jid'])) return ['jid' => $api->normalizeJid($item['jid']), 'exists' => true, 'checked' => []];
                }
            } catch (\Throwable $e) { /* segue com o JID */ }
            return ['jid' => $jid, 'exists' => $exists, 'checked' => []];
        }

        $exists = null;
        try {
            $check = $api->checkIsWhatsapp($numbers);
            $answered = false;
            foreach (is_array($check) ? $check : [] as $item) {
                if (!is_array($item) || !array_key_exists('exists', $item)) continue;
                $answered = true;
                // O WhatsApp devolve o JID real (resolve o 9º dígito): é para ele que vai.
                if (!empty($item['exists']) && !empty($item['jid'])) {
                    return ['jid' => $api->normalizeJid($item['jid']), 'exists' => true, 'checked' => $numbers];
                }
            }
            if ($answered) $exists = false; // conferiu TODAS as formas e nenhuma existe
        } catch (\Throwable $e) { /* não conferiu: tenta enviar para a forma principal */ }
        return ['jid' => $api->normalizeJid($numbers[0]), 'exists' => $exists, 'checked' => $numbers];
    }
}
