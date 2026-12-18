<?php

/**
 * Envio de texto pelo WhatsApp (Evolution), compartilhado pelo chat
 * (WhatsappController::send) e pelo MCP (enviar_whatsapp): resolve a instância,
 * atribui o contato sem dono a quem envia, chama a API e grava a mensagem como
 * enviada ou com falha. Quem chama decide como responder.
 */
class WhatsappTextSender
{
    /** Papéis que usam o chat (os mesmos de WhatsappController). */
    public const ROLES = ['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent'];

    private $db;
    private $contacts;
    private $messages;
    /** @var callable fn(int $instanceId): ?object com sendText($jid, $text, $mentions) */
    private $apiFor;

    public function __construct(?callable $apiFor = null)
    {
        $this->db = Database::getInstance();
        $this->contacts = new WhatsappContact();
        $this->messages = new WhatsappMessage();
        $this->apiFor = $apiFor ?? fn($id) => EvolutionApi::fromInstance($id);
    }

    /** Instância de envio da pessoa: a dela, a padrão sem dono, qualquer sem dono, a padrão, qualquer uma. */
    public static function instanceFor(?int $userId): ?array
    {
        $db = Database::getInstance();
        $tries = [
            ['SELECT * FROM whatsapp_instances WHERE user_id = ? LIMIT 1', [$userId]],
            ['SELECT * FROM whatsapp_instances WHERE is_default = 1 AND user_id IS NULL LIMIT 1', []],
            ['SELECT * FROM whatsapp_instances WHERE user_id IS NULL LIMIT 1', []],
            ['SELECT * FROM whatsapp_instances WHERE is_default = 1 LIMIT 1', []],
            ['SELECT * FROM whatsapp_instances LIMIT 1', []],
        ];
        foreach ($tries as [$sql, $p]) {
            if ($p === [null]) continue;
            $row = $db->fetch($sql, $p);
            if ($row) return $row;
        }
        return null;
    }

    /**
     * Envia e grava. Retorna:
     *   ok, message_id (linha em whatsapp_messages ou null), instance_id,
     *   error (texto amigável), detail (motivo da API), http_code, no_instance (bool).
     */
    public function send(array $contact, string $text, array $user, array $mentions = []): array
    {
        $contactId = $contact['id'];
        // Contato sem dono passa a ser de quem envia.
        if (empty($contact['assigned_to']) && !empty($user['id'])) {
            try { $this->contacts->assignTo($contactId, $user['id']); } catch (\Throwable $e) { /* ignora */ }
        }

        // O contato pode estar sem instância: usa a da pessoa e amarra o contato a ela.
        $instanceId = $contact['instance_id'];
        if (empty($instanceId)) {
            $fallback = self::instanceFor($user['id'] ?? null);
            if ($fallback) {
                $instanceId = $fallback['id'];
                $clash = $this->db->fetch(
                    'SELECT id FROM whatsapp_contacts WHERE instance_id = ? AND remote_jid = ? AND id <> ?',
                    [$instanceId, $contact['remote_jid'], $contactId]
                );
                if (!$clash) $this->contacts->assignInstance($contactId, $instanceId);
            }
        }

        $inst = $instanceId ? $this->db->fetch('SELECT id, instance_name, connection_status FROM whatsapp_instances WHERE id = ?', [$instanceId]) : null;
        Logger::info('[Whatsapp/send] iniciando envio', [
            'contact_id' => $contactId, 'remote_jid' => $contact['remote_jid'], 'instance_id' => $instanceId,
            'instance_name' => $inst['instance_name'] ?? null, 'connection_status' => $inst['connection_status'] ?? null,
        ]);

        $api = $instanceId ? ($this->apiFor)($instanceId) : null;
        if (!$api) {
            Logger::error('[Whatsapp/send] instancia nao encontrada', ['instance_id' => $instanceId]);
            return ['ok' => false, 'no_instance' => true, 'message_id' => null, 'instance_id' => $instanceId,
                'error' => 'Nenhuma instância disponível para enviar. Conecte uma instância em /whatsapp.', 'detail' => null, 'http_code' => null];
        }

        $result = $api->sendText($contact['remote_jid'], $text, $mentions);
        $now = date('Y-m-d H:i:s');
        $row = [
            'instance_id' => $instanceId, 'contact_id' => $contactId, 'remote_jid' => $contact['remote_jid'],
            'from_me' => 1, 'message_type' => 'text', 'message_text' => $text,
            'sender_name' => $user['name'] ?? null, 'sent_by' => $user['id'] ?? null, 'timestamp' => $now, 'is_read' => 1,
        ];

        // Evolution recusou: a mensagem fica na conversa como falha, com o motivo.
        if (!empty($result['error'])) {
            $reason = $result['message'] ?? 'Erro desconhecido';
            Logger::error('[Whatsapp/send] FALHA no envio (Evolution recusou)', [
                'contact_id' => $contactId, 'remote_jid' => $contact['remote_jid'], 'instance_id' => $instanceId,
                'instance_name' => $inst['instance_name'] ?? null, 'http_code' => $result['http_code'] ?? null,
                'motivo' => $reason, 'evolution_response' => $result['response'] ?? null,
            ]);
            $failedId = null;
            try {
                $failedId = (int) $this->messages->create($row + ['message_id' => uniqid('failed_')]);
                $this->setAck($failedId, 'failed');
                $this->contacts->updateLastMessage($contactId, $now);
            } catch (\Throwable $e) {
                Logger::error('[Whatsapp/send] falha ao registrar msg de erro', ['erro' => $e->getMessage()]);
            }
            $friendly = stripos($reason, 'Connection Closed') !== false
                ? 'A conexão do WhatsApp está instável (Connection Closed). Reinicie a instância em Conexões e tente novamente.'
                : $reason;
            return ['ok' => false, 'no_instance' => false, 'message_id' => $failedId, 'instance_id' => $instanceId,
                'error' => $friendly, 'detail' => $reason, 'http_code' => $result['http_code'] ?? null, 'timestamp' => $now];
        }

        $sentId = $result['key']['id'] ?? uniqid('sent_');
        $messageId = (int) $this->messages->create($row + ['message_id' => $sentId]);
        $this->setAck($messageId, 'sent');
        $this->contacts->updateLastMessage($contactId, $now);
        Logger::info('[Whatsapp/send] enviado com sucesso', [
            'contact_id' => $contactId, 'message_id' => $sentId, 'instance_id' => $instanceId, 'mentions' => count($mentions),
        ]);
        return ['ok' => true, 'no_instance' => false, 'message_id' => $messageId, 'instance_id' => $instanceId,
            'error' => null, 'detail' => null, 'http_code' => null, 'timestamp' => $now];
    }

    private function setAck(int $messageId, string $status): void
    {
        try {
            $this->db->query('UPDATE whatsapp_messages SET ack_status = ? WHERE id = ?', [$status, $messageId]);
        } catch (\Throwable $e) {
            // Coluna ainda não migrada.
        }
    }
}
