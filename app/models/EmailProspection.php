<?php

class EmailProspection
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function findById($id)
    {
        return $this->db->fetch(
            "SELECT ep.*, u.name as user_name, ea.email as account_email, ea.display_name as account_name,
                    wc.contact_name as lead_name, wc.phone as lead_phone
             FROM email_prospections ep
             LEFT JOIN users u ON ep.user_id = u.id
             LEFT JOIN email_accounts ea ON ep.email_account_id = ea.id
             LEFT JOIN whatsapp_contacts wc ON ep.contact_id = wc.id
             WHERE ep.id = ?",
            [$id]
        );
    }

    /**
     * Histórico de envios com filtros.
     */
    public function getAll($filters = [])
    {
        $sql = "SELECT ep.*, u.name as user_name, ea.email as account_email,
                       wc.contact_name as lead_name
                FROM email_prospections ep
                LEFT JOIN users u ON ep.user_id = u.id
                LEFT JOIN email_accounts ea ON ep.email_account_id = ea.id
                LEFT JOIN whatsapp_contacts wc ON ep.contact_id = wc.id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['user_id'])) {
            $sql .= " AND ep.user_id = ?";
            $params[] = $filters['user_id'];
        }
        if (!empty($filters['email_account_id'])) {
            $sql .= " AND ep.email_account_id = ?";
            $params[] = $filters['email_account_id'];
        }
        if (!empty($filters['contact_id'])) {
            $sql .= " AND ep.contact_id = ?";
            $params[] = $filters['contact_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= " AND ep.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['start_date'])) {
            $sql .= " AND ep.sent_at >= ?";
            $params[] = $filters['start_date'] . ' 00:00:00';
        }
        if (!empty($filters['end_date'])) {
            $sql .= " AND ep.sent_at <= ?";
            $params[] = $filters['end_date'] . ' 23:59:59';
        }

        $sql .= " ORDER BY ep.created_at DESC";
        return $this->db->fetchAll($sql, $params);
    }

    /** Status aceitos pela coluna email_prospections.status (ENUM). */
    public const STATUSES = ['sent', 'failed', 'draft'];

    public function create($data)
    {
        // Guarda: a coluna status é ENUM('sent','failed','draft'). Se vier algo
        // fora disso (ex.: 'received'/'queued' do email_messages), normaliza para
        // não gravar '' silenciosamente (ou falhar em strict mode).
        if (isset($data['status']) && !in_array($data['status'], self::STATUSES, true)) {
            $data['status'] = 'sent';
        }
        return $this->db->insert('email_prospections', $data);
    }

    public function update($id, $data)
    {
        return $this->db->update('email_prospections', $data, 'id = ?', [$id]);
    }

    public function delete($id)
    {
        return $this->db->delete('email_prospections', 'id = ?', [$id]);
    }

    // --- Métricas para o Dashboard de Performance ---

    /**
     * Contagem de e-mails enviados por usuário em um período.
     * Retorna: [user_id => ['sent' => X, 'failed' => Y, 'total' => Z, 'unique_contacts' => W], ...]
     */
    public function getStatsByUser($startDate = null, $endDate = null, $userId = null)
    {
        $sql = "SELECT ep.user_id,
                       SUM(CASE WHEN ep.status = 'sent' THEN 1 ELSE 0 END) AS sent,
                       SUM(CASE WHEN ep.status = 'failed' THEN 1 ELSE 0 END) AS failed,
                       COUNT(*) AS total,
                       COUNT(DISTINCT ep.contact_id) AS unique_contacts
                FROM email_prospections ep
                WHERE ep.status IN ('sent','failed')";
        $params = [];

        if ($startDate) {
            $sql .= " AND ep.sent_at >= ?";
            $params[] = $startDate . ' 00:00:00';
        }
        if ($endDate) {
            $sql .= " AND ep.sent_at <= ?";
            $params[] = $endDate . ' 23:59:59';
        }
        if ($userId) {
            $sql .= " AND ep.user_id = ?";
            $params[] = $userId;
        }

        $sql .= " GROUP BY ep.user_id";
        $rows = $this->db->fetchAll($sql, $params);

        $result = [];
        foreach ($rows as $r) {
            $result[$r['user_id']] = [
                'sent' => (int)$r['sent'],
                'failed' => (int)$r['failed'],
                'total' => (int)$r['total'],
                'unique_contacts' => (int)$r['unique_contacts'],
            ];
        }
        return $result;
    }

    /**
     * E-mails enviados por RESPONSÁVEL (dono do lead) em um período. É a visão do
     * Dashboard Comercial e usa a mesma fonte do Dashboard CRM (email_messages),
     * por isso os números batem entre as duas telas.
     *
     * Quem recebe o crédito de cada e-mail (primeiro que existir):
     *   1. e-mail MANUAL: quem enviou (sent_by);
     *   2. dono do lead (whatsapp_contacts.assigned_to). Na captação automática é
     *      o responsável da campanha, não a conta que enviou;
     *   3. quem inscreveu o lead na sequência (sequence_participants.added_by);
     *   4. dono da conta de envio (email_account_users / email_accounts.created_by).
     *
     * Envios antigos que só existem no histórico (email_prospections, sem
     * registro em email_messages) ficam em 'untracked', creditados a quem enviou.
     * Não entram em 'sent', igual ao Dashboard CRM ("Enviados" + "N sem rastreio").
     *
     * E-mail sem ninguém para receber o crédito fica no user_id 0 ("sem
     * responsável"), para o total da tela fechar com o Dashboard CRM.
     *
     * Retorna: [user_id => ['sent','sent_sequence','sent_manual','replied','untracked',
     *                       'failed','total','unique_contacts'], ...]
     *   sent          = e-mails rastreados que saíram (mesmo número do "Enviados" do CRM);
     *   sent_sequence = parte de 'sent' que saiu por sequência (Prospecção automática);
     *   replied       = e-mails enviados no período que foram respondidos;
     *   total         = sent + failed.
     */
    public function getStatsByOwner($startDate = null, $endDate = null, $userId = null)
    {
        $from = ($startDate ?: '1970-01-01') . ' 00:00:00';
        $to = ($endDate ?: '2999-12-31') . ' 23:59:59';

        $owner = "COALESCE(
                    CASE WHEN m.origin = 'manual' THEN NULLIF(m.sent_by, 0) END,
                    NULLIF(c.assigned_to, 0),
                    NULLIF(sp.added_by, 0),
                    (SELECT eau.user_id FROM email_account_users eau
                      WHERE eau.email_account_id = m.email_account_id ORDER BY eau.id ASC LIMIT 1),
                    (SELECT ea.created_by FROM email_accounts ea WHERE ea.id = m.email_account_id)
                 )";

        $result = [];
        $add = function ($uid, array $v) use (&$result, $userId) {
            $uid = max(0, (int) $uid);
            if ($userId && (int) $userId !== $uid) return;
            if (!isset($result[$uid])) {
                $result[$uid] = ['sent' => 0, 'sent_sequence' => 0, 'sent_manual' => 0, 'replied' => 0,
                    'untracked' => 0, 'failed' => 0, 'total' => 0, 'unique_contacts' => 0];
            }
            foreach ($v as $k => $n) $result[$uid][$k] += (int) $n;
            $result[$uid]['total'] += (int) ($v['sent'] ?? 0) + (int) ($v['failed'] ?? 0);
        };

        // 1) Enviados (pelo momento do envio). Mesma regra do Dashboard CRM.
        $rows = $this->db->fetchAll(
            "SELECT {$owner} AS owner_id, COUNT(*) AS sent,
                    SUM(CASE WHEN m.origin = 'sequence' THEN 1 ELSE 0 END) AS sent_sequence,
                    SUM(CASE WHEN m.replied_at IS NOT NULL THEN 1 ELSE 0 END) AS replied,
                    COUNT(DISTINCT m.contact_id) AS contacts
             FROM email_messages m
             LEFT JOIN whatsapp_contacts c ON c.id = m.contact_id
             LEFT JOIN sequence_participants sp ON sp.id = m.sequence_participant_id
             WHERE m.direction = 'outbound' AND m.status = 'sent' AND m.sent_at BETWEEN ? AND ?
             GROUP BY owner_id",
            [$from, $to]
        );
        foreach ($rows as $r) {
            $add($r['owner_id'], [
                'sent' => $r['sent'], 'sent_sequence' => $r['sent_sequence'],
                'sent_manual' => (int) $r['sent'] - (int) $r['sent_sequence'],
                'replied' => $r['replied'], 'unique_contacts' => $r['contacts'],
            ]);
        }

        // 2) Falhas (o registro de falha não tem sent_at; vale a data de criação).
        $rows = $this->db->fetchAll(
            "SELECT {$owner} AS owner_id, COUNT(*) AS failed
             FROM email_messages m
             LEFT JOIN whatsapp_contacts c ON c.id = m.contact_id
             LEFT JOIN sequence_participants sp ON sp.id = m.sequence_participant_id
             WHERE m.direction = 'outbound' AND m.status = 'failed' AND m.created_at BETWEEN ? AND ?
             GROUP BY owner_id",
            [$from, $to]
        );
        foreach ($rows as $r) $add($r['owner_id'], ['failed' => $r['failed']]);

        // 3) Histórico sem registro rastreado (envios antigos / respostas pela caixa).
        //    Fica à parte ("sem rastreio"), como no Dashboard CRM.
        $rows = $this->db->fetchAll(
            "SELECT ep.user_id AS owner_id, COUNT(*) AS sent
             FROM email_prospections ep
             WHERE ep.status = 'sent' AND ep.sent_at BETWEEN ? AND ?
               AND (ep.contact_id IS NULL OR NOT EXISTS (
                    SELECT 1 FROM email_messages m
                    WHERE m.contact_id = ep.contact_id AND m.direction = 'outbound'
                      AND m.subject = ep.subject
                      AND m.sent_at BETWEEN ep.sent_at - INTERVAL 2 MINUTE AND ep.sent_at + INTERVAL 2 MINUTE))
             GROUP BY ep.user_id",
            [$from, $to]
        );
        foreach ($rows as $r) $add($r['owner_id'], ['untracked' => $r['sent']]);

        return $result;
    }

    /**
     * Série mensal de e-mails enviados (últimos N meses), opcionalmente por usuário.
     */
    public function getMonthlyTrend($months = 6, $userId = null)
    {
        $result = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $sql = "SELECT COUNT(*) as total,
                           SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent
                    FROM email_prospections
                    WHERE DATE_FORMAT(sent_at, '%Y-%m') = ?";
            $params = [$ym];
            if ($userId) {
                $sql .= " AND user_id = ?";
                $params[] = $userId;
            }
            $row = $this->db->fetch($sql, $params);
            $result[] = [
                'month' => $ym,
                'label' => date('m/Y', strtotime($ym . '-01')),
                'sent' => (int)($row['sent'] ?? 0),
                'total' => (int)($row['total'] ?? 0),
            ];
        }
        return $result;
    }

    /**
     * Anexa a assinatura padrão da ON Solutions ao corpo, de forma idempotente.
     * Se o corpo já contém o marcador da assinatura (data-onsolu-signature),
     * não adiciona de novo — evita duplicidade quando algum fluxo já a inclui.
     */
    public static function appendSignature($htmlBody, $account = null)
    {
        $body = (string) $htmlBody;
        if (strpos($body, 'data-onsolu-signature') !== false) {
            return $body; // já assinado
        }
        try {
            // Assinatura pelo DOMÍNIO do remetente quando a conta é conhecida; senão, padrão.
            $sig = (is_array($account) && !empty($account['email']))
                ? EmailMessageService::signatureForSender($account['email'])
                : EmailMessageService::signatureHtml();
            return $body . $sig;
        } catch (\Throwable $e) {
            return $body; // nunca bloqueia o envio por causa da assinatura
        }
    }

    /**
     * HTML final que sai pelo SMTP (ponto único de saída). Idempotente.
     *  1) formatação: texto puro vira parágrafos; a formatação do editor (negrito,
     *     itálico, alinhamento...) vira estilo inline, que os clientes de e-mail entendem;
     *  2) assinatura da CONTA/DOMÍNIO que envia (ou a padrão do sistema);
     *  3) layout do sistema (mesmo visual dos e-mails do Helpdesk).
     */
    public static function buildHtml($htmlBody, $account = null)
    {
        $html = EmailHtmlRules::prepareBody((string) $htmlBody);
        $html = self::appendSignature($html, $account);
        return self::withLayout($html);
    }

    /** Envolve o corpo no layout de e-mail do sistema (com a logo configurada). */
    public static function withLayout($htmlBody)
    {
        $logo = '';
        $size = null;
        try {
            $brand = Brand::current();
            $logo = $brand->logoUrl();
            $nat = EmailHtmlRules::localImageSize($brand->logoPath());
            $size = $nat ? EmailHtmlRules::fitLogo($nat[0], $nat[1], 200, 56) : null;
        } catch (\Throwable $e) { $logo = ''; }
        return EmailHtmlRules::wrapLayout((string) $htmlBody, ['logo_url' => $logo, 'logo_size' => $size]);
    }

    /**
     * Envia o e-mail via SMTP usando os dados da conta.
     * Retorna true em caso de sucesso, ou string de erro.
     */
    public function sendEmail($account, $to, $subject, $htmlBody, $cc = null, $bcc = null, $attachments = [], array $options = [])
    {
        $htmlBody = self::buildHtml($htmlBody, $account);

        $host = $account['smtp_host'];
        $port = (int)$account['smtp_port'];
        $encryption = $account['smtp_encryption'];
        $user = $account['smtp_username'];
        $pass = EmailAccount::decryptPassword($account['smtp_password']);
        // Remove CR/LF de campos que entram nos cabeçalhos, evitando header
        // injection (subject/nome/destinatário com \r\n injetariam BCC/headers).
        $fromName = self::sanitizeHeader($account['display_name'] ?: $account['email']);
        $fromEmail = self::sanitizeHeader($account['email']);
        $subject = self::sanitizeHeader($subject);
        $to = self::sanitizeHeader($to);

        // Revalida o destinatário principal aqui também (defesa em profundidade;
        // o controller valida, mas este método é reutilizado por vários fluxos).
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return 'Destinatário inválido.';
        }

        try {
            $prefix = ($encryption === 'ssl') ? 'ssl://' : '';
            $socket = @fsockopen($prefix . $host, $port, $errno, $errstr, 10);

            if (!$socket) {
                return "Não foi possível conectar ao servidor SMTP: {$errstr}";
            }

            $response = fgets($socket, 512);
            if (substr($response, 0, 3) !== '220') {
                fclose($socket);
                return "Resposta inesperada do servidor: {$response}";
            }

            // EHLO
            fwrite($socket, "EHLO localhost\r\n");
            $this->readSmtpResponse($socket);

            // STARTTLS
            if ($encryption === 'tls') {
                fwrite($socket, "STARTTLS\r\n");
                $this->readSmtpResponse($socket);
                stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                fwrite($socket, "EHLO localhost\r\n");
                $this->readSmtpResponse($socket);
            }

            // AUTH LOGIN
            if ($user && $pass) {
                fwrite($socket, "AUTH LOGIN\r\n");
                $this->readSmtpResponse($socket);
                fwrite($socket, base64_encode($user) . "\r\n");
                $this->readSmtpResponse($socket);
                fwrite($socket, base64_encode($pass) . "\r\n");
                $authResponse = $this->readSmtpResponse($socket);
                if (substr($authResponse, 0, 3) !== '235') {
                    fclose($socket);
                    return "Falha na autenticação SMTP.";
                }
            }

            // MAIL FROM
            fwrite($socket, "MAIL FROM:<{$fromEmail}>\r\n");
            $mailFromResp = $this->readSmtpResponse($socket);
            if (substr($mailFromResp, 0, 1) !== '2') {
                fclose($socket);
                return "Remetente recusado pelo servidor: {$mailFromResp}";
            }

            // RCPT TO (destinatário principal) — valida a resposta para não dar
            // falso "enviado" quando o servidor recusa o destinatário.
            fwrite($socket, "RCPT TO:<{$to}>\r\n");
            $rcptResp = $this->readSmtpResponse($socket);
            if (substr($rcptResp, 0, 1) !== '2') {
                fclose($socket);
                return "Destinatário recusado pelo servidor: {$rcptResp}";
            }

            // RCPT TO (CC)
            $ccList = $cc ? array_filter(array_map('trim', explode(',', $cc))) : [];
            foreach ($ccList as $ccAddr) {
                if (filter_var($ccAddr, FILTER_VALIDATE_EMAIL)) {
                    fwrite($socket, "RCPT TO:<{$ccAddr}>\r\n");
                    $this->readSmtpResponse($socket);
                }
            }

            // RCPT TO (BCC)
            $bccList = $bcc ? array_filter(array_map('trim', explode(',', $bcc))) : [];
            foreach ($bccList as $bccAddr) {
                if (filter_var($bccAddr, FILTER_VALIDATE_EMAIL)) {
                    fwrite($socket, "RCPT TO:<{$bccAddr}>\r\n");
                    $this->readSmtpResponse($socket);
                }
            }

            // DATA
            fwrite($socket, "DATA\r\n");
            $this->readSmtpResponse($socket);

            // Construir headers e body
            $boundary = '----=_Part_' . md5(uniqid());
            $headers = "From: " . self::encodeHeader($fromName) . " <{$fromEmail}>\r\n";
            $headers .= "To: {$to}\r\n";
            if (!empty($ccList)) {
                $headers .= "Cc: " . implode(', ', $ccList) . "\r\n";
            }
            $headers .= "Subject: " . self::encodeHeader($subject) . "\r\n";
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Date: " . date('r') . "\r\n";
            // Message-ID: usa o fornecido pelo chamador (com track_token embutido,
            // para casar a resposta depois) ou gera um genérico. Sanitiza CR/LF.
            $messageIdHeader = self::sanitizeHeader($options['message_id'] ?? '');
            if ($messageIdHeader === '') {
                $messageIdHeader = "<" . uniqid('prosp_') . "@" . parse_url($host, PHP_URL_HOST) . ">";
            }
            $headers .= "Message-ID: {$messageIdHeader}\r\n";
            // Reply-To com +tag (token) quando fornecido: segunda âncora de
            // casamento, caso o cliente do lead não devolva o In-Reply-To.
            $replyTo = self::sanitizeHeader($options['reply_to'] ?? '');
            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                $headers .= "Reply-To: {$replyTo}\r\n";
            }

            if (!empty($attachments)) {
                $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";
                $headers .= "\r\n";
                $headers .= "--{$boundary}\r\n";
                $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                $headers .= "Content-Transfer-Encoding: base64\r\n";
                $headers .= "\r\n";
                $headers .= chunk_split(base64_encode($htmlBody)) . "\r\n";

                foreach ($attachments as $att) {
                    if (!file_exists($att['path'])) continue;
                    $headers .= "--{$boundary}\r\n";
                    $headers .= "Content-Type: application/octet-stream; name=\"" . basename($att['name'] ?? $att['path']) . "\"\r\n";
                    $headers .= "Content-Transfer-Encoding: base64\r\n";
                    $headers .= "Content-Disposition: attachment; filename=\"" . basename($att['name'] ?? $att['path']) . "\"\r\n";
                    $headers .= "\r\n";
                    $headers .= chunk_split(base64_encode(file_get_contents($att['path']))) . "\r\n";
                }
                $headers .= "--{$boundary}--\r\n";
            } else {
                // base64: UTF-8 cru de 8 bits sem Content-Transfer-Encoding era
                // reinterpretado como Latin-1 por servidores/clientes no caminho
                // (informações -> informaÃ§Ãµes). Também evita linhas > 998 bytes.
                $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                $headers .= "Content-Transfer-Encoding: base64\r\n";
                $headers .= "\r\n";
                $headers .= chunk_split(base64_encode($htmlBody)) . "\r\n";
            }

            fwrite($socket, $headers . ".\r\n");
            $dataResponse = $this->readSmtpResponse($socket);

            fwrite($socket, "QUIT\r\n");
            fclose($socket);

            if (substr($dataResponse, 0, 3) === '250') {
                return true;
            }
            return "Erro no envio: {$dataResponse}";

        } catch (\Throwable $e) {
            return "Exceção: " . $e->getMessage();
        }
    }

    private function readSmtpResponse($socket)
    {
        $response = '';
        while ($line = fgets($socket, 512)) {
            $response .= $line;
            if (substr($line, 3, 1) === ' ') break;
        }
        return $response;
    }

    /**
     * Remove quebras de linha (CR/LF) de um valor que será usado em cabeçalho
     * de e-mail, prevenindo header/BCC injection. Também apara espaços das pontas.
     */
    /** Cabeçalho com acento vira "=?UTF-8?B?...?=" (RFC 2047); ASCII puro fica igual. */
    public static function encodeHeader($value): string
    {
        $value = (string) $value;
        if ($value === '' || !preg_match('/[^\x20-\x7E]/', $value)) return $value;
        return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
    }

    public static function sanitizeHeader($value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', (string) $value));
    }
}
