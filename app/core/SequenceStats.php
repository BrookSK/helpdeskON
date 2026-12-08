<?php

/**
 * Resumo de andamento de uma sequência de WhatsApp em linguagem simples: em qual situação
 * está cada lead (sem sobreposição, a soma fecha o total), por que alguns não receberam,
 * como resolver cada falha e quanto falta para esvaziar a fila.
 *
 * Somente leitura. "WhatsApp enviado" vem do registro de execuções (sequence_executions,
 * bloco de WhatsApp com resultado "done"), que só existe quando a Evolution aceitou a mensagem.
 * As regras de agrupamento e os textos ficam em SequenceBuckets e SequenceFailureRules.
 */
class SequenceStats
{
    /** Quantos nomes de lead listar por grupo/motivo. */
    private const NAMES_MAX = 8;

    /**
     * @return array{
     *   sequence_id:int, total:int, active:int, finished:int, stopped:int, paused:int, failed:int,
     *   buckets:array<string,int>, bucket_leads:array<string,array>, problems:array, no_phone_reasons:array, stopped_reasons:array,
     *   replied:int, in_chat:int, sent_today:int, last_sent_at:?string, next_send_at:?string,
     *   forecast:?array, actions:array, config:array
     * }
     */
    public static function forSequence(int $sequenceId): array
    {
        $db = Database::getInstance();
        $out = [
            'sequence_id' => $sequenceId, 'total' => 0, 'active' => 0, 'finished' => 0, 'stopped' => 0, 'paused' => 0, 'failed' => 0,
            'buckets' => array_fill_keys(SequenceBuckets::ORDER, 0), 'bucket_leads' => [], 'problems' => [], 'no_phone_reasons' => [],
            'stopped_reasons' => [], 'replied' => 0, 'in_chat' => 0, 'sent_today' => 0, 'last_sent_at' => null, 'next_send_at' => null,
            'forecast' => null, 'actions' => [], 'config' => [], 'graph_issues' => [], 'endings' => [],
        ];

        $seq = $db->fetch("SELECT * FROM email_sequences WHERE id = ?", [$sequenceId]);
        if (!$seq) return $out;

        $rows = self::participants($sequenceId);
        $out['total'] = count($rows);

        $problemGroups = [];
        $noPhoneGroups = [];
        $stoppedGroups = [];
        foreach ($rows as $r) {
            $st = (string)$r['status'];
            if (array_key_exists($st, $out)) $out[$st]++;
            $b = $r['bucket'];
            $out['buckets'][$b]++;
            if ($b !== SequenceBuckets::SENT && count($out['bucket_leads'][$b] ?? []) < self::NAMES_MAX) {
                $out['bucket_leads'][$b][] = ['id' => (int)$r['contact_id'], 'name' => $r['lead_name']];
            }
            if ($r['in_chat']) $out['in_chat']++;
            if ($r['replied']) $out['replied']++;

            if ($b === SequenceBuckets::PROBLEM || $b === SequenceBuckets::RETRYING) {
                $meta = SequenceFailureRules::classify($r['fail_detail']);
                $key = $b . '|' . $meta['code'];
                if (!isset($problemGroups[$key])) {
                    $problemGroups[$key] = $meta + ['bucket' => $b, 'count' => 0, 'leads' => [], 'sample' => self::clip((string)$r['fail_detail'], 220)];
                }
                $problemGroups[$key]['count']++;
                if (count($problemGroups[$key]['leads']) < self::NAMES_MAX) $problemGroups[$key]['leads'][] = $r['lead_name'];
            } elseif ($b === SequenceBuckets::NO_PHONE) {
                $reason = self::noPhoneReason($r['skip_detail']);
                $noPhoneGroups[$reason['code']] = ($noPhoneGroups[$reason['code']] ?? $reason + ['count' => 0]);
                $noPhoneGroups[$reason['code']]['count']++;
            } elseif ($b === SequenceBuckets::STOPPED) {
                $label = SequenceBuckets::stopReasonLabel($st, $r['stop_reason']);
                if (!isset($stoppedGroups[$label])) $stoppedGroups[$label] = ['count' => 0, 'reason' => (string)($r['stop_reason'] ?? '')];
                $stoppedGroups[$label]['count']++;
            }
        }
        usort($problemGroups, fn($a, $b) => $b['count'] <=> $a['count']);
        $out['problems'] = array_values($problemGroups);
        usort($noPhoneGroups, fn($a, $b) => $b['count'] <=> $a['count']);
        $out['no_phone_reasons'] = array_values($noPhoneGroups);
        uasort($stoppedGroups, fn($a, $b) => $b['count'] <=> $a['count']);
        foreach ($stoppedGroups as $label => $g) {
            // 'reason' leva ao filtro "Saiu da sequência por" de Meus Leads (ver os leads e agir).
            $out['stopped_reasons'][] = ['label' => $label, 'count' => $g['count'],
                'reason' => array_key_exists($g['reason'], LeadListRules::STOP_REASONS) ? $g['reason'] : ''];
        }

        // Onde terminaram os que concluíram e o que no fluxo levou a isso.
        $graph = json_decode((string)($seq['graph'] ?? ''), true) ?: [];
        $out['graph_issues'] = SequenceGraphRules::issues($graph);
        $out['endings'] = SequenceGraphRules::endings(self::completedRows($sequenceId), $graph);

        // Último envio, enviados hoje e próximo da fila
        $r = $db->fetch(
            "SELECT MAX(se.executed_at) AS last_at, SUM(se.executed_at >= ?) AS today
             FROM sequence_executions se JOIN sequence_participants sp ON sp.id = se.participant_id
             WHERE sp.sequence_id = ? AND se.node_type = 'whatsapp' AND se.result = 'done'",
            [date('Y-m-d 00:00:00'), $sequenceId]
        );
        $out['last_sent_at'] = $r['last_at'] ?? null;
        $out['sent_today'] = (int)($r['today'] ?? 0);
        $r = $db->fetch(
            "SELECT MIN(next_run_at) AS n FROM sequence_participants WHERE sequence_id = ? AND status = 'active' AND next_run_at > ?",
            [$sequenceId, date('Y-m-d H:i:s')]
        );
        $out['next_send_at'] = $r['n'] ?? null;

        // Configuração (o que limita o ritmo)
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
        $out['forecast'] = SequenceBuckets::forecast($out['buckets'][SequenceBuckets::QUEUED] + $out['buckets'][SequenceBuckets::RETRYING], $out['config']);

        // Ações que o usuário pode disparar
        if ($out['buckets'][SequenceBuckets::PHONE_LATE] > 0) {
            $out['actions'][] = ['scope' => 'phone_late', 'count' => $out['buckets'][SequenceBuckets::PHONE_LATE],
                'label' => 'Enviar o WhatsApp para quem ganhou telefone depois'];
        }
        $retryable = 0;
        foreach ($out['problems'] as $p) if ($p['bucket'] === SequenceBuckets::PROBLEM && $p['retryable']) $retryable += $p['count'];
        if ($retryable > 0) {
            $out['actions'][] = ['scope' => 'problem', 'count' => $retryable, 'label' => 'Tentar de novo os envios que falharam por configuração ou instabilidade'];
        }
        return $out;
    }

    /**
     * Leads que terminaram a sequência ("completed"): quantos e-mails saíram de verdade
     * para cada um e qual foi o último bloco que rodou.
     *
     * @return array<int,array{emails:int,last_node:?string}>
     */
    public static function completedRows(int $sequenceId): array
    {
        $db = Database::getInstance();
        $lastNode = "(SELECT e.node_id FROM sequence_executions e WHERE e.participant_id = sp.id ORDER BY e.id DESC LIMIT 1)";
        try {
            return $db->fetchAll(
                "SELECT {$lastNode} AS last_node,
                        (SELECT COUNT(*) FROM email_messages em WHERE em.sequence_participant_id = sp.id AND em.direction = 'outbound') AS emails
                 FROM sequence_participants sp
                 WHERE sp.sequence_id = ? AND sp.status = 'finished' AND sp.stop_reason = 'completed'",
                [$sequenceId]
            ) ?: [];
        } catch (\Throwable $e) {
            // Sem email_messages.sequence_participant_id: conta os blocos de e-mail que rodaram.
            return $db->fetchAll(
                "SELECT {$lastNode} AS last_node,
                        (SELECT COUNT(*) FROM sequence_executions e WHERE e.participant_id = sp.id AND e.node_type = 'send' AND e.result = 'done') AS emails
                 FROM sequence_participants sp
                 WHERE sp.sequence_id = ? AND sp.status = 'finished' AND sp.stop_reason = 'completed'",
                [$sequenceId]
            ) ?: [];
        }
    }

    /**
     * Um registro por lead da sequência, já com o grupo (bucket) e os detalhes de falha/pulo.
     *
     * @return array<int,array>
     */
    public static function participants(int $sequenceId): array
    {
        $db = Database::getInstance();
        // Depois de "Tentar de novo" (marca 'requeued'), só valem os registros novos.
        $after = "e.id > COALESCE((SELECT MAX(r.id) FROM sequence_executions r WHERE r.participant_id = sp.id AND r.result = 'requeued'), 0)";
        $rows = $db->fetchAll(
            "SELECT sp.id, sp.contact_id, sp.status, sp.stop_reason, sp.next_run_at,
                    (wc.phone IS NOT NULL AND wc.phone <> '') AS has_phone,
                    COALESCE(NULLIF(wc.contact_name, ''), NULLIF(wc.push_name, ''), wc.lead_email, CONCAT('Lead #', wc.id)) AS lead_name,
                    EXISTS (SELECT 1 FROM sequence_executions e WHERE e.participant_id = sp.id AND e.node_type = 'whatsapp' AND e.result = 'done') AS wa_done,
                    EXISTS (SELECT 1 FROM sequence_executions e WHERE e.participant_id = sp.id AND e.node_type = 'whatsapp' AND e.result = 'failed' AND {$after}) AS wa_failed,
                    EXISTS (SELECT 1 FROM sequence_executions e WHERE e.participant_id = sp.id AND e.node_type = 'whatsapp' AND e.result = 'retry' AND {$after}) AS wa_retry,
                    EXISTS (SELECT 1 FROM sequence_executions e WHERE e.participant_id = sp.id AND e.node_type = 'whatsapp' AND e.result = 'skipped'
                            AND e.detail LIKE 'Lead sem telefone%' AND {$after}) AS wa_skipped_nophone
             FROM sequence_participants sp
             JOIN whatsapp_contacts wc ON wc.id = sp.contact_id
             WHERE sp.sequence_id = ?
             ORDER BY sp.id",
            [$sequenceId]
        );
        if (!$rows) return [];

        // Detalhes do último "falhou"/"tentar de novo"/"pulado sem telefone" de cada lead
        $detail = [];
        foreach ($db->fetchAll(
            "SELECT e.participant_id, e.result, e.detail
             FROM sequence_executions e JOIN sequence_participants sp ON sp.id = e.participant_id
             WHERE sp.sequence_id = ? AND e.node_type = 'whatsapp' AND e.result IN ('failed', 'retry', 'skipped') AND {$after}
             ORDER BY e.id ASC",
            [$sequenceId]
        ) as $d) {
            $kind = $d['result'] === 'skipped' ? 'skip' : 'fail';
            if ($kind === 'skip' && strpos((string)$d['detail'], 'Lead sem telefone') !== 0) continue;
            // O último registro vale (um "falhou" depois das tentativas é o motivo final).
            $detail[(int)$d['participant_id']][$kind] = $d['detail'];
        }

        $contactIds = array_values(array_unique(array_map(fn($r) => (int)$r['contact_id'], $rows)));
        $phoneStatus = [];
        $msgs = [];
        foreach (array_chunk($contactIds, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            try {
                foreach ($db->fetchAll("SELECT contact_id, phone_status FROM apollo_leads WHERE contact_id IN ($in) ORDER BY id ASC", $chunk) as $a) {
                    $phoneStatus[(int)$a['contact_id']] = $a['phone_status'];
                }
            } catch (\Throwable $e) { /* sem a tabela/coluna da Apollo: sem "esperando telefone" */ }
            foreach ($db->fetchAll(
                "SELECT contact_id, MAX(from_me = 1) AS o, MAX(from_me = 0) AS i FROM whatsapp_messages WHERE contact_id IN ($in) GROUP BY contact_id", $chunk
            ) as $m) {
                $msgs[(int)$m['contact_id']] = ['o' => (int)$m['o'], 'i' => (int)$m['i']];
            }
        }

        foreach ($rows as &$r) {
            $pid = (int)$r['id'];
            $cid = (int)$r['contact_id'];
            $r['phone_status'] = $phoneStatus[$cid] ?? null;
            $r['bucket'] = SequenceBuckets::classify($r);
            $r['fail_detail'] = $detail[$pid]['fail'] ?? null;
            $r['skip_detail'] = $detail[$pid]['skip'] ?? null;
            $r['in_chat'] = !empty($msgs[$cid]['o']);
            $r['replied'] = !empty($msgs[$cid]['i']);
        }
        unset($r);
        return $rows;
    }

    /**
     * Ids dos participantes que a ação pode refazer.
     *  - phone_late: ganharam telefone depois de o WhatsApp ser pulado;
     *  - problem: falharam por motivo que dá para resolver e refazer (configuração/instabilidade).
     *
     * @return int[]
     */
    public static function requeueCandidates(int $sequenceId, string $scope): array
    {
        $ids = [];
        foreach (self::participants($sequenceId) as $r) {
            if ($scope === 'phone_late' && $r['bucket'] === SequenceBuckets::PHONE_LATE) $ids[] = (int)$r['id'];
            if ($scope === 'problem' && $r['bucket'] === SequenceBuckets::PROBLEM
                && SequenceBuckets::canRequeueStatus((string)$r['status'], $r['stop_reason'] ?? null)
                && SequenceFailureRules::isRetryable($r['fail_detail'])) {
                $ids[] = (int)$r['id'];
            }
        }
        return $ids;
    }

    /** Por que o lead está sem telefone (a partir do motivo gravado quando o WhatsApp foi pulado). */
    public static function noPhoneReason(?string $skipDetail): array
    {
        $d = mb_strtolower((string)$skipDetail);
        if ($d === '') {
            return ['code' => 'not_yet', 'text' => 'Ainda sem telefone; o WhatsApp será pulado na vez dele, se o telefone não chegar.',
                    'fix' => 'Cadastre o telefone (Meus Leads > lápis) ou espere o pedido à Apollo.'];
        }
        if (strpos($d, 'não encontrou') !== false || strpos($d, 'nao encontrou') !== false) {
            return ['code' => 'not_found', 'text' => 'A Apollo respondeu que não tem o telefone deste lead.',
                    'fix' => 'Procure o número por outro meio e cadastre em Meus Leads (lápis). Quando entrar, o WhatsApp pode ser enviado.'];
        }
        if (strpos($d, 'não devolveu') !== false || strpos($d, 'nao devolveu') !== false) {
            return ['code' => 'timeout', 'text' => 'A Apollo não devolveu o telefone em 24 horas.',
                    'fix' => 'Se o telefone chegar depois, ele entra em "Ganharam telefone depois". Também dá para cadastrar à mão (Meus Leads > lápis).'];
        }
        return ['code' => 'not_requested', 'text' => 'O telefone nunca foi pedido à Apollo (o lead não veio da Apollo, ou a sequência não tem o bloco "Revelar telefone" antes do WhatsApp, ou o pedido não saiu).',
                'fix' => 'Na sequência (Editar), coloque o bloco "Revelar telefone (Apollo)" antes do WhatsApp. Para leads de outra origem, cadastre o telefone em Meus Leads (lápis).'];
    }

    /** Frase curta do cartão: "23 já receberam o WhatsApp · 43 na fila para enviar · 7 com problema ...". */
    public static function headline(array $s): string
    {
        $b = $s['buckets'] ?? [];
        $parts = [];
        $parts[] = ($b[SequenceBuckets::SENT] ?? 0) . ' já ' . (($b[SequenceBuckets::SENT] ?? 0) === 1 ? 'recebeu' : 'receberam') . ' o WhatsApp';
        $words = [
            SequenceBuckets::QUEUED => 'na fila para enviar',
            SequenceBuckets::RETRYING => 'tentando de novo',
            SequenceBuckets::PHONE_WAITING => 'esperando o telefone',
            SequenceBuckets::PHONE_LATE => 'ganharam telefone depois',
            SequenceBuckets::NO_PHONE => 'sem telefone',
            SequenceBuckets::PROBLEM => 'com problema',
            SequenceBuckets::STOPPED => 'saíram antes',
        ];
        foreach ($words as $key => $label) {
            if (($b[$key] ?? 0) > 0) $parts[] = $b[$key] . ' ' . $label;
        }
        return implode(' · ', $parts);
    }

    /**
     * Avisos em português sobre o que está atrapalhando ou explicando o ritmo.
     *
     * @return string[]
     */
    public static function hints(array $s): array
    {
        $h = [];
        $b = $s['buckets'] ?? [];
        $cfg = $s['config'] ?? [];
        if (isset($cfg['is_active']) && (int)$cfg['is_active'] === 0) {
            $h[] = 'A sequência está INATIVA: nada é enviado enquanto ela estiver desligada.';
        }
        if (!empty($cfg['instance_status']) && !in_array($cfg['instance_status'], ['open', 'connected'], true)) {
            $h[] = 'A conexão de WhatsApp da sequência (' . ($cfg['instance'] ?? '?') . ') está desconectada. Reconecte em WhatsApp > Conexões (leia o QR Code).';
        }
        if (($s['total'] ?? 0) > 0 && ($b[SequenceBuckets::SENT] ?? 0) === 0 && ($s['active'] ?? 0) > 0) {
            $h[] = 'Nenhum WhatsApp saiu ainda. Veja abaixo se há leads sem telefone, problemas no envio ou se estamos fora do dia/horário permitido.';
        }
        $f = $s['forecast'] ?? null;
        if ($f) {
            $h[] = 'Ritmo atual: cerca de ' . $f['per_hour'] . ' por hora, até ' . $f['per_day'] . ' por dia. A fila de '
                . (($b[SequenceBuckets::QUEUED] ?? 0) + ($b[SequenceBuckets::RETRYING] ?? 0)) . ' deve acabar em cerca de '
                . $f['days'] . ($f['days'] === 1 ? ' dia de envio' : ' dias de envio') . ' (só conta os dias e horários permitidos).';
        }
        if (($b[SequenceBuckets::PHONE_LATE] ?? 0) > 0) {
            $h[] = $b[SequenceBuckets::PHONE_LATE] . ' lead(s) ganharam telefone depois de o WhatsApp ter sido pulado. Use o botão "Enviar o WhatsApp para quem ganhou telefone depois".';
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

    private static function clip(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s));
        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
    }
}
