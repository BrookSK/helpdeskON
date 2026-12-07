<?php
/**
 * Regra pura dos números de WhatsApp do Dashboard CRM (mesmo período do relatório
 * de e-mails). Recebe as contagens do banco (WhatsappReport) e devolve os totais.
 *
 *  - Enviados: mensagens que saíram para leads (conversas individuais), separadas em
 *    sequência/prospecção automática e enviadas pela equipe (chat ou celular). Avisos
 *    internos do sistema para a equipe não contam.
 *  - Leads alcançados: leads diferentes que receberam mensagem no período.
 *  - Responderam: desses, quantos mandaram mensagem depois da primeira recebida no
 *    período (mesmo que a resposta tenha chegado depois). A taxa nunca passa de 100%.
 *  - Falhas: envios de WhatsApp da sequência que não saíram no período.
 *  - Total de mensagens: e-mails enviados + WhatsApp enviados.
 */
final class WhatsappReportRules
{
    /** Remetente gravado pela sequência (SequenceEngine) e pelos avisos internos. */
    public const SENDER_SEQUENCE = 'Prospecção';
    public const SENDER_SYSTEM = 'Sistema';

    /**
     * @param array $raw seq_sent, team_sent, reached, replied, received, failed (inteiros)
     * @param int   $emailsSent e-mails enviados no mesmo período (relatório de e-mails)
     * @return array{sent:int, seq_sent:int, team_sent:int, reached:int, replied:int, reply_rate:float, received:int, failed:int, emails_sent:int, all_sent:int}
     */
    public static function totals(array $raw, int $emailsSent = 0): array
    {
        $n = fn($k) => max(0, (int) ($raw[$k] ?? 0));
        $seq = $n('seq_sent');
        $team = $n('team_sent');
        $reached = $n('reached');
        $replied = min($n('replied'), $reached);
        $sent = $seq + $team;
        $emailsSent = max(0, $emailsSent);
        return [
            'sent' => $sent,
            'seq_sent' => $seq,
            'team_sent' => $team,
            'reached' => $reached,
            'replied' => $replied,
            'reply_rate' => self::rate($replied, $reached),
            'received' => $n('received'),
            'failed' => $n('failed'),
            'emails_sent' => $emailsSent,
            'all_sent' => $emailsSent + $sent,
        ];
    }

    public static function rate(int $part, int $whole): float
    {
        return $whole > 0 ? round($part * 100 / $whole, 1) : 0.0;
    }
}
