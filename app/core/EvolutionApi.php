<?php

/**
 * Client HTTP para Evolution API v2
 * Encapsula toda a comunicação com a Evolution API
 */
class EvolutionApi
{
    private $baseUrl;
    private $apiKey;
    private $instanceName;

    public function __construct($baseUrl = null, $apiKey = null, $instanceName = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? Config::get('evolution_api_url'), '/');
        $this->apiKey = $apiKey ?? Config::get('evolution_api_key');
        $this->instanceName = $instanceName ?? Config::get('evolution_instance_name');
    }

    /**
     * Configura instância dinâmica (para multi-instância)
     */
    public function setInstance($instanceName)
    {
        $this->instanceName = $instanceName;
        return $this;
    }

    // =========================================
    // INSTÂNCIA / CONEXÃO
    // =========================================

    /**
     * Criar nova instância na Evolution API
     */
    public function createInstance($instanceName, $webhook = null)
    {
        $payload = [
            'instanceName' => $instanceName,
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
        ];

        if ($webhook) {
            $payload['webhook'] = [
                'url' => $webhook,
                'byEvents' => false,
                'base64' => true,
                'events' => ['MESSAGES_UPSERT', 'MESSAGES_UPDATE', 'MESSAGES_DELETE', 'CONNECTION_UPDATE', 'QRCODE_UPDATED'],
            ];
        }

        return $this->request('POST', '/instance/create', $payload);
    }

    /**
     * Conectar instância (gera QR Code)
     */
    public function connectInstance($instanceName = null)
    {
        $name = $instanceName ?? $this->instanceName;
        return $this->request('GET', "/instance/connect/{$name}");
    }

    /**
     * Verificar status da conexão
     */
    public function connectionState($instanceName = null)
    {
        $name = $instanceName ?? $this->instanceName;
        return $this->request('GET', "/instance/connectionState/{$name}");
    }

    /**
     * Reiniciar instância
     */
    public function restartInstance($instanceName = null)
    {
        // Evolution API v2 usa POST para reiniciar a instância.
        $name = $instanceName ?? $this->instanceName;
        return $this->request('POST', "/instance/restart/{$name}");
    }

    /**
     * Desconectar (logout) instância
     */
    public function logoutInstance($instanceName = null)
    {
        $name = $instanceName ?? $this->instanceName;
        return $this->request('DELETE', "/instance/logout/{$name}");
    }

    /**
     * Deletar instância
     */
    public function deleteInstance($instanceName = null)
    {
        $name = $instanceName ?? $this->instanceName;
        return $this->request('DELETE', "/instance/delete/{$name}");
    }

    /**
     * Listar todas as instâncias
     */
    public function fetchInstances()
    {
        return $this->request('GET', '/instance/fetchInstances');
    }

    /**
     * Dados só desta instância (inclui ownerJid = número conectado).
     */
    public function fetchInstanceInfo()
    {
        return $this->request('GET', '/instance/fetchInstances', ['instanceName' => $this->instanceName]);
    }

    /**
     * Participantes de um grupo: {"participants":[{"id","phoneNumber","admin","name"}]}.
     * Nos grupos com LID, "id" é "<lid>@lid" e o telefone vem em phoneNumber.
     */
    public function findGroupParticipants($groupJid)
    {
        return $this->request('GET', "/group/participants/{$this->instanceName}", ['groupJid' => $groupJid]);
    }

    // =========================================
    // ENVIO DE MENSAGENS
    // =========================================

    /**
     * Enviar mensagem de texto.
     *
     * @param array $mentioned JIDs marcados com @ (só em grupo). O texto precisa
     *        conter "@<parte do JID antes do @>" para a menção aparecer. Nunca
     *        enviamos "mentionsEveryOne": na Evolution 2.3.x a simples presença
     *        do campo (mesmo false) marca o grupo inteiro (issue #2431).
     */
    public function sendText($number, $text, array $mentioned = [])
    {
        $payload = [
            'number' => $this->normalizeNumber($number),
            'text' => $text,
        ];
        if (!empty($mentioned)) $payload['mentioned'] = array_values($mentioned);
        return $this->request('POST', "/message/sendText/{$this->instanceName}", $payload);
    }

    /**
     * Envia um documento (ex.: PDF) em base64 para um número.
     * Usa o endpoint /message/sendMedia da Evolution (mediatype document).
     *
     * @param string $number   número/jid do destinatário
     * @param string $base64    conteúdo do arquivo em base64 (sem prefixo data:)
     * @param string $fileName  nome do arquivo (ex.: proposta-6.pdf)
     * @param string $mimetype  ex.: application/pdf
     * @param string $caption   legenda opcional
     */
    public function sendDocumentBase64($number, string $base64, string $fileName, string $mimetype = 'application/pdf', string $caption = '')
    {
        $payload = [
            'number' => $this->normalizeNumber($number),
            'mediatype' => 'document',
            'mimetype' => $mimetype,
            'media' => $base64,
            'fileName' => $fileName,
        ];
        if ($caption !== '') $payload['caption'] = $caption;
        return $this->request('POST', "/message/sendMedia/{$this->instanceName}", $payload);
    }

    /**
     * Enviar mídia (imagem, vídeo, documento)
     */
    public function sendMedia($number, $mediaType, $url, $caption = '', $fileName = '', array $mentioned = [])
    {
        $payload = [
            'number' => $this->normalizeNumber($number),
            'mediatype' => $mediaType,
            'media' => $url,
        ];

        if ($caption) $payload['caption'] = $caption;
        if ($fileName) $payload['fileName'] = $fileName;
        // Menções na legenda (mesma regra do sendText: nunca mentionsEveryOne)
        if (!empty($mentioned)) $payload['mentioned'] = array_values($mentioned);

        return $this->request('POST', "/message/sendMedia/{$this->instanceName}", $payload);
    }

    /**
     * Enviar áudio (PTT - push to talk)
     */
    public function sendAudio($number, $audioBase64, $audioUrl = null)
    {
        $endpoint = "/message/sendWhatsAppAudio/{$this->instanceName}";
        $num = $this->normalizeNumber($number);
        // A Evolution espera base64 PURO (sem o prefixo "data:...;base64,"): com o
        // prefixo ela trata como URL e devolve 400.
        $raw = preg_replace('#^data:[^,]*,#', '', (string) $audioBase64);

        // Tentativas em ordem; cada uma só roda se a anterior falhar.
        $attempts = [
            ['number' => $num, 'audio' => $raw, 'encoding' => true],
            ['number' => $num, 'audio' => $raw],
        ];
        if ($audioUrl) {
            $attempts[] = ['number' => $num, 'audio' => $audioUrl, 'encoding' => true];
            $attempts[] = ['number' => $num, 'audio' => $audioUrl];
        }
        $result = null;
        foreach ($attempts as $payload) {
            $result = $this->request('POST', $endpoint, $payload);
            if (!(is_array($result) && !empty($result['error']))) return $result;
        }
        return $result;
    }

    /**
     * Enviar documento
     */
    public function sendDocument($number, $url, $fileName, $caption = '')
    {
        return $this->sendMedia($number, 'document', $url, $caption, $fileName);
    }

    /**
     * Enviar imagem
     */
    public function sendImage($number, $url, $caption = '')
    {
        return $this->sendMedia($number, 'image', $url, $caption);
    }

    // =========================================
    // CHAT / CONTATOS
    // =========================================

    /**
     * Buscar chats
     */
    public function findChats()
    {
        return $this->request('GET', "/chat/findChats/{$this->instanceName}");
    }

    /**
     * Buscar mensagens de um JID
     */
    public function findMessages($remoteJid, $limit = 50)
    {
        return $this->request('POST', "/chat/findMessages/{$this->instanceName}", [
            'where' => ['key' => ['remoteJid' => $remoteJid]],
            'limit' => $limit,
        ]);
    }

    /**
     * Buscar contatos
     */
    public function findContacts()
    {
        return $this->request('GET', "/chat/findContacts/{$this->instanceName}");
    }

    /**
     * Verificar se números possuem WhatsApp
     */
    public function checkIsWhatsapp($numbers)
    {
        if (!is_array($numbers)) $numbers = [$numbers];
        return $this->request('POST', "/chat/whatsappNumbers/{$this->instanceName}", [
            'numbers' => $numbers,
        ]);
    }

    /**
     * Marcar mensagem como lida
     */
    public function markAsRead($remoteJid, $messageId)
    {
        return $this->request('PUT', "/chat/markMessageAsRead/{$this->instanceName}", [
            'readMessages' => [
                ['remoteJid' => $remoteJid, 'id' => $messageId],
            ],
        ]);
    }

    /**
     * Buscar foto de perfil
     */
    public function fetchProfilePicture($number)
    {
        return $this->request('GET', "/chat/fetchProfilePictureUrl/{$this->instanceName}", [
            'number' => $this->normalizeNumber($number),
        ]);
    }

    // =========================================
    // UTILIDADES
    // =========================================

    /**
     * Normaliza número para formato WhatsApp
     */
    public function normalizeNumber($number)
    {
        // Se já é um JID completo, retorna como está
        if (strpos($number, '@') !== false) {
            return $number;
        }

        // Remove tudo exceto números
        $phone = preg_replace('/[^0-9]/', '', $number);

        // Adiciona DDI Brasil se não tiver
        if (!str_starts_with($phone, '55') && strlen($phone) <= 11) {
            $phone = '55' . $phone;
        }

        return $phone;
    }

    /**
     * Normaliza JID
     */
    public function normalizeJid($jid)
    {
        $numberOnly = preg_replace('/@(s\.whatsapp\.net|g\.us|lid|c\.us|broadcast)$/', '', $jid);
        if (strpos($jid, '@g.us') !== false) {
            return $numberOnly . '@g.us';
        }
        return $numberOnly . '@s.whatsapp.net';
    }

    /**
     * Extrai número de um JID
     */
    public function extractPhone($jid)
    {
        return preg_replace('/@.*$/', '', $jid);
    }

    // =========================================
    // HTTP REQUEST (interno)
    // =========================================

    /**
     * Realiza requisição HTTP para a Evolution API
     */
    private function request($method, $endpoint, $data = null)
    {
        $url = $this->baseUrl . $endpoint;

        // Diagnóstico: validar configuração ANTES de chamar. Falhas comuns:
        //  - URL da instância vazia/errada
        //  - API key ausente
        //  - instanceName vazio (endpoint fica /message/sendText/ sem nome)
        $configProblems = [];
        if (empty($this->baseUrl))      $configProblems[] = 'api_url vazio';
        if (empty($this->apiKey))       $configProblems[] = 'api_key vazio';
        if (empty($this->instanceName)) $configProblems[] = 'instance_name vazio';
        if (!empty($configProblems) && class_exists('Logger')) {
            Logger::error('[EvolutionApi] Configuracao invalida', [
                'problemas' => $configProblems,
                'endpoint' => $endpoint,
                'url' => $url,
                'instance_name' => $this->instanceName,
            ]);
        }

        $headers = [
            'apikey: ' . $this->apiKey,
            'Content-Type: application/json',
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        switch (strtoupper($method)) {
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                if ($data) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                if ($data) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;
            case 'GET':
                if ($data) {
                    $url .= '?' . http_build_query($data);
                    curl_setopt($ch, CURLOPT_URL, $url);
                }
                break;
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // Só logamos endpoints de ENVIO/estado para não poluir (evita findMessages etc.)
        $isRelevant = strpos($endpoint, '/message/') !== false
            || strpos($endpoint, '/instance/') !== false;

        if ($error) {
            if ($isRelevant && class_exists('Logger')) {
                Logger::error('[EvolutionApi] cURL falhou', [
                    'endpoint' => $endpoint,
                    'url' => $url,
                    'curl_error' => $error,
                ]);
            }
            return ['error' => true, 'message' => 'cURL Error: ' . $error, 'http_code' => 0];
        }

        $decoded = json_decode($response, true);

        if ($httpCode >= 400) {
            if ($isRelevant && class_exists('Logger')) {
                Logger::error('[EvolutionApi] Resposta de erro da Evolution', [
                    'endpoint' => $endpoint,
                    'url' => $url,
                    'instance_name' => $this->instanceName,
                    'http_code' => $httpCode,
                    'evolution_message' => $decoded['message'] ?? null,
                    'evolution_response' => $decoded,
                ]);
            }
            return [
                'error' => true,
                'message' => $decoded['message'] ?? 'HTTP Error ' . $httpCode,
                'http_code' => $httpCode,
                'response' => $decoded,
            ];
        }

        return $decoded ?? ['raw' => $response];
    }

    /**
     * Factory: cria instância da API a partir de dados do banco
     */
    public static function fromInstance($instanceId)
    {
        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);

        if (!$instance) return null;

        return new self($instance['api_url'], $instance['api_key'], $instance['instance_name']);
    }

    /**
     * Factory: retorna API da instância padrão
     */
    public static function getDefault()
    {
        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE is_default = 1 LIMIT 1");

        if ($instance) {
            return new self($instance['api_url'], $instance['api_key'], $instance['instance_name']);
        }

        // Fallback: usar configurações globais
        return new self();
    }
}
