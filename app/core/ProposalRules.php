<?php

/**
 * Regras puras (sem banco/HTTP) da PROPOSTA/ORÇAMENTO comercial (Fase 3).
 *
 * Centraliza, de forma testável:
 *  - cálculo do valor de um item (horas x valor/hora, ou valor fixo);
 *  - soma do total da proposta;
 *  - normalização de status e tipo de contratação;
 *  - transições de status válidas (máquina de estados do processo comercial);
 *  - validação da recusa (motivo obrigatório).
 *
 * Fonte única de verdade: o controller e as views consomem estas funções para
 * não divergir no cálculo nem no fluxo de estados.
 */
class ProposalRules
{
    /** Estados da proposta (espelha o ENUM proposals.status). */
    public const STATUS_DRAFT = 'draft';         // em elaboração
    public const STATUS_READY = 'ready';         // montada
    public const STATUS_SENT = 'sent';           // enviada ao cliente
    public const STATUS_AWAITING = 'awaiting';   // aguardando retorno
    public const STATUS_ACCEPTED = 'accepted';   // aceita
    public const STATUS_REJECTED = 'rejected';   // recusada
    public const STATUS_CANCELLED = 'cancelled'; // cancelada

    public const STATUSES = [
        self::STATUS_DRAFT, self::STATUS_READY, self::STATUS_SENT,
        self::STATUS_AWAITING, self::STATUS_ACCEPTED, self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    /** Tipos de contratação (espelha o ENUM proposals.contract_type). */
    public const CONTRACT_TYPES = [
        'dev_zero',        // desenvolvimento do zero (tem começo/meio/fim; garantia 90 dias)
        'dev_manutencao',  // desenvolvimento/manutenção de sistema existente
        'suporte',         // só suporte
        'dev_suporte',     // desenvolvimento + suporte
        'outro',
    ];

    /** Estados que já encerraram a proposta (terminais). */
    public const TERMINAL = [self::STATUS_ACCEPTED, self::STATUS_REJECTED, self::STATUS_CANCELLED];

    /**
     * Transições de status permitidas. A recusa pode voltar a elaboração (refazer),
     * e qualquer estado não-terminal pode ser cancelado.
     *
     * @var array<string,string[]>
     */
    private const TRANSITIONS = [
        self::STATUS_DRAFT     => [self::STATUS_READY, self::STATUS_CANCELLED],
        self::STATUS_READY     => [self::STATUS_SENT, self::STATUS_DRAFT, self::STATUS_CANCELLED],
        self::STATUS_SENT      => [self::STATUS_AWAITING, self::STATUS_ACCEPTED, self::STATUS_REJECTED, self::STATUS_CANCELLED],
        self::STATUS_AWAITING  => [self::STATUS_ACCEPTED, self::STATUS_REJECTED, self::STATUS_CANCELLED],
        // Recusada pode ser retomada para refazer (volta à elaboração).
        self::STATUS_REJECTED  => [self::STATUS_DRAFT, self::STATUS_CANCELLED],
        self::STATUS_ACCEPTED  => [],
        self::STATUS_CANCELLED => [],
    ];

    public static function normalizeStatus($value): string
    {
        return in_array($value, self::STATUSES, true) ? $value : self::STATUS_DRAFT;
    }

    public static function isValidStatus($value): bool
    {
        return in_array($value, self::STATUSES, true);
    }

    public static function normalizeContractType($value): ?string
    {
        return in_array($value, self::CONTRACT_TYPES, true) ? $value : null;
    }

    public static function isTerminal($status): bool
    {
        return in_array($status, self::TERMINAL, true);
    }

    /**
     * Editar uma proposta neste status cria uma nova versão? Sim depois que o
     * cliente já viu: enviada, aguardando ou recusada. Rascunho e montada são
     * editadas na própria linha; aceita e cancelada não se editam.
     */
    public static function requiresNewRevision($status): bool
    {
        return in_array($status, [self::STATUS_SENT, self::STATUS_AWAITING, self::STATUS_REJECTED], true);
    }

    /**
     * Admin pode devolver a proposta para edição na própria linha (mantém o
     * link e o histórico), mesmo depois de enviada, aceita ou recusada.
     * Cancelada continua encerrada.
     */
    public static function canAdminReopen($status): bool
    {
        return in_array($status, [self::STATUS_SENT, self::STATUS_AWAITING, self::STATUS_ACCEPTED, self::STATUS_REJECTED], true);
    }

    /** Rótulo da versão: 1 => R01, 12 => R12. */
    public static function revisionLabel($revisionNo): string
    {
        return sprintf('R%02d', max(1, (int)$revisionNo));
    }

    /** A validade passou? Sem data de validade, nunca vence. Vale o dia inteiro. */
    public static function isExpired($validityDate, ?string $today = null): bool
    {
        $v = self::normalizeDate($validityDate);
        if ($v === null) return false;
        return $v < ($today ?? date('Y-m-d'));
    }

    /** Nome de quem aceita: obrigatório, até 200 caracteres. Null se vazio. */
    public static function sanitizeAcceptName($name): ?string
    {
        $n = trim(preg_replace('/\s+/', ' ', (string)$name));
        return $n === '' ? null : mb_substr($n, 0, 200);
    }

    /**
     * A transição de $from para $to é permitida? Transição para o mesmo estado é
     * sempre permitida (idempotente). Estados inválidos retornam false.
     */
    public static function canTransition($from, $to): bool
    {
        if (!self::isValidStatus($from) || !self::isValidStatus($to)) return false;
        if ($from === $to) return true;
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Valor de um item. Com horas e valor/hora: quantidade × horas × valor/hora.
     * Sem horas: quantidade × valor fixo. Quantidade vazia vale 1. Nunca negativo.
     *
     * @param float|string|null $hours
     * @param float|string|null $hourlyRate
     * @param float|string|null $fixedAmount Valor fixo quando não há horas.
     * @param float|string|null $quantity
     */
    public static function itemAmount($hours, $hourlyRate, $fixedAmount = null, $quantity = null): float
    {
        $q = self::quantity($quantity);
        $h = self::num($hours);
        $r = self::num($hourlyRate);
        if ($h > 0 && $r > 0) {
            return round($q * $h * $r, 2);
        }
        $fixed = self::num($fixedAmount);
        return $fixed > 0 ? round($q * $fixed, 2) : 0.0;
    }

    /** Quantidade do item. Vazio = 1. Negativo vira 0. */
    public static function quantity($v): float
    {
        if ($v === null || $v === '') return 1.0;
        $n = self::num($v);
        if ($n < 0) return 0.0;
        return round($n, 2);
    }

    /**
     * Previsão de valor do catálogo: horas × valor/hora, ou só o valor/hora
     * quando o serviço não tem horas estimadas.
     */
    public static function forecast($hours, $hourlyRate): ?float
    {
        $h = self::num($hours);
        $r = self::num($hourlyRate);
        if ($h > 0 && $r > 0) return round($h * $r, 2);
        if ($r > 0) return round($r, 2);
        return null;
    }

    /**
     * Soma o total a partir de uma lista de itens já com 'amount' calculado
     * (ou calculável por hours/hourly_rate). Aceita arrays no formato do form.
     *
     * @param array<int,array> $items
     */
    public static function total(array $items): float
    {
        $sum = 0.0;
        foreach ($items as $it) {
            if (isset($it['amount']) && $it['amount'] !== '' && $it['amount'] !== null) {
                $sum += self::num($it['amount']);
            } else {
                $sum += self::itemAmount(
                    $it['hours'] ?? null,
                    $it['hourly_rate'] ?? null,
                    $it['fixed_amount'] ?? null,
                    $it['quantity'] ?? null
                );
            }
        }
        return round($sum, 2);
    }

    /**
     * Validação da recusa: motivo é obrigatório (não vazio após trim).
     * Retorna o motivo saneado ou null se inválido.
     */
    public static function sanitizeRejectReason($reason): ?string
    {
        $r = trim((string)$reason);
        return $r === '' ? null : $r;
    }

    /** Data Y-m-d ou null. Aceita também d/m/Y. */
    public static function normalizeDate($value): ?string
    {
        $v = trim((string)$value);
        if ($v === '') return null;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : null;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $v, $m)) {
            return checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]) : null;
        }
        return null;
    }

    /** Fim pode ser igual ao início. Datas ausentes não invalidam. */
    public static function scheduleOrderOk($start, $end): bool
    {
        $s = self::normalizeDate($start);
        $e = self::normalizeDate($end);
        if ($s === null || $e === null) return true;
        return $e >= $s;
    }

    /**
     * Cronograma por serviço. Cada linha ganha a posição da barra (0–100)
     * dentro da janela que vai do início ao fim do desenvolvimento.
     *
     * @param array<int,array> $items
     * @return array{start:?string,end:?string,days:int,rows:array<int,array>}
     */
    public static function timeline(array $items, $devStart = null, $devEnd = null): array
    {
        $min = self::normalizeDate($devStart);
        $max = self::normalizeDate($devEnd);
        $rows = [];
        foreach ($items as $it) {
            $s = self::normalizeDate($it['schedule_start'] ?? null);
            $e = self::normalizeDate($it['schedule_end'] ?? null);
            foreach ([$s, $e] as $d) {
                if (!$d) continue;
                if ($min === null || $d < $min) $min = $d;
                if ($max === null || $d > $max) $max = $d;
            }
            $billing = self::normalizeBilling($it['billing'] ?? null);
            $rows[] = [
                'description' => (string)($it['description'] ?? ''),
                'start' => $s,
                'end' => $e,
                'billing' => $billing,
                // Mensal sem fim segue até o fim da janela do cronograma.
                'ongoing' => $billing === self::BILLING_MONTHLY && $e === null,
            ];
        }
        $days = 0;
        if ($min && $max) {
            $days = (int)round((strtotime($max . ' 12:00:00') - strtotime($min . ' 12:00:00')) / 86400);
        }
        foreach ($rows as &$row) {
            $row['bar'] = self::timelineBar($row['start'], $row['ongoing'] ? $max : $row['end'], $min, $max);
        }
        unset($row);
        return ['start' => $min, 'end' => $max, 'days' => $days, 'rows' => $rows];
    }

    /** Cobrança do item: pontual (uma vez) ou mensal (recorrente). */
    public const BILLING_ONCE = 'once';
    public const BILLING_MONTHLY = 'monthly';

    public static function normalizeBilling($value): string
    {
        return $value === self::BILLING_MONTHLY ? self::BILLING_MONTHLY : self::BILLING_ONCE;
    }

    // ============================================================
    // Recorrência e renovação (estruturadas)
    // ============================================================

    /** Renovação do item: não renova / automática / manual. */
    public const RENEWAL_NONE = 'none';
    public const RENEWAL_AUTO = 'auto';
    public const RENEWAL_MANUAL = 'manual';
    public const RENEWALS = [self::RENEWAL_NONE, self::RENEWAL_AUTO, self::RENEWAL_MANUAL];

    public static function normalizeRenewal($value): string
    {
        return in_array($value, self::RENEWALS, true) ? $value : self::RENEWAL_NONE;
    }

    /** Periodicidade da recorrência; vazio/pontual => null. */
    public const RECURRENCES = ['monthly', 'yearly'];

    public static function normalizeRecurrence($value): ?string
    {
        return in_array($value, self::RECURRENCES, true) ? $value : null;
    }

    /** Rótulo legível da renovação (para PDF/online). */
    public static function renewalLabel(string $renewal, ?string $recurrence = null): string
    {
        $period = $recurrence === 'yearly' ? 'anual' : 'mensal';
        switch (self::normalizeRenewal($renewal)) {
            case self::RENEWAL_AUTO:   return 'Renovação automática ' . $period;
            case self::RENEWAL_MANUAL: return 'Renovação ' . $period . ' (mediante confirmação)';
            default:                   return 'Sem renovação automática';
        }
    }

    // ============================================================
    // Descontos comerciais (estruturados) — fonte única de verdade
    // ============================================================

    /** Escopo em que o desconto incide. */
    public const DISCOUNT_ONCE = 'once';       // só o pontual (implantação)
    public const DISCOUNT_MONTHLY = 'monthly'; // só a mensalidade
    public const DISCOUNT_TOTAL = 'total';     // o total (pontual + mensalidades)
    public const DISCOUNT_SCOPES = [self::DISCOUNT_ONCE, self::DISCOUNT_MONTHLY, self::DISCOUNT_TOTAL];

    /** Tipo do desconto. */
    public const DISCOUNT_PERCENT = 'percent';   // percentual sobre o valor base
    public const DISCOUNT_FIXED = 'fixed';       // valor fixo em reais
    public const DISCOUNT_SCHEDULE = 'schedule'; // por período (mês a mês), só na mensalidade
    public const DISCOUNT_TYPES = [self::DISCOUNT_PERCENT, self::DISCOUNT_FIXED, self::DISCOUNT_SCHEDULE];

    /**
     * Saneia a lista de descontos vinda do formulário/JSON.
     *
     * @param mixed $data lista de descontos
     * @return array<int,array{scope:string,type:string,value:float,label:string,months:array}>
     */
    public static function normalizeDiscounts($data): array
    {
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            $data = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($data)) return [];
        $out = [];
        foreach ($data as $d) {
            if (!is_array($d)) continue;
            $scope = in_array($d['scope'] ?? null, self::DISCOUNT_SCOPES, true) ? $d['scope'] : self::DISCOUNT_TOTAL;
            $type = in_array($d['type'] ?? null, self::DISCOUNT_TYPES, true) ? $d['type'] : self::DISCOUNT_PERCENT;
            // 'schedule' só faz sentido na mensalidade (desconto por mês).
            if ($type === self::DISCOUNT_SCHEDULE) $scope = self::DISCOUNT_MONTHLY;
            $label = trim((string)($d['label'] ?? ''));
            $label = $label === '' ? '' : mb_substr($label, 0, 120);

            if ($type === self::DISCOUNT_SCHEDULE) {
                $months = [];
                foreach (($d['months'] ?? []) as $m) {
                    if (!is_array($m)) continue;
                    $mn = (int)($m['month'] ?? 0);
                    if ($mn < 1 || $mn > 12) continue;
                    $mt = in_array($m['type'] ?? null, [self::DISCOUNT_PERCENT, self::DISCOUNT_FIXED], true) ? $m['type'] : self::DISCOUNT_PERCENT;
                    $mv = $mt === self::DISCOUNT_PERCENT ? self::pct($m['value'] ?? 0, 0) : round(max(0.0, self::num($m['value'] ?? 0)), 2);
                    $months[$mn] = ['month' => $mn, 'type' => $mt, 'value' => $mv];
                }
                if (!$months) continue; // schedule sem meses não vale
                ksort($months);
                $out[] = ['scope' => $scope, 'type' => $type, 'value' => 0.0, 'label' => $label, 'months' => array_values($months)];
                continue;
            }

            $value = $type === self::DISCOUNT_PERCENT ? self::pct($d['value'] ?? 0, 0) : round(max(0.0, self::num($d['value'] ?? 0)), 2);
            if ($value <= 0) continue; // desconto zero não vale
            $out[] = ['scope' => $scope, 'type' => $type, 'value' => $value, 'label' => $label, 'months' => []];
        }
        return $out;
    }

    public static function decodeDiscounts($json): array
    {
        return self::normalizeDiscounts($json);
    }

    /**
     * Valor de um desconto simples (percent/fixed) sobre uma base. Nunca passa
     * do valor da base (desconto maior que o valor zera, não fica negativo).
     */
    private static function discountAmount(array $d, float $base): float
    {
        if ($base <= 0) return 0.0;
        if (($d['type'] ?? '') === self::DISCOUNT_PERCENT) {
            return round($base * min(100.0, (float)$d['value']) / 100, 2);
        }
        if (($d['type'] ?? '') === self::DISCOUNT_FIXED) {
            return round(min($base, (float)$d['value']), 2);
        }
        return 0.0;
    }

    /**
     * Aplica os descontos de um escopo (once/monthly) a um valor base, somando
     * também os descontos de escopo 'total' rateados proporcionalmente.
     * Ignora descontos 'schedule' (que são por mês, tratados à parte).
     *
     * @return array{gross:float,discount:float,net:float}
     */
    public static function applyDiscounts(float $base, string $scope, array $discounts, float $onceBase = 0.0, float $monthlyBase = 0.0): array
    {
        $base = round(max(0.0, $base), 2);
        $discount = 0.0;
        $totalBase = round($onceBase + $monthlyBase, 2);
        foreach ($discounts as $d) {
            $ds = $d['scope'] ?? self::DISCOUNT_TOTAL;
            $dt = $d['type'] ?? self::DISCOUNT_PERCENT;
            if ($dt === self::DISCOUNT_SCHEDULE) continue;
            if ($ds === $scope) {
                $discount += self::discountAmount($d, $base);
            } elseif ($ds === self::DISCOUNT_TOTAL && $totalBase > 0) {
                // Rateia o desconto 'total' na proporção deste escopo.
                $whole = self::discountAmount($d, $totalBase);
                $discount += round($whole * ($base / $totalBase), 2);
            }
        }
        $discount = round(min($base, $discount), 2);
        return ['gross' => $base, 'discount' => $discount, 'net' => round($base - $discount, 2)];
    }

    /**
     * Desconto da mensalidade por período (type=schedule). Retorna o valor
     * líquido da mensalidade para cada mês (1..12), partindo da mensalidade cheia.
     *
     * @return float[] índice 0 = mês 1 ... índice 11 = mês 12
     */
    public static function monthlyNetByMonth(float $monthlyGross, array $discounts): array
    {
        $net = array_fill(0, 12, round($monthlyGross, 2));
        // Primeiro, descontos simples na mensalidade valem para todos os meses.
        $flat = self::applyDiscounts($monthlyGross, self::DISCOUNT_MONTHLY, $discounts, 0.0, $monthlyGross);
        $flatNet = $flat['net'];
        for ($i = 0; $i < 12; $i++) $net[$i] = $flatNet;
        // Depois, o desconto por período sobrescreve os meses indicados.
        foreach ($discounts as $d) {
            if (($d['type'] ?? '') !== self::DISCOUNT_SCHEDULE) continue;
            foreach ($d['months'] as $m) {
                $idx = (int)$m['month'] - 1;
                if ($idx < 0 || $idx > 11) continue;
                $val = $m['type'] === self::DISCOUNT_PERCENT
                    ? round($flatNet * (1 - min(100.0, (float)$m['value']) / 100), 2)
                    : round(max(0.0, $flatNet - (float)$m['value']), 2);
                $net[$idx] = max(0.0, $val);
            }
        }
        return $net;
    }

    /**
     * Totais comerciais da proposta COM desconto. Fonte única para resumo,
     * investimento, projeção, PDF e proposta online.
     *
     * @param array<int,array> $items
     * @return array{
     *   once:array{gross:float,discount:float,net:float},
     *   monthly:array{gross:float,discount:float,net:float},
     *   monthly_by_month:float[],
     *   has_schedule:bool,
     *   year:array{gross:float,discount:float,net:float}
     * }
     */
    public static function commercialTotals(array $items, $discounts = []): array
    {
        $discounts = self::normalizeDiscounts($discounts);
        $base = self::totals($items); // once/monthly/year "cheios"
        $onceGross = $base['once'];
        $monthlyGross = $base['monthly'];

        $once = self::applyDiscounts($onceGross, self::DISCOUNT_ONCE, $discounts, $onceGross, $monthlyGross);
        $monthlyNet = self::monthlyNetByMonth($monthlyGross, $discounts);
        $hasSchedule = false;
        foreach ($discounts as $d) {
            if (($d['type'] ?? '') === self::DISCOUNT_SCHEDULE) { $hasSchedule = true; break; }
        }

        // Mensalidade "representativa": líquida do mês mais recorrente (último mês,
        // já estabilizado após o período de desconto temporário).
        $monthlyNetSteady = $monthlyNet[11];
        $monthlyLineDiscount = round($monthlyGross - $monthlyNetSteady, 2);

        // Total do primeiro ano = pontual líquido + soma das 12 mensalidades líquidas.
        $monthlyYearNet = round(array_sum($monthlyNet), 2);
        $yearGross = round($onceGross + $monthlyGross * 12, 2);
        $yearNet = round($once['net'] + $monthlyYearNet, 2);

        return [
            'once' => $once,
            'monthly' => [
                'gross' => round($monthlyGross, 2),
                'discount' => $monthlyLineDiscount,
                'net' => $monthlyNetSteady,
            ],
            'monthly_by_month' => $monthlyNet,
            'has_schedule' => $hasSchedule,
            'year' => [
                'gross' => $yearGross,
                'discount' => round($yearGross - $yearNet, 2),
                'net' => $yearNet,
            ],
        ];
    }

    /**
     * FONTE ÚNICA de dados de apresentação da proposta. PDF e proposta online
     * consomem exatamente esta estrutura — sem recalcular por conta própria —
     * para nunca divergirem em valores, descontos, recorrência ou cronograma.
     *
     * @param array $proposal linha da proposta (com content, discounts, datas)
     * @param array<int,array> $items itens já persistidos
     * @return array estrutura de apresentação (ver chaves abaixo)
     */
    public static function buildPresentationData(array $proposal, array $items): array
    {
        $content = self::decodeContent($proposal['content'] ?? null);
        $discounts = self::decodeDiscounts($proposal['discounts'] ?? null);

        $timeline = self::timeline($items, $proposal['dev_start'] ?? null, $proposal['dev_end'] ?? null);
        $comm = self::commercialTotals($items, $discounts);
        $totalsGross = self::totals($items); // compatibilidade com quem ainda usa o cheio

        $hasMonthly = $comm['monthly']['gross'] > 0;
        $hasOnce = $comm['once']['gross'] > 0;
        $projectionMonths = self::projectionMonths($content);

        // Planos 3/6/12 só quando há mensalidade (há mais de uma opção para o cliente).
        $plans = $hasMonthly ? self::plans($items, $content['discount_6'] ?? 20, $content['discount_12'] ?? 30, $projectionMonths) : null;

        // Sem variação de mensalidade entre os planos e sem desconto comercial, os
        // três planos seriam idênticos: mostra-se só o plano cadastrado (mensal),
        // com o nome do item, e o aceite é simples.
        $planSingle = null;
        if ($plans && $discounts === [] && self::plansAreUniform($plans['items'])) {
            $names = [];
            foreach ($items as $it) {
                if (self::normalizeBilling($it['billing'] ?? null) === self::BILLING_MONTHLY) {
                    $n = trim((string)($it['description'] ?? ''));
                    if ($n !== '') $names[] = $n;
                }
            }
            $planSingle = [
                'label' => $names ? implode(' + ', $names) : 'Plano mensal',
                'monthly' => $plans['items'][0]['monthly'],
                'once' => $plans['once'],
            ];
        }

        // Opções selecionáveis no aceite: só existem quando há mais de um plano.
        $planOptions = [];
        if ($plans && !$planSingle && count($plans['items']) > 1) {
            $keys = ['plan_3', 'plan_6', 'plan_12'];
            foreach ($plans['items'] as $i => $p) {
                $planOptions[] = [
                    'key' => $keys[$i] ?? ('plan_' . ($p['months'] ?? $i)),
                    'label' => $p['label'],
                    'months' => $p['months'],
                    'monthly' => $p['monthly'],
                    'year' => $p['year'],
                ];
            }
        }

        // Projeção considerando o desconto temporal na mensalidade.
        $projection = self::projection(
            $items,
            $timeline['start'],
            $timeline['end'],
            $content['expected_return'] ?? null,
            $comm['has_schedule'] ? $comm['monthly_by_month'] : null,
            $projectionMonths
        );

        // Recorrência/renovação estruturada por item (para PDF e online).
        $itemsOut = [];
        foreach ($items as $it) {
            $billing = self::normalizeBilling($it['billing'] ?? null);
            $renewal = self::normalizeRenewal($it['renewal'] ?? null);
            $recurrence = self::normalizeRecurrence($it['recurrence_period'] ?? null)
                ?? ($billing === self::BILLING_MONTHLY ? 'monthly' : null);
            $itemsOut[] = $it + [
                'is_monthly' => $billing === self::BILLING_MONTHLY,
                'renewal' => $renewal,
                'recurrence_period' => $recurrence,
                'renewal_label' => self::renewalLabel($renewal, $recurrence),
            ];
        }

        // Variáveis de texto (mesmas chaves de VARS), já líquidas quando há desconto.
        $brl = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
        $br = fn($d) => $d ? date('d/m/Y', strtotime($d)) : 'a definir';
        $vars = [
            'cliente' => (string)($proposal['client_name'] ?? ''),
            'total' => $brl($comm['year']['net']),
            'total_pontual' => $brl($comm['once']['net']),
            'total_mensal' => $brl($comm['monthly']['net']),
            'total_12_meses' => $brl($comm['year']['net']),
            'condicao_pagamento' => ($content['payment_method'] ?? '') !== '' ? $content['payment_method'] : 'a combinar',
            'validade' => $br($proposal['validity_date'] ?? null),
            'inicio' => $br($timeline['start']),
            'fim' => $br($timeline['end']),
        ];

        return [
            'proposal' => $proposal,
            'items' => $itemsOut,
            'content' => $content,
            'discounts' => $discounts,
            'has_discount' => $discounts !== [],
            'timeline' => $timeline,
            'commercial' => $comm,   // totais COM desconto (cheio/desconto/líquido)
            'totals_gross' => $totalsGross,
            'has_once' => $hasOnce,
            'has_monthly' => $hasMonthly,
            'plans' => $plans,
            'plan_options' => $planOptions, // vazio => aceite simples
            'plan_single' => $planSingle,   // não nulo => sem variação: exibe só o plano cadastrado
            'projection' => $projection,
            'projection_months' => $projectionMonths,
            // Só pontual e sem retorno estimado: a projeção não diz nada (valor no mês 1 e zeros).
            'show_projection' => $hasMonthly || self::num($content['expected_return'] ?? 0) > 0,
            'vars' => $vars,
        ];
    }

    /**
     * Totais da proposta separados por cobrança.
     *
     * @param array<int,array> $items
     * @return array{once:float,monthly:float,year:float}
     */
    public static function totals(array $items): array
    {
        $once = 0.0;
        $monthly = 0.0;
        foreach ($items as $it) {
            $amount = self::num($it['amount'] ?? 0);
            if (self::normalizeBilling($it['billing'] ?? null) === self::BILLING_MONTHLY) $monthly += $amount;
            else $once += $amount;
        }
        return [
            'once' => round($once, 2),
            'monthly' => round($monthly, 2),
            'year' => round($once + $monthly * 12, 2),
        ];
    }

    /** Todos os planos têm a mesma mensalidade (não há o que comparar). */
    public static function plansAreUniform(array $planItems): bool
    {
        if (!$planItems) return false;
        $first = round((float)$planItems[0]['monthly'], 2);
        foreach ($planItems as $p) {
            if (abs(round((float)$p['monthly'], 2) - $first) > 0.004) return false;
        }
        return true;
    }

    /** Bloco de texto com conteúdo real (ignora vazio e só pontuação, como "\"). */
    public static function hasMeaningfulText($text): bool
    {
        return (bool)preg_match('/[\p{L}\p{N}]/u', (string)$text);
    }

    /**
     * Três planos de compromisso (3, 6 e 12 meses) a partir da mensalidade cheia.
     * O desconto incide só na mensalidade; a implantação é igual nos três.
     * year/avg/save_year/index12 são sempre de 12 meses (resumo e aceite);
     * cum/index/period_* seguem o prazo da projeção ($months).
     * Índice do gráfico: custo do plano 3 meses no último mês do prazo = 100.
     *
     * @param array<int,array> $items
     * @return array{once:float,list:float,months:int,items:array<int,array>}
     */
    public static function plans(array $items, $discount6 = 20, $discount12 = 30, int $months = 12): array
    {
        $n = max(1, $months);
        $t = self::totals($items);
        $list = $t['monthly'];
        $once = $t['once'];
        $out = [];
        foreach ([
            ['label' => 'Plano 3 meses', 'months' => 3, 'discount' => 0.0],
            ['label' => 'Plano 6 meses', 'months' => 6, 'discount' => self::pct($discount6, 20)],
            ['label' => 'Plano 12 meses', 'months' => 12, 'discount' => self::pct($discount12, 30)],
        ] as $def) {
            $monthly = round($list * (1 - $def['discount'] / 100), 2);
            $year = round($once + $monthly * 12, 2);
            $cum = [];
            for ($m = 1; $m <= $n; $m++) $cum[] = round($once + $monthly * $m, 2);
            $period = round($once + $monthly * $n, 2);
            $out[] = [
                'label' => $def['label'],
                'months' => $def['months'],
                'discount' => $def['discount'],
                'monthly' => $monthly,
                'term' => round($once + $monthly * $def['months'], 2),
                'year' => $year,
                'avg' => round($year / 12, 2),
                'save_month' => round($list - $monthly, 2),
                'save_year' => round(($list - $monthly) * 12, 2),
                'period_total' => $period,
                'period_avg' => round($period / $n, 2),
                'save_period' => round(($list - $monthly) * $n, 2),
                'cum' => $cum,
            ];
        }
        $base = $out[0]['year'] > 0 ? $out[0]['year'] : 1.0;
        $periodBase = $out[0]['period_total'] > 0 ? $out[0]['period_total'] : 1.0;
        foreach ($out as &$p) {
            $p['index'] = array_map(fn($v) => round($v / $periodBase * 100, 1), $p['cum']);
            $p['index12'] = (int)round($p['year'] / $base * 100);
        }
        unset($p);
        return ['once' => $once, 'list' => $list, 'months' => $n, 'items' => $out];
    }

    /**
     * Produtos a mais por mês para cobrir o investimento, em cada margem.
     * Mesma conta do modelo: ceil(investimento / (lucro por produto × 12)).
     *
     * @param float[] $margins
     * @return array<int,array{margin:float,cost_share:float,profit:float,per_month:int,pace:array<int,float>}>
     */
    public static function extraProducts(float $investment, float $productPrice, array $margins = [30.0, 50.0, 70.0]): array
    {
        $out = [];
        $maxX = 12;
        foreach ($margins as $margin) {
            $margin = max(0.0, min(100.0, (float)$margin));
            $profit = round($productPrice * $margin / 100, 2);
            $per = ($investment > 0 && $profit > 0) ? (int)ceil($investment / ($profit * 12) - 1e-9) : 0;
            if ($per < 0) $per = 0;
            $maxX = max($maxX, $per);
            $out[] = [
                'margin' => $margin,
                'cost_share' => 100 - $margin,
                'profit' => $profit,
                'per_month' => $per,
            ];
        }
        foreach ($out as &$row) {
            $pace = [];
            for ($x = 0; $x <= $maxX; $x++) {
                $pace[] = round($x * $row['profit'] * 12 - $investment, 2);
            }
            $row['pace'] = $pace;
        }
        unset($row);
        return $out;
    }

    /**
     * Projeção de $months meses (3, 6 ou 12) a partir do início do desenvolvimento.
     * Item pontual entra no mês em que começa no cronograma; item mensal entra
     * todo mês a partir do seu início. O retorno estimado começa no mês
     * seguinte ao fim do desenvolvimento. O que começa depois do prazo fica fora.
     *
     * @param array<int,array> $items
     * @return array{months:array<int,array>,invest:float,return:float,payback:?int,roi:?float}
     */
    public static function projection(array $items, $devStart = null, $devEnd = null, $monthlyReturn = null, ?array $monthlyNetByMonth = null, int $months = 12): array
    {
        $n = max(1, $months);
        $start = self::normalizeDate($devStart) ?: date('Y-m-01');
        $base = (int)date('Y', strtotime($start)) * 12 + (int)date('n', strtotime($start)) - 1;
        // Mês relativo ao início (0 = primeiro); sem teto, para o chamador saber se passou do prazo.
        $offset = function (?string $d) use ($base): int {
            if (!$d) return 0;
            $t = strtotime($d);
            $o = (int)date('Y', $t) * 12 + (int)date('n', $t) - 1 - $base;
            return max(0, $o);
        };

        // Mensalidade cheia total (para ratear o desconto temporal por mês).
        $monthlyGrossTotal = 0.0;
        foreach ($items as $it) {
            if (self::normalizeBilling($it['billing'] ?? null) === self::BILLING_MONTHLY) {
                $monthlyGrossTotal += self::num($it['amount'] ?? 0);
            }
        }
        $useNet = is_array($monthlyNetByMonth) && $monthlyGrossTotal > 0;

        $invest = array_fill(0, $n, 0.0);
        $lastEnd = self::normalizeDate($devEnd);
        foreach ($items as $it) {
            $amount = self::num($it['amount'] ?? 0);
            $from = $offset(self::normalizeDate($it['schedule_start'] ?? null));
            if (self::normalizeBilling($it['billing'] ?? null) === self::BILLING_MONTHLY) {
                for ($m = $from; $m < $n; $m++) {
                    // Com desconto temporal: substitui o valor cheio pela fração
                    // líquida daquele mês (líquido do mês / cheio total × amount do item).
                    if ($useNet) {
                        $factor = ($monthlyNetByMonth[$m] ?? $monthlyGrossTotal) / $monthlyGrossTotal;
                        $invest[$m] += round($amount * $factor, 2);
                    } else {
                        $invest[$m] += $amount;
                    }
                }
            } elseif ($from < $n) {
                $invest[$from] += $amount;
            }
            $end = self::normalizeDate($it['schedule_end'] ?? null);
            if ($end && ($lastEnd === null || $end > $lastEnd)) $lastEnd = $end;
        }

        $ret = self::num($monthlyReturn);
        $returnFrom = $lastEnd ? $offset($lastEnd) + 1 : 1;
        $months = [];
        $cumInvest = 0.0;
        $cumReturn = 0.0;
        $payback = null;
        $names = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        for ($m = 0; $m < $n; $m++) {
            $abs = $base + $m;
            $r = ($ret > 0 && $m >= $returnFrom) ? $ret : 0.0;
            $cumInvest += $invest[$m];
            $cumReturn += $r;
            if ($payback === null && $ret > 0 && $cumInvest > 0 && $cumReturn >= $cumInvest) $payback = $m + 1;
            $months[] = [
                'label' => $names[$abs % 12] . '/' . substr((string)intdiv($abs, 12), 2),
                'invest' => round($invest[$m], 2),
                'return' => round($r, 2),
                'cum_invest' => round($cumInvest, 2),
                'cum_return' => round($cumReturn, 2),
            ];
        }
        $roi = ($ret > 0 && $cumInvest > 0) ? round(($cumReturn - $cumInvest) / $cumInvest * 100, 1) : null;
        return [
            'months' => $months,
            'invest' => round($cumInvest, 2),
            'return' => round($cumReturn, 2),
            'payback' => $payback,
            'roi' => $roi,
        ];
    }

    /** Campos variáveis da proposta (mudam por cliente), com limite de tamanho. */
    public const CONTENT_FIELDS = [
        'business_profile'      => 4000, // Perfil da empresa
        'business_channels'     => 4000, // Presença dos canais atuais
        'business_opportunity'  => 4000, // Oportunidade
        'business_diagnosis'    => 4000, // Validar diagnóstico
        'expected_return'       => 20,   // Retorno mensal estimado (R$) — propostas só de implantação
        'product_price'         => 20,   // Preço do produto (R$) — previsibilidade no estilo do modelo
        'discount_6'            => 10,   // Desconto % no plano 6 meses (vs. mensalidade cheia)
        'discount_12'           => 10,   // Desconto % no plano 12 meses
        'return_text'           => 4000, // Previsibilidade do retorno
        'renewal_text'          => 4000, // Renovação de serviços pontuais
        'summary_text'          => 4000, // Resumo final
        'payment_method'        => 500,  // Condição de pagamento desta proposta
        'projection_months'     => 2,    // Prazo da projeção no PDF: 3, 6 ou 12 meses
    ];

    /** Prazos aceitos para a projeção do PDF; o último é o padrão. */
    public const PROJECTION_MONTHS = [3, 6, 12];

    /** Prazo da projeção (3, 6 ou 12); vazio ou inválido => 12. */
    public static function projectionMonths(array $content): int
    {
        $m = (int)($content['projection_months'] ?? 0);
        return in_array($m, self::PROJECTION_MONTHS, true) ? $m : 12;
    }

    /** Frase do resumo final que só faz sentido quando há planos com mensalidade. */
    public const PLANS_SUMMARY_SENTENCE = 'O Plano 12 meses tem a menor mensalidade e o menor custo médio por mês.';

    /** Resumo final da proposta; sem mensalidade, retira a frase sobre os planos. */
    public static function summaryText(array $content, bool $hasMonthly): string
    {
        $text = trim((string)($content['summary_text'] ?? ''));
        if ($hasMonthly) return $text;
        return trim(preg_replace('/[ \t]{2,}/', ' ', str_replace(self::PLANS_SUMMARY_SENTENCE, '', $text)));
    }

    /** Texto inicial dos campos variáveis de uma proposta nova. */
    public static function defaultContent(): array
    {
        return [
            'discount_6' => '20',
            'discount_12' => '30',
            'renewal_text' => "Toda renovação tem prazo mínimo de 3 meses e não tem novo pagamento único, pois a implantação já foi realizada. A mensalidade segue a tabela do plano escolhido na renovação: o desconto se mantém para quem renova por 6 ou 12 meses.\n\nOs serviços pontuais desta proposta encerram com a entrega. Ao fim do período, podem ser renovados com novo escopo e valor atualizado, aproveitando o que já foi construído.",
            'summary_text' => "O Plano 12 meses tem a menor mensalidade e o menor custo médio por mês. A implantação é cobrada uma só vez. Valores não incluem custos de terceiros (domínio, anúncios, licenças), salvo quando listados nesta proposta.",
            'payment_method' => '50% na assinatura e 50% na entrega',
        ];
    }

    /** Saneia o conteúdo variável vindo do formulário. */
    public static function normalizeContent($data): array
    {
        $out = [];
        if (!is_array($data)) return $out;
        foreach (self::CONTENT_FIELDS as $key => $max) {
            if (!array_key_exists($key, $data)) continue;
            $v = trim((string)$data[$key]);
            if (in_array($key, ['expected_return', 'product_price'], true)) {
                $n = self::num($v);
                $out[$key] = $n > 0 ? (string)round($n, 2) : '';
                continue;
            }
            if ($key === 'discount_6' || $key === 'discount_12') {
                if ($v === '') { $out[$key] = ''; continue; }
                $out[$key] = (string)self::pct($v, 0);
                continue;
            }
            if ($key === 'projection_months') {
                $out[$key] = in_array((int)$v, self::PROJECTION_MONTHS, true) ? (string)(int)$v : '';
                continue;
            }
            $out[$key] = mb_strlen($v) > $max ? mb_substr($v, 0, $max) : $v;
        }
        return $out;
    }

    public static function decodeContent($json): array
    {
        if (!is_string($json) || trim($json) === '') return [];
        $data = json_decode($json, true);
        return is_array($data) ? self::normalizeContent($data) : [];
    }

    /**
     * Substitui {variavel} no texto fixo pelos valores da proposta.
     *
     * @param array<string,string> $vars
     */
    public static function applyVars(string $text, array $vars): string
    {
        return preg_replace_callback('/\{([a-z0-9_]+)\}/', function ($m) use ($vars) {
            return array_key_exists($m[1], $vars) ? (string)$vars[$m[1]] : $m[0];
        }, $text);
    }

    /** Variáveis aceitas no texto fixo (exibidas no editor de conteúdo fixo). */
    public const VARS = [
        'cliente' => 'Nome do cliente',
        'total' => 'Total do primeiro ano',
        'total_pontual' => 'Soma dos serviços pontuais',
        'total_mensal' => 'Soma dos serviços mensais',
        'total_12_meses' => 'Pontual + 12 mensalidades',
        'condicao_pagamento' => 'Condição de pagamento da proposta',
        'validade' => 'Validade da proposta',
        'inicio' => 'Início do desenvolvimento',
        'fim' => 'Fim do desenvolvimento',
    ];

    /**
     * Linhas "Título: descrição" de um bloco em lista. Linhas sem ":" viram só título.
     *
     * @return array<int,array{title:string,text:string}>
     */
    public static function blockLines(string $body): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $body) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $line = preg_replace('/^[-•*]\s*/u', '', $line);
            $pos = mb_strpos($line, ':');
            if ($pos !== false && $pos > 0 && $pos < 80) {
                $text = trim(mb_substr($line, $pos + 1));
                if ($text !== '') $text = mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
                $out[] = ['title' => trim(mb_substr($line, 0, $pos)), 'text' => $text];
            } else {
                $out[] = ['title' => $line, 'text' => ''];
            }
        }
        return $out;
    }

    /**
     * Texto fixo das páginas finais da proposta, editável em Propostas → Conteúdo fixo.
     * As páginas de apresentação (quem somos, o que fazemos, clientes, como fazemos)
     * são as do modelo em docs/proposta-modelo.pdf e não passam por aqui.
     * kind sections: uma linha "A Título" abre a seção; depois, um item por linha.
     *
     * @return array<int,array{block_key:string,title:string,kind:string,body:string,position:int}>
     */
    public static function defaultBlocks(): array
    {
        return [
            [
                'block_key' => 'payment',
                'title' => 'Condições de pagamento e rescisão',
                'kind' => 'sections',
                'position' => 1,
                'body' => "A Vigência, reajuste e renovação\nOs valores dos serviços contratados serão reajustados a cada doze meses de vigência, com base no IGP-M.\nEsta proposta será renovada automaticamente por períodos iguais ao do plano contratado, caso não seja contestada com antecedência mínima de sessenta dias do término do prazo contratual.\nNa renovação, não há novo pagamento de implantação.\nEsta proposta tem validade jurídica a partir da assinatura pelas partes e segue os termos do contrato de prestação de serviços.\n\nB Rescisão antecipada e downgrade\nO prazo do plano escolhido é a premissa negocial do preço praticado nesta proposta. Em caso de downgrade ou rescisão antecipada por iniciativa do cliente, para compensar a frustração do prazo contratual e os investimentos da ON Solutions Brasil em equipe, planejamento e contratação de terceiros para atender o cliente, será cobrado cinquenta por cento do valor da mensalidade multiplicado pelo prazo remanescente.\nNo downgrade, a cobrança incide sobre a diferença entre a mensalidade contratada e a nova mensalidade.\nCancelamento ou downgrade devem ser comunicados por escrito com sessenta dias de antecedência da data de suspensão dos serviços.\nOs valores de implantação já pagos não são reembolsáveis, pois correspondem a serviços entregues ou em execução.\n\nC Outras disposições\nAs informações desta proposta são confidenciais e não poderão ser divulgadas sem autorização prévia da ON Solutions Brasil.\nÉ vedado utilizar a hospedagem e as ferramentas do projeto para fins ilícitos ou que violem as políticas das plataformas de anúncios e redes sociais.",
            ],
            [
                'block_key' => 'notes',
                'title' => 'Notas e condições',
                'kind' => 'sections',
                'position' => 2,
                'body' => "A Responsabilidades do cliente\nFornecer os materiais solicitados dentro dos cronogramas combinados.\nDisponibilizar os acessos necessários, de preferência em até 48 horas.\nAprovar ou solicitar ajustes nos materiais em até 3 dias úteis.\nParticipar das reuniões combinadas.\nFornecer as informações necessárias para a execução do escopo.\n\nB Condições gerais\nProposta válida até {validade}.\nValores referem-se somente ao escopo descrito. Mudanças de escopo são orçadas à parte.\nO cronograma começa após a assinatura do contrato e o envio das informações necessárias pelo cliente.\nAtrasos no envio de materiais, aprovações ou acessos podem impactar o cronograma.\nCustos de terceiros (domínio, licenças, anúncios e APIs pagas) não estão inclusos, salvo quando listados.\nOs valores desta proposta estão em reais.",
            ],
        ];
    }

    /**
     * Começo dos textos padrão de versões anteriores. Bloco que ainda começa assim
     * nunca foi editado e pode receber o texto padrão atual.
     */
    public const LEGACY_BLOCK_STARTS = [
        'payment' => "Investimento de {total_pontual} em serviços pontuais e {total_mensal} por mês",
        'notes' => "Proposta válida até {validade}.\nValores referem-se somente ao escopo descrito. Mudanças de escopo são orçadas à parte.\nDesenvolvimento do zero",
    ];

    /** Textos padrão da versão anterior (antes dos planos 3/6/12 e do texto do modelo). */
    public const LEGACY_PAYMENT_STARTS = [
        "A Vigência, reajuste e renovação\nOs valores dos serviços contratados serão reajustados a cada doze meses de vigência, com base no IGP-M.\nEsta proposta será renovada automaticamente por períodos iguais ao contratado, caso não seja contestada com antecedência mínima de sessenta dias do término.\nNa renovação, não há novo pagamento de implantação.",
    ];

    public static function isLegacyBlock(string $key, ?string $body): bool
    {
        $body = str_replace("\r\n", "\n", trim((string)$body));
        $start = self::LEGACY_BLOCK_STARTS[$key] ?? null;
        if ($start !== null && str_starts_with($body, $start)) return true;
        if ($key === 'payment') {
            foreach (self::LEGACY_PAYMENT_STARTS as $old) {
                if (str_starts_with($body, $old)) return true;
            }
        }
        return false;
    }

    /** kind de um bloco fixo pela chave. */
    public static function blockKind(string $key): string
    {
        foreach (self::defaultBlocks() as $b) {
            if ($b['block_key'] === $key) return $b['kind'];
        }
        return 'sections';
    }

    /**
     * Lê o snapshot JSON gravado na proposta, indexado por block_key.
     *
     * @return array<string,array{block_key:string,title:string,body:string}>
     */
    public static function decodeBlocks($json): array
    {
        if (!is_string($json) || trim($json) === '') return [];
        $data = json_decode($json, true);
        if (!is_array($data)) return [];
        $out = [];
        foreach ($data as $b) {
            if (!is_array($b)) continue;
            $key = (string)($b['block_key'] ?? '');
            if ($key === '') continue;
            $out[$key] = [
                'block_key' => $key,
                'title' => trim((string)($b['title'] ?? '')),
                'body' => trim((string)($b['body'] ?? '')),
            ];
        }
        return $out;
    }

    /**
     * @return array{left:float,width:float}|null
     */
    private static function timelineBar(?string $start, ?string $end, ?string $min, ?string $max): ?array
    {
        if (!$min || !$max) return null;
        $a = $start ?: $end;
        $b = $end ?: $start;
        if (!$a || !$b) return null;
        if ($b < $a) {
            $tmp = $a;
            $a = $b;
            $b = $tmp;
        }
        $t0 = strtotime($min . ' 12:00:00');
        $t1 = strtotime($max . ' 12:00:00');
        $span = $t1 - $t0;
        if ($span <= 0) return ['left' => 0.0, 'width' => 100.0];
        $left = (strtotime($a . ' 12:00:00') - $t0) / $span * 100;
        $width = (strtotime($b . ' 12:00:00') - strtotime($a . ' 12:00:00')) / $span * 100;
        if ($width < 2.5) $width = 2.5;
        if ($left < 0) $left = 0;
        if ($left + $width > 100) $left = max(0, 100 - $width);
        return ['left' => round($left, 2), 'width' => round($width, 2)];
    }

    /**
     * Converte um valor em float aceitando número ou string "R$ 1.234,56".
     * Reaproveita o parser monetário brasileiro do CRM quando a entrada é string.
     */
    /** Percentual 0–90. Vazio usa o padrão (20 ou 30, como no modelo). */
    private static function pct($v, float $default): float
    {
        if ($v === null || $v === '') return $default;
        $n = self::num($v);
        if ($n < 0) return 0.0;
        if ($n > 90) return 90.0;
        return round($n, 1);
    }

    private static function num($v): float
    {
        if (is_int($v) || is_float($v)) return (float)$v;
        if ($v === null || $v === '') return 0.0;
        if (is_string($v)) {
            // Número "simples" (ponto decimal) usa casting direto; formato BR usa o parser.
            if (preg_match('/^-?\d+(\.\d+)?$/', trim($v))) return (float)$v;
            if (class_exists('CrmRules')) {
                $parsed = CrmRules::parseMoneyBR($v);
                if ($parsed !== null) return (float)$parsed;
            }
            return (float)preg_replace('/[^0-9.\-]/', '', $v);
        }
        return 0.0;
    }
}
