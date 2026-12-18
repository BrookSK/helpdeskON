<?php

/**
 * Regras puras (sem banco/HTTP) do CONTRATO (Fase 4).
 *
 * Fluxo em duas etapas, como alinhado:
 *   draft (elaboração)
 *     -> client_review (enviado ao cliente para APROVAR o conteúdo)
 *        -> approved (cliente aprovou) -> awaiting_signature (enviado à ClickSign)
 *           -> signed (webhook confirmou a assinatura)
 *        -> signed (PDF assinado fora da ClickSign, enviado por upload)
 *        -> client_rejected (cliente pediu ajuste, com motivo) -> volta a draft
 *   cancelled: encerra a qualquer momento (não-terminal -> cancelled).
 */
class ContractRules
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_CLIENT_REVIEW = 'client_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_AWAITING_SIGNATURE = 'awaiting_signature';
    public const STATUS_SIGNED = 'signed';
    public const STATUS_CLIENT_REJECTED = 'client_rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT, self::STATUS_CLIENT_REVIEW, self::STATUS_APPROVED,
        self::STATUS_AWAITING_SIGNATURE, self::STATUS_SIGNED,
        self::STATUS_CLIENT_REJECTED, self::STATUS_CANCELLED,
    ];

    /** Terminais: assinado (sucesso) e cancelado. */
    public const TERMINAL = [self::STATUS_SIGNED, self::STATUS_CANCELLED];

    /** @var array<string,string[]> */
    private const TRANSITIONS = [
        self::STATUS_DRAFT              => [self::STATUS_CLIENT_REVIEW, self::STATUS_CANCELLED],
        self::STATUS_CLIENT_REVIEW      => [self::STATUS_APPROVED, self::STATUS_CLIENT_REJECTED, self::STATUS_CANCELLED],
        // Cliente pediu ajuste: volta à elaboração.
        self::STATUS_CLIENT_REJECTED    => [self::STATUS_DRAFT, self::STATUS_CANCELLED],
        // Aprovado -> envia para assinatura, ou assinado fora da ClickSign (upload do PDF).
        self::STATUS_APPROVED           => [self::STATUS_AWAITING_SIGNATURE, self::STATUS_SIGNED, self::STATUS_CANCELLED],
        // Aguardando assinatura -> assinado (webhook) ou cancelado.
        self::STATUS_AWAITING_SIGNATURE => [self::STATUS_SIGNED, self::STATUS_CANCELLED],
        self::STATUS_SIGNED             => [],
        self::STATUS_CANCELLED          => [],
    ];

    public static function normalizeStatus($value): string
    {
        return in_array($value, self::STATUSES, true) ? $value : self::STATUS_DRAFT;
    }

    public static function isValidStatus($value): bool
    {
        return in_array($value, self::STATUSES, true);
    }

    public static function isTerminal($status): bool
    {
        return in_array($status, self::TERMINAL, true);
    }

    public static function canTransition($from, $to): bool
    {
        if (!self::isValidStatus($from) || !self::isValidStatus($to)) return false;
        if ($from === $to) return true;
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** Pode editar o corpo? Só enquanto não foi para assinatura nem terminou. */
    public static function canEditBody($status): bool
    {
        return in_array($status, [self::STATUS_DRAFT, self::STATUS_CLIENT_REJECTED], true);
    }

    /**
     * Admin pode devolver o contrato à elaboração depois de enviado ao cliente,
     * aprovado ou enviado à assinatura. Assinado e cancelado continuam encerrados.
     */
    public static function canAdminReopen($status): bool
    {
        return in_array($status, [self::STATUS_CLIENT_REVIEW, self::STATUS_APPROVED, self::STATUS_AWAITING_SIGNATURE], true);
    }

    /** Pode enviar para assinatura? Apenas quando aprovado pelo cliente. */
    public static function canSendToSignature($status): bool
    {
        return $status === self::STATUS_APPROVED;
    }

    /** Motivo do ajuste é obrigatório ao recusar. Retorna saneado ou null. */
    public static function sanitizeRejectReason($reason): ?string
    {
        $r = trim((string)$reason);
        return $r === '' ? null : $r;
    }

    /** Tamanho máximo do PDF assinado enviado por upload. */
    public const SIGNED_FILE_MAX_BYTES = 20 * 1024 * 1024;

    /**
     * Pode receber o PDF assinado por upload? Aprovado ou aguardando assinatura
     * (assina e cria o financeiro) e assinado (só guarda o arquivo).
     */
    public static function canUploadSigned($status): bool
    {
        return in_array($status, [self::STATUS_APPROVED, self::STATUS_AWAITING_SIGNATURE, self::STATUS_SIGNED], true);
    }

    /**
     * Confere o arquivo assinado pelo tamanho e pelo conteúdo (começa com
     * "%PDF-"), não pela extensão. Devolve a mensagem de erro ou null.
     */
    public static function signedFileError(int $size, string $head): ?string
    {
        if ($size <= 0) return 'Envie o PDF do contrato assinado.';
        if ($size > self::SIGNED_FILE_MAX_BYTES) return 'O arquivo passa de 20 MB.';
        if (strncmp($head, '%PDF-', 5) !== 0) return 'O arquivo não é um PDF.';
        return null;
    }

    /** CPF (11 dígitos) ou CNPJ (14 dígitos) informado? Só confere a quantidade. */
    public static function hasClientDocument($document): bool
    {
        $digits = preg_replace('/\D/', '', (string)$document);
        return strlen($digits) === 11 || strlen($digits) === 14;
    }

    /**
     * O corpo já é HTML (tem parágrafos, títulos, listas ou quebras)? As tabelas
     * não contam: a tabela de itens é inserida pelo marcador {{proposta_itens}}
     * mesmo em modelos escritos como texto puro.
     */
    public static function bodyHasMarkup(string $body): bool
    {
        $noTables = preg_replace('#<table\b.*?</table>#is', '', $body);
        return (bool)preg_match('#<(p|div|h[1-6]|ul|ol|li|br)\b#i', (string)$noTables);
    }

    /**
     * Converte um modelo em texto puro (sem HTML, como "**TÍTULO**" e cláusulas
     * numeradas "1.1." na mesma linha) em HTML formatado: título centralizado,
     * cabeçalhos de cláusula, parágrafos e listas. Corpo que já é HTML não muda.
     */
    public static function formatBody(string $body): string
    {
        $body = trim($body);
        if ($body === '' || self::bodyHasMarkup($body)) return $body;

        $parts = preg_split('#(<table\b.*?</table>)#is', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        $first = true;
        foreach ($parts as $part) {
            if ($part === '') continue;
            if (stripos($part, '<table') === 0) { $out .= $part; continue; }
            $out .= self::formatPlainText($part, $first);
            $first = false;
        }
        return $out;
    }

    private static function formatPlainText(string $text, bool $isStart): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Sem quebras de linha, injeta-as nos pontos estruturais do texto.
        if (strpos(trim($text), "\n") === false) {
            $text = preg_replace('/\s*(\*\*[^*]+\*\*)\s*/u', "\n$1\n", $text);
            $text = preg_replace('/\s+(?=\d{1,2}\.\d{1,2}\.?\s)/u', "\n", $text);
            $text = preg_replace('/\s+-\s+(?=\p{Lu})/u', "\n- ", $text);
            $text = preg_replace('/\s+(?=(Proposta comercial|Modalidade de contratação|Plano contratado|Serviços contratados):)/u', "\n", $text);
        }
        $html = '';
        $inList = false;
        $closeList = function () use (&$html, &$inList) { if ($inList) { $html .= '</ul>'; $inList = false; } };
        $inline = fn($t) => preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', htmlspecialchars($t, ENT_QUOTES, 'UTF-8'));
        $firstLine = $isStart;
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (preg_match('/^\*\*(.+)\*\*$/u', $line, $m)) {
                $closeList();
                $html .= '<h3 style="font-size:11.5pt;margin:20pt 0 8pt;page-break-after:avoid;">' . htmlspecialchars(trim($m[1]), ENT_QUOTES, 'UTF-8') . '</h3>';
            } elseif ($firstLine && mb_strtoupper($line, 'UTF-8') === $line && mb_strlen($line) < 140) {
                $html .= '<h1 style="font-size:14pt;text-align:center;margin:0 0 20pt;page-break-after:avoid;">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</h1>';
            } elseif (preg_match('/^[-•]\s+(.+)$/u', $line, $m)) {
                if (!$inList) { $html .= '<ul style="margin:0 0 10pt 18pt;">'; $inList = true; }
                $html .= '<li>' . $inline($m[1]) . '</li>';
            } else {
                $closeList();
                $html .= '<p style="text-align:justify;margin:0 0 10pt;">' . $inline($line) . '</p>';
            }
            $firstLine = false;
        }
        $closeList();
        return $html;
    }

    /**
     * Documento HTML completo do contrato para o dompdf: folhas A4 com cabeçalho
     * (logo em base64, o dompdf não busca recursos externos) e rodapé em todas as
     * páginas, blocos sem corte no meio. O "Página X de Y" é desenhado à parte.
     */
    public static function pdfDocument(string $body, ?string $logoFile, string $brand, string $title = ''): string
    {
        $logo = '';
        if ($logoFile && is_file($logoFile) && is_readable($logoFile)) {
            $ext = strtolower(pathinfo($logoFile, PATHINFO_EXTENSION));
            $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'][$ext] ?? null;
            if ($mime) $logo = '<img src="data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($logoFile)) . '" style="max-height:34px;max-width:170px;">';
        }
        $b = htmlspecialchars($brand, ENT_QUOTES, 'UTF-8');
        if ($logo === '' && $brand !== '') $logo = '<strong style="font-size:13pt;">' . $b . '</strong>';
        $footer = trim($b . ($title !== '' ? ' · ' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') : ''), ' ·');
        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><style>'
            . '@page { margin: 92pt 57pt 70pt 57pt; }'
            . 'body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #222; line-height: 1.7; }'
            . '.hd { position: fixed; top: -68pt; left: 0; right: 0; height: 44pt; border-bottom: 2px solid #00BFA6; }'
            . '.ft { position: fixed; bottom: -48pt; left: 0; right: 0; height: 24pt; border-top: 1px solid #cfd3e2; font-size: 8pt; color: #6b7088; padding-top: 5pt; }'
            . 'p { margin: 0 0 10pt; page-break-inside: avoid; } li { margin-bottom: 4pt; page-break-inside: avoid; } ul { margin: 0 0 10pt 18pt; }'
            . 'h1, h3 { page-break-after: avoid; }'
            . 'table { width: 100%; border-collapse: collapse; margin: 6pt 0 12pt; page-break-inside: avoid; } td, th { border: 1px solid #c9cde0; padding: 5pt 7pt; }'
            . '</style></head><body>'
            . '<div class="hd">' . $logo . '</div><div class="ft">' . $footer . '</div>'
            . self::formatBody($body)
            . '</body></html>';
    }
}
