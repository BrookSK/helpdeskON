<?php

/**
 * Dados do relatório de e-mails de prospecção (Dashboard CRM).
 * Busca no banco e entrega para EmailReportRules::build(), que faz as contas.
 *
 * Todas as contagens são de TODAS as contas de e-mail (mesma visão do Dashboard
 * CRM). Datas são as gravadas pelo sistema (sent_at / created_at).
 */
class EmailReport
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Pessoa do recorte (null = todos). Ver OwnerScope. */
    private $ownerId = null;

    public function build(string $start, string $end, ?int $ownerId = null): array
    {
        $from = $start . ' 00:00:00';
        $to = $end . ' 23:59:59';
        $this->ownerId = $ownerId;

        $emails = $this->sentEmails($from, $to);

        // Grafos das sequências envolvidas: posição de cada bloco e assunto do bloco.
        $seqIds = array_values(array_unique(array_filter(array_map(fn($e) => (int) ($e['sequence_id'] ?? 0), $emails))));
        [$steps, $subjects, $types] = $this->sequenceMaps($seqIds);

        $contactIds = array_values(array_unique(array_map(fn($e) => (int) $e['contact_id'], $emails)));
        [$campaignOf, $campaignLeads, $campaignNames] = $this->campaigns($contactIds, $from, $to);

        return EmailReportRules::build($emails, [
            'days' => EmailReportRules::days($start, $end),
            'steps' => $steps,
            'node_subjects' => $subjects,
            'node_types' => $types,
            'campaign_of' => $campaignOf,
            'campaign_names' => $campaignNames,
            'campaign_leads' => $campaignLeads,
            'leads_new' => $this->perDay("SELECT DATE(created_at) d, COUNT(DISTINCT contact_id) n FROM lead_timeline
                                          WHERE event_type = 'created' AND created_at BETWEEN ? AND ?{owner} GROUP BY d", $from, $to, 'contact_id'),
            // Inscrições em sequência: mesma fonte da tela Sequências ("N leads")
            // e do Dashboard de Performance Comercial. Antes vinha do lead_timeline
            // (log à parte), que podia divergir da lista real de inscritos.
            'seq_started' => $this->perDay("SELECT DATE(created_at) d, COUNT(*) n FROM sequence_participants
                                            WHERE created_at BETWEEN ? AND ?{owner} GROUP BY d", $from, $to, 'contact_id'),
            'failed' => $this->perDay("SELECT DATE(created_at) d, COUNT(*) n FROM email_messages
                                       WHERE direction = 'outbound' AND status = 'failed' AND created_at BETWEEN ? AND ?{owner} GROUP BY d", $from, $to, 'contact_id'),
            'untracked' => $this->untracked($from, $to),
        ]) + ['all_time' => $this->allTime()];
    }

    /** E-mails que saíram no período, com abertura/clique/resposta/devolução. */
    private function sentEmails(string $from, string $to): array
    {
        $hasEvents = SchemaInfo::hasColumn('email_events', 'event_type');
        $bounce = $hasEvents
            ? "(EXISTS (SELECT 1 FROM email_events ev WHERE ev.message_id = m.id AND ev.event_type = 'bounce') OR m.error_message LIKE 'Devolvido:%')"
            : "(m.error_message LIKE 'Devolvido:%')";
        $params = [$from, $to];
        $rows = $this->db->fetchAll(
            "SELECT m.id, DATE(m.sent_at) AS day, m.origin, sp.sequence_id, s.name AS sequence_name,
                    m.node_id, m.ab_variant, m.subject, m.contact_id,
                    (m.first_open_at IS NOT NULL) AS opened,
                    (m.first_click_at IS NOT NULL) AS clicked,
                    (m.replied_at IS NOT NULL) AS replied,
                    {$bounce} AS bounced
             FROM email_messages m
             LEFT JOIN sequence_participants sp ON sp.id = m.sequence_participant_id
             LEFT JOIN email_sequences s ON s.id = sp.sequence_id
             WHERE m.direction = 'outbound' AND m.status = 'sent' AND m.sent_at BETWEEN ? AND ?" . OwnerScope::contactIn('m.contact_id', $this->ownerId, $params),
            $params
        );
        foreach ($rows as &$r) {
            foreach (['opened', 'clicked', 'replied', 'bounced'] as $k) $r[$k] = !empty($r[$k]);
        }
        return $rows;
    }

    private function sequenceMaps(array $seqIds): array
    {
        $steps = [];
        $subjects = [];
        $types = [];
        if (!$seqIds) return [$steps, $subjects, $types];
        $ph = implode(',', array_fill(0, count($seqIds), '?'));
        $seqs = $this->db->fetchAll("SELECT id, graph FROM email_sequences WHERE id IN ($ph)", $seqIds);
        $tplIds = [];
        $graphs = [];
        foreach ($seqs as $s) {
            $g = json_decode($s['graph'] ?? '{}', true) ?: [];
            $graphs[(int) $s['id']] = $g;
            $steps[(int) $s['id']] = EmailReportRules::stepMap($g);
            foreach ($g['nodes'] ?? [] as $n) {
                if (($n['type'] ?? '') === 'send' && !empty($n['data']['template_id'])) $tplIds[] = (int) $n['data']['template_id'];
            }
        }
        $tplSubjects = [];
        if ($tplIds) {
            $tplIds = array_values(array_unique($tplIds));
            $tph = implode(',', array_fill(0, count($tplIds), '?'));
            try {
                foreach ($this->db->fetchAll("SELECT id, subject FROM message_templates WHERE id IN ($tph)", $tplIds) as $t) {
                    $tplSubjects[(int) $t['id']] = $t['subject'];
                }
            } catch (\Throwable $e) { /* sem templates */ }
        }
        foreach ($graphs as $sid => $g) {
            foreach ($g['nodes'] ?? [] as $n) {
                if (!isset($n['id'])) continue;
                $types[$sid][(string) $n['id']] = (string) ($n['type'] ?? '');
                $d = $n['data'] ?? [];
                $subj = !empty($d['template_id']) ? ($tplSubjects[(int) $d['template_id']] ?? null) : null;
                $subj = $subj ?: ($d['subject'] ?? null);
                if ($subj !== null && trim((string) $subj) !== '') $subjects[$sid][(string) $n['id']] = $subj;
            }
        }
        return [$steps, $subjects, $types];
    }

    /**
     * Campanha de cada lead (a última que o colocou numa sequência) e quantos
     * leads cada campanha captou no período.
     */
    private function campaigns(array $contactIds, string $from, string $to): array
    {
        $of = [];
        $leads = [];
        $names = [];
        try {
            if ($contactIds) {
                foreach (array_chunk($contactIds, 500) as $chunk) {
                    $ph = implode(',', array_fill(0, count($chunk), '?'));
                    $rows = $this->db->fetchAll(
                        "SELECT l.contact_id, l.campaign_id FROM apollo_prospecting_log l
                         JOIN (SELECT contact_id, MAX(id) id FROM apollo_prospecting_log
                               WHERE action = 'enrolled' AND campaign_id IS NOT NULL AND contact_id IN ($ph)
                               GROUP BY contact_id) x ON x.id = l.id",
                        $chunk
                    );
                    foreach ($rows as $r) $of[(int) $r['contact_id']] = (int) $r['campaign_id'];
                }
            }
            $cp = [$from, $to];
            $cw = OwnerScope::contactIn('contact_id', $this->ownerId, $cp);
            foreach ($this->db->fetchAll(
                "SELECT campaign_id, COUNT(DISTINCT contact_id) n FROM apollo_prospecting_log
                 WHERE action = 'enrolled' AND campaign_id IS NOT NULL AND created_at BETWEEN ? AND ?{$cw}
                 GROUP BY campaign_id", $cp) as $r) {
                $leads[(int) $r['campaign_id']] = (int) $r['n'];
            }
            $ids = array_values(array_unique(array_merge(array_values($of), array_keys($leads))));
            if ($ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                foreach ($this->db->fetchAll("SELECT id, name FROM apollo_campaigns WHERE id IN ($ph)", $ids) as $c) {
                    $names[(int) $c['id']] = $c['name'];
                }
            }
        } catch (\Throwable $e) { /* módulo de prospecção automática ausente */ }
        return [$of, $leads, $names];
    }

    /** Contagem por dia. "{owner}" no SQL recebe o recorte da pessoa sobre $contactColumn. */
    private function perDay(string $sql, string $from, string $to, string $contactColumn = 'contact_id'): array
    {
        $out = [];
        $params = [$from, $to];
        $sql = str_replace('{owner}', OwnerScope::contactIn($contactColumn, $this->ownerId, $params), $sql);
        try {
            foreach ($this->db->fetchAll($sql, $params) as $r) $out[(string) $r['d']] = (int) $r['n'];
        } catch (\Throwable $e) { /* tabela ausente */ }
        return $out;
    }

    /**
     * Envios do histórico (email_prospections) sem registro com rastreio no
     * período: respostas pela Caixa de Entrada e envios antigos. Entram no total
     * de saída, mas não têm abertura/clique.
     */
    private function untracked(string $from, string $to): int
    {
        try {
            // Com pessoa escolhida, só os envios para leads dela (envio sem lead não entra).
            $params = [$from, $to];
            $uw = OwnerScope::contactIn('ep.contact_id', $this->ownerId, $params);
            $r = $this->db->fetch(
                "SELECT COUNT(*) n FROM email_prospections ep
                 WHERE ep.status = 'sent' AND ep.sent_at BETWEEN ? AND ?{$uw}
                   AND (ep.contact_id IS NULL OR NOT EXISTS (
                        SELECT 1 FROM email_messages m
                        WHERE m.contact_id = ep.contact_id AND m.direction = 'outbound'
                          AND m.subject = ep.subject
                          AND m.sent_at BETWEEN ep.sent_at - INTERVAL 2 MINUTE AND ep.sent_at + INTERVAL 2 MINUTE))",
                $params
            );
            return (int) ($r['n'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Conferência: total registrado desde o início. */
    private function allTime(): array
    {
        $params = [];
        $r = $this->db->fetch(
            "SELECT COUNT(*) sent, MIN(sent_at) first_at FROM email_messages WHERE direction = 'outbound' AND status = 'sent'"
            . OwnerScope::contactIn('contact_id', $this->ownerId, $params),
            $params
        ) ?: [];
        return ['sent' => (int) ($r['sent'] ?? 0), 'first_at' => $r['first_at'] ?? null];
    }
}
