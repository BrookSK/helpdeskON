<?php

/**
 * Serviço único de mensagens de e-mail vinculadas ao Lead.
 * Envio manual e automático (sequência) usam a MESMA estrutura (email_messages).
 * Injeta tracking (pixel de abertura + redirect de clique), persiste, e alimenta
 * timeline + score.
 */
class EmailMessageService
{
    private $db;
    private $prospection;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->prospection = new EmailProspection();
    }

    /**
     * Envia um e-mail para o Lead e registra tudo.
     *
     * @param array $params {
     *   contact_id (req), account (array da conta, req), to (req), subject (req),
     *   body_html (req), origin ('manual'|'sequence'), sequence_participant_id, node_id,
     *   sent_by (user id), cc, bcc, add_signature (bool)
     * }
     * @return array {success, message_id (local), error}
     */
    /**
     * Assinatura HTML padrão dos e-mails da ON Solutions Brasil.
     * Mesma identidade usada nos envios manuais (logo, nome, contatos).
     * Fonte única para e-mails manuais e de sequência.
     */
    /**
     * Assinatura HTML pelo DOMÍNIO do remetente. Casa o domínio de $fromEmail com
     * uma assinatura cadastrada em email_signatures (configurada uma vez em
     * Configurações). Mesmos campos da assinatura padrão: logo, empresa,
     * especialidades, e-mail, site e tagline. Sem correspondência → padrão.
     *
     * @param string|null $fromEmail e-mail da conta que está enviando
     * @return string HTML com o marcador data-onsolu-signature
     */
    public static function signatureForSender($fromEmail, $userName = null)
    {
        // Modo padrão: assinatura sempre da marca (ON), qualquer que seja a conta que envia.
        if (Brand::current()->signatureMode() === Brand::SIGNATURE_BRAND) return self::signatureHtml($userName);

        $sig = null;
        try {
            $email = trim((string)$fromEmail);
            $domain = (strpos($email, '@') !== false) ? strtolower(substr(strrchr($email, '@'), 1)) : '';
            if ($domain !== '') {
                $sig = Database::getInstance()->fetch(
                    "SELECT * FROM email_signatures WHERE is_active = 1 AND domain = ? LIMIT 1",
                    [$domain]
                );
            }
        } catch (\Throwable $e) { $sig = null; }

        if (!$sig) return self::signatureHtml($userName); // fallback padrão

        $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $color = $esc($sig['color'] ?: '#00997D');

        // Logo: usa a da assinatura (upload) ou, se vazia, a logo do sistema.
        $logoHtml = '';
        $logo = $sig['logo'] ?? '';
        if (empty($logo)) { try { $logo = (string) Config::get('app_logo'); } catch (\Throwable $e) {} }
        if (!empty($logo)) {
            $logoUrl = (stripos($logo, 'http') === 0) ? $logo : baseUrl($logo);
            $nat = EmailHtmlRules::localImageSize($logo);
            $logoHtml = EmailHtmlRules::logoImg($logoUrl, (string) ($sig['company'] ?? ''),
                $nat ? EmailHtmlRules::fitLogo($nat[0], $nat[1], 200, 56) : null, 200, 56, 'margin-bottom:8px;');
        }

        $company = trim((string)($sig['company'] ?? ''));
        $spec = trim((string)($sig['specialties'] ?? ''));
        $email = trim((string)($sig['contact_email'] ?? ''));
        $site = trim((string)($sig['site'] ?? ''));
        $tagline = trim((string)($sig['tagline'] ?? ''));
        $siteUrl = ($site && stripos($site, 'http') === 0) ? $site : ('https://' . $site);

        $contact = [];
        if ($email !== '') $contact[] = '📧 <a href="mailto:' . $esc($email) . '" style="color:' . $color . ';text-decoration:none;">' . $esc($email) . '</a>';
        if ($site !== '')  $contact[] = '🌐 <a href="' . $esc($siteUrl) . '" style="color:' . $color . ';text-decoration:none;">' . $esc($site) . '</a>';

        // Mesmo layout da assinatura padrão (imagem de referência).
        return '
<div data-onsolu-signature="1" style="margin-top:28px;padding-top:16px;border-top:1px solid #e5e7eb;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#333;line-height:1.5;">
    ' . $logoHtml . '
    <div style="margin-top:6px;">Atenciosamente,<br><strong>' . $esc($company) . '</strong></div>'
    . ($spec !== '' ? '<div style="color:#666;margin-top:2px;">' . $esc($spec) . '</div>' : '') . '
    ' . (!empty($contact) ? '<div style="margin-top:8px;">' . implode('<br>', $contact) . '</div>' : '') . '
    ' . ($tagline !== '' ? '<div style="margin-top:8px;color:#888;font-size:12px;"><strong>' . $esc($company) . '</strong><br>' . $esc($tagline) . '</div>' : '') . '
</div>';
    }

    public static function signatureHtml($userName = null)
    {
        $brand = Brand::current();
        $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $name = $h($userName ?? '');

        $logoHtml = '';
        try {
            $logoUrl = $brand->logoUrl();
            if ($logoUrl !== '') {
                $nat = EmailHtmlRules::localImageSize($brand->logoPath());
                $logoHtml = EmailHtmlRules::logoImg($logoUrl, $brand->name(),
                    $nat ? EmailHtmlRules::fitLogo($nat[0], $nat[1], 200, 56) : null, 200, 56, 'margin-bottom:8px;');
            }
        } catch (\Throwable $e) { $logoHtml = ''; }

        $nameBlock = $name !== '' ? '<div style="font-weight:600;color:#111;">' . $name . '</div>' : '';

        // Marcador de idempotência: usado pelo EmailProspection::sendEmail para
        // detectar que a assinatura já está presente e não duplicá-la.
        return '
<div data-onsolu-signature="1" style="margin-top:28px;padding-top:16px;border-top:1px solid #e5e7eb;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#333;line-height:1.5;">
    ' . $logoHtml . '
    ' . $nameBlock . '
    <div style="margin-top:6px;">Atenciosamente,<br><strong>Equipe ' . $h($brand->name()) . '</strong></div>
    <div style="color:#666;margin-top:2px;">' . $h($brand->specialties()) . '</div>
    <div style="margin-top:8px;">
        📧 <a href="mailto:' . $h($brand->contactEmail()) . '" style="color:#00997D;text-decoration:none;">' . $h($brand->contactEmail()) . '</a><br>
        🌐 <a href="' . $h($brand->siteUrl()) . '" style="color:#00997D;text-decoration:none;">' . $h($brand->site()) . '</a>
    </div>
    <div style="margin-top:8px;color:#888;font-size:12px;">
        <strong>' . $h($brand->name()) . '</strong><br>
        ' . $h($brand->tagline()) . '
    </div>
</div>';
    }

    public function send(array $params)
    {
        $contactId = (int) $params['contact_id'];
        // Lead excluído (exclusão lógica) não recebe e-mail por nenhum caminho.
        if (ContactDeletion::isDeleted($contactId)) {
            return ['success' => false, 'error' => 'Contato excluído: o e-mail não foi enviado.'];
        }
        $account = $params['account'];
        $to = trim($params['to']);
        $subject = trim($params['subject']);
        // Texto puro vira parágrafos e a formatação do editor vira estilo inline
        // (o layout e a assinatura entram na camada SMTP, EmailProspection::sendEmail).
        $body = EmailHtmlRules::prepareBody($params['body_html']);
        $origin = $params['origin'] ?? 'manual';

        // Assinatura padrão: anexada quando add_signature=true (ex.: e-mails de
        // sequência). O envio manual já concatena a assinatura antes de chamar aqui,
        // então não usa esse flag para evitar duplicidade.
        if (!empty($params['add_signature'])) {
            // Assinatura pelo DOMÍNIO do remetente; fallback padrão.
            $body .= self::signatureForSender($account['email'] ?? null, $params['signature_name'] ?? null);
        }

        // Bloqueia envio a leads descadastrados / com bounce definitivo
        $contact = $this->db->fetch("SELECT unsubscribed, email_bounced FROM whatsapp_contacts WHERE id = ?", [$contactId]);
        if ($contact && !empty($contact['unsubscribed'])) {
            return ['success' => false, 'error' => 'Lead descadastrado (unsubscribe). Envio bloqueado.'];
        }
        // "Sem interesse" (etiqueta/coluna): bloqueia todo envio automático. Só o
        // e-mail 1:1 manual do operador (origin=manual) segue permitido.
        if ($origin !== 'manual' && WhatsappContact::isNoInterest($contactId)) {
            return ['success' => false, 'error' => 'Lead sem interesse. Envio automático bloqueado.'];
        }
        if ($contact && !empty($contact['email_bounced'])) {
            return ['success' => false, 'error' => 'E-mail deste lead retornou bounce definitivo. Envio bloqueado.'];
        }

        // Cria o registro (queued) para obter o token de tracking
        $token = bin2hex(random_bytes(16));
        $messageId = $this->db->insert('email_messages', [
            'contact_id' => $contactId,
            'email_account_id' => $account['id'] ?? null,
            'direction' => 'outbound',
            'origin' => $origin,
            'sequence_participant_id' => $params['sequence_participant_id'] ?? null,
            'node_id' => $params['node_id'] ?? null,
            'ab_variant' => $params['ab_variant'] ?? null,
            'thread_key' => $this->normalize($to),
            'recipient_email' => $to,
            'subject' => $subject,
            'body' => $body,
            'track_token' => $token,
            'status' => 'queued',
            'sent_by' => $params['sent_by'] ?? null,
        ]);

        // Injeta tracking no corpo (pixel + reescrita de links)
        $trackedBody = $this->injectTracking($body, $token);

        // Carimba o envio para rastreio confiável da RESPOSTA:
        //  - Message-ID com o track_token embutido (<seq-{token}@dominio>);
        //  - Reply-To com o token como +tag (segunda âncora de casamento).
        // Assim a resposta do lead volta com nosso identificador em
        // In-Reply-To/References/To, e casamos por header (não por remetente).
        $senderEmail = $account['email'] ?? '';
        $midDomain = (strpos($senderEmail, '@') !== false)
            ? substr($senderEmail, strpos($senderEmail, '@') + 1)
            : (parse_url('http://' . ($account['smtp_host'] ?? 'localhost'), PHP_URL_HOST) ?: 'localhost');
        $emailMessageId = EmailReplyRules::buildMessageId($token, $midDomain);
        $replyTo = $senderEmail !== '' ? EmailReplyRules::buildReplyTo($senderEmail, $token) : null;

        // Envia via SMTP (reusa a engine existente)
        $result = $this->prospection->sendEmail(
            $account, $to, $subject, $trackedBody,
            $params['cc'] ?? null, $params['bcc'] ?? null, [],
            ['message_id' => $emailMessageId, 'reply_to' => $replyTo]
        );

        if ($result === true) {
            $this->db->update('email_messages', [
                'status' => 'sent',
                'sent_at' => date('Y-m-d H:i:s'),
                'message_id' => $emailMessageId, // grava para casar a resposta depois
            ], 'id = ?', [$messageId]);

            (new LeadTimelineService())->add($contactId, 'email_sent',
                ($origin === 'sequence' ? 'Follow-up enviado' : 'E-mail manual enviado') . ': ' . $subject,
                ['message_id' => $messageId, 'to' => $to, 'origin' => $origin],
                $params['sent_by'] ?? null);

            // Espelha na caixa de enviados (email_prospections) — ponto ÚNICO do
            // espelho, para não duplicar registro no Histórico de Prospecção
            // (antes o ProspectionController também gravava, dobrando as métricas).
            $this->mirrorToProspections($params, $contactId, $account, $to, $subject, $body, true, null);

            return ['success' => true, 'message_id' => $messageId];
        }

        $this->db->update('email_messages', [
            'status' => 'failed',
            'error_message' => is_string($result) ? $result : 'Falha no envio',
        ], 'id = ?', [$messageId]);

        // Espelha a FALHA também, para o Histórico de Prospecção refletir o envio
        // que não deu certo (status 'failed'). Ponto único do espelho.
        $this->mirrorToProspections($params, $contactId, $account, $to, $subject, $body, false, is_string($result) ? $result : 'Falha no envio');

        return ['success' => false, 'error' => is_string($result) ? $result : 'Falha no envio', 'message_id' => $messageId];
    }

    /**
     * Espelha o envio em email_prospections (caixa de enviados / métricas do
     * dashboard). É o ÚNICO lugar que grava esse espelho — o controller não deve
     * duplicar. Aceita campos extras (recipient_name, cc, bcc, attachments_json)
     * via $params. Nunca bloqueia o fluxo em caso de erro.
     *
     * @param bool        $ok    envio bem-sucedido?
     * @param string|null $error mensagem de erro (quando $ok === false)
     */
    private function mirrorToProspections(array $params, $contactId, $account, $to, $subject, $body, bool $ok, ?string $error): void
    {
        try {
            $accId = $account['id'] ?? null;
            $uid = $params['sent_by'] ?? null;
            if (!$uid) {
                $uid = $this->resolveAccountOwner($accId);
            }
            if (!$uid || !$accId) {
                return; // user_id e email_account_id são NOT NULL
            }

            $recipientName = $params['recipient_name'] ?? null;
            if (!$recipientName) {
                $cName = $this->db->fetch("SELECT contact_name FROM whatsapp_contacts WHERE id = ?", [$contactId]);
                $recipientName = $cName['contact_name'] ?? null;
            }

            $this->prospection->create([
                'user_id' => $uid,
                'email_account_id' => $accId,
                'contact_id' => $contactId,
                'recipient_email' => $to,
                'recipient_name' => $recipientName,
                'cc' => $params['cc'] ?? null,
                'bcc' => $params['bcc'] ?? null,
                'subject' => $subject,
                'body' => $body,
                'attachments_json' => $params['attachments_json'] ?? null,
                'status' => $ok ? 'sent' : 'failed',
                'error_message' => $ok ? null : $error,
                'sent_at' => $ok ? date('Y-m-d H:i:s') : null,
            ]);
        } catch (\Throwable $e) { /* não bloqueia o envio se o espelho falhar */ }
    }

    /**
     * Resolve o "dono" de uma conta de envio para creditar o REMETENTE no
     * Histórico de Prospecção quando não há usuário logado (ex.: envios
     * automáticos de sequências).
     *
     * Ordem de resolução:
     *   1. Usuário vinculado à conta (email_account_users) — relação explícita
     *      usada no dropdown de envio; há um usuário por conta.
     *   2. Quem cadastrou a conta (email_accounts.created_by).
     *   3. Primeiro super_admin ativo (último recurso, mantém o registro válido
     *      já que user_id é NOT NULL).
     */
    private function resolveAccountOwner($accountId)
    {
        if ($accountId) {
            $linked = $this->db->fetch(
                "SELECT user_id FROM email_account_users WHERE email_account_id = ? ORDER BY id ASC LIMIT 1",
                [$accountId]
            );
            if (!empty($linked['user_id'])) return (int) $linked['user_id'];

            $acc = $this->db->fetch("SELECT created_by FROM email_accounts WHERE id = ?", [$accountId]);
            if (!empty($acc['created_by'])) return (int) $acc['created_by'];
        }

        $adm = $this->db->fetch("SELECT id FROM users WHERE role='super_admin' AND is_active=1 ORDER BY id ASC LIMIT 1");
        return $adm['id'] ?? null;
    }

    /** Registra uma abertura (pixel). Sinal fraco. */
    public function registerOpen($token, $ip = null, $ua = null)
    {
        $msg = $this->db->fetch("SELECT * FROM email_messages WHERE track_token = ?", [$token]);
        if (!$msg) return false;

        $now = date('Y-m-d H:i:s');
        $this->db->update('email_messages', [
            'open_count' => (int) $msg['open_count'] + 1,
            'first_open_at' => $msg['first_open_at'] ?: $now,
            'last_open_at' => $now,
        ], 'id = ?', [$msg['id']]);

        $this->db->insert('email_events', [
            'message_id' => $msg['id'], 'contact_id' => $msg['contact_id'],
            'event_type' => 'open', 'ip' => $ip, 'user_agent' => mb_substr((string)$ua, 0, 300),
        ]);

        // Só pontua/registra timeline na PRIMEIRA abertura (evita ruído)
        if (empty($msg['first_open_at'])) {
            (new LeadTimelineService())->add($msg['contact_id'], 'email_open', 'E-mail aberto: ' . $msg['subject'], ['message_id' => $msg['id']]);
            (new LeadScoreService())->add($msg['contact_id'], LeadScoreService::W_OPEN, 'abertura de e-mail');
        }
        return true;
    }

    /** Registra um clique e devolve a URL de destino. */
    public function registerClick($token, $url, $ip = null, $ua = null)
    {
        $msg = $this->db->fetch("SELECT * FROM email_messages WHERE track_token = ?", [$token]);
        if (!$msg) return null;

        $now = date('Y-m-d H:i:s');
        $this->db->update('email_messages', [
            'click_count' => (int) $msg['click_count'] + 1,
            'first_click_at' => $msg['first_click_at'] ?: $now,
        ], 'id = ?', [$msg['id']]);

        $this->db->insert('email_events', [
            'message_id' => $msg['id'], 'contact_id' => $msg['contact_id'],
            'event_type' => 'click', 'link_url' => mb_substr((string)$url, 0, 1000),
            'ip' => $ip, 'user_agent' => mb_substr((string)$ua, 0, 300),
        ]);

        if (empty($msg['first_click_at'])) {
            (new LeadTimelineService())->add($msg['contact_id'], 'email_click', 'Link clicado: ' . $msg['subject'], ['message_id' => $msg['id'], 'url' => $url]);
            (new LeadScoreService())->add($msg['contact_id'], LeadScoreService::W_CLICK, 'clique em link');
        }
        return $url;
    }

    /**
     * Registra uma resposta de e-mail CASADA por cabeçalho (In-Reply-To /
     * References / Reply-To com token). É o caminho confiável: só chega aqui uma
     * mensagem que comprovadamente responde a um envio nosso, já filtrada de
     * ruído (auto-resposta/bulk/bounce) pela EmailReplyRules.
     *
     * Faz: dedupe por (conta, UID); grava a resposta como linha inbound
     * (direction='inbound', status='received') com snippet; marca replied_at na
     * mensagem OUTBOUND específica que foi respondida (casada pelo token); e
     * dispara a triagem por IA (routeReplyToTriage) — o mesmo destino do WhatsApp.
     *
     * @param array $msg mensagem do IMAP (uid, from_email, subject, date,
     *                    message_id, in_reply_to, references, reply_to)
     * @param string $token track_token extraído dos cabeçalhos (casa a outbound)
     * @param int|null $accountId conta IMAP onde a mensagem foi lida
     * @return bool true se registrou (nova resposta), false se ignorada/duplicada
     */
    public function registerMatchedReply(array $msg, string $token, $accountId = null)
    {
        // A outbound original é a que tem este track_token (carimbado no envio).
        $outbound = $this->db->fetch(
            "SELECT id, contact_id, subject FROM email_messages
             WHERE track_token = ? AND direction='outbound' LIMIT 1",
            [$token]
        );
        if (!$outbound) return false; // token desconhecido → não é resposta nossa
        $contactId = (int) $outbound['contact_id'];

        // Dedupe por (conta, UID): se já gravamos esta mensagem inbound, ignora.
        $uid = (int) ($msg['uid'] ?? 0);
        if ($this->inboundExists($msg, $accountId)) return false;

        $snippet = trim((string) ($msg['snippet'] ?? ''));
        $now = date('Y-m-d H:i:s');
        $receivedAt = !empty($msg['date']) ? date('Y-m-d H:i:s', strtotime($msg['date'])) : $now;

        // 1) Grava a resposta como linha INBOUND (rastro real da conversa).
        try {
            $this->db->insert('email_messages', [
                'contact_id' => $contactId,
                'email_account_id' => $accountId,
                'direction' => 'inbound',
                'origin' => 'sequence',
                'message_id' => $this->clip($msg['message_id'] ?? null, 255),
                'in_reply_to' => $this->clip($msg['in_reply_to'] ?? null, 255),
                'references_header' => $msg['references'] ?? null,
                'thread_key' => $this->normalize($msg['from_email'] ?? ''),
                'recipient_email' => $msg['from_email'] ?? null,
                'subject' => $this->clip($msg['subject'] ?? null, 300),
                'reply_snippet' => $snippet !== '' ? $snippet : null,
                // Texto completo da resposta (aba "E-mails" do card no CRM).
                'body' => trim((string) ($msg['reply_text'] ?? '')) !== '' ? $msg['reply_text'] : null,
                'imap_uid' => $uid ?: null,
                'status' => 'received',
                'received_at' => $receivedAt,
            ]);
        } catch (\Throwable $e) {
            // Se o schema ainda não tiver as colunas novas, não quebra a detecção.
            Logger::error('registerMatchedReply inbound insert', ['error' => $e->getMessage(), 'contact' => $contactId]);
        }

        // 2) Marca replied_at na OUTBOUND específica que foi respondida.
        if (empty($this->db->fetch("SELECT replied_at FROM email_messages WHERE id = ? AND replied_at IS NOT NULL", [$outbound['id']]))) {
            $this->db->update('email_messages', ['replied_at' => $now], 'id = ?', [$outbound['id']]);
            $this->db->insert('email_events', [
                'message_id' => $outbound['id'], 'contact_id' => $contactId, 'event_type' => 'reply',
            ]);
            (new LeadScoreService())->add($contactId, LeadScoreService::W_REPLY, 'resposta recebida (e-mail casado)');
        }

        (new LeadTimelineService())->add($contactId, 'email_reply',
            'Lead respondeu por e-mail' . (!empty($msg['subject']) ? ': ' . $msg['subject'] : ''),
            ['channel' => 'email', 'matched' => true, 'snippet' => mb_substr($snippet, 0, 200)]);

        // Aviso no sino para o dono do lead.
        $this->notifyReplyOwner($contactId, $msg['subject'] ?? null, $snippet !== '' ? $snippet : ($msg['reply_text'] ?? null));

        // 3) Triagem por IA (interesse → agendamento; sem interesse → tag/encerra).
        //    A triagem lê a resposta real (snippet gravado / última inbound).
        (new SequenceEngine())->routeReplyToTriage($contactId, 'replied');

        return true;
    }

    /**
     * Esta mensagem recebida já foi gravada? Vale o Message-ID; o UID só decide quando um
     * dos lados não tem Message-ID (se a caixa foi recriada, o UID antigo passa a ser de
     * outra mensagem).
     */
    public function inboundExists(array $msg, $accountId): bool
    {
        if (!$accountId) return false;
        $mid = (string) $this->clip(trim((string) ($msg['message_id'] ?? '')), 255);
        try {
            if ($mid !== '' && $this->db->fetch(
                "SELECT id FROM email_messages WHERE email_account_id = ? AND message_id = ? AND direction='inbound' LIMIT 1",
                [$accountId, $mid]
            )) return true;
            $uid = (int) ($msg['uid'] ?? 0);
            if ($uid <= 0) return false;
            $sql = "SELECT id FROM email_messages WHERE email_account_id = ? AND imap_uid = ? AND direction='inbound'";
            if ($mid !== '') $sql .= " AND COALESCE(message_id, '') = ''";
            return (bool) $this->db->fetch($sql . " LIMIT 1", [$accountId, $uid]);
        } catch (\Throwable $e) {
            return false; // schema antigo, sem as colunas: segue como se fosse nova
        }
    }

    /**
     * Guarda no histórico do lead um e-mail que ELE mandou e que não responde a
     * um envio rastreado (ex.: resposta a uma resposta enviada pela Caixa de
     * entrada). É só registro para a aba "E-mails" do card no CRM: não pontua,
     * não mexe em sequência e não grava reply_snippet, que é o texto que a
     * triagem por IA lê.
     *
     * @param array $msg mensagem do IMAP (uid, from_email, subject, date, message_id, in_reply_to, references, reply_text)
     * @return bool true se gravou; false se já existia ou falhou
     */
    public function recordLeadEmail(array $msg, int $contactId, $accountId = null)
    {
        $uid = (int) ($msg['uid'] ?? 0);
        try {
            if ($this->inboundExists($msg, $accountId)) return false;
            $text = trim((string) ($msg['reply_text'] ?? ''));
            $this->db->insert('email_messages', [
                'contact_id' => $contactId,
                'email_account_id' => $accountId,
                'direction' => 'inbound',
                'origin' => 'manual',
                'message_id' => $this->clip($msg['message_id'] ?? null, 255),
                'in_reply_to' => $this->clip($msg['in_reply_to'] ?? null, 255),
                'references_header' => $msg['references'] ?? null,
                'thread_key' => $this->normalize($msg['from_email'] ?? ''),
                'recipient_email' => $msg['from_email'] ?? null,
                'subject' => $this->clip($msg['subject'] ?? null, 300),
                'body' => $text !== '' ? $text : null,
                'imap_uid' => $uid ?: null,
                'status' => 'received',
                'received_at' => !empty($msg['date']) ? date('Y-m-d H:i:s', strtotime($msg['date'])) : date('Y-m-d H:i:s'),
            ]);
            $this->notifyReplyOwner($contactId, $msg['subject'] ?? null, $text);
            return true;
        } catch (\Throwable $e) {
            // Schema sem as colunas da migration 140: não quebra a detecção.
            Logger::error('recordLeadEmail', ['error' => $e->getMessage(), 'contact' => $contactId]);
            return false;
        }
    }

    /**
     * Avisa no sino (tabela notifications) que o lead respondeu por e-mail.
     * Destino: dono do lead; senão quem o colocou na sequência mais recente;
     * senão quem criou essa sequência. Sem destinatário, não avisa.
     * Nunca quebra a detecção.
     * @return int|null id da notificação criada
     */
    public function notifyReplyOwner(int $contactId, ?string $subject, ?string $snippet): ?int
    {
        try {
            $contact = $this->db->fetch(
                "SELECT contact_name, push_name, lead_email, assigned_to FROM whatsapp_contacts WHERE id = ?",
                [$contactId]
            );
            if (!$contact) return null;
            $part = $this->db->fetch(
                "SELECT sp.added_by, s.created_by FROM sequence_participants sp
                 LEFT JOIN email_sequences s ON s.id = sp.sequence_id
                 WHERE sp.contact_id = ? ORDER BY sp.id DESC LIMIT 1",
                [$contactId]
            ) ?: [];
            $userId = SalesActivityRules::replyOwner($contact['assigned_to'] ?? null, $part['added_by'] ?? null, $part['created_by'] ?? null);
            if (!$userId) return null;

            $name = !empty($contact['contact_name']) ? $contact['contact_name'] : ($contact['push_name'] ?? null);
            $n = EmailReplyRules::replyNotification($name, $contact['lead_email'] ?? null, $subject, $snippet);
            return (int) $this->db->insert('notifications', [
                'user_id' => $userId,
                'title' => $n['title'],
                'message' => $n['message'],
                'type' => 'email',
            ]) ?: null;
        } catch (\Throwable $e) {
            Logger::error('notifyReplyOwner', ['contact' => $contactId, 'error' => $e->getMessage()]);
            return null;
        }
    }

    /** Corta uma string para caber numa coluna, preservando null. */
    private function clip($value, $max)
    {
        if ($value === null) return null;
        $value = (string) $value;
        return $value !== '' ? mb_substr($value, 0, $max) : null;
    }

    /**
     * Registra uma resposta recebida do lead (via IMAP) e interrompe follow-ups.
     * Caminho LEGADO (casamento por remetente+data). Mantido como fallback; o
     * caminho confiável é registerMatchedReply() (casamento por cabeçalho/token).
     */
    public function registerReply($contactId, $subject = null, $userId = null)
    {
        // Evita processar a mesma resposta várias vezes: marca a última mensagem enviada
        $last = $this->db->fetch(
            "SELECT id FROM email_messages WHERE contact_id = ? AND direction='outbound' AND replied_at IS NULL ORDER BY sent_at DESC LIMIT 1",
            [$contactId]
        );
        if ($last) {
            $this->db->update('email_messages', ['replied_at' => date('Y-m-d H:i:s')], 'id = ?', [$last['id']]);
            $this->db->insert('email_events', [
                'message_id' => $last['id'], 'contact_id' => $contactId, 'event_type' => 'reply',
            ]);
        }

        (new LeadTimelineService())->add($contactId, 'email_reply', 'Lead respondeu' . ($subject ? ': ' . $subject : ''), null, $userId);
        (new LeadScoreService())->add($contactId, LeadScoreService::W_REPLY, 'resposta recebida');

        // Resposta do lead: encaminha para triagem por IA (se a sequência tiver o
        // bloco de IA); senão, encerra. Antes o comportamento era sempre encerrar.
        (new SequenceEngine())->routeReplyToTriage($contactId, 'replied');

        return true;
    }

    /** Marca bounce e bloqueia. */
    public function registerBounce($contactId, $hard = true, $detail = null)
    {
        if ($hard) {
            $this->db->update('whatsapp_contacts', ['email_bounced' => 1], 'id = ?', [$contactId]);
            // Sai das sequências e, se a sequência tiver destino, entra nele (ex.: LinkedIn).
            (new SequenceEngine())->stopForBounce((int) $contactId);
        }
        $title = $hard ? 'E-mail devolvido (definitivo)' : 'E-mail devolvido (temporário)';
        if ($detail) $title .= ': ' . $detail;
        if ($hard) $title .= '. Lead tirado das sequências; novos e-mails para ele ficam bloqueados.';
        (new LeadTimelineService())->add($contactId, 'bounce', mb_substr($title, 0, 250));
        (new LeadScoreService())->add($contactId, LeadScoreService::W_BOUNCE, 'bounce');
        return true;
    }

    /**
     * Trata uma notificação de falha de entrega (bounce) lida na caixa.
     *
     * Acha o NOSSO envio que voltou (pelo Message-ID original citado na
     * notificação; senão pelo último envio para o endereço que falhou). Se for
     * definitivo (endereço não existe), marca o e-mail do lead como inválido,
     * tira o lead de todas as sequências e bloqueia novos envios, inclusive nos
     * cadastros duplicados com o mesmo e-mail. Temporário só fica registrado.
     * A mesma notificação não é tratada duas vezes.
     *
     * @return array {handled, already, hard, reason, email, contact_id, contact_name, stopped}
     */
    public function processBounce(array $msg, string $text, $accountId = null)
    {
        $p = EmailBounceRules::parse($msg, $text);
        $out = ['handled' => false, 'already' => false, 'hard' => $p['hard'], 'reason' => $p['reason'],
                'email' => null, 'contact_id' => null, 'contact_name' => null, 'stopped' => 0];

        $outbound = null;
        $cols = "id, contact_id, recipient_email, error_message";
        if ($p['token']) {
            $outbound = $this->db->fetch("SELECT $cols FROM email_messages WHERE track_token = ? AND direction='outbound' LIMIT 1", [$p['token']]);
        }
        if (!$outbound) {
            // Sem o Message-ID: só os endereços dos campos de falha; os demais
            // citados no corpo entram apenas se a notificação não trouxe nenhum.
            $candidates = $p['recipients'] ?: $p['mentioned'];
            foreach ($candidates as $email) {
                $outbound = $this->db->fetch(
                    "SELECT $cols FROM email_messages WHERE direction='outbound' AND LOWER(recipient_email) = ? ORDER BY id DESC LIMIT 1",
                    [$email]
                );
                if ($outbound) break;
            }
        }
        if (!$outbound) return $out; // não voltou um e-mail nosso

        $email = $this->normalize($outbound['recipient_email']);
        $contactId = (int) $outbound['contact_id'];
        $contact = $this->db->fetch("SELECT contact_name, push_name, email_bounced FROM whatsapp_contacts WHERE id = ?", [$contactId]);
        $out['email'] = $email;
        $out['contact_id'] = $contactId;
        $out['contact_name'] = $contact ? ($contact['contact_name'] ?: $contact['push_name']) : null;

        $dup = $this->db->fetch("SELECT id FROM email_events WHERE message_id = ? AND event_type = 'bounce' LIMIT 1", [$outbound['id']]);
        if ($dup) {
            $out['already'] = true;
            return $out;
        }

        $this->db->insert('email_events', [
            'message_id' => $outbound['id'], 'contact_id' => $contactId, 'event_type' => 'bounce',
        ]);
        // O motivo fica no próprio envio (aparece na aba "E-mails" do card).
        $this->db->update('email_messages', [
            'error_message' => mb_substr('Devolvido: ' . $p['reason'], 0, 1000),
        ], 'id = ?', [$outbound['id']]);

        if ($p['hard']) {
            // O mesmo e-mail em outros cadastros (lead duplicado) também é bloqueado.
            $ids = [$contactId];
            foreach ($this->db->fetchAll(
                "SELECT id FROM whatsapp_contacts WHERE LOWER(lead_email) = ? AND COALESCE(email_bounced,0) = 0",
                [$email]
            ) as $r) {
                $ids[] = (int) $r['id'];
            }
            $before = (int) ($this->db->fetch(
                "SELECT COUNT(*) c FROM sequence_participants WHERE contact_id IN (" . implode(',', array_map('intval', array_unique($ids))) . ") AND status IN ('active','paused')"
            )['c'] ?? 0);
            foreach (array_unique($ids) as $cid) {
                $row = $cid === $contactId ? $contact : $this->db->fetch("SELECT email_bounced FROM whatsapp_contacts WHERE id = ?", [$cid]);
                if ($cid === $contactId || empty($row['email_bounced'])) {
                    $this->registerBounce($cid, true, $email . ' — ' . $p['reason']);
                }
            }
            $out['stopped'] = $before;
        } else {
            $this->registerBounce($contactId, false, $email . ' — ' . $p['reason']);
        }

        $out['handled'] = true;
        return $out;
    }

    // ---- tracking ----

    private function injectTracking($html, $token)
    {
        // Usa a URL pública configurada (confiável mesmo quando roda via cron/CLI,
        // onde não há HTTP_HOST). Fallback para baseUrl() no contexto HTTP.
        $configured = trim((string) Config::get('app_public_url'));
        $base = $configured !== '' ? rtrim($configured, '/') : rtrim(baseUrl(''), '/');
        // Garante https (clientes de e-mail bloqueiam pixel http/misto)
        $base = preg_replace('#^http://#i', 'https://', $base);
        // 1) Reescreve links http(s) para passar pelo redirect de rastreio
        $html = preg_replace_callback('/href="(https?:\/\/[^"]+)"/i', function ($m) use ($base, $token) {
            $target = $m[1];
            // Não reescreve o próprio link de descadastro
            if (strpos($target, '/track/unsub/') !== false) return $m[0];
            $url = $base . '/track/click/' . $token . '?u=' . urlencode($target);
            return 'href="' . $url . '"';
        }, $html);

        // 2) Pixel de abertura + link de descadastro no rodapé.
        // Extensão .png no fim ajuda clientes/proxies a tratarem como imagem e
        // carregarem. Sem display:none (Gmail/Outlook ignoram imagens ocultas).
        $pixelUrl = $base . '/track/open/' . $token . '.png';
        $pixel = '<img src="' . $pixelUrl . '" width="1" height="1" border="0" alt="" style="width:1px;height:1px;max-height:1px;max-width:1px;border:0;overflow:hidden;">';
        $unsub = '<div style="margin-top:16px;font-size:11px;color:#999;">Se não deseja mais receber e-mails, <a href="' . $base . '/track/unsub/' . $token . '">clique aqui para descadastrar</a>.</div>';
        // Insere o pixel no topo E no rodapé (alguns clientes só carregam o início do corpo).
        return $pixel . $html . $unsub . $pixel;
    }

    private function normalize($email)
    {
        return mb_strtolower(trim((string) $email));
    }
}
