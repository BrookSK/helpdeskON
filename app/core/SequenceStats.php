<?php

/**
 * Resumo de andamento de uma sequência, em números que respondem "está rodando?":
 * quantos leads entraram, quantos já receberam WhatsApp de verdade, quantos ainda
 * esperam a vez (intervalo entre envios, janela de horário, limite diário), quantos
 * falharam ou não têm telefone e quantos já aparecem como conversa no chat.
 *
 * Somente leitura. A conta de "WhatsApp enviado" usa o registro de execuções
 * (sequence_executions: bloco de WhatsApp com resultado "done"), que só existe quando a
 * mensagem foi aceita pela Evolution.
 */
class SequenceStats
{
    /**
     * @return array{
     *   sequence_id:int, total:int, active:int, finished:int, stopped:int, paused:int, failed:int,
     *   wa_sent:int, wa_pending:int, wa_ready_now:int, wa_waiting:int, wa_failed:int, wa_retrying:int,
     *   no_phone:int, in_chat:int, replied:int, sent_today:int,
     *   last_sent_at:?string, next_send_at:?string,
     *   reasons:array<int,array{text:string,count:int}>,
     *   config:array
     * }
     */
    public static function forSequence(int $sequenceId): array
    {
        $db = Database::getInstance();
        $out = [
            'sequence_id' => $sequenceId, 'total' => 0, 'active' => 0, 'finished' => 0, 'stopped' => 0, 'paused' => 0, 'failed' => 0,
            'wa_sent' => 0, 'wa_pending' => 0, 'wa_ready_now' => 0, 'wa_waiting' => 0, 'wa_failed' => 0, 'wa_retrying' => 0,
            'no_phone' => 0, 'in_chat' => 0, 'replied' => 0, 'sent_today' => 0,
            'last_sent_at' => null, 'next_send_at' => null, 'reasons' => [], 'config' => [],
        ];

        $seq = $db->fetch("SELECT * FROM email_sequences WHERE id = ?", [$sequenceId]);
        if (!$seq) return $out;

        // Situação dos participantes
        foreach ($db->fetchAll("SELECT status, COUNT(*) AS n FROM sequence_participants WHERE sequence_id = ? GROUP BY status", [$sequenceId]) as $r) {
            $st = (string)$r['status'];
            if (array_key_exists($st, $out)) $out[$st] = (int)$r['n'];
            $out['total'] += (int)$r['n'];
        }

        // WhatsApp: quem já recebeu (uma vez por lead), última e de hoje
        $r = $db->fetch(
            "SELECT COUNT(DISTINCT se.participant_id) AS n, MAX(se.executed_at) AS last_at
             FROM sequence_executions se
             JOIN sequence_participants sp ON sp.id = se.participant_id
             WHERE sp.sequence_id = ? AND se.node_type = 'whatsapp' AND se.result = 'done'",
            [$sequenceId]
        );
        $out['wa_sent'] = (int)($r['n'] ?? 0);
        $out['last_sent_at'] = $r['last_at'] ?? null;

        $r = $db->fetch(
            "SELECT COUNT(*) AS n FROM sequence_executions se
             JOIN sequence_participants sp ON sp.id = se.participant_id
             WHERE sp.sequence_id = ? AND se.node_type = 'whatsapp' AND se.result = 'done' AND se.executed_at >= ?",
            [$sequenceId, date('Y-m-d 00:00:00')]
        );
        $out['sent_today'] = (int)($r['n'] ?? 0);

        // Em andamento e ainda sem WhatsApp: prontos agora x esperando a vez
        $now = date('Y-m-d H:i:s');
        $pending = $db->fetch(
            "SELECT COUNT(*) AS n,
                    SUM(CASE WHEN sp.next_run_at IS NOT NULL AND sp.next_run_at <= ? THEN 1 ELSE 0 END) AS ready,
                    MIN(CASE WHEN sp.next_run_at > ? THEN sp.next_run_at END) AS next_at
             FROM sequence_participants sp
             WHERE sp.sequence_id = ? AND sp.status = 'active'
               AND NOT EXISTS (SELECT 1 FROM sequence_executions se
                               WHERE se.participant_id = sp.id AND se.node_type = 'whatsapp' AND se.result = 'done')",
            [$now, $now, $sequenceId]
        );
        $out['wa_pending'] = (int)($pending['n'] ?? 0);
        $out['wa_ready_now'] = (int)($pending['ready'] ?? 0);
        $out['wa_waiting'] = max(0, $out['wa_pending'] - $out['wa_ready_now']);
        $out['next_send_at'] = $pending['next_at'] ?? null;

        // Falhas de WhatsApp (sem nenhum envio concluído) e tentativas pendentes
        $r = $db->fetch(
            "SELECT COUNT(DISTINCT se.participant_id) AS n FROM sequence_executions se
             JOIN sequence_participants sp ON sp.id = se.participant_id
             WHERE sp.sequence_id = ? AND se.node_type = 'whatsapp' AND se.result = 'failed'
               AND NOT EXISTS (SELECT 1 FROM sequence_executions d WHERE d.participant_id = sp.id AND d.node_type = 'whatsapp' AND d.result = 'done')",
            [$sequenceId]
        );
        $out['wa_failed'] = (int)($r['n'] ?? 0);
        $r = $db->fetch(
            "SELECT COUNT(DISTINCT sp.id) AS n FROM sequence_participants sp
             JOIN sequence_executions se ON se.participant_id = sp.id AND se.node_type = 'whatsapp' AND se.result = 'retry'
             WHERE sp.sequence_id = ? AND sp.status = 'active'
               AND NOT EXISTS (SELECT 1 FROM sequence_executions d WHERE d.participant_id = sp.id AND d.node_type = 'whatsapp' AND d.result = 'done')",
            [$sequenceId]
        );
        $out['wa_retrying'] = (int)($r['n'] ?? 0);

        // Leads sem telefone (o bloco de WhatsApp é pulado para eles)
        $r = $db->fetch(
            "SELECT COUNT(*) AS n FROM sequence_participants sp
             JOIN whatsapp_contacts wc ON wc.id = sp.contact_id
             WHERE sp.sequence_id = ? AND (wc.phone IS NULL OR wc.phone = '')",
            [$sequenceId]
        );
        $out['no_phone'] = (int)($r['n'] ?? 0);

        // Quantos já viraram conversa no chat (têm mensagem enviada) e quantos responderam
        $r = $db->fetch(
            "SELECT COUNT(DISTINCT sp.contact_id) AS n FROM sequence_participants sp
             WHERE sp.sequence_id = ? AND EXISTS (SELECT 1 FROM whatsapp_messages wm WHERE wm.contact_id = sp.contact_id AND wm.from_me = 1)",
            [$sequenceId]
        );
        $out['in_chat'] = (int)($r['n'] ?? 0);
        $r = $db->fetch(
            "SELECT COUNT(DISTINCT sp.contact_id) AS n FROM sequence_participants sp
             WHERE sp.sequence_id = ? AND EXISTS (SELECT 1 FROM whatsapp_messages wm WHERE wm.contact_id = sp.contact_id AND wm.from_me = 0)",
            [$sequenceId]
        );
        $out['replied'] = (int)($r['n'] ?? 0);

        // Motivos mais comuns de falha/nova tentativa do WhatsApp
        foreach ($db->fetchAll(
            "SELECT LEFT(COALESCE(se.detail, ''), 110) AS why, COUNT(*) AS n
             FROM sequence_executions se JOIN sequence_participants sp ON sp.id = se.participant_id
             WHERE sp.sequence_id = ? AND se.node_type = 'whatsapp' AND se.result IN ('failed', 'retry')
             GROUP BY LEFT(COALESCE(se.detail, ''), 110) ORDER BY n DESC LIMIT 5",
            [$sequenceId]
        ) as $row) {
            $out['reasons'][] = ['text' => $row['why'] !== '' ? $row['why'] : '(sem detalhe)', 'count' => (int)$row['n']];
        }

        // Como a sequência está configurada (o que limita o ritmo)
        $inst = null;
        if (!empty($seq['whatsapp_instance_id'])) {
            $inst = $db->fetch("SELECT display_name, instance_name, connection_status FROM whatsapp_instances WHERE id = ?", [(int)$seq['whatsapp_instance_id']]);
        }
        $out['config'] = [
            'is_active' => (int)($seq['is_active'] ?? 0),
            'channel' => $seq['channel_type'] ?? 'email',
            'window_start' => $seq['window_start'] ?? null,
            'window_end' => $seq['window_end'] ?? null,
            'days_of_week' => $seq['days_of_week'] ?? null,
            'send_weekends' => (int)($seq['send_weekends'] ?? 0),
            'daily_limit' => (int)($seq['daily_limit'] ?? 0),
            'gap_min' => isset($seq['wa_gap_min_minutes']) ? (int)$seq['wa_gap_min_minutes'] : null,
            'gap_max' => isset($seq['wa_gap_max_minutes']) ? (int)$seq['wa_gap_max_minutes'] : null,
            'instance' => $inst ? ($inst['display_name'] ?: $inst['instance_name']) : null,
            'instance_status' => $inst['connection_status'] ?? null,
        ];
        return $out;
    }

    /** Frase curta para o cartão da sequência (ex.: "40 WhatsApps enviados · 14 esperando a vez · 3 falhas"). */
    public static function headline(array $s): string
    {
        $parts = [];
        $parts[] = $s['wa_sent'] . ($s['wa_sent'] === 1 ? ' WhatsApp enviado' : ' WhatsApps enviados');
        if ($s['wa_waiting'] > 0) $parts[] = $s['wa_waiting'] . ' esperando a vez';
        if ($s['wa_ready_now'] > 0) $parts[] = $s['wa_ready_now'] . ' prontos para enviar';
        if ($s['wa_failed'] > 0) $parts[] = $s['wa_failed'] . ($s['wa_failed'] === 1 ? ' falha' : ' falhas');
        if ($s['no_phone'] > 0) $parts[] = $s['no_phone'] . ' sem telefone';
        return implode(' · ', $parts);
    }

    /**
     * Explica, em português, por que ainda não há mais conversas no chat. Vazio quando
     * tudo que podia ter sido enviado já foi.
     *
     * @return string[]
     */
    public static function hints(array $s): array
    {
        $h = [];
        $cfg = $s['config'] ?? [];
        if (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0) {
            $h[] = 'A sequência está INATIVA: nada é enviado enquanto ela estiver desligada.';
        }
        if (!empty($cfg['instance_status']) && !in_array($cfg['instance_status'], ['open', 'connected'], true)) {
            $h[] = 'A conexão de WhatsApp da sequência (' . ($cfg['instance'] ?? '?') . ') está desconectada. Reconecte em WhatsApp > Conexões.';
        }
        if ($s['total'] > 0 && $s['wa_sent'] === 0 && $s['active'] > 0) {
            $h[] = 'Nenhum WhatsApp foi enviado ainda por esta sequência. Se isso não é esperado, confira a janela de horário, o limite diário, a conexão e os motivos de falha abaixo.';
        }
        if ($s['wa_waiting'] > 0 && isset($cfg['gap_min'], $cfg['gap_max']) && $cfg['gap_max'] > 0) {
            $perHour = max(1, (int)floor(60 / max(1, ($cfg['gap_min'] + $cfg['gap_max']) / 2)));
            $h[] = 'O envio é espaçado de propósito: de ' . $cfg['gap_min'] . ' a ' . $cfg['gap_max'] . ' min entre um WhatsApp e outro (cerca de '
                . $perHour . ' por hora, dentro da janela de horário). Por isso os leads aparecem no chat aos poucos.';
        }
        if ($s['no_phone'] > 0) {
            $h[] = $s['no_phone'] . ' lead(s) estão sem telefone e não recebem WhatsApp. Em Meus Leads, filtre por "Sem telefone" para localizá-los.';
        }
        if ($s['wa_failed'] > 0) {
            $h[] = $s['wa_failed'] . ' lead(s) tiveram falha no WhatsApp (ex.: número sem WhatsApp). Os motivos aparecem abaixo.';
        }
        return $h;
    }

    /** Texto da janela de envio: "seg a sex, 09:00 às 18:00". */
    public static function windowLabel(array $cfg): string
    {
        $days = trim((string)($cfg['days_of_week'] ?? ''));
        $names = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sáb', 7 => 'dom'];
        if ($days !== '') {
            $list = array_values(array_filter(array_map('intval', explode(',', $days)), fn($d) => isset($names[$d])));
            sort($list);
            $dayTxt = self::daysText($list, $names);
        } else {
            $dayTxt = !empty($cfg['send_weekends']) ? 'todos os dias' : 'seg a sex';
        }
        $ws = !empty($cfg['window_start']) ? substr((string)$cfg['window_start'], 0, 5) : null;
        $we = !empty($cfg['window_end']) ? substr((string)$cfg['window_end'], 0, 5) : null;
        return $dayTxt . (($ws && $we) ? ", {$ws} às {$we}" : '');
    }

    /** [1,2,3,4,5] -> "seg a sex"; [1,3] -> "seg, qua". */
    private static function daysText(array $list, array $names): string
    {
        if (count($list) === 7) return 'todos os dias';
        if (!$list) return 'nenhum dia';
        $consecutive = true;
        for ($i = 1; $i < count($list); $i++) if ($list[$i] !== $list[$i - 1] + 1) { $consecutive = false; break; }
        if ($consecutive && count($list) >= 3) return $names[$list[0]] . ' a ' . $names[end($list)];
        return implode(', ', array_map(fn($d) => $names[$d], $list));
    }
}
