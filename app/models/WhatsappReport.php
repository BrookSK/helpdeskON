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

    public function build(string $start, string $end, int $emailsSent = 0): array
    {
        $from = $start . ' 00:00:00';
        $to = $end . ' 23:59:59';
        $seq = WhatsappReportRules::SENDER_SEQUENCE;
        $sys = WhatsappReportRules::SENDER_SYSTEM;

        $r = $this->db->fetch(
            "SELECT
                SUM(m.from_me = 1 AND m.sender_name = ?) AS seq_sent,
                SUM(m.from_me = 1 AND COALESCE(m.sender_name, '') NOT IN (?, ?)) AS team_sent,
                COUNT(DISTINCT CASE WHEN m.from_me = 1 AND COALESCE(m.sender_name, '') <> ? THEN m.contact_id END) AS reached,
                SUM(m.from_me = 0) AS received
             FROM whatsapp_messages m
             JOIN whatsapp_contacts c ON c.id = m.contact_id AND COALESCE(c.is_group, 0) = 0
             WHERE m.timestamp BETWEEN ? AND ?",
            [$seq, $seq, $sys, $sys, $from, $to]
        ) ?: [];

        // Leads alcançados no período que responderam depois da 1ª mensagem recebida nele.
        $replied = $this->db->fetch(
            "SELECT COUNT(*) AS n FROM (
                SELECT m.contact_id, MIN(m.timestamp) AS first_out
                FROM whatsapp_messages m
                JOIN whatsapp_contacts c ON c.id = m.contact_id AND COALESCE(c.is_group, 0) = 0
                WHERE m.from_me = 1 AND COALESCE(m.sender_name, '') <> ? AND m.timestamp BETWEEN ? AND ?
                GROUP BY m.contact_id
             ) o
             WHERE EXISTS (SELECT 1 FROM whatsapp_messages i WHERE i.contact_id = o.contact_id AND i.from_me = 0 AND i.timestamp > o.first_out)",
            [$sys, $from, $to]
        );

        $failed = 0;
        try {
            $f = $this->db->fetch(
                "SELECT COUNT(*) AS n FROM sequence_executions
                 WHERE node_type = 'whatsapp' AND result = 'failed' AND executed_at BETWEEN ? AND ?",
                [$from, $to]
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
