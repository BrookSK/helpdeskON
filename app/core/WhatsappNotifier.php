<?php

/**
 * Serviço de notificação via grupos de WhatsApp.
 *
 * Reutiliza a conexão de chat existente (instâncias + EvolutionApi) para enviar
 * mensagens de texto a grupos. NÃO altera a integração da Evolution API — apenas
 * consome o método público sendText() já existente.
 */
class WhatsappNotifier
{
    /** Por que o último sendToPhone não enviou, em português ('' = enviou). */
    private static $lastError = '';

    public static function lastError(): string
    {
        return self::$lastError;
    }

    /**
     * Envia uma mensagem de texto para um grupo de WhatsApp pelo seu remote_jid.
     * Localiza a instância do grupo (a mesma usada no chat) e dispara via EvolutionApi.
     * A mensagem enviada também é registrada em whatsapp_messages para aparecer no chat.
     *
     * @return bool sucesso
     */
    public static function sendToGroup($groupJid, $message)
    {
        if (empty($groupJid) || empty($message)) {
            return false;
        }

        $db = Database::getInstance();

        // Localizar o grupo (contato) para descobrir a instância vinculada
        $group = $db->fetch(
            "SELECT * FROM whatsapp_contacts WHERE remote_jid = ? AND is_group = 1 LIMIT 1",
            [$groupJid]
        );

        // Determinar a instância: a do grupo, ou a padrão como fallback
        if ($group && !empty($group['instance_id'])) {
            $instanceId = $group['instance_id'];
            $api = EvolutionApi::fromInstance($instanceId);
        } else {
            $api = EvolutionApi::getDefault();
            $instanceId = null;
        }

        if (!$api) {
            return false;
        }

        try {
            $result = $api->sendText($groupJid, $message);
        } catch (Exception $e) {
            self::log("EXCECAO sendText grupo jid={$groupJid}: " . $e->getMessage());
            return false;
        }

        if (!empty($result['error'])) {
            self::log("FALHA ENVIO grupo jid={$groupJid} http=" . ($result['http_code'] ?? '?')
                . " msg=" . ($result['message'] ?? ''));
            return false;
        }
        if (empty($result['key'])) {
            self::log("ENVIO GRUPO NAO CONFIRMADO (sem key) jid={$groupJid} resp=" . json_encode($result));
            return false;
        }

        // Registrar a mensagem enviada no histórico do chat (se o grupo é conhecido)
        if ($group) {
            try {
                $db->insert('whatsapp_messages', [
                    'instance_id' => $group['instance_id'],
                    'contact_id' => $group['id'],
                    'remote_jid' => $groupJid,
                    'message_id' => $result['key']['id'] ?? uniqid('notif_'),
                    'from_me' => 1,
                    'message_type' => 'text',
                    'message_text' => $message,
                    'sender_name' => 'Sistema',
                    'timestamp' => date('Y-m-d H:i:s'),
                    'is_read' => 1,
                ]);
                $db->update('whatsapp_contacts', ['last_message_at' => date('Y-m-d H:i:s')], 'id = ?', [$group['id']]);
            } catch (Exception $e) {
                // Silencioso — o envio já ocorreu, apenas o log falhou
            }
        }

        return true;
    }

    /**
     * Envia para o grupo padrão configurado nas Settings (grupo da empresa dona do helpdesk).
     */
    public static function sendToDefaultGroup($message)
    {
        if (Config::get('whatsapp_group_notify_enabled') !== '1') {
            return false;
        }
        $defaultJid = Config::get('whatsapp_default_group_jid');
        if (empty($defaultJid)) {
            return false;
        }
        return self::sendToGroup($defaultJid, $message);
    }

    /**
     * Trava central de envio individual. Barra (e registra no log) quando:
     *  - estamos em teste (PHPUnit/E2E): teste nunca envia WhatsApp de verdade;
     *  - o número é de um usuário INATIVO (ex.: funcionário desligado) e de
     *    nenhum usuário ativo.
     * Falha na consulta nunca bloqueia o envio legítimo.
     */
    private static function isSendBlocked($phone): bool
    {
        if (TicketNotificationService::externalAlertsDisabled()) {
            self::log("BLOQUEADO (ambiente de teste) phone={$phone}");
            return true;
        }
        try {
            $users = Database::getInstance()->fetchAll("SELECT phone, is_active FROM users WHERE phone IS NOT NULL AND phone <> ''");
            if (WhatsappRecipientRules::isBlocked($phone, $users)) {
                self::log("BLOQUEADO (usuario inativo) phone={$phone}");
                return true;
            }
        } catch (\Throwable $e) {
            // sem a tabela/coluna: segue o fluxo normal
        }
        return false;
    }

    /**
     * Envia uma mensagem de texto para um número individual (contato) e registra
     * no histórico do chat (whatsapp_messages), para aparecer na janela do chat.
     * Cria/atualiza o contato se necessário.
     *
     * @param string|null $contactJid JID da conversa do lead, quando conhecido (também é conferido)
     * @return bool sucesso (o motivo da falha fica em lastError())
     */
    public static function sendToPhone($phone, $message, $contactName = null, $contactJid = null)
    {
        self::$lastError = '';
        if (empty($phone) || empty($message)) {
            self::$lastError = 'sem telefone';
            return false;
        }
        if (self::isSendBlocked($phone)) {
            self::$lastError = TicketNotificationService::externalAlertsDisabled()
                ? 'envio desligado no ambiente de teste' : 'o número é de um usuário inativo do sistema';
            return false;
        }

        $db = Database::getInstance();

        // Cada instância é específica (ex.: Prospecção x Atendimento). As
        // notificações do sistema saem SEMPRE pela instância padrão compartilhada
        // (is_default = 1, sem vínculo de usuário). Não trocamos de instância
        // automaticamente para não enviar pela conexão errada.
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE is_default = 1 AND user_id IS NULL LIMIT 1");
        if (!$instance) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE is_default = 1 LIMIT 1");
        }
        if (!$instance) {
            self::$lastError = 'nenhuma conta de WhatsApp padrão configurada';
            self::log("NENHUMA INSTANCIA PADRAO configurada para phone={$phone}. Defina uma instância padrão em /whatsapp.");
            return false;
        }

        $api = EvolutionApi::fromInstance($instance['id']);
        if (!$api) {
            self::$lastError = 'conta de WhatsApp padrão indisponível';
            self::log("SEM API para instancia padrao={$instance['id']} phone={$phone}");
            return false;
        }

        // Número com o 55 e com/sem o 9, conferido no WhatsApp (mesma regra das sequências).
        $isJid = strpos((string) $phone, '@') !== false;
        $target = WhatsappTargetResolver::resolve($api, (string) ($contactJid ?: ($isJid ? $phone : '')), $isJid ? null : (string) $phone);
        $jid = $target['jid'];
        if ($target['exists'] === false) {
            self::$lastError = 'o número ' . (implode(' / ', $target['checked']) ?: $phone) . ' não tem WhatsApp';
            self::log("NUMERO SEM WHATSAPP phone={$phone} consultados=" . implode(',', $target['checked']));
            return false;
        }

        try {
            $result = $api->sendText($jid, $message);
        } catch (Exception $e) {
            self::$lastError = 'falha de comunicação com o WhatsApp';
            self::log("EXCECAO sendText phone={$phone} jid={$jid} instance={$instance['id']}: " . $e->getMessage());
            return false;
        }

        // Falha reportada pela Evolution (ex.: Connection Closed): NÃO grava no chat.
        // A instância padrão está desconectada/instável — precisa reconectar em /whatsapp.
        if (!empty($result['error'])) {
            self::$lastError = 'a conta de WhatsApp padrão recusou o envio (confira se está conectada)';
            self::log("FALHA ENVIO phone={$phone} jid={$jid} instance={$instance['id']}"
                . " http=" . ($result['http_code'] ?? '?')
                . " msg=" . ($result['message'] ?? '')
                . " resp=" . json_encode($result['response'] ?? null));
            return false;
        }

        // Envio aceito exige a chave da mensagem (result.key). Sem ela, não confirma.
        if (empty($result['key'])) {
            self::$lastError = 'o WhatsApp não confirmou o envio';
            self::log("ENVIO NAO CONFIRMADO (sem key) phone={$phone} jid={$jid} instance={$instance['id']} resp=" . json_encode($result));
            return false;
        }

        // JID real retornado pela Evolution (pode diferir por causa do 9º dígito)
        $realJid = $result['key']['remoteJid'] ?? $jid;
        if (strpos($realJid, '@') === false) {
            $realJid = $api->normalizeJid($realJid);
        }
        $realPhone = $api->extractPhone($realJid);

        self::persistChatMessage($db, $instance, $realJid, $realPhone, $message, $result, $contactName, $phone);

        return true;
    }

    /**
     * Envia um documento (PDF) para um número individual, pela instância padrão.
     * Opcionalmente com legenda. Registra no chat como mensagem de documento.
     *
     * @return bool sucesso
     */
    public static function sendDocumentToPhone($phone, string $base64, string $fileName, string $mimetype = 'application/pdf', string $caption = '', $contactName = null)
    {
        if (empty($phone) || $base64 === '') {
            return false;
        }
        if (self::isSendBlocked($phone)) {
            return false;
        }
        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE is_default = 1 AND user_id IS NULL LIMIT 1");
        if (!$instance) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE is_default = 1 LIMIT 1");
        }
        if (!$instance) {
            self::log("NENHUMA INSTANCIA PADRAO para documento phone={$phone}.");
            return false;
        }
        $api = EvolutionApi::fromInstance($instance['id']);
        if (!$api) {
            self::log("SEM API para documento instancia={$instance['id']} phone={$phone}");
            return false;
        }
        $jid = $api->normalizeJid($api->normalizeNumber($phone));
        try {
            $result = $api->sendDocumentBase64($jid, $base64, $fileName, $mimetype, $caption);
        } catch (\Throwable $e) {
            self::log("EXCECAO sendDocument phone={$phone}: " . $e->getMessage());
            return false;
        }
        if (!empty($result['error'])) {
            self::log("FALHA ENVIO documento phone={$phone} http=" . ($result['http_code'] ?? '?') . " msg=" . ($result['message'] ?? ''));
            return false;
        }
        if (empty($result['key'])) {
            self::log("ENVIO DOCUMENTO NAO CONFIRMADO (sem key) phone={$phone} resp=" . json_encode($result));
            return false;
        }
        // Registra no chat como documento (texto da legenda ou nome do arquivo).
        $realJid = $result['key']['remoteJid'] ?? $jid;
        if (strpos($realJid, '@') === false) $realJid = $api->normalizeJid($realJid);
        $realPhone = $api->extractPhone($realJid);
        try {
            $contactModel = new WhatsappContact();
            $messageModel = new WhatsappMessage();
            $contactId = $contactModel->upsert($instance['id'], $realJid, [
                'phone' => $realPhone, 'is_group' => 0, 'last_message_at' => date('Y-m-d H:i:s'),
            ], $contactName);
            $db->update('whatsapp_contacts', ['is_archived' => 0], 'id = ?', [$contactId]);
            $messageModel->create([
                'instance_id' => $instance['id'],
                'contact_id' => $contactId,
                'remote_jid' => $realJid,
                'message_id' => $result['key']['id'] ?? uniqid('notif_'),
                'from_me' => 1,
                'message_type' => 'document',
                'message_text' => $caption !== '' ? $caption : $fileName,
                'sender_name' => 'Sistema',
                'timestamp' => date('Y-m-d H:i:s'),
                'is_read' => 1,
            ]);
            $contactModel->updateLastMessage($contactId, date('Y-m-d H:i:s'));
        } catch (\Throwable $e) {
            self::log("ERRO persistencia documento phone={$phone}: " . $e->getMessage());
        }
        return true;
    }

    /**
     * Registra no histórico do chat a mensagem enviada com sucesso.
     */
    private static function persistChatMessage($db, $instance, $realJid, $realPhone, $message, $result, $contactName, $phone)
    {
        try {
            $contactModel = new WhatsappContact();
            $messageModel = new WhatsappMessage();

            // upsert cria o contato se não existir (mesma função usada pelo webhook)
            $contactId = $contactModel->upsert($instance['id'], $realJid, [
                'phone' => $realPhone,
                'is_group' => 0,
                'last_message_at' => date('Y-m-d H:i:s'),
            ], $contactName);

            // Garantir que o contato fique visível no chat (desarquivado) e com nome
            $updateContact = ['is_archived' => 0];
            if (!empty($contactName)) {
                $existing = $contactModel->findById($contactId);
                if ($existing && empty($existing['contact_name'])) {
                    $updateContact['contact_name'] = $contactName;
                }
            }
            $db->update('whatsapp_contacts', $updateContact, 'id = ?', [$contactId]);

            $messageModel->create([
                'instance_id' => $instance['id'],
                'contact_id' => $contactId,
                'remote_jid' => $realJid,
                'message_id' => $result['key']['id'] ?? uniqid('notif_'),
                'from_me' => 1,
                'message_type' => 'text',
                'message_text' => $message,
                'sender_name' => 'Sistema',
                'timestamp' => date('Y-m-d H:i:s'),
                'is_read' => 1,
            ]);

            $contactModel->updateLastMessage($contactId, date('Y-m-d H:i:s'));

            self::log("OK phone={$phone} jid={$realJid} instance={$instance['id']} contact={$contactId}");
        } catch (Exception $e) {
            self::log("ERRO persistencia phone={$phone} jid={$realJid}: " . $e->getMessage());
        }
    }

    /**
     * Log de diagnóstico. Escreve em dois destinos:
     *  1) Logger centralizado -> error_log() do PHP, capturado pelo painel de
     *     logs do servidor (Plesk / valueserver).
     *  2) Arquivo próprio (public/uploads/whatsapp_notifier.log) para histórico.
     */
    private static function log($msg)
    {
        // 1) Painel de logs do servidor (Plesk). Prefixo facilita filtrar.
        try {
            if (class_exists('Logger')) {
                Logger::error('[WhatsappNotifier] ' . $msg);
            } else {
                error_log('[WhatsappNotifier] ' . $msg);
            }
        } catch (\Throwable $e) {
            // ignora
        }

        // 2) Arquivo próprio da aplicação
        try {
            $file = PUBLIC_PATH . '/uploads/whatsapp_notifier.log';
            file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
        } catch (\Throwable $e) {
            // ignora
        }
    }
}
