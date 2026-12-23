<?php

/** Regras puras (sem rede nem banco) da consulta de cobranças do Asaas. */
class AsaasChargeRules
{
    private const STATUS = [
        'PENDING' => 'pendente', 'CONFIRMED' => 'confirmada', 'RECEIVED' => 'recebida', 'OVERDUE' => 'vencida',
        'RECEIVED_IN_CASH' => 'recebida em dinheiro', 'REFUNDED' => 'estornada',
        'REFUND_REQUESTED' => 'estorno solicitado', 'REFUND_IN_PROGRESS' => 'estorno em andamento',
        'CHARGEBACK_REQUESTED' => 'chargeback solicitado', 'CHARGEBACK_DISPUTE' => 'chargeback em disputa',
        'AWAITING_CHARGEBACK_REVERSAL' => 'aguardando reversão de chargeback',
        'DUNNING_REQUESTED' => 'em negativação', 'DUNNING_RECEIVED' => 'recuperada por negativação',
        'AWAITING_RISK_ANALYSIS' => 'em análise de risco',
    ];

    private const BILLING = [
        'BOLETO' => 'boleto', 'PIX' => 'Pix', 'CREDIT_CARD' => 'cartão de crédito', 'DEBIT_CARD' => 'cartão de débito',
        'TRANSFER' => 'transferência', 'DEPOSIT' => 'depósito', 'UNDEFINED' => 'o cliente escolhe',
    ];

    public static function statusLabel(string $status): string
    {
        return self::STATUS[$status] ?? ($status !== '' ? $status : 'sem status');
    }

    public static function billingLabel(string $type): string
    {
        return self::BILLING[$type] ?? ($type !== '' ? $type : 'não informada');
    }

    /** Dias corridos entre o vencimento e hoje; 0 se ainda não venceu. */
    public static function daysLate(string $due, string $today): int
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $due);
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $today);
        return $d && $t && $d < $t ? (int) $d->diff($t)->days : 0;
    }

    public static function money(float $v): string
    {
        return 'R$ ' . number_format($v, 2, ',', '.');
    }

    /** CPF/CNPJ completo ou palavras do nome (todas, sem diferenciar acento nem maiúscula). */
    public static function matchesClient(array $customer, string $query): bool
    {
        if (preg_match('/^[\d.\/\-\s]+$/', $query)) {
            $digits = AsaasRules::documentDigits($query);
            if (strlen($digits) === 11 || strlen($digits) === 14) {
                return AsaasRules::documentDigits((string) ($customer['cpfCnpj'] ?? '')) === $digits;
            }
        }
        $name = self::plain((string) ($customer['name'] ?? ''));
        foreach (preg_split('/\s+/u', self::plain($query), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            if (strpos($name, $w) === false) return false;
        }
        return $name !== '';
    }

    /** Explica a falha pelo código HTTP, sem repassar o texto da resposta. */
    public static function failure(array $response): string
    {
        $http = (int) ($response['http'] ?? 0);
        if ($http === 401) return 'o Asaas recusou a chave de API';
        if ($http === 403) return 'a chave de API não tem permissão para esta consulta';
        if ($http === 429) return 'limite de consultas do Asaas atingido; tente mais tarde';
        return $http === 0 ? 'sem conexão com o Asaas' : "o Asaas não respondeu como esperado (HTTP {$http})";
    }

    /** Texto em uma linha só, com limite de tamanho. */
    public static function line($text, int $max): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', (string) $text));
        return mb_strlen($t) > $max ? mb_substr($t, 0, $max - 1) . '…' : $t;
    }

    private static function plain(string $s): string
    {
        return strtr(mb_strtolower($s), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);
    }
}
