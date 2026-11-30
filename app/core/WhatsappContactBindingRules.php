<?php

/**
 * Por qual conta (instância) de WhatsApp a conversa do lead fica.
 *
 * O lead nasce preso à instância padrão do sistema. Quando a sequência manda o
 * WhatsApp por OUTRA conta (a escolhida em "Conta de envio (WhatsApp)"), a
 * conversa precisa ir junto para essa conta. Senão:
 *  - o chat mostra a conversa na conta padrão, como se tivesse saído por ela;
 *  - a resposta do lead chega pela conta da sequência e cai numa conversa
 *    nova, separada, e a sequência não percebe que o lead respondeu;
 *  - quem responde pelo chat responde pela conta padrão.
 *
 * Decide o que fazer antes do envio (pura, sem banco).
 */
final class WhatsappContactBindingRules
{
    /** Já está na conta certa com o número certo. */
    public const KEEP = 'keep';
    /** Move a conversa do lead para a conta da sequência. */
    public const BIND = 'bind';
    /** Já existe uma conversa vazia desse número na conta da sequência (criada
     *  quando o WhatsApp devolveu a mensagem enviada): junta as mensagens dela
     *  na conversa do lead e então move. */
    public const MERGE = 'merge';
    /** Existe outra conversa de verdade desse número na conta da sequência:
     *  não mexe (envia normalmente, sem mover). */
    public const CONFLICT = 'conflict';

    /**
     * @param int|null $contactInstanceId conta atual da conversa do lead
     * @param string   $contactJid        JID atual da conversa do lead
     * @param int      $sendInstanceId    conta que vai enviar
     * @param string   $sendJid           JID real que vai receber a mensagem
     * @param int|null $otherContactId    outra conversa com (conta de envio, JID), se houver
     * @param bool     $otherIsShadow     essa outra conversa é só um "eco" vazio (sem dados de CRM)
     */
    public static function decide(?int $contactInstanceId, string $contactJid, int $sendInstanceId, string $sendJid,
                                  ?int $otherContactId, bool $otherIsShadow): string
    {
        if ($sendInstanceId <= 0 || trim($sendJid) === '') return self::KEEP;
        if ((int) $contactInstanceId === $sendInstanceId && $contactJid === $sendJid) return self::KEEP;
        if (!$otherContactId) return self::BIND;
        return $otherIsShadow ? self::MERGE : self::CONFLICT;
    }

    /** JID guardado na conversa vazia depois de juntada (libera o número na conta). */
    public static function mergedJid(int $shadowId, string $jid): string
    {
        return 'merged_' . $shadowId . '_' . $jid;
    }
}
