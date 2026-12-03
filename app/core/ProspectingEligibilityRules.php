<?php
/**
 * Regra pura: um lead pode ser inscrito por uma CAMPANHA de prospecção?
 *
 * Fonte única de verdade para os bloqueios da captação (Apollo e Meus Leads),
 * tanto no cron quanto no botão "Executar agora". O objetivo é que um lead que
 * já conversa com a equipe, ou que já foi prospectado, nunca receba a
 * abordagem 1 de outra campanha como se fosse novo.
 *
 * Fatos esperados em $facts (bool):
 *   - in_target_sequence:   já tem participação (qualquer status) na sequência-alvo
 *   - has_conversation:     o lead já mandou mensagem (WhatsApp ou e-mail)
 *   - pre_existing:         o lead já existia em Meus Leads antes desta captação
 *   - prospected_elsewhere: já entrou em sequência por outra campanha ou já
 *                           participou de alguma sequência
 */
final class ProspectingEligibilityRules
{
    /**
     * @return string|null motivo do bloqueio, ou null se pode inscrever
     */
    public static function blockReason(array $facts, bool $globalDedupe, bool $explicitSelection = false): ?string
    {
        // Nunca reinicia quem já passou pela sequência-alvo (voltaria à abordagem 1).
        if (!empty($facts['in_target_sequence'])) return 'Lead já passou por esta sequência';
        // Seleção explícita do operador (lista de IDs em Meus Leads) decide os demais casos.
        if ($explicitSelection) return null;
        if (!empty($facts['has_conversation'])) return 'Lead já está em conversa com a equipe';
        if ($globalDedupe) {
            if (!empty($facts['prospected_elsewhere'])) return 'Lead já prospectado por outra campanha/sequência (deduplicação global)';
            if (!empty($facts['pre_existing'])) return 'Lead já existia em Meus Leads (deduplicação global)';
        }
        return null;
    }
}
