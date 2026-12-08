<?php
/**
 * Recorte "por pessoa" dos dashboards: os números de uma pessoa são os dos leads em que
 * ela é a responsável (whatsapp_contacts.assigned_to). É a mesma regra do Dashboard
 * Comercial, então as duas telas mostram os mesmos números para a mesma pessoa.
 *
 * Sem pessoa (null), não muda nada na consulta.
 */
final class OwnerScope
{
    /**
     * " AND {coluna} IN (leads da pessoa)" e o parâmetro, ou '' sem pessoa.
     * @param string $contactColumn coluna com o id do lead (ex.: 'm.contact_id')
     */
    public static function contactIn(string $contactColumn, ?int $ownerId, array &$params): string
    {
        if (!$ownerId) return '';
        $params[] = $ownerId;
        return " AND {$contactColumn} IN (SELECT oc.id FROM whatsapp_contacts oc WHERE oc.assigned_to = ?)";
    }

    /** " AND {coluna} = ?" (coluna de responsável direta, ex.: crm_cards.assigned_to), ou ''. */
    public static function ownerIs(string $ownerColumn, ?int $ownerId, array &$params): string
    {
        if (!$ownerId) return '';
        $params[] = $ownerId;
        return " AND {$ownerColumn} = ?";
    }
}
