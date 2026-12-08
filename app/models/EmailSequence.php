<?php

/**
 * Model das sequências de follow-up e seus participantes.
 */
class EmailSequence
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function all()
    {
        return $this->db->fetchAll(
            "SELECT s.*, u.name AS created_by_name,
                    (SELECT COUNT(*) FROM sequence_participants p WHERE p.sequence_id = s.id) AS total_participants,
                    (SELECT COUNT(*) FROM sequence_participants p WHERE p.sequence_id = s.id AND p.status='active') AS active_participants
             FROM email_sequences s
             LEFT JOIN users u ON s.created_by = u.id
             ORDER BY s.created_at DESC"
        );
    }

    public function findById($id)
    {
        return $this->db->fetch("SELECT * FROM email_sequences WHERE id = ?", [$id]);
    }

    public function create($data)
    {
        return $this->db->insert('email_sequences', $data);
    }

    public function update($id, $data)
    {
        return $this->db->update('email_sequences', $data, 'id = ?', [$id]);
    }

    public function delete($id)
    {
        return $this->db->delete('email_sequences', 'id = ?', [$id]);
    }

    /**
     * Duplica a sequência inteira (fluxo e configurações) com o nome "X (cópia)".
     * Leads inscritos e histórico ficam só na original.
     *
     * @return int|null id da cópia (null se a original não existir)
     */
    public function duplicate($id, $userId = null)
    {
        $original = $this->findById($id);
        if (!$original) return null;

        $names = array_column($this->db->fetchAll("SELECT name FROM email_sequences"), 'name');
        $name = SequenceCopyRules::copyName((string) $original['name'], $names);

        return (int) $this->create(SequenceCopyRules::copyRow($original, $name, $userId ? (int) $userId : null));
    }

    public function participants($sequenceId)
    {
        return $this->db->fetchAll(
            "SELECT sp.*, COALESCE(wc.contact_name, wc.push_name) AS lead_name, wc.lead_email,
                    COALESCE(wc.email_bounced, 0) AS email_bounced, ls.score, ls.classification
             FROM sequence_participants sp
             JOIN whatsapp_contacts wc ON sp.contact_id = wc.id
             LEFT JOIN lead_score ls ON ls.contact_id = wc.id
             WHERE sp.sequence_id = ?
             ORDER BY sp.created_at DESC",
            [$sequenceId]
        );
    }

    public function stats($sequenceId)
    {
        $rows = $this->db->fetchAll(
            "SELECT status, COUNT(*) t FROM sequence_participants WHERE sequence_id = ? GROUP BY status",
            [$sequenceId]
        );
        $out = ['active' => 0, 'finished' => 0, 'stopped' => 0, 'paused' => 0, 'failed' => 0, 'total' => 0];
        foreach ($rows as $r) { $out[$r['status']] = (int) $r['t']; $out['total'] += (int) $r['t']; }
        return $out;
    }

    /**
     * Resultado dos testes A/B: compara variantes A x B por taxa de abertura/resposta.
     * Agrupa por sequência+nó (as duas variantes do mesmo bloco de envio).
     */
    public function abResults(?int $ownerId = null)
    {
        $params = [];
        $ow = OwnerScope::contactIn('m.contact_id', $ownerId, $params);
        $rows = $this->db->fetchAll(
            "SELECT sp.sequence_id, s.name AS sequence_name, m.node_id, m.ab_variant,
                    COUNT(*) AS sent,
                    SUM(CASE WHEN m.first_open_at IS NOT NULL THEN 1 ELSE 0 END) AS opened,
                    SUM(CASE WHEN m.first_click_at IS NOT NULL THEN 1 ELSE 0 END) AS clicked,
                    SUM(CASE WHEN m.replied_at IS NOT NULL THEN 1 ELSE 0 END) AS replied
             FROM email_messages m
             JOIN sequence_participants sp ON sp.id = m.sequence_participant_id
             JOIN email_sequences s ON s.id = sp.sequence_id
             WHERE m.ab_variant IS NOT NULL AND m.direction='outbound' AND m.status='sent'{$ow}
             GROUP BY sp.sequence_id, m.node_id, m.ab_variant
             ORDER BY s.name, m.node_id, m.ab_variant",
            $params
        );

        // Agrupa por sequência+nó, com A e B lado a lado
        $tests = [];
        foreach ($rows as $r) {
            $key = $r['sequence_id'] . ':' . $r['node_id'];
            if (!isset($tests[$key])) {
                $tests[$key] = ['sequence_name' => $r['sequence_name'], 'node_id' => $r['node_id'], 'variants' => []];
            }
            $sent = (int) $r['sent'];
            $tests[$key]['variants'][$r['ab_variant']] = [
                'sent' => $sent,
                'opened' => (int) $r['opened'],
                'replied' => (int) $r['replied'],
                'open_rate' => $sent ? round($r['opened'] / $sent * 100, 1) : 0,
                'reply_rate' => $sent ? round($r['replied'] / $sent * 100, 1) : 0,
            ];
        }

        // Só retorna testes com pelo menos 2 variantes
        $out = [];
        foreach ($tests as $t) {
            if (count($t['variants']) >= 2) {
                // Vencedor por taxa de resposta (desempate por abertura)
                $winner = null; $best = -1;
                foreach ($t['variants'] as $v => $d) {
                    $metric = $d['reply_rate'] * 1000 + $d['open_rate'];
                    if ($metric > $best) { $best = $metric; $winner = $v; }
                }
                $t['winner'] = $winner;
                $out[] = $t;
            }
        }
        return $out;
    }

    /** Série mensal de e-mails enviados x respondidos (últimos N meses). */
    public function emailMonthlyTrend($months = 6, ?int $ownerId = null)
    {
        $result = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $params = [$ym];
            $r = $this->db->fetch(
                "SELECT COUNT(*) sent,
                        SUM(CASE WHEN first_open_at IS NOT NULL THEN 1 ELSE 0 END) opened,
                        SUM(CASE WHEN replied_at IS NOT NULL THEN 1 ELSE 0 END) replied
                 FROM email_messages
                 WHERE direction='outbound' AND status='sent' AND DATE_FORMAT(sent_at,'%Y-%m') = ?"
                . OwnerScope::contactIn('contact_id', $ownerId, $params),
                $params
            );
            $result[] = [
                'label' => date('m/Y', strtotime($ym . '-01')),
                'sent' => (int) ($r['sent'] ?? 0),
                'opened' => (int) ($r['opened'] ?? 0),
                'replied' => (int) ($r['replied'] ?? 0),
            ];
        }
        return $result;
    }
}
