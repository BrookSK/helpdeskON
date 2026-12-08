<?php

/**
 * Contagens de WhatsApp do Dashboard CRM no período (ver WhatsappReportRules).
 * Só conversas individuais (grupos ficam de fora). Datas: whatsapp_messages.timestamp
 * e sequence_executions.executed_at.
 */
class WhatsappReport
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** @param int|null $ownerId só os leads em que a pessoa é a responsável (OwnerScope) */
    public function build(string $start, string $end, int $emailsSent = 0, ?int $ownerId = null): array
    {
        $from = $start . ' 00:00:00';
        $to = $end . ' 23:59:59';
        $seq = WhatsappReportRules::SENDER_SEQUENCE;
        $sys = WhatsappReportRules::SENDER_SYSTEM;

        $p1 = [$seq, $seq, $sys, $sys, $from, $to];
        $r = $this->db->fetch(
            "SELECT
                SUM(m.from_me = 1 AND m.sender_name = ?) AS seq_sent,
                SUM(m.from_me = 1 AND COALESCE(m.sender_name, '') NOT IN (?, ?)) AS team_sent,
                COUNT(DISTINCT CASE WHEN m.from_me = 1 AND COALESCE(m.sender_name, '') <> ? THEN m.contact_id END) AS reached,
                SUM(m.from_me = 0) AS received
             FROM whatsapp_messages m
             JOIN whatsapp_contacts c ON c.id = m.contact_id AND COALESCE(c.is_group, 0) = 0
             WHERE m.timestamp BETWEEN ? AND ?" . OwnerScope::ownerIs('c.assigned_to', $ownerId, $p1),
            $p1
        ) ?: [];

        // Leads alcançados no período que responderam depois da 1ª mensagem recebida nele.
        $p2 = [$sys, $from, $to];
        $replied = $this->db->fetch(
            "SELECT COUNT(*) AS n FROM (
                SELECT m.contact_id, MIN(m.timestamp) AS first_out
                FROM whatsapp_messages m
                JOIN whatsapp_contacts c ON c.id = m.contact_id AND COALESCE(c.is_group, 0) = 0
                WHERE m.from_me = 1 AND COALESCE(m.sender_name, '') <> ? AND m.timestamp BETWEEN ? AND ?" . OwnerScope::ownerIs('c.assigned_to', $ownerId, $p2) . "
                GROUP BY m.contact_id
             ) o
             WHERE EXISTS (SELECT 1 FROM whatsapp_messages i WHERE i.contact_id = o.contact_id AND i.from_me = 0 AND i.timestamp > o.first_out)",
            $p2
        );

        $failed = 0;
        try {
            $p3 = [$from, $to];
            $f = $this->db->fetch(
                "SELECT COUNT(*) AS n FROM sequence_executions e
                 JOIN sequence_participants sp ON sp.id = e.participant_id
                 WHERE e.node_type = 'whatsapp' AND e.result = 'failed' AND e.executed_at BETWEEN ? AND ?"
                . OwnerScope::contactIn('sp.contact_id', $ownerId, $p3),
                $p3
            );
            $failed = (int) ($f['n'] ?? 0);
        } catch (\Throwable $e) { /* módulo de sequências ausente */ }

        return WhatsappReportRules::totals([
            'seq_sent' => (int) ($r['seq_sent'] ?? 0),
            'team_sent' => (int) ($r['team_sent'] ?? 0),
            'reached' => (int) ($r['reached'] ?? 0),
            'replied' => (int) ($replied['n'] ?? 0),
            'received' => (int) ($r['received'] ?? 0),
            'failed' => $failed,
        ], $emailsSent);
    }
}
