<?php

/**
 * Números de prospecção por RESPONSÁVEL do lead (whatsapp_contacts.assigned_to),
 * para o Dashboard de Performance Comercial.
 *
 * Cada número usa a MESMA fonte e a MESMA regra da tela que já o mostra, para
 * os valores baterem quando o período é o mesmo:
 *
 *   leadsCaptured  → Prospecção automática ("Campanha: N no total"): leads
 *                    distintos que uma campanha inscreveu e que estão em alguma
 *                    sequência (apollo_prospecting_log, action = 'enrolled').
 *   seqEnrollments → Sequências ("N leads" de cada cartão) e Dashboard CRM
 *                    ("entraram em sequência"): inscrições em sequence_participants.
 *   leadsNew       → Dashboard CRM ("Leads adicionados"): lead_timeline 'created',
 *                    contado por dia, como no relatório do CRM.
 *
 * Lead sem responsável fica no user_id 0 (vira a linha "Outros" na tela).
 * Somente leitura. Tabela ausente (módulo não migrado) devolve [].
 */
class ProspectingMetrics
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** @return array<int,int> user_id => leads captados pela prospecção automática */
    public function leadsCaptured(string $start, string $end, $userId = null): array
    {
        // Responsável: dono do lead; sem dono, o responsável da campanha.
        $owner = "COALESCE(NULLIF(c.assigned_to, 0), NULLIF(ac.assigned_to, 0), 0)";
        return $this->byOwner(
            "SELECT {$owner} AS owner_id, COUNT(DISTINCT l.contact_id) AS n
             FROM apollo_prospecting_log l
             LEFT JOIN whatsapp_contacts c ON c.id = l.contact_id
             LEFT JOIN apollo_campaigns ac ON ac.id = l.campaign_id
             WHERE l.action = 'enrolled' AND l.contact_id IS NOT NULL
               AND l.created_at BETWEEN ? AND ?
               AND EXISTS (SELECT 1 FROM sequence_participants sp WHERE sp.contact_id = l.contact_id)
             GROUP BY owner_id",
            $start, $end, $userId
        );
    }

    /** @return array<int,int> user_id => inscrições em sequência no período */
    public function seqEnrollments(string $start, string $end, $userId = null): array
    {
        return $this->byOwner(
            "SELECT COALESCE(NULLIF(c.assigned_to, 0), 0) AS owner_id, COUNT(*) AS n
             FROM sequence_participants sp
             LEFT JOIN whatsapp_contacts c ON c.id = sp.contact_id
             WHERE sp.created_at BETWEEN ? AND ?
             GROUP BY owner_id",
            $start, $end, $userId
        );
    }

    /** @return array<int,int> user_id => leads adicionados no período */
    public function leadsNew(string $start, string $end, $userId = null): array
    {
        return $this->byOwner(
            "SELECT COALESCE(NULLIF(c.assigned_to, 0), 0) AS owner_id,
                    COUNT(DISTINCT DATE(lt.created_at), lt.contact_id) AS n
             FROM lead_timeline lt
             LEFT JOIN whatsapp_contacts c ON c.id = lt.contact_id
             WHERE lt.event_type = 'created' AND lt.created_at BETWEEN ? AND ?
             GROUP BY owner_id",
            $start, $end, $userId
        );
    }

    private function byOwner(string $sql, string $start, string $end, $userId): array
    {
        try {
            $rows = $this->db->fetchAll($sql, [$start . ' 00:00:00', $end . ' 23:59:59']);
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $uid = max(0, (int) $r['owner_id']);
            if ($userId && (int) $userId !== $uid) continue;
            $out[$uid] = ($out[$uid] ?? 0) + (int) $r['n'];
        }
        return $out;
    }
}
