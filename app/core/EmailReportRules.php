<?php

/**
 * Relatório de e-mails de prospecção (Dashboard CRM) — regras puras, sem banco.
 *
 * Fonte dos números: cada linha de email_messages enviada (direction=outbound,
 * status=sent) é UM e-mail que saiu. Abertura, clique, resposta e devolução
 * (bounce) são contados sobre os e-mails ENVIADOS no período (por dia de envio),
 * assim as taxas não passam de 100% e cada dia mostra como foram os e-mails
 * daquele dia.
 *
 * "Qual e-mail": e-mails de sequência são agrupados pelo BLOCO da sequência
 * (sequência + bloco + variante A/B), não pelo assunto já preenchido — o assunto
 * com {{primeiro_nome}} muda a cada lead e espalhava o mesmo e-mail em dezenas de
 * linhas (o "melhor e-mail" antigo acabava sendo um envio único).
 *
 * "E-mail 1, 2… 7": posição do bloco na sequência (quantos blocos de e-mail o
 * lead recebe até chegar nele, pelo caminho mais curto).
 */
final class EmailReportRules
{
    /** Envios mínimos para um e-mail/campanha disputar "mais aberto/respondido". */
    public const MIN_SAMPLE = 5;
    /** Período máximo (dias) para não pesar a tela. */
    public const MAX_DAYS = 366;
    /** Blocos que mandam e-mail como resposta a quem já respondeu. */
    public const AUTO_REPLY_TYPES = ['reply', 'schedule', 'ai', 'ai_agent'];

    public const PERIODS = [
        'today' => 'Hoje',
        'yesterday' => 'Ontem',
        '7d' => 'Últimos 7 dias',
        '30d' => 'Últimos 30 dias',
        'month' => 'Este mês',
        'custom' => 'Período',
    ];

    /**
     * Período escolhido na tela. Padrão: últimos 30 dias.
     * @return array ['key','start'(Y-m-d),'end'(Y-m-d),'label']
     */
    public static function period(array $in, int $now): array
    {
        $key = isset($in['period']) && array_key_exists($in['period'], self::PERIODS) ? $in['period'] : '30d';
        $today = date('Y-m-d', $now);
        switch ($key) {
            case 'today': $start = $end = $today; break;
            case 'yesterday': $start = $end = date('Y-m-d', strtotime('-1 day', $now)); break;
            case '7d': $start = date('Y-m-d', strtotime('-6 days', $now)); $end = $today; break;
            case 'month': $start = date('Y-m-01', $now); $end = $today; break;
            case 'custom':
                $start = self::validDate($in['start'] ?? null) ?? date('Y-m-d', strtotime('-29 days', $now));
                $end = self::validDate($in['end'] ?? null) ?? $today;
                if ($start > $end) [$start, $end] = [$end, $start];
                $maxStart = date('Y-m-d', strtotime($end . ' -' . (self::MAX_DAYS - 1) . ' days'));
                if ($start < $maxStart) $start = $maxStart;
                break;
            case '30d':
            default:
                $key = '30d';
                $start = date('Y-m-d', strtotime('-29 days', $now)); $end = $today;
        }
        $label = $key === 'custom' || $key === 'month'
            ? date('d/m/Y', strtotime($start)) . ($start !== $end ? ' a ' . date('d/m/Y', strtotime($end)) : '')
            : self::PERIODS[$key];
        if ($key === 'month') $label = 'Este mês (' . $label . ')';
        return ['key' => $key, 'start' => $start, 'end' => $end, 'label' => $label];
    }

    private static function validDate($v): ?string
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return null;
        [$y, $m, $d] = array_map('intval', explode('-', $v));
        return checkdate($m, $d, $y) ? $v : null;
    }

    /** Dias do período, do mais recente para o mais antigo. */
    public static function days(string $start, string $end): array
    {
        $out = [];
        for ($ts = strtotime($end); $ts >= strtotime($start); $ts = strtotime('-1 day', $ts)) {
            $out[] = date('Y-m-d', $ts);
            if (count($out) >= self::MAX_DAYS) break;
        }
        return $out;
    }

    public static function rate(int $part, int $total): float
    {
        return $total > 0 ? round($part / $total * 100, 1) : 0.0;
    }

    /**
     * Posição de cada bloco de e-mail no grafo: 1 = primeiro e-mail que o lead
     * recebe, 2 = primeiro follow-up… Caminho mais curto a partir do início,
     * contando só blocos de envio de e-mail ("send").
     * @return array node_id => posição (só blocos "send" alcançáveis)
     */
    public static function stepMap(array $graph): array
    {
        $nodes = [];
        foreach ($graph['nodes'] ?? [] as $n) {
            if (isset($n['id'])) $nodes[(string) $n['id']] = $n;
        }
        if (!$nodes) return [];
        $start = isset($graph['start'], $nodes[(string) $graph['start']]) ? (string) $graph['start'] : array_key_first($nodes);

        $isSend = fn($id) => ($nodes[$id]['type'] ?? '') === 'send';
        // 0-1 BFS: entrar num bloco de e-mail custa 1, nos demais 0.
        $dist = [$start => $isSend($start) ? 1 : 0];
        $dq = [$start];
        while ($dq) {
            $id = array_shift($dq);
            foreach (['next', 'nextNo', 'nextYes', 'nextReply'] as $edge) {
                $to = $nodes[$id][$edge] ?? null;
                if ($to === null || !isset($nodes[(string) $to])) continue;
                $to = (string) $to;
                $w = $isSend($to) ? 1 : 0;
                $d = $dist[$id] + $w;
                if (!isset($dist[$to]) || $d < $dist[$to]) {
                    $dist[$to] = $d;
                    if ($w === 0) array_unshift($dq, $to); else $dq[] = $to;
                }
            }
        }
        $out = [];
        foreach ($dist as $id => $d) {
            if ($isSend($id)) $out[$id] = $d;
        }
        return $out;
    }

    /** Primeiro bloco do e-mail (e-mails agrupados gravam "n1,n2"). */
    public static function firstNode(?string $nodeId): ?string
    {
        if ($nodeId === null || trim($nodeId) === '') return null;
        return trim(explode(',', $nodeId)[0]);
    }

    public static function stepLabel(int $step): string
    {
        if ($step <= 0) return 'Etapa removida da sequência';
        if ($step === 1) return 'E-mail 1 (primeiro contato)';
        return 'E-mail ' . $step . ' (' . ($step - 1) . 'º follow-up)';
    }

    private static function blank(): array
    {
        return ['sent' => 0, 'opened' => 0, 'clicked' => 0, 'replied' => 0, 'bounced' => 0];
    }

    private static function add(array &$acc, array $e): void
    {
        $acc['sent']++;
        $acc['opened'] += $e['opened'] ? 1 : 0;
        $acc['clicked'] += $e['clicked'] ? 1 : 0;
        $acc['replied'] += $e['replied'] ? 1 : 0;
        $acc['bounced'] += $e['bounced'] ? 1 : 0;
    }

    private static function withRates(array $a): array
    {
        $a['open_rate'] = self::rate($a['opened'], $a['sent']);
        $a['click_rate'] = self::rate($a['clicked'], $a['sent']);
        $a['reply_rate'] = self::rate($a['replied'], $a['sent']);
        $a['bounce_rate'] = self::rate($a['bounced'], $a['sent']);
        return $a;
    }

    /**
     * Monta o relatório.
     *
     * @param array $emails cada e-mail enviado no período:
     *   day (Y-m-d), origin (manual|sequence), sequence_id, sequence_name, node_id,
     *   ab_variant, subject, contact_id, opened, clicked, replied, bounced (bool)
     * @param array $ctx
     *   days            string[] dias do período (desc)
     *   steps           [sequence_id => [node_id => posição]]
     *   node_subjects   [sequence_id => [node_id => assunto do bloco, com {{variáveis}}]]
     *   node_types      [sequence_id => [node_id => tipo do bloco (send, reply…)]]
     *   campaign_of     [contact_id => campaign_id]
     *   campaign_names  [campaign_id => nome]
     *   campaign_leads  [campaign_id => leads captados no período]
     *   leads_new       [day => n]  leads novos criados no dia
     *   seq_started     [day => n]  leads que entraram numa sequência no dia
     *   failed          [day => n]  e-mails que falharam no envio
     *   untracked       int         envios sem rastreio no período
     */
    public static function build(array $emails, array $ctx): array
    {
        $days = $ctx['days'] ?? [];
        $daily = [];
        foreach ($days as $d) {
            $daily[$d] = self::blank() + ['first' => 0, 'followups' => 0, 'manual' => 0, 'auto' => 0,
                'failed' => (int) ($ctx['failed'][$d] ?? 0),
                'leads_new' => (int) ($ctx['leads_new'][$d] ?? 0),
                'seq_started' => (int) ($ctx['seq_started'][$d] ?? 0)];
        }
        $totals = self::blank() + ['first' => 0, 'followups' => 0, 'manual' => 0, 'auto' => 0];
        $steps = [];
        $groups = [];
        $campaigns = [];

        foreach ($emails as $e) {
            $day = (string) ($e['day'] ?? '');
            $isSeq = ($e['origin'] ?? '') === 'sequence' && !empty($e['sequence_id']);
            $seqId = $isSeq ? (int) $e['sequence_id'] : 0;
            $node = $isSeq ? self::firstNode($e['node_id'] ?? null) : null;
            // Resposta automática ao lead (blocos "Responder ao lead"/agendamento/IA):
            // não é primeiro contato nem follow-up.
            $isAuto = $isSeq && in_array($ctx['node_types'][$seqId][$node] ?? '', self::AUTO_REPLY_TYPES, true);
            $step = $isSeq && !$isAuto ? (int) ($ctx['steps'][$seqId][$node] ?? 0) : null;
            $kind = !$isSeq ? 'manual' : ($isAuto ? 'auto' : ($step === 1 ? 'first' : 'followups'));

            self::add($totals, $e);
            $totals[$kind]++;

            if (isset($daily[$day])) {
                self::add($daily[$day], $e);
                $daily[$day][$kind]++;
            }

            // Por etapa (E-mail 1, 2, 3…). Manuais e respostas automáticas à parte.
            $sk = $kind === 'manual' || $kind === 'auto' ? $kind : $step;
            if (!isset($steps[$sk])) {
                $steps[$sk] = self::blank() + ['step' => $sk, 'label' => $kind === 'manual' ? 'E-mails manuais'
                    : ($kind === 'auto' ? 'Respostas automáticas (depois que o lead respondeu)' : self::stepLabel($step))];
            }
            self::add($steps[$sk], $e);

            // Por e-mail (bloco da sequência + variante; manual pelo assunto).
            $variant = $isSeq ? ($e['ab_variant'] ?: null) : null;
            $gk = $isSeq ? "s{$seqId}|{$node}|{$variant}" : 'm|' . mb_strtolower(trim((string) ($e['subject'] ?? '')));
            if (!isset($groups[$gk])) {
                $tpl = $isSeq ? ($ctx['node_subjects'][$seqId][$node] ?? null) : null;
                $groups[$gk] = self::blank() + [
                    'key' => $gk,
                    'subject' => $tpl !== null && trim($tpl) !== '' ? $tpl : ((string) ($e['subject'] ?? '') ?: '(sem assunto)'),
                    'sequence_id' => $seqId ?: null,
                    'sequence_name' => $isSeq ? ((string) ($e['sequence_name'] ?? '') ?: 'Sequência #' . $seqId) : 'Envio manual',
                    'step' => $step,
                    'step_label' => $kind === 'manual' ? 'Manual' : ($kind === 'auto' ? 'Resposta automática' : self::stepLabel($step)),
                    'kind' => $kind,
                    'variant' => $variant,
                ];
            }
            self::add($groups[$gk], $e);

            // Por campanha (a campanha que captou o lead).
            $cid = (int) ($ctx['campaign_of'][(int) ($e['contact_id'] ?? 0)] ?? 0);
            if (!isset($campaigns[$cid])) $campaigns[$cid] = self::blank() + ['contacts' => [], 'replied_contacts' => []];
            self::add($campaigns[$cid], $e);
            $campaigns[$cid]['contacts'][(int) ($e['contact_id'] ?? 0)] = true;
            if ($e['replied']) $campaigns[$cid]['replied_contacts'][(int) ($e['contact_id'] ?? 0)] = true;
        }

        // Campanhas que captaram leads no período mas ainda não mandaram e-mail.
        foreach (($ctx['campaign_leads'] ?? []) as $cid => $n) {
            if ((int) $n > 0 && !isset($campaigns[(int) $cid])) $campaigns[(int) $cid] = self::blank() + ['contacts' => [], 'replied_contacts' => []];
        }

        $campaignList = [];
        foreach ($campaigns as $cid => $c) {
            $row = self::withRates($c);
            unset($row['contacts'], $row['replied_contacts']);
            $row['campaign_id'] = $cid ?: null;
            $row['name'] = $cid ? (($ctx['campaign_names'][$cid] ?? '') ?: 'Campanha #' . $cid) : 'Sem campanha (manuais, importados, Meus Leads)';
            $row['leads_captured'] = $cid ? (int) ($ctx['campaign_leads'][$cid] ?? 0) : 0;
            $row['leads_emailed'] = count($c['contacts']);
            $row['leads_replied'] = count($c['replied_contacts']);
            $row['lead_reply_rate'] = self::rate($row['leads_replied'], $row['leads_emailed']);
            $campaignList[] = $row;
        }
        usort($campaignList, function ($a, $b) {
            // Campanhas reais primeiro; depois melhor taxa de resposta (com amostra), respostas, envios.
            if (!$a['campaign_id'] !== !$b['campaign_id']) return $a['campaign_id'] ? -1 : 1;
            $sa = $a['sent'] >= self::MIN_SAMPLE; $sb = $b['sent'] >= self::MIN_SAMPLE;
            if ($sa !== $sb) return $sa ? -1 : 1;
            return [$b['reply_rate'], $b['replied'], $b['open_rate'], $b['sent']] <=> [$a['reply_rate'], $a['replied'], $a['open_rate'], $a['sent']];
        });

        $stepList = [];
        foreach ($steps as $s) $stepList[] = self::withRates($s);
        $order = fn($s) => $s === 'manual' ? 1002 : ($s === 'auto' ? 1001 : ((int) $s <= 0 ? 1000 : (int) $s));
        usort($stepList, fn($a, $b) => $order($a['step']) <=> $order($b['step']));

        $emailList = [];
        foreach ($groups as $g) $emailList[] = self::withRates($g);
        usort($emailList, fn($a, $b) => [$b['replied'], $b['opened'], $b['sent']] <=> [$a['replied'], $a['opened'], $a['sent']]);
        // Destaques só entre e-mails de prospecção (resposta automática ao lead
        // naturalmente é aberta/respondida e não diz qual abordagem funciona).
        $prospecting = array_values(array_filter($emailList, fn($g) => $g['kind'] !== 'auto'));

        $dailyList = [];
        foreach ($daily as $d => $row) $dailyList[] = self::withRates($row) + ['day' => $d];

        $totals['failed'] = array_sum(array_map('intval', $ctx['failed'] ?? []));
        $totals['leads_new'] = array_sum(array_map('intval', $ctx['leads_new'] ?? []));
        $totals['seq_started'] = array_sum(array_map('intval', $ctx['seq_started'] ?? []));
        $totals['untracked'] = (int) ($ctx['untracked'] ?? 0);
        $totals['invalid'] = $totals['bounced'] + $totals['failed'];

        return [
            'totals' => self::withRates($totals),
            'daily' => $dailyList,
            'steps' => $stepList,
            'emails' => $emailList,
            'campaigns' => $campaignList,
            'leaders' => [
                'most_opened' => self::leader($prospecting, 'open_rate', 'opened'),
                'most_replied' => self::leader($prospecting, 'reply_rate', 'replied'),
                'best_campaign' => self::leader(array_values(array_filter($campaignList, fn($c) => !empty($c['campaign_id']))), 'reply_rate', 'replied'),
            ],
        ];
    }

    /**
     * Destaque de uma lista pela taxa, só entre quem tem amostra mínima
     * (evita "100% de abertura" com 1 envio). Sem amostra suficiente: o de maior
     * número absoluto. Nada com zero conta como destaque.
     */
    public static function leader(array $rows, string $rateKey, string $countKey): ?array
    {
        $best = null;
        foreach ($rows as $r) {
            if ((int) ($r[$countKey] ?? 0) <= 0) continue;
            $ok = (int) ($r['sent'] ?? 0) >= self::MIN_SAMPLE;
            $score = [$ok ? 1 : 0, $ok ? (float) $r[$rateKey] : (int) $r[$countKey], (int) $r[$countKey], (int) $r['sent']];
            if ($best === null || $score > $best[0]) $best = [$score, $r];
        }
        return $best[1] ?? null;
    }
}
