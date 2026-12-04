<?php

class WhatsappController extends Controller
{
    private $contactModel;
    private $messageModel;

    public function __construct()
    {
        $this->contactModel = new WhatsappContact();
        $this->messageModel = new WhatsappMessage();
    }

    /**
     * Página principal — Conexão / QR Code
     */
    public function index()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        $user = $this->currentUser();

        $db = Database::getInstance();
        $instances = $db->fetchAll("SELECT wi.*, u.name as linked_user_name FROM whatsapp_instances wi LEFT JOIN users u ON wi.user_id = u.id ORDER BY wi.is_default DESC, wi.created_at DESC");

        // Lista de usuários para vincular instância. Inclui 'comercial' porque
        // esse papel já opera o WhatsApp Chat (mesmos papéis exigidos em chat()/
        // contacts()) e pode ser dono da instância de envio da prospecção — é o
        // vínculo que faz a conversa disparada pela sequência aparecer no chat da
        // pessoa (whatsapp_instances.user_id -> whatsapp_messages.sent_by).
        $teamMembers = $db->fetchAll("SELECT id, name, role FROM users WHERE role IN ('super_admin','attendant','whatsapp_agent','comercial') AND is_active = 1 ORDER BY name ASC");

        // Pegar instância padrão para preencher URL/Key no formulário de nova instância
        $defaultInstance = $db->fetch("SELECT api_url, api_key FROM whatsapp_instances WHERE is_default = 1 LIMIT 1");

        $this->view('whatsapp/connect', [
            'user' => $user,
            'instances' => $instances,
            'teamMembers' => $teamMembers,
            'defaultInstance' => $defaultInstance,
        ]);
    }

    /**
     * Chat — Interface estilo WhatsApp Web
     */
    public function chat($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        $user = $this->currentUser();

        $db = Database::getInstance();

        // Instância vinculada ao usuário ou sem vínculo (mesma lógica do getUserInstance)
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE user_id = ? LIMIT 1", [$user['id']]);
        if (!$instance) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE is_default = 1 AND user_id IS NULL LIMIT 1");
        }
        if (!$instance) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE user_id IS NULL LIMIT 1");
        }
        if (!$instance) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE is_default = 1 LIMIT 1");
        }
        if (!$instance) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances LIMIT 1");
        }

        $labels = $this->contactModel->getAllLabels();
        // Sequências com WhatsApp (para filtrar a lista de conversas por sequência).
        $chatSequences = [];
        try {
            $chatSequences = $db->fetchAll(
                "SELECT id, name FROM email_sequences WHERE COALESCE(channel_type, 'email') IN ('whatsapp', 'mixed') ORDER BY is_active DESC, name ASC"
            );
        } catch (\Throwable $e) { $chatSequences = []; }
        $userModel = new User();
        // Todos os usuários ativos que têm acesso ao WhatsApp Chat
        $teamMembers = $db->fetchAll(
            "SELECT id, name FROM users WHERE role IN ('super_admin', 'attendant', 'whatsapp_agent', 'comercial') AND is_active = 1 ORDER BY name"
        );

        // Todas as instâncias para filtro e seleção
        $allInstances = $db->fetchAll(
            "SELECT id, instance_name, display_name, connection_status FROM whatsapp_instances ORDER BY is_default DESC, display_name ASC"
        );

        $this->view('whatsapp/chat', [
            'user' => $user,
            'instance' => $instance,
            'instances' => $allInstances,
            'labels' => $labels,
            'chatSequences' => $chatSequences,
            'initialSequence' => isset($_GET['sequence']) && ctype_digit((string) $_GET['sequence']) ? (int) $_GET['sequence'] : 0,
            'teamMembers' => $teamMembers,
            'activeContactId' => $contactId,
        ]);
    }

    /**
     * Retorna a instância do usuário logado (ou a padrão como fallback)
     */
    private function getUserInstance()
    {
        $db = Database::getInstance();
        $user = $this->currentUser();

        // 1. Instância vinculada diretamente ao meu usuário
        $instance = $db->fetch(
            "SELECT * FROM whatsapp_instances WHERE user_id = ? LIMIT 1",
            [$user['id']]
        );
        if ($instance) return $instance;

        // 2. Instância padrão SEM vínculo a nenhum usuário (disponível para todos)
        $instance = $db->fetch(
            "SELECT * FROM whatsapp_instances WHERE is_default = 1 AND user_id IS NULL LIMIT 1"
        );
        if ($instance) return $instance;

        // 3. Qualquer instância SEM vínculo (disponível para todos)
        $instance = $db->fetch(
            "SELECT * FROM whatsapp_instances WHERE user_id IS NULL LIMIT 1"
        );
        if ($instance) return $instance;

        // 4. Instância padrão (mesmo vinculada a outro usuário) — fallback final
        $instance = $db->fetch(
            "SELECT * FROM whatsapp_instances WHERE is_default = 1 LIMIT 1"
        );
        if ($instance) return $instance;

        // 5. Qualquer instância como último recurso
        return $db->fetch("SELECT * FROM whatsapp_instances LIMIT 1");
    }

    /**
     * API: Listar contatos (AJAX)
     */
    public function contacts()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);

        $db = Database::getInstance();
        $user = $this->currentUser();

        // Determinar instância(s) a mostrar
        // Se veio filtro de instância específica, usa. Senão, mostra de todas.
        $instanceFilter = null;
        if (!empty($_GET['instance_id'])) {
            if ($_GET['instance_id'] === 'all') {
                $instanceFilter = null; // Todas
            } else {
                $instanceFilter = intval($_GET['instance_id']);
            }
        }
        // Se não tem filtro, busca todas as instâncias disponíveis
        if ($instanceFilter === null) {
            $allInstances = $db->fetchAll("SELECT id FROM whatsapp_instances");
            $instanceFilter = array_column($allInstances, 'id');
            if (empty($instanceFilter)) {
                $this->json(['contacts' => [], 'groups' => []]);
            }
        }

        $filters = [];

        // Permissão TEMPORÁRIA: além do super_admin, a Lauren Beirigo (id 28) pode
        // escolher ver os contatos de outro usuário (os do Super Admin, id 1).
        $canPickOtherOwner = ($user['role'] === 'super_admin')
            || ((int)($user['id'] ?? 0) === 28);

        // Filtragem automática: cada usuário vê apenas SEUS contatos
        if (!empty($_GET['assigned_to'])) {
            if ($_GET['assigned_to'] === 'all' && $user['role'] === 'super_admin') {
                // Admin pediu para ver todos — não filtra por assigned_to
            } elseif ($_GET['assigned_to'] === 'unassigned' && $user['role'] === 'super_admin') {
                $filters['assigned_to'] = 'unassigned';
            } else {
                // Filtrar por um usuário específico (admin, ou Lauren pela regra acima)
                if ($canPickOtherOwner) {
                    $filters['assigned_to'] = $_GET['assigned_to'];
                } else {
                    $filters['assigned_to'] = $user['id'];
                }
            }
        } else {
            // Padrão: filtrar APENAS pelos contatos do próprio usuário
            $filters['assigned_to'] = $user['id'];
        }

        if (!empty($_GET['label_id'])) $filters['label_id'] = $_GET['label_id'];
        if (!empty($_GET['sequence_id']) && ctype_digit((string)$_GET['sequence_id'])) $filters['sequence_id'] = (int)$_GET['sequence_id'];
        if (in_array($_GET['reply'] ?? '', ['replied', 'no_reply', 'awaiting_us'], true)) $filters['reply'] = $_GET['reply'];
        if (!empty($_GET['search'])) $filters['search'] = $_GET['search'];
        if (!empty($_GET['service_status'])) {
            $filters['service_status'] = $_GET['service_status'];
            // Ao filtrar explicitamente por um status (ex.: "Concluído"), inclui os
            // arquivados daquele status. "Concluir em massa" arquiva o contato (sai
            // da lista normal); sem isto, filtrar por Concluído não traria essas
            // conversas e o histórico ficaria inacessível para revisão/busca.
            $filters['show_archived'] = true;
        }
        // Busca por texto também deve alcançar conversas arquivadas — senão
        // pesquisar uma mensagem de um atendimento já concluído não acha nada.
        if (!empty($_GET['search'])) {
            $filters['show_archived'] = true;
        }

        // Tipo: contacts, groups ou all
        $type = $_GET['type'] ?? 'all';

        if ($type === 'all') {
            $contacts = $this->contactModel->getAll($instanceFilter, $filters, 'contacts');
            // Grupos não são filtrados por assigned_to (não possuem dono individual)
            $groupFilters = $filters;
            unset($groupFilters['assigned_to'], $groupFilters['reply']);
            $groups = $this->contactModel->getAll($instanceFilter, $groupFilters, 'groups');
            $this->json(['contacts' => $contacts, 'groups' => $groups]);
        } else if ($type === 'groups') {
            $groupFilters = $filters;
            unset($groupFilters['assigned_to'], $groupFilters['reply']);
            $results = $this->contactModel->getAll($instanceFilter, $groupFilters, $type);
            $this->json($results);
        } else {
            $results = $this->contactModel->getAll($instanceFilter, $filters, $type);
            $this->json($results);
        }
    }

    /**
     * API: Atualizar status de atendimento
     */
    public function updateServiceStatus($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$contactId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $status = $_POST['service_status'] ?? '';
        $result = $this->contactModel->updateServiceStatus($contactId, $status);

        if ($result === false) {
            $this->json(['error' => 'Status inválido'], 400);
        }

        $this->json(['success' => true]);
    }

    /**
     * API: Arquivar/desarquivar um único contato ou grupo.
     *
     * Arquivar faz o item SAIR da listagem principal do chat (getAll oculta
     * is_archived = 1 por padrão). Ele volta sozinho quando chegar uma nova
     * mensagem (ver processMessage). Aceita `archived` (1/0); sem o parâmetro,
     * alterna o estado atual.
     */
    public function archiveContact($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$contactId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        if (isset($_POST['archived'])) {
            $this->contactModel->setArchived($contactId, (bool) ((int) $_POST['archived']));
        } else {
            $this->contactModel->toggleArchive($contactId);
        }

        $this->json(['success' => true]);
    }

    /**
     * API: Concluir vários contatos/grupos de uma vez.
     *
     * "Concluir" aqui significa encerrar o atendimento e LIMPAR da listagem:
     * marca service_status = 'concluido' e arquiva (is_archived = 1), de modo
     * que o item some do chat. Se o lead voltar a mandar mensagem, o webhook o
     * desarquiva e devolve para "novo" (ver processMessage), reabrindo o
     * atendimento. Recebe `ids` (array ou CSV).
     */
    public function bulkComplete()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $ids = $this->parseIdList($_POST['ids'] ?? []);
        if (empty($ids)) {
            $this->json(['error' => 'Nenhum item selecionado'], 400);
        }

        $count = 0;
        foreach ($ids as $cid) {
            $contact = $this->contactModel->findById($cid);
            if (!$contact) continue;
            $this->contactModel->updateServiceStatus($cid, 'concluido');
            $this->contactModel->setArchived($cid, true);
            $count++;
        }

        $this->json(['success' => true, 'count' => $count]);
    }

    /**
     * API: Arquivar vários contatos/grupos de uma vez (some da lista, sem mexer
     * no status de atendimento). Recebe `ids` (array ou CSV).
     */
    public function bulkArchive()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $ids = $this->parseIdList($_POST['ids'] ?? []);
        if (empty($ids)) {
            $this->json(['error' => 'Nenhum item selecionado'], 400);
        }

        $count = 0;
        foreach ($ids as $cid) {
            if ($this->contactModel->findById($cid)) {
                $this->contactModel->setArchived($cid, true);
                $count++;
            }
        }

        $this->json(['success' => true, 'count' => $count]);
    }

    /**
     * API: Atribuir um responsável a vários contatos de uma vez.
     *
     * Mesma regra de permissão do updateContact individual: usuário não-admin só
     * pode atribuir a si mesmo (o parâmetro user_id é ignorado e forçado para o
     * próprio id). Admin pode atribuir a qualquer usuário, ou "" para desatribuir.
     * Recebe `ids` (array ou CSV) e `user_id`.
     */
    public function bulkAssign()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $ids = $this->parseIdList($_POST['ids'] ?? []);
        if (empty($ids)) {
            $this->json(['error' => 'Nenhum item selecionado'], 400);
        }

        $user = $this->currentUser();
        if ($user['role'] === 'super_admin') {
            $targetUserId = !empty($_POST['user_id']) ? (int) $_POST['user_id'] : null;
        } else {
            // Não-admin só atribui a si mesmo (espelha updateContact).
            $targetUserId = (int) $user['id'];
        }

        $count = 0;
        foreach ($ids as $cid) {
            if ($this->contactModel->findById($cid)) {
                $this->contactModel->assignTo($cid, $targetUserId);
                $count++;
            }
        }

        $this->json(['success' => true, 'count' => $count]);
    }

    /**
     * Normaliza a entrada de IDs das ações em massa: aceita array (ids[]) ou
     * string CSV ("1,2,3"). Devolve inteiros positivos, sem duplicatas.
     *
     * @param mixed $raw
     * @return int[]
     */
    private function parseIdList($raw): array
    {
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $v) {
            $n = (int) $v;
            if ($n > 0) {
                $ids[$n] = $n;
            }
        }
        return array_values($ids);
    }

    /**
     * API: Buscar mensagens de um contato (AJAX)
     */
    public function messages($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$contactId) $this->json(['error' => 'ID obrigatório'], 400);

        $beforeId = $_GET['before_id'] ?? null;
        $messages = $this->messageModel->getByContact($contactId, 50, $beforeId);

        // Marcar como lidas
        $this->messageModel->markAsRead($contactId);
        $this->contactModel->clearUnread($contactId);

        $this->json($messages);
    }

    /**
     * API: Transcrever um áudio recebido (Whisper/OpenAI) e salvar a transcrição.
     */
    public function transcribeAudio($messageId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$messageId) $this->json(['error' => 'ID obrigatório'], 400);

        $db = Database::getInstance();
        $msg = $db->fetch("SELECT * FROM whatsapp_messages WHERE id = ?", [$messageId]);
        if (!$msg) $this->json(['error' => 'Mensagem não encontrada'], 404);
        if ($msg['message_type'] !== 'audio' || empty($msg['media_url'])) {
            $this->json(['error' => 'Mensagem não é um áudio válido'], 400);
        }

        // Se já foi transcrito, retorna o cache
        if (!empty($msg['transcription'])) {
            $this->json(['success' => true, 'transcription' => $msg['transcription']]);
        }

        $apiKey = Config::get('openai_api_key');
        if (empty($apiKey)) {
            $this->json(['error' => 'Chave da API OpenAI não configurada.'], 400);
        }

        $filePath = PUBLIC_PATH . '/' . $msg['media_url'];
        if (!file_exists($filePath)) {
            $this->json(['error' => 'Arquivo de áudio não encontrado no servidor.'], 404);
        }

        $mime = $msg['media_mime_type'] ?: 'audio/ogg';
        $ext = pathinfo($msg['media_url'], PATHINFO_EXTENSION) ?: 'ogg';

        try {
            $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
            $cfile = new CURLFile($filePath, $mime, 'audio.' . $ext);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => [
                    'file' => $cfile,
                    'model' => 'whisper-1',
                    'language' => 'pt',
                ],
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 60,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $data = json_decode($response, true);
            $text = $data['text'] ?? null;

            if ($httpCode >= 400 || !$text) {
                $this->json(['error' => 'Falha na transcrição.'], 500);
            }

            $db->update('whatsapp_messages', ['transcription' => $text], 'id = ?', [$messageId]);
            $this->json(['success' => true, 'transcription' => $text]);
        } catch (\Throwable $e) {
            $this->json(['error' => 'Erro: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Transcreve (Whisper/OpenAI) um áudio recebido e grava em
     * whatsapp_messages.transcription. Usado pelo WEBHOOK para tornar respostas
     * por áudio legíveis à triagem por IA das sequências. Best-effort: qualquer
     * falha (sem chave, arquivo ausente, erro de rede) apenas não transcreve.
     *
     * @return string|null texto transcrito ou null
     */
    private function autoTranscribeInbound($messageId, $mediaUrl, $mediaMime = null)
    {
        if (empty(Config::get('openai_api_key'))) return null;
        $filePath = PUBLIC_PATH . '/' . ltrim($mediaUrl, '/');
        if (!is_file($filePath)) return null;

        $res = (new OpenAiClient())->transcribe($filePath, ['language' => 'pt', 'timeout' => 60]);
        if (empty($res['success']) || trim((string) $res['text']) === '') return null;

        $text = trim((string) $res['text']);
        try {
            Database::getInstance()->update('whatsapp_messages', ['transcription' => $text], 'id = ?', [$messageId]);
        } catch (\Throwable $e) { /* silencioso */ }
        return $text;
    }

    /**
     * API: Listar respostas rápidas
     */
    public function quickReplies()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        $rows = Database::getInstance()->fetchAll("SELECT * FROM whatsapp_quick_replies ORDER BY shortcut ASC");
        foreach ($rows as &$r) {
            $r['attachment_url'] = !empty($r['attachment_path']) ? baseUrl($r['attachment_path']) : null;
        }
        unset($r);
        $this->json(['replies' => $rows]);
    }

    /**
     * API: Salvar (criar/editar) resposta rápida
     */
    public function saveQuickReply()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $id = $_POST['id'] ?? null;
        $shortcut = ltrim(trim($_POST['shortcut'] ?? ''), '/');
        $message = trim($_POST['message'] ?? '');

        // Normaliza o atalho: sem espaços, minúsculo
        $shortcut = strtolower(preg_replace('/\s+/', '', $shortcut));

        $db = Database::getInstance();
        $user = $this->currentUser();

        // Registro existente (para edição / substituição de anexo)
        $current = $id ? $db->fetch("SELECT * FROM whatsapp_quick_replies WHERE id = ?", [$id]) : null;

        // Processar upload de anexo (opcional)
        $attachment = null;
        if (!empty($_FILES['attachment']['name']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['attachment'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $uploadDir = PUBLIC_PATH . '/uploads/quick_replies';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $fileName = uniqid() . '_' . time() . ($ext ? '.' . $ext : '');
            $relPath = 'uploads/quick_replies/' . $fileName;
            if (!move_uploaded_file($file['tmp_name'], PUBLIC_PATH . '/' . $relPath)) {
                $this->json(['error' => 'Falha ao salvar o anexo.'], 500);
            }
            $attachment = [
                'attachment_path' => $relPath,
                'attachment_name' => $file['name'],
                'attachment_mime' => $file['type'],
            ];
        }

        // A mensagem só é obrigatória quando não há anexo (novo ou já existente)
        $hasAttachment = $attachment !== null || (!empty($current['attachment_path']) && empty($_POST['remove_attachment']));
        if ($shortcut === '' || ($message === '' && !$hasAttachment)) {
            $this->json(['error' => 'Informe o atalho e a mensagem ou um anexo.'], 400);
        }

        // Checar duplicidade de atalho (exceto o próprio na edição)
        $existing = $db->fetch("SELECT id FROM whatsapp_quick_replies WHERE shortcut = ?", [$shortcut]);
        if ($existing && (!$id || $existing['id'] != $id)) {
            $this->json(['error' => 'Já existe uma resposta com esse atalho.'], 400);
        }

        $data = ['shortcut' => $shortcut, 'message' => $message];

        if ($attachment) {
            // Substituindo: remove o anexo antigo do disco
            if (!empty($current['attachment_path'])) {
                @unlink(PUBLIC_PATH . '/' . $current['attachment_path']);
            }
            $data = array_merge($data, $attachment);
        } elseif (!empty($_POST['remove_attachment'])) {
            // Removendo anexo existente
            if (!empty($current['attachment_path'])) {
                @unlink(PUBLIC_PATH . '/' . $current['attachment_path']);
            }
            $data['attachment_path'] = null;
            $data['attachment_name'] = null;
            $data['attachment_mime'] = null;
        }

        if ($id) {
            $db->update('whatsapp_quick_replies', $data, 'id = ?', [$id]);
        } else {
            $data['created_by'] = $user['id'];
            $id = $db->insert('whatsapp_quick_replies', $data);
        }

        $this->json(['success' => true, 'id' => $id]);
    }

    /**
     * API: Excluir resposta rápida
     */
    public function deleteQuickReply($id = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $db = Database::getInstance();
        $row = $db->fetch("SELECT attachment_path FROM whatsapp_quick_replies WHERE id = ?", [$id]);
        if (!empty($row['attachment_path'])) {
            @unlink(PUBLIC_PATH . '/' . $row['attachment_path']);
        }
        $db->delete('whatsapp_quick_replies', 'id = ?', [$id]);
        $this->json(['success' => true]);
    }

    /**
     * API: Enviar uma resposta rápida com anexo (arquivo já armazenado no servidor).
     * A legenda opcional é enviada junto com o anexo.
     */
    public function sendQuickReply()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }
        @ignore_user_abort(true);
        @set_time_limit(120);

        $contactId = $_POST['contact_id'] ?? null;
        $replyId = $_POST['reply_id'] ?? null;
        $caption = trim($_POST['caption'] ?? '');

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        // Atribui o contato ao usuário atual se estiver sem dono
        $this->autoAssignContact($contact);

        // Resolve a instância de envio (contato pode estar sem instância vinculada)
        $sendInstanceId = $contact['instance_id'];
        if (empty($sendInstanceId)) {
            $fallback = $this->getUserInstance();
            if ($fallback) {
                $sendInstanceId = $fallback['id'];
                $clash = Database::getInstance()->fetch(
                    "SELECT id FROM whatsapp_contacts WHERE instance_id = ? AND remote_jid = ? AND id <> ?",
                    [$sendInstanceId, $contact['remote_jid'], $contactId]
                );
                if (!$clash) {
                    $this->contactModel->assignInstance($contactId, $sendInstanceId);
                }
            }
        }
        if (empty($sendInstanceId)) {
            $this->json(['error' => 'Nenhuma instância disponível para enviar. Conecte uma instância em /whatsapp.'], 400);
        }

        $reply = Database::getInstance()->fetch("SELECT * FROM whatsapp_quick_replies WHERE id = ?", [$replyId]);
        if (!$reply || empty($reply['attachment_path'])) {
            $this->json(['error' => 'Resposta rápida sem anexo'], 400);
        }

        $srcPath = PUBLIC_PATH . '/' . $reply['attachment_path'];
        if (!is_file($srcPath)) {
            $this->json(['error' => 'Arquivo do anexo não encontrado'], 404);
        }

        // Copiar para a pasta de mídia do WhatsApp (histórico de mensagens)
        $origName = $reply['attachment_name'] ?: basename($srcPath);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $mime = $reply['attachment_mime'] ?: 'application/octet-stream';

        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            $mediaType = 'image';
        } elseif (in_array($ext, ['mp4', 'avi', 'mov', '3gp'])) {
            $mediaType = 'video';
        } elseif (in_array($ext, ['mp3', 'ogg', 'oga', 'opus', 'wav', 'aac', 'm4a', 'webm'])) {
            $mediaType = 'audio';
        } else {
            $mediaType = 'document';
        }

        $fileName = uniqid() . '_' . time() . ($ext ? '.' . $ext : '');
        $uploadDir = PUBLIC_PATH . '/uploads/whatsapp_media/' . date('Y-m');
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $filePath = 'uploads/whatsapp_media/' . date('Y-m') . '/' . $fileName;
        @copy($srcPath, PUBLIC_PATH . '/' . $filePath);

        $publicUrl = baseUrl($filePath);
        $msgType = $mediaType;

        $tempMsgId = uniqid('sending_');
        try {
            $messageId = $this->messageModel->create([
                'instance_id' => $sendInstanceId,
                'contact_id' => $contactId,
                'remote_jid' => $contact['remote_jid'],
                'message_id' => $tempMsgId,
                'from_me' => 1,
                'message_type' => $msgType,
                'message_text' => $caption,
                'media_url' => $filePath,
                'media_mime_type' => $mime,
                'media_filename' => $origName,
                'sender_name' => $this->currentUser()['name'],
                'sent_by' => $this->currentUser()['id'] ?? null,
                'timestamp' => date('Y-m-d H:i:s'),
                'is_read' => 1,
            ]);
        } catch (\Throwable $e) {
            $this->json(['error' => 'Erro ao salvar: ' . $e->getMessage()], 500);
        }
        $this->setAckStatusSafe($messageId, 'pending');
        $this->contactModel->updateLastMessage($contactId, date('Y-m-d H:i:s'));

        $result = null;
        try {
            $api = EvolutionApi::fromInstance($sendInstanceId);
            if (!$api) $this->json(['error' => 'Instância não encontrada'], 400);

            if ($mediaType === 'audio') {
                $base64 = base64_encode(file_get_contents(PUBLIC_PATH . '/' . $filePath));
                $result = $api->sendAudio($contact['remote_jid'], "data:{$mime};base64,{$base64}");
            } else {
                $result = $api->sendMedia($contact['remote_jid'], $mediaType, $publicUrl, $caption, $origName);
                if (is_array($result) && isset($result['error']) && $result['error']) {
                    $base64 = base64_encode(file_get_contents(PUBLIC_PATH . '/' . $filePath));
                    $result = $api->sendMedia($contact['remote_jid'], $mediaType, "data:{$mime};base64,{$base64}", $caption, $origName);
                }
            }
        } catch (\Throwable $e) {
            $this->setAckStatusSafe($messageId, 'failed');
            $this->json(['error' => 'Erro ao enviar: ' . $e->getMessage()], 500);
        }

        if (is_array($result) && isset($result['error']) && $result['error']) {
            $this->setAckStatusSafe($messageId, 'failed');
            $detail = $result['message'] ?? 'erro na API';
            if (is_array($detail)) $detail = json_encode($detail, JSON_UNESCAPED_UNICODE);
            if (!empty($result['response'])) $detail .= ' | ' . mb_substr(json_encode($result['response'], JSON_UNESCAPED_UNICODE), 0, 400);
            $this->json(['error' => 'A mídia não pôde ser entregue: ' . $detail], 500);
        }

        $sentMsgId = (is_array($result) && !empty($result['key']['id'])) ? $result['key']['id'] : $tempMsgId;
        try {
            Database::getInstance()->update('whatsapp_messages', ['message_id' => $sentMsgId], 'id = ?', [$messageId]);
        } catch (\Throwable $e) { /* ignora */ }
        $this->setAckStatusSafe($messageId, 'sent');

        $this->json([
            'success' => true,
            'message' => [
                'id' => $messageId,
                'from_me' => 1,
                'message_type' => $msgType,
                'message_text' => $caption,
                'media_url' => $filePath,
                'media_filename' => $origName,
                'timestamp' => date('Y-m-d H:i:s'),
                'ack_status' => 'sent',
            ],
        ]);
    }

    /**
     * API: Status (ack) das mensagens enviadas de um contato — para atualizar os checks.
     */
    public function messageStatuses($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$contactId) $this->json(['error' => 'ID obrigatório'], 400);

        try {
            $rows = Database::getInstance()->fetchAll(
                "SELECT id, ack_status FROM whatsapp_messages
                 WHERE contact_id = ? AND from_me = 1
                 ORDER BY id DESC LIMIT 50",
                [$contactId]
            );
        } catch (Exception $e) {
            $rows = [];
        }
        $this->json(['statuses' => $rows]);
    }

    /**
     * API: Polling — novas mensagens
     */
    public function poll($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$contactId) $this->json(['error' => 'ID obrigatório'], 400);

        $afterId = $_GET['after_id'] ?? 0;
        $messages = $this->messageModel->getNewMessages($contactId, $afterId);

        // Menção chegou com o grupo aberto na tela: já foi vista, apaga o "@".
        foreach ($messages as $m) {
            if (!empty($m['mentions_me'])) {
                $this->contactModel->clearMentions($contactId);
                break;
            }
        }

        // Verificar mensagens deletadas recentemente neste contato
        $db = Database::getInstance();
        $deletedIds = $db->fetchAll(
            "SELECT id, message_id FROM whatsapp_messages WHERE contact_id = ? AND is_deleted = 1 ORDER BY id DESC LIMIT 20",
            [$contactId]
        );

        $this->json([
            'messages' => $messages,
            'deleted' => array_column($deletedIds, 'id'),
        ]);
    }

    /**
     * Atribui automaticamente o contato ao usuário atual quando ninguém está atribuído.
     * Chamado ao enviar mensagens (texto, mídia ou resposta rápida).
     */
    private function autoAssignContact($contact)
    {
        if (!empty($contact['assigned_to'])) return;
        $user = $this->currentUser();
        if (empty($user['id'])) return;
        try {
            $this->contactModel->assignTo($contact['id'], $user['id']);
        } catch (\Throwable $e) { /* ignora falha de atribuição */ }
    }

    /**
     * API: Enviar mensagem de texto
     */
    public function send()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $contactId = $_POST['contact_id'] ?? null;
        $text = trim($_POST['message'] ?? '');

        if (!$contactId || empty($text)) {
            $this->json(['error' => 'Contato e mensagem obrigatórios'], 400);
        }

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        // Atribui o contato ao usuário atual se estiver sem dono
        $this->autoAssignContact($contact);

        // Resolve a instância que vai enviar. O contato pertence à PLATAFORMA e pode
        // estar sem instância (instance_id NULL) — nesse caso, usamos a instância do
        // usuário/padrão e amarramos o contato a ela para os próximos envios.
        $sendInstanceId = $contact['instance_id'];
        if (empty($sendInstanceId)) {
            $fallback = $this->getUserInstance();
            if ($fallback) {
                $sendInstanceId = $fallback['id'];
                // Vincula o contato à instância usada (evita colidir com UNIQUE remote_jid)
                $clash = Database::getInstance()->fetch(
                    "SELECT id FROM whatsapp_contacts WHERE instance_id = ? AND remote_jid = ? AND id <> ?",
                    [$sendInstanceId, $contact['remote_jid'], $contactId]
                );
                if (!$clash) {
                    $this->contactModel->assignInstance($contactId, $sendInstanceId);
                }
            }
        }

        // Diagnóstico: instância usada para este envio
        $instRow = Database::getInstance()->fetch(
            "SELECT id, instance_name, connection_status, api_url FROM whatsapp_instances WHERE id = ?",
            [$sendInstanceId]
        );
        Logger::info('[Whatsapp/send] iniciando envio', [
            'contact_id' => $contactId,
            'remote_jid' => $contact['remote_jid'],
            'instance_id' => $sendInstanceId,
            'instance_name' => $instRow['instance_name'] ?? null,
            'connection_status' => $instRow['connection_status'] ?? null,
        ]);

        $api = $sendInstanceId ? EvolutionApi::fromInstance($sendInstanceId) : null;
        if (!$api) {
            Logger::error('[Whatsapp/send] instancia nao encontrada', ['instance_id' => $sendInstanceId]);
            $this->json(['error' => 'Nenhuma instância disponível para enviar. Conecte uma instância em /whatsapp.'], 400);
        }

        // Menções (@) só valem em grupo; o navegador manda os JIDs e o servidor
        // aceita apenas pessoas que aparecem no texto como "@<token>".
        $mentions = !empty($contact['is_group'])
            ? WhatsappMentionRules::sanitizeOutgoingMentions($text, $_POST['mentions'] ?? [])
            : [];

        // Enviar via Evolution API
        $result = $api->sendText($contact['remote_jid'], $text, $mentions);

        // Se a Evolution recusou o envio, gravamos a mensagem como FALHA (não some
        // mais da conversa) e retornamos um erro claro com o motivo real.
        if (!empty($result['error'])) {
            $motivo = $result['message'] ?? 'Erro desconhecido';
            $evoResp = $result['response'] ?? null;

            Logger::error('[Whatsapp/send] FALHA no envio (Evolution recusou)', [
                'contact_id' => $contactId,
                'remote_jid' => $contact['remote_jid'],
                'instance_id' => $sendInstanceId,
                'instance_name' => $instRow['instance_name'] ?? null,
                'http_code' => $result['http_code'] ?? null,
                'motivo' => $motivo,
                'evolution_response' => $evoResp,
            ]);

            // Registrar a mensagem como falha para o usuário ver que tentou enviar
            $failedId = null;
            try {
                $failedId = $this->messageModel->create([
                    'instance_id' => $sendInstanceId,
                    'contact_id' => $contactId,
                    'remote_jid' => $contact['remote_jid'],
                    'message_id' => uniqid('failed_'),
                    'from_me' => 1,
                    'message_type' => 'text',
                    'message_text' => $text,
                    'sender_name' => $this->currentUser()['name'],
                    'sent_by' => $this->currentUser()['id'] ?? null,
                    'timestamp' => date('Y-m-d H:i:s'),
                    'is_read' => 1,
                ]);
                $this->setAckStatusSafe($failedId, 'failed');
                $this->contactModel->updateLastMessage($contactId, date('Y-m-d H:i:s'));
            } catch (\Throwable $e) {
                Logger::error('[Whatsapp/send] falha ao registrar msg de erro', ['erro' => $e->getMessage()]);
            }

            // Mensagem amigável explicando a causa provável
            $friendly = $motivo;
            if (stripos($motivo, 'Connection Closed') !== false) {
                $friendly = 'A conexão do WhatsApp está instável (Connection Closed). Reinicie a instância em Conexões e tente novamente.';
            }

            $this->json([
                'error' => $friendly,
                'detail' => $motivo,
                'http_code' => $result['http_code'] ?? null,
                'message' => $failedId ? [
                    'id' => $failedId,
                    'from_me' => 1,
                    'message_type' => 'text',
                    'message_text' => $text,
                    'timestamp' => date('Y-m-d H:i:s'),
                    'ack_status' => 'failed',
                ] : null,
            ], 502);
        }

        // Salvar no banco
        $sentMsgId = $result['key']['id'] ?? uniqid('sent_');
        $messageId = $this->messageModel->create([
            'instance_id' => $sendInstanceId,
            'contact_id' => $contactId,
            'remote_jid' => $contact['remote_jid'],
            'message_id' => $sentMsgId,
            'from_me' => 1,
            'message_type' => 'text',
            'message_text' => $text,
            'sender_name' => $this->currentUser()['name'],
            'sent_by' => $this->currentUser()['id'] ?? null,
            'timestamp' => date('Y-m-d H:i:s'),
            'is_read' => 1,
        ]);
        $this->setAckStatusSafe($messageId, 'sent');

        // Atualizar última mensagem do contato
        $this->contactModel->updateLastMessage($contactId, date('Y-m-d H:i:s'));

        Logger::info('[Whatsapp/send] enviado com sucesso', [
            'contact_id' => $contactId,
            'message_id' => $sentMsgId,
            'instance_id' => $sendInstanceId,
            'mentions' => count($mentions),
        ]);

        $this->json([
            'success' => true,
            'message' => [
                'id' => $messageId,
                'from_me' => 1,
                'message_type' => 'text',
                'message_text' => $text,
                'timestamp' => date('Y-m-d H:i:s'),
                'ack_status' => 'sent',
            ],
        ]);
    }

    /**
     * API: Enviar mídia (upload)
     */
    public function sendMedia()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        // Garante que o envio conclua no servidor mesmo se o usuário sair da tela
        // (browser aborta a requisição, mas o PHP continua e marca a mensagem como enviada)
        @ignore_user_abort(true);
        @set_time_limit(120);

        $contactId = $_POST['contact_id'] ?? null;
        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        // Atribui o contato ao usuário atual se estiver sem dono
        $this->autoAssignContact($contact);

        // Resolve a instância de envio (contato pode estar sem instância vinculada)
        $sendInstanceId = $contact['instance_id'];
        if (empty($sendInstanceId)) {
            $fallback = $this->getUserInstance();
            if ($fallback) {
                $sendInstanceId = $fallback['id'];
                $clash = Database::getInstance()->fetch(
                    "SELECT id FROM whatsapp_contacts WHERE instance_id = ? AND remote_jid = ? AND id <> ?",
                    [$sendInstanceId, $contact['remote_jid'], $contactId]
                );
                if (!$clash) {
                    $this->contactModel->assignInstance($contactId, $sendInstanceId);
                }
            }
        }
        if (empty($sendInstanceId)) {
            $this->json(['error' => 'Nenhuma instância disponível para enviar. Conecte uma instância em /whatsapp.'], 400);
        }

        if (empty($_FILES['file']['name']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->json(['error' => 'Nenhum arquivo enviado'], 400);
        }

        $file = $_FILES['file'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        // Remove parâmetros do mime (ex.: "audio/webm;codecs=opus") — inválidos em data URL
        $mime = trim(explode(';', (string) $file['type'])[0]);

        // Determinar tipo de mídia
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            $mediaType = 'image';
        } elseif (in_array($ext, ['mp4', 'avi', 'mov', '3gp'])) {
            $mediaType = 'video';
        } elseif (in_array($ext, ['mp3', 'ogg', 'oga', 'opus', 'wav', 'aac', 'm4a', 'webm'])) {
            $mediaType = 'audio';
        } else {
            $mediaType = 'document';
        }

        // Salvar arquivo localmente
        $fileName = uniqid() . '_' . time() . '.' . $ext;
        $uploadDir = PUBLIC_PATH . '/uploads/whatsapp_media/' . date('Y-m');
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $filePath = 'uploads/whatsapp_media/' . date('Y-m') . '/' . $fileName;
        move_uploaded_file($file['tmp_name'], PUBLIC_PATH . '/' . $filePath);

        $caption = $_POST['caption'] ?? '';
        // Menções na legenda (só grupo; mesma validação do texto)
        $captionMentions = !empty($contact['is_group'])
            ? WhatsappMentionRules::sanitizeOutgoingMentions((string) $caption, $_POST['mentions'] ?? [])
            : [];
        $publicUrl = baseUrl($filePath);
        $msgType = $mediaType === 'image' ? 'image' : ($mediaType === 'video' ? 'video' : ($mediaType === 'audio' ? 'audio' : 'document'));

        // 1) Persistir a mensagem IMEDIATAMENTE (status 'pending'), para que ela
        //    permaneça na conversa mesmo se o usuário sair da tela durante o envio.
        $tempMsgId = uniqid('sending_');
        try {
            $messageId = $this->messageModel->create([
                'instance_id' => $sendInstanceId,
                'contact_id' => $contactId,
                'remote_jid' => $contact['remote_jid'],
                'message_id' => $tempMsgId,
                'from_me' => 1,
                'message_type' => $msgType,
                'message_text' => $caption,
                'media_url' => $filePath,
                'media_mime_type' => $mime,
                'media_filename' => $file['name'],
                'sender_name' => $this->currentUser()['name'],
                'sent_by' => $this->currentUser()['id'] ?? null,
                'timestamp' => date('Y-m-d H:i:s'),
                'is_read' => 1,
            ]);
        } catch (\Throwable $e) {
            @file_put_contents(PUBLIC_PATH . '/uploads/sendmedia_error.log', '[' . date('Y-m-d H:i:s') . '] DB ERROR: ' . $e->getMessage() . "\n", FILE_APPEND);
            $this->json(['error' => 'Erro ao salvar: ' . $e->getMessage()], 500);
        }
        $this->setAckStatusSafe($messageId, 'pending');
        $this->contactModel->updateLastMessage($contactId, date('Y-m-d H:i:s'));

        // 2) Enviar via Evolution API
        $result = null;
        try {
            $api = EvolutionApi::fromInstance($sendInstanceId);
            if (!$api) {
                $this->json(['error' => 'Instância não encontrada'], 400);
            }

            if ($mediaType === 'audio') {
                $base64 = base64_encode(file_get_contents(PUBLIC_PATH . '/' . $filePath));
                $result = $api->sendAudio($contact['remote_jid'], $base64, $publicUrl);
            } else {
                $result = $api->sendMedia($contact['remote_jid'], $mediaType, $publicUrl, $caption, $file['name'], $captionMentions);
                if (is_array($result) && isset($result['error']) && $result['error']) {
                    @file_put_contents(PUBLIC_PATH . '/uploads/sendmedia_error.log', '[' . date('Y-m-d H:i:s') . '] URL FAIL, tentando base64: ' . json_encode($result) . "\n", FILE_APPEND);
                    $base64 = base64_encode(file_get_contents(PUBLIC_PATH . '/' . $filePath));
                    $result = $api->sendMedia($contact['remote_jid'], $mediaType, "data:{$mime};base64,{$base64}", $caption, $file['name'], $captionMentions);
                }
            }
        } catch (\Throwable $e) {
            @file_put_contents(PUBLIC_PATH . '/uploads/sendmedia_error.log', '[' . date('Y-m-d H:i:s') . '] EXCEPTION: ' . $e->getMessage() . "\n", FILE_APPEND);
            $this->setAckStatusSafe($messageId, 'failed');
            $this->json(['error' => 'Erro ao enviar: ' . $e->getMessage()], 500);
        }

        // 3) Atualizar o status conforme o resultado
        if (is_array($result) && isset($result['error']) && $result['error']) {
            @file_put_contents(PUBLIC_PATH . '/uploads/sendmedia_error.log', '[' . date('Y-m-d H:i:s') . '] API ERROR: ' . json_encode($result) . "\n", FILE_APPEND);
            $this->setAckStatusSafe($messageId, 'failed');
            $this->json(['error' => 'A mídia não pôde ser entregue: ' . ($result['message'] ?? 'erro na API')], 500);
        }

        // Sucesso: atualiza o message_id real e marca como enviada
        $sentMsgId = (is_array($result) && !empty($result['key']['id'])) ? $result['key']['id'] : $tempMsgId;
        try {
            Database::getInstance()->update('whatsapp_messages', ['message_id' => $sentMsgId], 'id = ?', [$messageId]);
        } catch (\Throwable $e) { /* ignora */ }
        $this->setAckStatusSafe($messageId, 'sent');

        $this->json([
            'success' => true,
            'message' => [
                'id' => $messageId,
                'from_me' => 1,
                'message_type' => $msgType,
                'message_text' => $caption,
                'media_url' => $filePath,
                'media_filename' => $file['name'],
                'timestamp' => date('Y-m-d H:i:s'),
                'ack_status' => 'sent',
            ],
        ]);
    }

    /**
     * API: Detalhes do contato
     */
    public function contactDetail($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$contactId) $this->json(['error' => 'ID obrigatório'], 400);

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        // Backfill da foto de perfil — só se estiver vazia (não tentar renovar URLs existentes)
        if (empty($contact['profile_picture_url'])) {
            $db = Database::getInstance();
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$contact['instance_id']]);
            $numberForPic = !empty($contact['is_group']) ? $contact['remote_jid'] : ($contact['phone'] ?: $contact['remote_jid']);
            if ($instance) {
                $picUrl = $this->fetchProfilePicUrl($instance, $numberForPic);
                if (!empty($picUrl)) {
                    $db->update('whatsapp_contacts', ['profile_picture_url' => $picUrl], 'id = ?', [$contactId]);
                    $contact['profile_picture_url'] = $picUrl;
                }
            }
        }

        $labels = $this->contactModel->getLabels($contactId);
        $contact['labels'] = $labels;

        $this->json($contact);
    }

    /**
     * API: Renovar foto de perfil de um contato (quando URL expirou)
     */
    public function refreshPhoto($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$contactId) $this->json(['error' => 'ID obrigatório'], 400);

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$contact['instance_id']]);
        if (!$instance) $this->json(['url' => null]);

        $numberForPic = !empty($contact['is_group']) ? $contact['remote_jid'] : ($contact['phone'] ?: $contact['remote_jid']);
        $picUrl = $this->fetchProfilePicUrl($instance, $numberForPic);

        if (!empty($picUrl)) {
            $db->update('whatsapp_contacts', ['profile_picture_url' => $picUrl], 'id = ?', [$contactId]);
            $this->json(['url' => $picUrl]);
        } else {
            // Não conseguiu renovar — manter a URL existente (não apagar)
            $this->json(['url' => $contact['profile_picture_url'] ?? null]);
        }
    }

    /**
     * API: Atualizar contato (notas, atribuição)
     */
    public function updateContact($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$contactId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        $user = $this->currentUser();
        $data = [];
        if (isset($_POST['contact_name'])) $data['contact_name'] = trim($_POST['contact_name']);
        if (isset($_POST['internal_notes'])) $data['internal_notes'] = trim($_POST['internal_notes']);
        if (isset($_POST['assigned_to'])) {
            // Não-admins só podem atribuir a si mesmos
            if ($user['role'] !== 'super_admin') {
                $data['assigned_to'] = $user['id'];
            } else {
                $data['assigned_to'] = $_POST['assigned_to'] ?: null;
            }
        }
        if (isset($_POST['service_status'])) $data['service_status'] = $_POST['service_status'] ?: 'novo';

        if (!empty($data)) {
            $db = Database::getInstance();
            $db->update('whatsapp_contacts', $data, 'id = ?', [$contactId]);

            // Se o nome do contato mudou, atualizar o título dos cards do CRM vinculados
            if (isset($data['contact_name']) && $data['contact_name'] !== '') {
                $db->update('crm_cards', ['title' => $data['contact_name']], 'contact_id = ?', [$contactId]);
            }
        }

        $this->json(['success' => true]);
    }

    /**
     * API: Adicionar/remover etiqueta de um contato
     */
    public function toggleLabel()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $contactId = $_POST['contact_id'] ?? null;
        $labelId = $_POST['label_id'] ?? null;
        $action = $_POST['action'] ?? 'add'; // add ou remove

        if (!$contactId || !$labelId) {
            $this->json(['error' => 'Contato e etiqueta obrigatórios'], 400);
        }

        if ($action === 'remove') {
            $this->contactModel->removeLabel($contactId, $labelId);
        } else {
            $this->contactModel->addLabel($contactId, $labelId);

            // Marcar manualmente com a etiqueta "sem interesse" leva o lead para a
            // coluna "Sem Interesse" do board de prospecção e marca o desfecho como
            // perdido — mesmo efeito da recusa detectada pela sequência.
            try {
                $label = Database::getInstance()->fetch(
                    "SELECT name FROM whatsapp_labels WHERE id = ?",
                    [$labelId]
                );
                if ($label && CrmRules::isNotInterestedColumn($label['name'])) {
                    (new CrmBoard())->markOutcomeByContact($contactId, CrmRules::COLUMN_NOT_INTERESTED, 'lost');
                }
            } catch (\Throwable $e) {
                Logger::error('toggleLabel sem interesse', ['contact' => $contactId, 'label' => $labelId, 'error' => $e->getMessage()]);
            }
        }

        $this->json(['success' => true]);
    }

    /**
     * API: Criar nova etiqueta
     */
    public function createLabel()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $name = trim($_POST['name'] ?? '');
        $color = $_POST['color'] ?? '#6c757d';

        if (empty($name)) $this->json(['error' => 'Nome obrigatório'], 400);

        $user = $this->currentUser();
        $id = $this->contactModel->createLabel($name, $color, $user['id']);

        $this->json(['success' => true, 'label' => ['id' => $id, 'name' => $name, 'color' => $color]]);
    }

    // =========================================
    // INSTÂNCIA — GERENCIAMENTO
    // =========================================

    /**
     * API: Criar nova instância
     */
    public function createInstance()
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $instanceName = trim($_POST['instance_name'] ?? '');
        $displayName = trim($_POST['display_name'] ?? '');
        $apiUrl = trim($_POST['api_url'] ?? '');
        $apiKey = trim($_POST['api_key'] ?? '');

        if (empty($instanceName) || empty($apiUrl) || empty($apiKey)) {
            $this->json(['error' => 'Nome, URL e API Key são obrigatórios'], 400);
        }

        $user = $this->currentUser();

        // Criar na Evolution API
        $api = new EvolutionApi($apiUrl, $apiKey, $instanceName);
        $webhookUrl = baseUrl('whatsapp/webhook');
        $result = $api->createInstance($instanceName, $webhookUrl);

        if (isset($result['error']) && $result['error']) {
            $this->json(['error' => 'Erro na Evolution API: ' . ($result['message'] ?? 'Desconhecido')], 500);
        }

        // Salvar no banco
        $db = Database::getInstance();
        $id = $db->insert('whatsapp_instances', [
            'instance_name' => $instanceName,
            'display_name' => $displayName ?: $instanceName,
            'api_url' => $apiUrl,
            'api_key' => $apiKey,
            'user_id' => !empty($_POST['user_id']) ? intval($_POST['user_id']) : $user['id'],
            'connection_status' => 'close',
            'is_default' => 0,
        ]);

        $this->json(['success' => true, 'instance_id' => $id, 'result' => $result]);
    }

    /**
     * API: Conectar instância (gerar QR Code)
     */
    public function connect($instanceId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$instanceId) $this->json(['error' => 'ID obrigatório'], 400);

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        if (!$instance) $this->json(['error' => 'Instância não encontrada'], 404);

        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);

        // 1) Verifica o estado atual. Se já está conectada, a Evolution NÃO gera QR
        //    (por isso aparecia "QR Code não disponível"). Avisamos o front.
        $stateResult = $api->connectionState();
        $state = $stateResult['instance']['state'] ?? $stateResult['state'] ?? 'close';
        if (in_array($state, ['open', 'connected'], true)) {
            $db->update('whatsapp_instances', ['connection_status' => $state], 'id = ?', [$instanceId]);
            $this->json([
                'already_connected' => true,
                'state' => $state,
                'message' => 'A instância já está conectada. Desconecte antes de gerar um novo QR Code.',
            ]);
        }

        // 2) Instância fechada: pede o QR. Em algumas versões da Evolution o QR
        //    demora 1-2s para ficar pronto, então tentamos algumas vezes.
        $result = $api->connectInstance();
        $attempts = 0;
        while ($attempts < 3
            && empty($result['base64']) && empty($result['code']) && empty($result['pairingCode'])) {
            usleep(1200000); // 1,2s
            $result = $api->connectInstance();
            $attempts++;
        }

        // Atualizar status
        $db->update('whatsapp_instances', ['connection_status' => 'connecting'], 'id = ?', [$instanceId]);

        // Log de diagnóstico caso o QR ainda não venha (ajuda a ver o formato da resposta)
        if (empty($result['base64']) && empty($result['code']) && empty($result['pairingCode'])) {
            Logger::warning('[Whatsapp] connect sem QR', [
                'instance_id' => $instanceId,
                'state' => $state,
                'keys' => is_array($result) ? array_keys($result) : gettype($result),
            ]);
        }

        $this->json($result);
    }

    /**
     * DIAGNÓSTICO: compara o que está no banco com o estado real na Evolution.
     * Mostra, para cada instância: nome, api_url, status salvo, status ao vivo
     * (connectionState) e a lista de instâncias que a Evolution realmente conhece
     * (fetchInstances). Ajuda a detectar instância antiga/renomeada ou credenciais
     * apontando para conexão errada.
     *
     * Acesse: /whatsapp/diag
     */
    public function diag()
    {
        $this->requireRole(['super_admin']);
        $db = Database::getInstance();

        $rows = $db->fetchAll("SELECT * FROM whatsapp_instances ORDER BY id ASC");
        $out = [];

        foreach ($rows as $inst) {
            $api = new EvolutionApi($inst['api_url'], $inst['api_key'], $inst['instance_name']);

            // Estado ao vivo desta instância
            $stateRes = $api->connectionState();
            $liveState = $stateRes['instance']['state'] ?? $stateRes['state'] ?? ($stateRes['error'] ?? 'desconhecido');

            // O que a Evolution conhece nesse servidor (nomes reais das instâncias)
            $fetch = $api->fetchInstances();
            $knownNames = [];
            if (is_array($fetch)) {
                foreach ($fetch as $f) {
                    $name = $f['instance']['instanceName'] ?? $f['name'] ?? $f['instanceName'] ?? null;
                    $st = $f['instance']['state'] ?? $f['connectionStatus'] ?? $f['status'] ?? null;
                    if ($name) $knownNames[] = $name . ($st ? " ({$st})" : '');
                }
            }

            $out[] = [
                'id' => $inst['id'],
                'display_name' => $inst['display_name'],
                'instance_name' => $inst['instance_name'],
                'api_url' => $inst['api_url'],
                'is_default' => (int)$inst['is_default'],
                'user_id' => $inst['user_id'],
                'status_no_banco' => $inst['connection_status'],
                'status_ao_vivo' => $liveState,
                'instancias_conhecidas_pela_evolution' => $knownNames,
                'nome_bate_com_evolution' => in_array($inst['instance_name'], array_map(function ($n) {
                    return trim(preg_replace('/\(.*\)$/', '', $n));
                }, $knownNames), true),
            ];
        }

        // Quais contatos apontam para cada instância (pra ver se o chat usa a instância certa)
        $contatosPorInstancia = $db->fetchAll(
            "SELECT instance_id, COUNT(*) as total FROM whatsapp_contacts GROUP BY instance_id"
        );

        $this->json([
            'instancias' => $out,
            'contatos_por_instancia' => $contatosPorInstancia,
            'dica' => 'Se status_ao_vivo=open mas o envio falha com Connection Closed, o socket do Baileys esta travado no servidor da Evolution. Se nome_bate_com_evolution=false, o banco aponta para uma instancia que nao existe mais.',
        ]);
    }

    /**
     * DIAGNÓSTICO: envia uma mensagem de teste por uma instância específica.
     * Serve para confirmar qual instância realmente consegue enviar.
     *
     * Uso: /whatsapp/testSend/4/5517991253062
     *   (instância 4, número com DDI/DDD)
     */
    public function testSend($instanceId = null, $phone = null)
    {
        $this->requireRole(['super_admin']);
        if (!$instanceId || !$phone) {
            $this->json(['error' => 'Uso: /whatsapp/testSend/{instanceId}/{telefone}'], 400);
        }

        $db = Database::getInstance();
        $inst = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        if (!$inst) $this->json(['error' => 'Instância não encontrada'], 404);

        $api = new EvolutionApi($inst['api_url'], $inst['api_key'], $inst['instance_name']);
        $msg = 'Teste de envio ' . date('H:i:s') . ' via ' . $inst['instance_name'];
        $result = $api->sendText($phone, $msg);

        $ok = empty($result['error']) && !empty($result['key']);
        Logger::info('[Whatsapp/testSend] resultado', [
            'instance_id' => $instanceId,
            'instance_name' => $inst['instance_name'],
            'phone' => $phone,
            'ok' => $ok,
            'result' => $result,
        ]);

        $this->json([
            'enviado' => $ok,
            'instance_name' => $inst['instance_name'],
            'phone' => $phone,
            'resposta_evolution' => $result,
        ]);
    }

    /**
     * MIGRAÇÃO: move contatos e mensagens de uma instância antiga para outra
     * (ex.: da instância travada para a conexão nova). Reaponta o vínculo para
     * que o chat passe a enviar pela instância que realmente conecta.
     *
     * Uso: /whatsapp/migrateInstance/{origem}/{destino}
     *   ex.: /whatsapp/migrateInstance/3/4   (move da 3 para a 4)
     *
     * Idempotente e seguro: só altera o instance_id dos registros.
     */
    public function migrateInstance($fromId = null, $toId = null)
    {
        $this->requireRole(['super_admin']);
        if (!$fromId || !$toId || $fromId == $toId) {
            $this->json(['error' => 'Uso: /whatsapp/migrateInstance/{origem}/{destino} (ids diferentes)'], 400);
        }

        $db = Database::getInstance();
        $from = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$fromId]);
        $to = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$toId]);
        if (!$from || !$to) $this->json(['error' => 'Instância de origem ou destino não encontrada'], 404);

        $res = $this->migrateInstanceData($fromId, $toId);

        $this->json([
            'success' => true,
            'de' => $from['instance_name'],
            'para' => $to['instance_name'],
            'contatos_movidos' => $res['moved_contacts'],
            'contatos_remapeados_por_duplicata' => $res['remapped'],
            'mensagens_movidas' => $res['moved_messages'],
        ]);
    }

    /**
     * Move contatos e mensagens de uma instância para outra, tratando duplicatas
     * de remote_jid no destino. Reutilizado por migrateInstance() e deleteInstance().
     *
     * @return array ['moved_contacts'=>int, 'remapped'=>int, 'moved_messages'=>int]
     */
    private function migrateInstanceData($fromId, $toId)
    {
        $db = Database::getInstance();

        // Evita colisão do UNIQUE (instance_id, remote_jid): se um mesmo remote_jid
        // já existir no destino, o contato da origem é fundido no do destino.
        $dupContacts = $db->fetchAll(
            "SELECT o.id AS old_id, n.id AS new_id, o.remote_jid
             FROM whatsapp_contacts o
             JOIN whatsapp_contacts n ON n.remote_jid = o.remote_jid AND n.instance_id = ?
             WHERE o.instance_id = ?",
            [$toId, $fromId]
        );
        $remapped = 0;
        foreach ($dupContacts as $d) {
            $db->query("UPDATE whatsapp_messages SET contact_id = ?, instance_id = ? WHERE contact_id = ?",
                [$d['new_id'], $toId, $d['old_id']]);
            $db->query("DELETE FROM whatsapp_contacts WHERE id = ?", [$d['old_id']]);
            $remapped++;
        }

        $movedContacts = $db->query("UPDATE whatsapp_contacts SET instance_id = ? WHERE instance_id = ?",
            [$toId, $fromId])->rowCount();
        $movedMessages = $db->query("UPDATE whatsapp_messages SET instance_id = ? WHERE instance_id = ?",
            [$toId, $fromId])->rowCount();

        Logger::info('[Whatsapp/migrateInstanceData] concluida', [
            'from' => $fromId, 'to' => $toId,
            'contatos_movidos' => $movedContacts,
            'contatos_remapeados' => $remapped,
            'mensagens_movidas' => $movedMessages,
        ]);

        return [
            'moved_contacts' => $movedContacts,
            'remapped' => $remapped,
            'moved_messages' => $movedMessages,
        ];
    }

    /**
     * API: Reatribui os contatos/conversas SEM instância (instance_id NULL) ou de
     * uma instância específica para outra instância. Usado para "adotar" as
     * conversas órfãs após excluir uma instância.
     *
     * Uso: /whatsapp/adoptContacts/{destino}            (adota os órfãos)
     *      /whatsapp/adoptContacts/{destino}/{origem}   (move de uma instância)
     */
    public function adoptContacts($toId = null, $fromId = null)
    {
        $this->requireRole(['super_admin']);
        if (!$toId) $this->json(['error' => 'Instância de destino obrigatória'], 400);

        $db = Database::getInstance();
        $to = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$toId]);
        if (!$to) $this->json(['error' => 'Instância de destino não encontrada'], 404);

        if ($fromId) {
            $res = $this->migrateInstanceData($fromId, $toId);
            $this->json(['success' => true] + $res);
        }

        // Adota os contatos/mensagens órfãos (instance_id NULL), tratando duplicatas.
        $dupContacts = $db->fetchAll(
            "SELECT o.id AS old_id, n.id AS new_id
             FROM whatsapp_contacts o
             JOIN whatsapp_contacts n ON n.remote_jid = o.remote_jid AND n.instance_id = ?
             WHERE o.instance_id IS NULL",
            [$toId]
        );
        $remapped = 0;
        foreach ($dupContacts as $d) {
            $db->query("UPDATE whatsapp_messages SET contact_id = ?, instance_id = ? WHERE contact_id = ?",
                [$d['new_id'], $toId, $d['old_id']]);
            $db->query("DELETE FROM whatsapp_contacts WHERE id = ?", [$d['old_id']]);
            $remapped++;
        }
        $movedContacts = $db->query("UPDATE whatsapp_contacts SET instance_id = ? WHERE instance_id IS NULL",
            [$toId])->rowCount();
        $movedMessages = $db->query("UPDATE whatsapp_messages SET instance_id = ? WHERE instance_id IS NULL",
            [$toId])->rowCount();

        $this->json([
            'success' => true,
            'adotados_para' => $to['instance_name'],
            'contatos_movidos' => $movedContacts,
            'contatos_remapeados_por_duplicata' => $remapped,
            'mensagens_movidas' => $movedMessages,
        ]);
    }

    /**
     * API: Verificar status da conexão
     */
    public function status($instanceId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$instanceId) $this->json(['error' => 'ID obrigatório'], 400);

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        if (!$instance) $this->json(['error' => 'Instância não encontrada'], 404);

        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
        $result = $api->connectionState();

        // Atualizar status no banco
        $state = $result['instance']['state'] ?? $result['state'] ?? 'close';
        $db->update('whatsapp_instances', ['connection_status' => $state], 'id = ?', [$instanceId]);

        $this->json(['state' => $state, 'result' => $result]);
    }

    /**
     * API: Reiniciar a instância para renovar o socket travado do Baileys.
     *
     * Usado pelo botão de refresh (setas) na tela de conexões. Quando o painel
     * mostra "Conectado" mas o envio falha com "Connection Closed", o socket do
     * WhatsApp está travado sem a sessão real ter caído. O restart recria o
     * socket sem exigir novo QR Code (a sessão continua válida).
     */
    public function restart($instanceId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$instanceId) $this->json(['error' => 'ID obrigatório'], 400);

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        if (!$instance) $this->json(['error' => 'Instância não encontrada'], 404);

        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);

        // 1) Reinicia a instância (renova o socket do Baileys)
        $restart = $api->restartInstance();

        // 2) Dá um pequeno tempo para o socket subir e consulta o estado real
        usleep(1500000); // 1,5s
        $stateResult = $api->connectionState();
        $state = $stateResult['instance']['state'] ?? $stateResult['state'] ?? 'connecting';

        $db->update('whatsapp_instances', ['connection_status' => $state], 'id = ?', [$instanceId]);

        $connected = in_array($state, ['open', 'connected'], true);
        $this->json([
            'success' => empty($restart['error']),
            'state' => $state,
            'connected' => $connected,
            'restart' => $restart,
        ]);
    }

    /**
     * API: Desconectar instância
     */
    public function disconnect($instanceId = null)
    {
        $this->requireRole(['super_admin']);
        if (!$instanceId) $this->json(['error' => 'ID obrigatório'], 400);

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        if (!$instance) $this->json(['error' => 'Instância não encontrada'], 404);

        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);

        // A Evolution frequentemente aceita o logout (retorna sucesso) mas o socket
        // do Baileys se reconecta com as credenciais salvas, mantendo state=open.
        // Fazemos até 3 ciclos de logout + espera, confirmando o estado real, para
        // encerrar a sessão de fato antes de liberar um novo QR Code.
        $state = 'open';
        for ($i = 0; $i < 3; $i++) {
            $api->logoutInstance();
            usleep(1500000); // 1,5s para a Evolution processar
            $stateResult = $api->connectionState();
            $state = $stateResult['instance']['state'] ?? $stateResult['state'] ?? 'close';
            if (!in_array($state, ['open', 'connected'], true)) {
                break; // sessão encerrada
            }
        }

        $db->update('whatsapp_instances', ['connection_status' => $state], 'id = ?', [$instanceId]);

        $reallyClosed = !in_array($state, ['open', 'connected'], true);
        if (!$reallyClosed) {
            Logger::warning('[Whatsapp] logout nao encerrou a sessao apos retries', [
                'instance_id' => $instanceId,
                'state' => $state,
            ]);
        }

        $this->json([
            'success' => $reallyClosed,
            'state' => $state,
            'message' => $reallyClosed
                ? 'Instância desconectada.'
                : 'A Evolution mantém a sessão ativa mesmo após o logout. Isso costuma ser socket travado: use o botão de reiniciar (setas) para renovar a conexão sem precisar de QR Code.',
        ]);
    }

    /**
     * API: Definir instância como padrão
     */
    public function setDefault($instanceId = null)
    {
        $this->requireRole(['super_admin']);
        if (!$instanceId) $this->json(['error' => 'ID obrigatório'], 400);

        $db = Database::getInstance();
        $db->query("UPDATE whatsapp_instances SET is_default = 0");
        $db->update('whatsapp_instances', ['is_default' => 1], 'id = ?', [$instanceId]);

        $this->json(['success' => true]);
    }

    /**
     * API: Deletar instância
     */
    public function deleteInstance($instanceId = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$instanceId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        if (!$instance) $this->json(['error' => 'Instância não encontrada'], 404);

        // Opcional: reatribuir os contatos/mensagens a outra instância antes de excluir.
        // Ex.: POST reassign_to=4 move tudo para a instância 4. Sem esse parâmetro,
        // o vínculo vira NULL (contatos e conversas ficam preservados na plataforma).
        $reassignTo = !empty($_POST['reassign_to']) ? intval($_POST['reassign_to']) : null;
        $reassigned = null;
        if ($reassignTo && $reassignTo != $instanceId) {
            $target = $db->fetch("SELECT id FROM whatsapp_instances WHERE id = ?", [$reassignTo]);
            if ($target) {
                // Reaproveita a migração (trata duplicatas de remote_jid no destino)
                $this->migrateInstanceData($instanceId, $reassignTo);
                $reassigned = $reassignTo;
            }
        }

        // Deletar na Evolution API
        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
        $api->deleteInstance();

        // Deletar do banco. A FK agora é ON DELETE SET NULL, então contatos e
        // mensagens NÃO são apagados: apenas ficam sem instância (instance_id = NULL)
        // e podem ser reatribuídos a outra instância depois.
        $db->delete('whatsapp_instances', 'id = ?', [$instanceId]);

        Logger::info('[Whatsapp/deleteInstance] instancia removida', [
            'instance_id' => $instanceId,
            'instance_name' => $instance['instance_name'],
            'reatribuido_para' => $reassigned,
        ]);

        $this->json([
            'success' => true,
            'preserved_contacts' => true,
            'reassigned_to' => $reassigned,
            'message' => $reassigned
                ? 'Instância excluída. Contatos e conversas foram reatribuídos.'
                : 'Instância excluída. Contatos e conversas foram preservados (sem instância). Reatribua a outra instância quando quiser.',
        ]);
    }

    /**
     * API: Atualizar instância (display_name, api_url, api_key, user_id)
     */
    public function updateInstance($instanceId = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$instanceId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        if (!$instance) $this->json(['error' => 'Instância não encontrada'], 404);

        $data = [];
        if (isset($_POST['display_name'])) $data['display_name'] = trim($_POST['display_name']);
        if (isset($_POST['api_url'])) $data['api_url'] = trim($_POST['api_url']);
        if (isset($_POST['api_key'])) $data['api_key'] = trim($_POST['api_key']);
        if (isset($_POST['user_id'])) $data['user_id'] = $_POST['user_id'] ?: null;

        if (empty($data)) {
            $this->json(['error' => 'Nada para atualizar'], 400);
        }

        $db->update('whatsapp_instances', $data, 'id = ?', [$instanceId]);
        $this->json(['success' => true]);
    }

    // =========================================
    // WEBHOOK — Recebe mensagens da Evolution API
    // =========================================

    /**
     * Webhook público para receber eventos da Evolution API
     */
    public function webhook()
    {
        // Webhook não requer login — é chamado pela Evolution API
        $payload = json_decode(file_get_contents('php://input'), true);

        if (!$payload) {
            http_response_code(200);
            echo json_encode(['status' => 'ok']);
            exit;
        }

        // Detectar tipo de evento
        $event = $payload['event'] ?? '';

        // Normalizar nome do evento
        $event = str_replace('_', '.', strtolower($event));
        if ($event === 'messages.upsert' || $event === 'messages_upsert') {
            $event = 'messages.upsert';
        }

        switch ($event) {
            case 'messages.upsert':
                $this->handleMessageUpsert($payload);
                break;
            case 'messages.update':
                $this->handleMessageUpdate($payload);
                break;
            case 'messages.delete':
                $this->handleMessageDelete($payload);
                break;
            case 'connection.update':
                $this->handleConnectionUpdate($payload);
                break;
            case 'qrcode.updated':
                $this->handleQrCodeUpdate($payload);
                break;
            case 'groups.update':
                $this->handleGroupUpdate($payload);
                break;
        }

        http_response_code(200);
        echo json_encode(['status' => 'ok']);
        exit;
    }

    /**
     * Processa mensagem recebida via webhook
     */
    private function handleMessageUpsert($payload)
    {
        $instanceName = $payload['instance'] ?? $payload['instanceName'] ?? '';

        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE instance_name = ?", [$instanceName]);
        if (!$instance) return;

        // Detectar formato do payload (V1/V2)
        $messages = [];
        if (isset($payload['data']['messages'])) {
            $messages = $payload['data']['messages'];
        } elseif (isset($payload['data'][0])) {
            $messages = $payload['data'];
        } elseif (isset($payload['data']['key'])) {
            $messages = [$payload['data']];
        }

        foreach ($messages as $msg) {
            $this->processMessage($instance, $msg);
        }
    }

    /**
     * Processa uma mensagem individual
     */
    private function processMessage($instance, $msg)
    {
        $key = $msg['key'] ?? [];
        $remoteJid = $key['remoteJid'] ?? '';
        $fromMe = $key['fromMe'] ?? false;
        $messageId = $key['id'] ?? '';

        if (empty($remoteJid) || empty($messageId)) return;

        // Ignorar mensagens de status/broadcast
        if (strpos($remoteJid, 'status@') !== false || strpos($remoteJid, 'broadcast') !== false) return;

        // Mensagens fromMe (enviadas por mim) TAMBÉM são processadas: assim as que
        // eu envio pelo celular/WhatsApp Web (fora do sistema) aparecem no chat.
        // Não há duplicação: o envio pelo painel já grava a mensagem com o mesmo
        // message_id que a Evolution devolve, e WhatsappMessage::create() deduplica
        // por (instance_id, message_id). Portanto, uma fromMe do webhook cujo id já
        // exista é ignorada pelo model; uma fromMe nova (enviada por fora) é salva.

        // Detectar tipo e texto da mensagem
        $message = $msg['message'] ?? [];
        $msgType = 'text';
        $msgText = '';
        $mediaUrl = null;
        $mediaMime = null;
        $mediaFilename = null;

        if (isset($message['conversation'])) {
            $msgText = $message['conversation'];
        } elseif (isset($message['extendedTextMessage']['text'])) {
            $msgText = $message['extendedTextMessage']['text'];
        } elseif (isset($message['imageMessage'])) {
            $msgType = 'image';
            $msgText = $message['imageMessage']['caption'] ?? '';
            $mediaMime = $message['imageMessage']['mimetype'] ?? 'image/jpeg';
        } elseif (isset($message['audioMessage'])) {
            $msgType = 'audio';
            $mediaMime = $message['audioMessage']['mimetype'] ?? 'audio/ogg';
        } elseif (isset($message['videoMessage'])) {
            $msgType = 'video';
            $msgText = $message['videoMessage']['caption'] ?? '';
            $mediaMime = $message['videoMessage']['mimetype'] ?? 'video/mp4';
        } elseif (isset($message['documentMessage'])) {
            $msgType = 'document';
            $mediaFilename = $message['documentMessage']['fileName'] ?? 'document';
            $mediaMime = $message['documentMessage']['mimetype'] ?? 'application/octet-stream';
        } elseif (isset($message['stickerMessage'])) {
            $msgType = 'sticker';
            $mediaMime = $message['stickerMessage']['mimetype'] ?? 'image/webp';
        } elseif (isset($message['locationMessage'])) {
            // Localização: guarda um rótulo + coordenadas legíveis (antes virava texto vazio).
            $msgType = 'location';
            $loc = $message['locationMessage'];
            $lat = $loc['degreesLatitude'] ?? null;
            $lng = $loc['degreesLongitude'] ?? null;
            $name = trim((string)($loc['name'] ?? ''));
            $coords = ($lat !== null && $lng !== null) ? " ({$lat}, {$lng})" : '';
            $msgText = '📍 Localização' . ($name !== '' ? ': ' . $name : '') . $coords;
        } elseif (isset($message['contactMessage']) || isset($message['contactsArrayMessage'])) {
            // Contato(s) compartilhado(s).
            $msgType = 'contact';
            $cm = $message['contactMessage'] ?? null;
            $displayName = $cm['displayName'] ?? null;
            if (!$displayName && isset($message['contactsArrayMessage']['contacts'][0]['displayName'])) {
                $displayName = $message['contactsArrayMessage']['contacts'][0]['displayName'];
            }
            $msgText = '👤 Contato' . ($displayName ? ': ' . $displayName : '');
        } elseif (isset($message['pollCreationMessage']) || isset($message['pollCreationMessageV3'])) {
            $msgType = 'poll';
            $poll = $message['pollCreationMessage'] ?? $message['pollCreationMessageV3'] ?? [];
            $pollName = trim((string)($poll['name'] ?? ''));
            $msgText = '📊 Enquete' . ($pollName !== '' ? ': ' . $pollName : '');
        } elseif (isset($message['listMessage'])) {
            $msgType = 'list';
            $lm = $message['listMessage'];
            $title = trim((string)($lm['title'] ?? $lm['description'] ?? ''));
            $msgText = '📋 Lista' . ($title !== '' ? ': ' . $title : '');
        } elseif (isset($message['reactionMessage'])) {
            // Reação: emoji + referência à mensagem reagida
            $msgType = 'reaction';
            $msgText = $message['reactionMessage']['text'] ?? '';
            $reactionTargetId = $message['reactionMessage']['key']['id'] ?? null;
            // Se a reação foi removida (texto vazio), ignorar
            if ($msgText === '') return;
        } elseif (isset($message['protocolMessage'])) {
            // Detectar mensagem deletada (revoked)
            $proto = $message['protocolMessage'];
            $protoType = $proto['type'] ?? '';
            if ($protoType === 'REVOKE' || $protoType === 0 || isset($proto['key'])) {
                // Mensagem foi apagada pelo remetente
                $revokedId = $proto['key']['id'] ?? null;
                if ($revokedId) {
                    $db = Database::getInstance();
                    $db->query(
                        "UPDATE whatsapp_messages SET is_deleted = 1 WHERE message_id = ? AND instance_id = ?",
                        [$revokedId, $instance['id']]
                    );
                }
            }
            return;
        } elseif (isset($message['senderKeyDistributionMessage'])) {
            return;
        }

        // Dados do contato / remetente
        $pushName = $msg['pushName'] ?? '';
        $isGroup = strpos($remoteJid, '@g.us') !== false;
        $participantJid = $key['participant'] ?? ($msg['participant'] ?? null);

        // Para grupos, pegar nome real do remetente
        $senderName = $pushName;
        if ($isGroup && $participantJid) {
            // sender_name é quem mandou a mensagem no grupo
            $senderName = $pushName ?: $participantJid;
        }
        // Mensagem enviada por mim de fora do sistema (celular/WhatsApp Web): o
        // pushName do payload é do CONTATO, não meu. Marca como "Você" para não
        // rotular a própria mensagem com o nome do contato.
        if ($fromMe) {
            $senderName = 'Você';
        }

        // Normalizar JID
        $api = new EvolutionApi();
        $normalizedJid = $api->normalizeJid($remoteJid);
        $phone = $api->extractPhone($normalizedJid);

        // Nome do grupo — SOMENTE o nome real do grupo (nunca o remetente/pushName)
        $contactName = null;
        if ($isGroup) {
            // O nome do grupo vem em campos específicos do metadata (nunca do pushName)
            $contactName = $msg['groupMetadata']['subject']
                ?? $msg['groupSubject']
                ?? null;
        } else {
            $contactName = $pushName ?: null;
        }

        // Upsert contato/grupo (não passa pushName como nome de grupo)
        $contactId = $this->contactModel->upsert($instance['id'], $normalizedJid, [
            'phone' => $phone,
            'push_name' => $isGroup ? null : ($pushName ?: null),
            'is_group' => $isGroup ? 1 : 0,
            'last_message_at' => date('Y-m-d H:i:s'),
        ], $contactName);

        // Buscar foto de perfil (lazy: só se ainda não temos)
        if (!$isGroup) {
            $existing = $this->contactModel->findById($contactId);
            if ($existing && empty($existing['profile_picture_url'])) {
                $picUrl = $this->fetchProfilePicUrl($instance, $phone);
                if (!empty($picUrl)) {
                    Database::getInstance()->update('whatsapp_contacts', ['profile_picture_url' => $picUrl], 'id = ?', [$contactId]);
                }
            }
        } else {
            // Para grupos: buscar foto se não temos
            $existing = $this->contactModel->findById($contactId);
            if ($existing && empty($existing['profile_picture_url'])) {
                $picUrl = $this->fetchProfilePicUrl($instance, $normalizedJid);
                if (!empty($picUrl)) {
                    Database::getInstance()->update('whatsapp_contacts', ['profile_picture_url' => $picUrl], 'id = ?', [$contactId]);
                } else {
                    // Sem foto no WhatsApp — gerar avatar com iniciais
                    $groupName = $existing['contact_name'] ?? $contactName ?? 'GR';
                    $avatarUrl = $this->generateGroupAvatar($groupName, $contactId);
                    if ($avatarUrl) {
                        Database::getInstance()->update('whatsapp_contacts', ['profile_picture_url' => $avatarUrl], 'id = ?', [$contactId]);
                    }
                }
            }
        }

        // Para grupos: se temos o subject real, garantir que está salvo;
        // se ainda não temos um nome de grupo válido, buscar via API (lazy, uma vez).
        if ($isGroup) {
            $db = Database::getInstance();
            $existingContact = $this->contactModel->findById($contactId);
            if ($contactName) {
                // Atualiza sempre com o nome real do grupo
                $db->update('whatsapp_contacts', ['contact_name' => $contactName], 'id = ?', [$contactId]);
            } elseif ($existingContact && empty($existingContact['contact_name'])) {
                // Sem nome salvo — tentar buscar o subject do grupo na Evolution API
                $resolved = $this->resolveGroupName($instance, $normalizedJid);
                if ($resolved) {
                    $db->update('whatsapp_contacts', ['contact_name' => $resolved], 'id = ?', [$contactId]);
                }
            }
        }

        // Download de mídia base64 se disponível
        $mediaData = $msg['message']['base64'] ?? $msg['base64'] ?? null;

        // Se é mídia (incl. figurinha) mas não veio base64, buscar via API
        if (empty($mediaData) && in_array($msgType, ['image', 'audio', 'video', 'document', 'sticker']) && !empty($messageId)) {
            $mediaData = $this->fetchMediaBase64($instance, $msg);
        }

        if (!empty($mediaData)) {
            $mediaDir = PUBLIC_PATH . '/uploads/whatsapp_media/' . date('Y-m');
            if (!is_dir($mediaDir)) mkdir($mediaDir, 0755, true);
            $ext = explode('/', $mediaMime ?? 'application/octet-stream')[1] ?? 'bin';
            $ext = preg_replace('/;.*/', '', $ext);
            if ($msgType === 'sticker') $ext = 'webp';
            $filename = uniqid() . '.' . $ext;
            file_put_contents($mediaDir . '/' . $filename, base64_decode($mediaData));
            $mediaUrl = 'uploads/whatsapp_media/' . date('Y-m') . '/' . $filename;
        }

        // Salvar mensagem com timestamp e sender_name
        $timestamp = isset($msg['messageTimestamp'])
            ? date('Y-m-d H:i:s', intval($msg['messageTimestamp']))
            : date('Y-m-d H:i:s');

        // Para reações, o quoted_message_id aponta para a mensagem reagida
        $quotedId = $msg['message']['extendedTextMessage']['contextInfo']['stanzaId'] ?? null;
        if ($msgType === 'reaction' && !empty($reactionTargetId)) {
            $quotedId = $reactionTargetId;
        }

        $newMessageId = $this->messageModel->create([
            'instance_id' => $instance['id'],
            'contact_id' => $contactId,
            'remote_jid' => $normalizedJid,
            'message_id' => $messageId,
            'from_me' => $fromMe ? 1 : 0,
            // Toda mensagem fromMe que chega pelo WEBHOOK e ainda não existe foi
            // enviada por FORA do sistema (celular/WhatsApp Web). As enviadas pelo
            // painel já foram gravadas antes (sent_via='system') e são deduplicadas.
            'sent_via' => $fromMe ? 'external' : 'system',
            'message_type' => $msgType,
            'message_text' => $msgText,
            'media_url' => $mediaUrl,
            'media_mime_type' => $mediaMime,
            'media_filename' => $mediaFilename,
            'quoted_message_id' => $quotedId,
            'sender_name' => $senderName,
            'participant_jid' => $participantJid,
            'timestamp' => $timestamp,
        ]);

        // Transcrição AUTOMÁTICA de áudio recebido do lead. Sem isto, uma resposta
        // por áudio (ex.: "não tenho interesse" falado) chega com texto vazio e a
        // triagem por IA nunca "ouve" a recusa — o lead seguia recebendo mensagens.
        // Só para áudio inbound (from_me=0) com mídia salva. Nunca quebra o webhook.
        if (!$fromMe && $msgType === 'audio' && !empty($mediaUrl) && !empty($newMessageId)) {
            try { $this->autoTranscribeInbound((int) $newMessageId, $mediaUrl, $mediaMime); }
            catch (\Throwable $e) { /* transcrição é best-effort; segue o fluxo */ }
        }

        // Incrementar não lidas (se não for de mim)
        if (!$fromMe) {
            $this->contactModel->incrementUnread($contactId);

            // Grupo: alguém marcou o NOSSO número com @? Liga o indicador "@" da
            // conversa e o aviso. Best-effort: nunca quebra o recebimento.
            if ($isGroup && !empty($newMessageId)) {
                try {
                    $this->detectOwnerMention($instance, $normalizedJid, $msg, (string) $msgText, (int) $newMessageId, (int) $contactId);
                } catch (\Throwable $e) {
                    Logger::error('[Whatsapp/mention] falha ao verificar menção', ['erro' => $e->getMessage()]);
                }
            }

            // Se contato está "concluido" e recebeu nova mensagem, voltar para "novo"
            $contact = $this->contactModel->findById($contactId);
            if ($contact && $contact['service_status'] === 'concluido') {
                $this->contactModel->updateServiceStatus($contactId, 'novo');
            }

            // Se o contato/grupo foi arquivado (concluído/limpo da lista) e chegou
            // uma nova mensagem, desarquiva automaticamente para que volte à
            // listagem do chat e o atendimento seja reaberto.
            if ($contact && !empty($contact['is_archived'])) {
                $this->contactModel->setArchived($contactId, false);
            }

            // Resposta do lead por WhatsApp: se ele está numa sequência ativa,
            // encaminha para a triagem por IA (interesse → agendamento; sem
            // interesse → unsubscribe/encerramento). Não bloqueia o webhook.
            try {
                $hasActiveSeq = Database::getInstance()->fetch(
                    "SELECT 1 FROM sequence_participants WHERE contact_id = ? AND status IN ('active','paused') LIMIT 1",
                    [$contactId]
                );
                if ($hasActiveSeq) {
                    (new SequenceEngine())->routeReplyToTriage($contactId, 'replied');
                }
            } catch (\Throwable $e) { /* nunca quebra o recebimento */ }
        }
    }

    // =========================================
    // MENÇÕES (@) EM GRUPOS
    // =========================================

    /**
     * Mensagem recebida num grupo: se marcou o NOSSO número (contextInfo.
     * mentionedJid, ou "@<nosso número/LID>" no texto como reserva), grava
     * mentions_me na mensagem e soma em mention_count da conversa.
     */
    private function detectOwnerMention(array $instance, string $groupJid, array $msg, string $text, int $messageId, int $contactId): void
    {
        $jids = WhatsappMentionRules::extractMentionedJids($msg);
        if (empty($jids) && strpos($text, '@') === false) return;

        // Só consulta a Evolution quando há marcação de fato (mentionedJid).
        $identity = $this->instanceOwnerIdentity($instance, $groupJid, $jids, !empty($jids));

        $mentioned = WhatsappMentionRules::mentionsOwner($jids, $identity['phone'], $identity['lid'])
            || WhatsappMentionRules::textMentionsOwner($text, $identity['phone'], $identity['lid']);

        if ($mentioned) {
            $this->messageModel->flagOwnerMention($messageId, $contactId);
        }
    }

    /**
     * Telefone e LID do número conectado na instância. Usa o que já está
     * salvo (owner_phone / owner_lid) e só busca na Evolution o que faltar,
     * guardando para as próximas mensagens:
     *  - telefone: /instance/fetchInstances (ownerJid);
     *  - LID: participantes do grupo (o membro com o nosso telefone).
     *
     * @return array ['phone' => dígitos|'' , 'lid' => '<lid>@lid'|'']
     */
    private function instanceOwnerIdentity(array $instance, string $groupJid, array $mentionedJids, bool $allowFetch, $participantsResponse = null): array
    {
        $db = Database::getInstance();
        $phone = WhatsappMentionRules::phoneDigits((string) ($instance['owner_phone'] ?? ''));
        $lid = trim((string) ($instance['owner_lid'] ?? ''));
        $hasLidColumn = array_key_exists('owner_lid', $instance);

        if (!$allowFetch || empty($instance['api_url']) || empty($instance['instance_name'])) {
            return ['phone' => $phone, 'lid' => $lid];
        }
        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);

        if ($phone === '') {
            $phone = WhatsappMentionRules::ownerPhoneFromInstanceInfo($api->fetchInstanceInfo(), (string) $instance['instance_name']);
            if ($phone !== '') {
                $db->update('whatsapp_instances', ['owner_phone' => $phone], 'id = ?', [$instance['id']]);
            }
        }

        // Lista de participantes já em mãos (autocomplete): aproveita para
        // (re)descobrir o LID. Senão, só consulta o grupo se a menção veio por LID
        // e ainda não sabemos o nosso.
        if ($hasLidColumn && $phone !== '') {
            if ($participantsResponse === null && WhatsappMentionRules::needsOwnerLid($mentionedJids, $lid)) {
                $participantsResponse = $api->findGroupParticipants($groupJid);
            }
            if ($participantsResponse !== null) {
                $found = WhatsappMentionRules::findOwnLidInParticipants($participantsResponse, $phone);
                if ($found !== '' && $found !== $lid) {
                    $lid = $found;
                    $db->update('whatsapp_instances', ['owner_lid' => $lid], 'id = ?', [$instance['id']]);
                }
            }
        }

        return ['phone' => $phone, 'lid' => $lid];
    }

    /**
     * API: participantes de um grupo para o autocomplete do @.
     * GET whatsapp/groupParticipants/{contactId}
     *
     * Fonte: Evolution (/group/participants). Se a API não responder, usa o
     * histórico local (quem já mandou mensagem no grupo). O nosso próprio
     * número não entra na lista; vem em self_tokens (para exibir "Você").
     */
    public function groupParticipants($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$contactId) $this->json(['error' => 'ID obrigatório'], 400);

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);
        if (empty($contact['is_group'])) $this->json(['error' => 'A conversa não é um grupo'], 400);

        $db = Database::getInstance();
        $instance = null;
        if (!empty($contact['instance_id'])) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$contact['instance_id']]);
        }
        if (!$instance) $instance = $this->getUserInstance();

        $response = null;
        $source = 'api';
        if ($instance && !empty($instance['api_url'])) {
            $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
            $response = $api->findGroupParticipants($contact['remote_jid']);
        }
        if (empty(WhatsappMentionRules::participantsList($response))) {
            $source = 'local';
            $response = $this->contactModel->getLocalGroupParticipants((int) $contact['id']);
        }

        $identity = ['phone' => '', 'lid' => ''];
        if ($instance) {
            try {
                // Com a API fora do ar não insiste em novas chamadas (usa o salvo).
                $identity = $this->instanceOwnerIdentity(
                    $instance, (string) $contact['remote_jid'], [], $source === 'api',
                    $source === 'api' ? $response : null
                );
            } catch (\Throwable $e) { /* sem identidade: só não marca "Você" */ }
        }

        $phones = [];
        foreach (WhatsappMentionRules::participantsList($response) as $p) {
            foreach ([$p['phoneNumber'] ?? null, $p['id'] ?? null] as $cand) {
                $d = is_string($cand) ? WhatsappMentionRules::phoneDigits($cand) : '';
                if ($d !== '') $phones[] = $d;
            }
        }
        $names = $this->contactModel->getMentionNameMaps((int) $contact['id'], $phones);

        $result = WhatsappMentionRules::buildMentionCandidates(
            $response, $names['by_jid'], $names['by_phone_key'], $identity['phone'], $identity['lid']
        );

        $this->json([
            'success' => true,
            'source' => $source,
            'participants' => $result['participants'],
            'self_tokens' => $result['self_tokens'],
        ]);
    }

    /**
     * Re-sincroniza os nomes reais dos grupos a partir da Evolution API (findChats).
     * Corrige grupos cujo nome foi salvo incorretamente (ex.: nome do remetente).
     */
    public function syncGroups()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);

        $instance = $this->getUserInstance();
        if (!$instance) {
            $this->json(['success' => false, 'message' => 'Nenhuma instância disponível.']);
        }

        $db = Database::getInstance();
        $groups = $db->fetchAll(
            "SELECT id, remote_jid, contact_name, profile_picture_url FROM whatsapp_contacts WHERE instance_id = ? AND is_group = 1",
            [$instance['id']]
        );

        // Buscar todos os grupos de uma vez na Evolution API (jid => subject)
        $groupMap = $this->fetchGroupsMap($instance);

        if (empty($groupMap)) {
            $this->json(['success' => false, 'message' => 'Não foi possível obter os grupos da API. Verifique a conexão da instância.']);
        }

        // Log de diagnóstico para verificar o que a API retorna
        @file_put_contents(
            PUBLIC_PATH . '/uploads/sync_groups_debug.log',
            '[' . date('Y-m-d H:i:s') . '] GroupMap keys: ' . implode(', ', array_keys($groupMap)) . "\n" .
            'First group data: ' . json_encode(array_slice($groupMap, 0, 2, true)) . "\n",
            FILE_APPEND
        );

        $updated = 0;
        $photoLog = [];
        foreach ($groups as $g) {
            $targetNum = preg_replace('/@.*/', '', $g['remote_jid']);
            $groupData = $groupMap[$targetNum] ?? null;
            $subject = is_array($groupData) ? ($groupData['subject'] ?? null) : $groupData;
            $picture = is_array($groupData) ? ($groupData['picture'] ?? null) : null;

            $updateData = [];
            if (!empty($subject) && $subject !== $g['contact_name']) {
                $updateData['contact_name'] = $subject;
            }
            // Atualizar foto do grupo se não tem ou se tem apenas avatar gerado
            $hasGeneratedAvatar = !empty($g['profile_picture_url']) && strpos($g['profile_picture_url'], 'avatar_group_') !== false;
            if (empty($g['profile_picture_url']) || $hasGeneratedAvatar) {
                if (!empty($picture)) {
                    $updateData['profile_picture_url'] = $picture;
                    $photoLog[] = $g['contact_name'] . ': from_map';
                } else {
                    // Tentar buscar via a instância do grupo
                    $picUrl = $this->fetchProfilePicUrl($instance, $g['remote_jid']);
                    
                    // Se não encontrou, tentar via OUTRAS instâncias
                    if (empty($picUrl)) {
                        $otherInstances = $db->fetchAll("SELECT * FROM whatsapp_instances WHERE id != ?", [$instance['id']]);
                        foreach ($otherInstances as $otherInst) {
                            $picUrl = $this->fetchProfilePicUrl($otherInst, $g['remote_jid']);
                            if (!empty($picUrl)) break;
                        }
                    }
                    
                    if (!empty($picUrl)) {
                        $updateData['profile_picture_url'] = $picUrl;
                        $photoLog[] = $g['contact_name'] . ': from_api';
                    } else {
                        // Grupo não tem foto no WhatsApp — gerar avatar com iniciais
                        $avatarUrl = $this->generateGroupAvatar($g['contact_name'], $g['id']);
                        if ($avatarUrl) {
                            $updateData['profile_picture_url'] = $avatarUrl;
                            $photoLog[] = $g['contact_name'] . ': generated';
                        } else {
                            $photoLog[] = $g['contact_name'] . ': NO_PHOTO';
                        }
                    }
                }
            }
            if (!empty($updateData)) {
                $db->update('whatsapp_contacts', $updateData, 'id = ?', [$g['id']]);
                $updated++;
            }
        }

        // Log de diagnóstico
        @file_put_contents(
            PUBLIC_PATH . '/uploads/sync_groups_photos.log',
            '[' . date('Y-m-d H:i:s') . '] Photos: ' . implode(' | ', $photoLog) . "\n",
            FILE_APPEND
        );

        $this->json(['success' => true, 'updated' => $updated, 'total' => count($groups)]);
    }

    /**
     * Busca todos os grupos da instância na Evolution API e retorna um mapa
     * [numeroDoGrupo => ['subject' => ..., 'picture' => ...]].
     * Usa o endpoint /group/fetchAllGroups.
     */
    private function fetchGroupsMap($instance)
    {
        $map = [];
        try {
            $url = rtrim($instance['api_url'], '/') . '/group/fetchAllGroups/' . $instance['instance_name'] . '?getParticipants=false';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_TIMEOUT => 30,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 400 || empty($response)) {
                return $map;
            }

            $data = json_decode($response, true);
            if (!is_array($data)) return $map;

            // Log da resposta bruta para diagnóstico do campo de foto
            @file_put_contents(
                PUBLIC_PATH . '/uploads/fetchAllGroups_raw.log',
                '[' . date('Y-m-d H:i:s') . '] Response (first 2 groups): ' . json_encode(array_slice(
                    isset($data['groups']) ? $data['groups'] : (isset($data[0]) ? $data : []),
                    0, 2
                ), JSON_UNESCAPED_UNICODE) . "\n",
                FILE_APPEND
            );

            // A resposta pode ser uma lista direta ou vir dentro de uma chave
            $groups = $data;
            if (isset($data['groups']) && is_array($data['groups'])) {
                $groups = $data['groups'];
            }

            foreach ($groups as $grp) {
                if (!is_array($grp)) continue;
                $jid = $grp['id'] ?? $grp['jid'] ?? $grp['remoteJid'] ?? '';
                $subject = $grp['subject'] ?? $grp['name'] ?? null;
                $picture = $grp['pictureUrl'] ?? $grp['profilePictureUrl'] ?? $grp['picture'] ?? $grp['imgUrl'] ?? null;
                if (!empty($jid)) {
                    $num = preg_replace('/@.*/', '', $jid);
                    $map[$num] = [
                        'subject' => $subject,
                        'picture' => $picture,
                    ];
                }
            }
        } catch (Exception $e) {
            // Silencioso
        }
        return $map;
    }

    /**
     * Exporta para planilha Excel (.xlsx) todos os participantes dos grupos de
     * WhatsApp: Grupo, Nome, Telefone e os demais dados disponíveis (e-mail,
     * site, Instagram, Facebook, LinkedIn, recado, descrição do perfil Business).
     *
     * GET whatsapp/exportGroupContacts
     *   ?instance_id=<id>|all  (padrão: todas as instâncias)
     *   &profiles=1            consulta o perfil de cada participante na API
     *                          (traz links/e-mail/descrição; é mais lento)
     *
     * Fonte dos participantes: Evolution /group/fetchAllGroups?getParticipants=true.
     * Se a API falhar para uma instância, usa o histórico local (quem já
     * mandou mensagem no grupo) como alternativa.
     */
    /**
     * Lista os grupos disponíveis para exportação (para o modal de seleção).
     * GET whatsapp/listGroups?instance_id=<id>|all
     *
     * Retorna [{jid, subject, participants, instance_id, instance_name}].
     * Usa a Evolution API (com contagem de participantes) e cai para o
     * histórico local quando a API não responde.
     */
    public function listGroups()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        @set_time_limit(60);

        $db = Database::getInstance();
        $instanceId = $_GET['instance_id'] ?? 'all';
        if ($instanceId !== 'all' && $instanceId !== '') {
            $instances = $db->fetchAll("SELECT * FROM whatsapp_instances WHERE id = ?", [intval($instanceId)]);
        } else {
            $instances = $db->fetchAll("SELECT * FROM whatsapp_instances ORDER BY is_default DESC, id ASC");
        }
        if (empty($instances)) {
            $this->json(['success' => false, 'message' => 'Nenhuma instância de WhatsApp encontrada.', 'groups' => []], 404);
        }

        $out = [];
        $notices = [];
        foreach ($instances as $inst) {
            $instName = $inst['display_name'] ?: $inst['instance_name'];
            $groups = WhatsappGroupExportRules::parseGroups($this->fetchGroupsWithParticipants($inst));
            if (empty($groups)) {
                $groups = WhatsappGroupExportRules::parseGroups($this->contactModel->getLocalGroupsWithSenders((int) $inst['id']));
                if (!empty($groups)) {
                    $notices[] = $instName . ': lista do histórico local (API indisponível).';
                }
            }
            foreach ($groups as $g) {
                $out[] = [
                    'jid' => $g['jid'],
                    'subject' => $g['subject'],
                    'participants' => count($g['participants']),
                    'instance_id' => (int) $inst['id'],
                    'instance_name' => $instName,
                ];
            }
        }

        $this->json([
            'success' => true,
            'groups' => $out,
            'notice' => $notices ? implode(' ', array_unique($notices)) : null,
        ]);
    }

    public function exportGroupContacts()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        @set_time_limit(0);

        $db = Database::getInstance();
        $withProfiles = !empty($_GET['profiles']);

        $instanceId = $_GET['instance_id'] ?? 'all';
        if ($instanceId !== 'all' && $instanceId !== '') {
            $instances = $db->fetchAll("SELECT * FROM whatsapp_instances WHERE id = ?", [intval($instanceId)]);
        } else {
            $instances = $db->fetchAll("SELECT * FROM whatsapp_instances ORDER BY is_default DESC, id ASC");
        }
        if (empty($instances)) {
            $this->json(['success' => false, 'message' => 'Nenhuma instância de WhatsApp encontrada.'], 404);
        }

        // Grupos selecionados pelo usuário (JIDs). Vazio = exigir seleção.
        // Aceita groups[]=jid (GET) ou groups=jid1,jid2.
        $selectedJids = $_GET['groups'] ?? [];
        if (is_string($selectedJids)) {
            $selectedJids = array_filter(array_map('trim', explode(',', $selectedJids)));
        }
        $selectedJids = array_values(array_filter((array) $selectedJids, 'strlen'));
        if (empty($selectedJids)) {
            $this->json(['success' => false, 'message' => 'Selecione pelo menos um grupo para exportar.'], 400);
        }

        $localByPhone = $this->contactModel->getExportContactsByPhoneKey();
        $senderNames = $this->contactModel->getGroupSenderNames();

        $rows = [];
        $notices = [];
        $profilesFetched = 0;
        $maxProfiles = 600; // limite de consultas de perfil por exportação

        foreach ($instances as $inst) {
            $instName = $inst['display_name'] ?: $inst['instance_name'];

            $groups = WhatsappGroupExportRules::parseGroups($this->fetchGroupsWithParticipants($inst), $selectedJids);
            if (empty($groups)) {
                $groups = WhatsappGroupExportRules::parseGroups($this->contactModel->getLocalGroupsWithSenders((int) $inst['id']), $selectedJids);
                if (!empty($groups)) {
                    $notices[] = $instName . ': API indisponível, usado o histórico local (só quem já enviou mensagem).';
                }
            }
            if (empty($groups)) continue;

            // Perfis (opcional): uma consulta por telefone único da instância
            $profiles = [];
            if ($withProfiles) {
                $phones = [];
                foreach ($groups as $g) {
                    foreach ($g['participants'] as $p) {
                        if ($p['phone'] !== '') $phones[$p['phone']] = true;
                    }
                }
                // array_keys converte telefones numéricos em int; volta para string
                $phones = array_map('strval', array_keys($phones));
                $remaining = $maxProfiles - $profilesFetched;
                if (count($phones) > $remaining) {
                    $notices[] = 'Perfis consultados apenas para os primeiros ' . $maxProfiles . ' telefones.';
                    $phones = array_slice($phones, 0, max(0, $remaining));
                }
                $profiles = $this->fetchProfilesBatch($inst, $phones);
                $profilesFetched += count($phones);
            }

            foreach ($groups as $g) {
                foreach ($g['participants'] as $p) {
                    $key = $p['phone'] !== '' ? WhatsappGroupExportRules::phoneKey($p['phone']) : $p['jid'];
                    $local = $localByPhone[$key] ?? [];
                    $sender = $senderNames[$key] ?? ($senderNames[$p['jid']] ?? '');
                    if ($sender !== '') $local['sender_name'] = $sender;
                    $profile = $p['phone'] !== '' ? ($profiles[$p['phone']] ?? []) : [];
                    $rows[] = WhatsappGroupExportRules::buildRow($g, $p, $local, $profile, $instName);
                }
            }
        }

        if (empty($rows)) {
            $this->json(['success' => false, 'message' => 'Nenhum participante de grupo encontrado. Verifique a conexão das instâncias.'], 404);
        }

        // Ordena por grupo e depois por nome
        usort($rows, fn($a, $b) => [mb_strtolower($a[0]), mb_strtolower($a[1])] <=> [mb_strtolower($b[0]), mb_strtolower($b[1])]);

        $headers = WhatsappGroupExportRules::headers();
        if ($notices) {
            header('X-Export-Notice: ' . rawurlencode(implode(' ', array_unique($notices))));
        }
        header('X-Export-Count: ' . count($rows));
        header('Cache-Control: no-store');

        if (SimpleXlsxWriter::isSupported()) {
            $bin = SimpleXlsxWriter::build($headers, $rows, 'Contatos dos grupos');
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . WhatsappGroupExportRules::fileName('xlsx') . '"');
            header('Content-Length: ' . strlen($bin));
            echo $bin;
            exit;
        }

        // Fallback sem ext-zip: CSV com ";" (Excel pt-BR) e BOM UTF-8
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . WhatsappGroupExportRules::fileName('csv') . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers, ';', '"', '');
        foreach ($rows as $r) {
            fputcsv($out, array_map([WhatsappGroupExportRules::class, 'csvSafe'], $r), ';', '"', '');
        }
        fclose($out);
        exit;
    }

    /**
     * Busca todos os grupos da instância COM participantes na Evolution API.
     * Retorna o JSON decodificado (ou [] em falha).
     */
    private function fetchGroupsWithParticipants($instance)
    {
        if (empty($instance['api_url']) || empty($instance['instance_name'])) return [];
        try {
            $url = rtrim($instance['api_url'], '/') . '/group/fetchAllGroups/' . rawurlencode($instance['instance_name']) . '?getParticipants=true';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 120,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($httpCode >= 400 || empty($response)) return [];
            $data = json_decode($response, true);
            return is_array($data) ? $data : [];
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Consulta /chat/fetchProfile para vários telefones em paralelo (lotes de 8).
     * Retorna [telefone => perfil normalizado].
     */
    private function fetchProfilesBatch($instance, array $phones)
    {
        $result = [];
        if (empty($phones) || empty($instance['api_url'])) return $result;
        $url = rtrim($instance['api_url'], '/') . '/chat/fetchProfile/' . rawurlencode($instance['instance_name']);

        foreach (array_chunk($phones, 8) as $chunk) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($chunk as $phone) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode(['number' => $phone]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT => 15,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$phone] = $ch;
            }
            do {
                $status = curl_multi_exec($mh, $running);
                if ($running) curl_multi_select($mh, 1.0);
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $phone => $ch) {
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $body = curl_multi_getcontent($ch);
                if ($code > 0 && $code < 400 && $body) {
                    $result[$phone] = WhatsappGroupExportRules::parseProfile(json_decode($body, true));
                }
                curl_multi_remove_handle($mh, $ch);
            }
            curl_multi_close($mh);
        }
        return $result;
    }

    /**
     * Descobre o nome (subject) real de um grupo pela Evolution API.
     * Retorna null se não encontrar.
     */
    private function resolveGroupName($instance, $groupJid)
    {
        $map = $this->fetchGroupsMap($instance);
        if (empty($map)) return null;
        $targetNum = preg_replace('/@.*/', '', $groupJid);
        $data = $map[$targetNum] ?? null;
        if (is_array($data)) return $data['subject'] ?? null;
        return $data;
    }

    /**
     * Sincroniza as fotos de perfil de todos os contatos sem foto.
     */
    public function syncPhotos()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        $instance = $this->getUserInstance();
        if (!$instance) {
            $this->json(['success' => false, 'message' => 'Nenhuma instância disponível.']);
        }

        $db = Database::getInstance();
        // Buscar contatos E grupos sem foto
        $contacts = $db->fetchAll(
            "SELECT id, phone, remote_jid, is_group, profile_picture_url FROM whatsapp_contacts
             WHERE instance_id = ? AND (
                profile_picture_url IS NULL 
                OR profile_picture_url = ''
             )
             LIMIT 100",
            [$instance['id']]
        );

        $updated = 0;
        foreach ($contacts as $c) {
            $number = !empty($c['is_group']) ? $c['remote_jid'] : ($c['phone'] ?: $c['remote_jid']);
            $picUrl = $this->fetchProfilePicUrl($instance, $number);
            if (!empty($picUrl)) {
                $db->update('whatsapp_contacts', ['profile_picture_url' => $picUrl], 'id = ?', [$c['id']]);
                $updated++;
            }
        }

        $this->json(['success' => true, 'updated' => $updated, 'total' => count($contacts)]);
    }

    /**
     * Endpoint de diagnóstico: força busca de fotos dos grupos e mostra resposta bruta da API.
     * Acesse: /whatsapp/forceGroupPhotos
     */
    public function forceGroupPhotos()
    {
        $this->requireRole(['super_admin']);
        $db = Database::getInstance();
        
        // Se veio um upload de foto manual, processar
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['contact_id'])) {
            $contactId = intval($_POST['contact_id']);
            $contact = $this->contactModel->findById($contactId);
            if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

            if (!empty($_FILES['photo']['tmp_name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION)) ?: 'jpg';
                $dir = PUBLIC_PATH . '/uploads/whatsapp_avatars';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $filename = 'group_' . $contactId . '_' . time() . '.' . $ext;
                $localPath = 'uploads/whatsapp_avatars/' . $filename;
                if (move_uploaded_file($_FILES['photo']['tmp_name'], PUBLIC_PATH . '/' . $localPath)) {
                    $db->update('whatsapp_contacts', ['profile_picture_url' => baseUrl($localPath)], 'id = ?', [$contactId]);
                    $this->json(['success' => true, 'url' => baseUrl($localPath)]);
                }
            } elseif (!empty($_POST['photo_url'])) {
                $db->update('whatsapp_contacts', ['profile_picture_url' => trim($_POST['photo_url'])], 'id = ?', [$contactId]);
                $this->json(['success' => true, 'url' => trim($_POST['photo_url'])]);
            }
            $this->json(['error' => 'Envie uma foto ou URL'], 400);
        }

        // GET: Pegar TODAS as instâncias e mostrar diagnóstico
        // Se ?restart=1, reinicia a instância antes de buscar (força refresh do cache)
        // Se ?reconnect=1, desloga e reconecta (limpa cache completo)
        $instances = $db->fetchAll("SELECT * FROM whatsapp_instances");
        $results = [];
        $restarted = false;

        if (!empty($_GET['restart'])) {
            foreach ($instances as $instance) {
                $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
                $api->restartInstance();
                $restarted = true;
            }
            sleep(5);
        }
        
        if (!empty($_GET['reconnect'])) {
            // Forçar logout e reconexão para limpar cache do Baileys
            foreach ($instances as $instance) {
                $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
                $api->logoutInstance();
            }
            sleep(3);
            foreach ($instances as $instance) {
                $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
                $api->connectInstance();
            }
            $this->json(['message' => 'Instâncias desconectadas. Escaneie o QR code novamente em /whatsapp para reconectar. Após reconectar, acesse /whatsapp/forceGroupPhotos para buscar as fotos.']);
            return;
        }

        foreach ($instances as $instance) {
            $groups = $db->fetchAll(
                "SELECT id, remote_jid, contact_name, profile_picture_url, instance_id FROM whatsapp_contacts WHERE instance_id = ? AND is_group = 1",
                [$instance['id']]
            );

            foreach ($groups as $g) {
                $hasRealPhoto = !empty($g['profile_picture_url']) && strpos($g['profile_picture_url'], 'avatar_group_') === false;
                if ($hasRealPhoto) {
                    $results[] = ['group' => $g['contact_name'], 'id' => $g['id'], 'status' => 'has_photo', 'url' => substr($g['profile_picture_url'], 0, 60)];
                    continue;
                }

                $jid = $g['remote_jid'];
                $url = rtrim($instance['api_url'], '/') . '/chat/fetchProfilePictureUrl/' . $instance['instance_name'];
                
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode(['number' => $jid]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_TIMEOUT => 15,
                ]);
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                $data = json_decode($response, true);
                $picUrl = $data['profilePictureUrl'] ?? $data['url'] ?? $data['profilePicUrl'] ?? null;

                // Se não encontrou, tentar via outras instâncias
                if (empty($picUrl)) {
                    foreach ($instances as $otherInst) {
                        if ($otherInst['id'] === $instance['id']) continue;
                        $otherUrl = rtrim($otherInst['api_url'], '/') . '/chat/fetchProfilePictureUrl/' . $otherInst['instance_name'];
                        $ch2 = curl_init($otherUrl);
                        curl_setopt_array($ch2, [
                            CURLOPT_POST => true,
                            CURLOPT_POSTFIELDS => json_encode(['number' => $jid]),
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_HTTPHEADER => ['apikey: ' . $otherInst['api_key'], 'Content-Type: application/json'],
                            CURLOPT_SSL_VERIFYPEER => false,
                            CURLOPT_TIMEOUT => 15,
                        ]);
                        $resp2 = curl_exec($ch2);
                        curl_close($ch2);
                        $data2 = json_decode($resp2, true);
                        $picUrl = $data2['profilePictureUrl'] ?? $data2['url'] ?? null;
                        if (!empty($picUrl)) break;
                    }
                }

                // Última tentativa: buscar via endpoint de metadata do grupo (usar instância correta do grupo)
                if (empty($picUrl)) {
                    // Usar a instância onde o grupo está registrado
                    $groupInstance = $db->fetch("SELECT wi.* FROM whatsapp_instances wi WHERE wi.id = ?", [$g['instance_id'] ?? $instance['id']]);
                    if (!$groupInstance) $groupInstance = $instance;
                    
                    // Tentar endpoint findGroupInfos com a instância correta
                    $metaUrl = rtrim($groupInstance['api_url'], '/') . '/group/findGroupInfos/' . $groupInstance['instance_name'];
                    $ch3 = curl_init($metaUrl);
                    curl_setopt_array($ch3, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => json_encode(['groupJid' => $jid]),
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_HTTPHEADER => ['apikey: ' . $groupInstance['api_key'], 'Content-Type: application/json'],
                        CURLOPT_SSL_VERIFYPEER => false,
                        CURLOPT_TIMEOUT => 15,
                    ]);
                    $resp3 = curl_exec($ch3);
                    curl_close($ch3);
                    $meta = json_decode($resp3, true);
                    $picUrl = $meta['pictureUrl'] ?? $meta['profilePictureUrl'] ?? $meta['picture'] ?? null;
                    
                    // Tentar também endpoint inviteInfo 
                    if (empty($picUrl)) {
                        $inviteUrl = rtrim($groupInstance['api_url'], '/') . '/group/inviteInfo/' . $groupInstance['instance_name'];
                        $ch4 = curl_init($inviteUrl);
                        curl_setopt_array($ch4, [
                            CURLOPT_POST => true,
                            CURLOPT_POSTFIELDS => json_encode(['groupJid' => $jid]),
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_HTTPHEADER => ['apikey: ' . $groupInstance['api_key'], 'Content-Type: application/json'],
                            CURLOPT_SSL_VERIFYPEER => false,
                            CURLOPT_TIMEOUT => 15,
                        ]);
                        $resp4 = curl_exec($ch4);
                        curl_close($ch4);
                        $invite = json_decode($resp4, true);
                        $picUrl = $invite['pictureUrl'] ?? $invite['profilePictureUrl'] ?? null;
                        $resp3 = $resp3 . ' | inviteInfo: ' . ($resp4 ?? '');
                    }
                }

                if (!empty($picUrl)) {
                    $db->update('whatsapp_contacts', ['profile_picture_url' => $picUrl], 'id = ?', [$g['id']]);
                    $results[] = ['group' => $g['contact_name'], 'id' => $g['id'], 'status' => 'UPDATED'];
                } else {
                    // Última tentativa: buscar com parâmetro fullPicture 
                    $lastUrl = rtrim($instance['api_url'], '/') . '/chat/fetchProfilePictureUrl/' . $instance['instance_name'];
                    $ch5 = curl_init($lastUrl);
                    curl_setopt_array($ch5, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => json_encode(['number' => $jid, 'pictureType' => 'image']),
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                        CURLOPT_SSL_VERIFYPEER => false,
                        CURLOPT_TIMEOUT => 15,
                    ]);
                    $resp5 = curl_exec($ch5);
                    curl_close($ch5);
                    $data5 = json_decode($resp5, true);
                    $lastPic = $data5['profilePictureUrl'] ?? $data5['url'] ?? null;
                    
                    if (!empty($lastPic)) {
                        $db->update('whatsapp_contacts', ['profile_picture_url' => $lastPic], 'id = ?', [$g['id']]);
                        $results[] = ['group' => $g['contact_name'], 'id' => $g['id'], 'status' => 'UPDATED_FULL'];
                    } else {
                        $results[] = ['group' => $g['contact_name'], 'id' => $g['id'], 'status' => 'NOT_AVAILABLE', 'metadata_response' => substr($resp3 ?? '', 0, 300)];
                    }
                }
            }
        }

        $this->json(['results' => $results, 'restarted' => $restarted, 'tip' => 'Se fotos não aparecem, acesse com ?restart=1 para reiniciar a instância e forçar refresh. Para upload manual: POST com contact_id + photo (file) ou photo_url.']);
    }

    /**
     * Gera um avatar PNG com as iniciais do grupo (quando o grupo não tem foto no WhatsApp).
     * Salva em uploads/whatsapp_avatars/ e retorna a URL.
     */
    private function generateGroupAvatar($name, $contactId)
    {
        if (!function_exists('imagecreatetruecolor')) return null; // GD não disponível

        $initials = mb_strtoupper(mb_substr($name ?? '?', 0, 2));
        
        // Cores baseadas no ID para consistência
        $colors = [
            ['bg' => [76, 175, 80], 'fg' => [255, 255, 255]],   // Verde
            ['bg' => [33, 150, 243], 'fg' => [255, 255, 255]],   // Azul
            ['bg' => [233, 30, 99], 'fg' => [255, 255, 255]],    // Rosa
            ['bg' => [255, 152, 0], 'fg' => [255, 255, 255]],    // Laranja
            ['bg' => [156, 39, 176], 'fg' => [255, 255, 255]],   // Roxo
            ['bg' => [0, 150, 136], 'fg' => [255, 255, 255]],    // Teal
        ];
        $color = $colors[$contactId % count($colors)];

        $size = 200;
        $img = imagecreatetruecolor($size, $size);
        $bg = imagecolorallocate($img, $color['bg'][0], $color['bg'][1], $color['bg'][2]);
        $fg = imagecolorallocate($img, $color['fg'][0], $color['fg'][1], $color['fg'][2]);
        imagefilledrectangle($img, 0, 0, $size, $size, $bg);

        // Texto centralizado
        $fontSize = 5; // Fonte embutida do GD (1-5)
        $fontWidth = imagefontwidth($fontSize) * strlen($initials);
        $fontHeight = imagefontheight($fontSize);
        $x = ($size - $fontWidth) / 2;
        $y = ($size - $fontHeight) / 2;
        imagestring($img, $fontSize, (int)$x, (int)$y, $initials, $fg);

        // Tentar usar fonte TrueType se disponível para resultado melhor
        $ttfFont = null;
        $possibleFonts = [
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        ];
        foreach ($possibleFonts as $f) {
            if (file_exists($f)) { $ttfFont = $f; break; }
        }
        if ($ttfFont) {
            // Refazer com TTF
            $img = imagecreatetruecolor($size, $size);
            $bg = imagecolorallocate($img, $color['bg'][0], $color['bg'][1], $color['bg'][2]);
            $fg = imagecolorallocate($img, $color['fg'][0], $color['fg'][1], $color['fg'][2]);
            imagefilledrectangle($img, 0, 0, $size, $size, $bg);
            $ttfSize = 60;
            $bbox = imagettfbbox($ttfSize, 0, $ttfFont, $initials);
            $textWidth = abs($bbox[4] - $bbox[0]);
            $textHeight = abs($bbox[5] - $bbox[1]);
            $x = ($size - $textWidth) / 2 - $bbox[0];
            $y = ($size + $textHeight) / 2 - $bbox[1] - $textHeight;
            imagettftext($img, $ttfSize, 0, (int)$x, (int)($size / 2 + $textHeight / 2 - 5), $fg, $ttfFont, $initials);
        }

        // Salvar
        $dir = PUBLIC_PATH . '/uploads/whatsapp_avatars';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $filename = 'avatar_group_' . $contactId . '.png';
        $localPath = 'uploads/whatsapp_avatars/' . $filename;
        $saved = imagepng($img, PUBLIC_PATH . '/' . $localPath);
        imagedestroy($img);

        return $saved ? baseUrl($localPath) : null;
    }

    /**
     * Tenta descobrir o nome do perfil do WhatsApp de um número.
     * Usa o endpoint de verificação de números (whatsappNumbers) que retorna o nome quando disponível.
     */
    private function fetchProfileName($instance, $number)
    {
        try {
            $num = preg_replace('/@.*/', '', $number);
            $url = rtrim($instance['api_url'], '/') . '/chat/whatsappNumbers/' . $instance['instance_name'];
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(['numbers' => [$num]]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_TIMEOUT => 15,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode >= 400 || empty($response)) return '';
            $data = json_decode($response, true);
            if (!is_array($data)) return '';
            foreach ($data as $item) {
                if (is_array($item) && (!empty($item['name']) || !empty($item['pushName']))) {
                    return $item['name'] ?? $item['pushName'];
                }
            }
        } catch (Exception $e) {
            // ignora
        }
        return '';
    }

    /**
     * (Re)registra o webhook da instância incluindo o evento de status das mensagens
     * (MESSAGES_UPDATE), necessário para os checks de entrega/leitura.
     * Chamada HTTP direta ao endpoint /webhook/set (não altera a classe EvolutionApi).
     */
    public function registerWebhookEvents($instanceId = null)
    {
        $this->requireRole(['super_admin']);
        $db = Database::getInstance();

        if ($instanceId) {
            $instances = $db->fetchAll("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
        } else {
            $instances = $db->fetchAll("SELECT * FROM whatsapp_instances");
        }

        $webhookUrl = baseUrl('whatsapp/webhook');
        $events = ['MESSAGES_UPSERT', 'MESSAGES_UPDATE', 'CONNECTION_UPDATE', 'QRCODE_UPDATED'];
        $results = [];

        foreach ($instances as $inst) {
            $ok = $this->setInstanceWebhook($inst, $webhookUrl, $events);
            $results[$inst['instance_name']] = $ok;
        }

        $this->json(['success' => true, 'results' => $results, 'webhook' => $webhookUrl, 'events' => $events]);
    }

    /**
     * Define o webhook + eventos de uma instância na Evolution API (tenta formatos v1 e v2).
     */
    private function setInstanceWebhook($instance, $webhookUrl, $events)
    {
        $url = rtrim($instance['api_url'], '/') . '/webhook/set/' . $instance['instance_name'];
        // Formato Evolution v2 (webhook aninhado)
        $payloads = [
            ['webhook' => ['enabled' => true, 'url' => $webhookUrl, 'byEvents' => false, 'base64' => true, 'events' => $events]],
            // Formato alternativo (v1 - campos na raiz)
            ['url' => $webhookUrl, 'webhook_by_events' => false, 'events' => $events],
        ];

        foreach ($payloads as $payload) {
            try {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($payload),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_TIMEOUT => 15,
                ]);
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($httpCode >= 200 && $httpCode < 300) {
                    return true;
                }
            } catch (Exception $e) {
                // tenta próximo formato
            }
        }
        return false;
    }

    /**
     * Baixa o base64 de uma mídia (incl. figurinha) via Evolution API,
     * quando o webhook não envia o base64 embutido.
     */
    private function fetchMediaBase64($instance, $msg)
    {
        try {
            $url = rtrim($instance['api_url'], '/') . '/chat/getBase64FromMediaMessage/' . $instance['instance_name'];
            $payload = json_encode(['message' => ['key' => $msg['key']], 'convertToMp4' => false]);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['apikey: ' . $instance['api_key'], 'Content-Type: application/json'],
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_TIMEOUT => 30,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode >= 400 || empty($response)) return null;
            $data = json_decode($response, true);
            if (!is_array($data)) return null;
            return $data['base64'] ?? $data['media'] ?? null;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Busca a URL da foto de perfil via Evolution API (endpoint POST v2).
     * Chamada HTTP direta para não alterar a classe EvolutionApi.
     */
    private function fetchProfilePicUrl($instance, $number)
    {
        try {
            // Para grupos, manter o JID completo (com @g.us); para contatos, só o número
            if (strpos($number, '@g.us') !== false) {
                $num = $number;
            } else {
                $num = preg_replace('/@.*/', '', $number);
            }
            $url = rtrim($instance['api_url'], '/') . '/chat/fetchProfilePictureUrl/' . $instance['instance_name'];

            // Tentar com o formato atual
            $result = $this->doFetchPicRequest($url, $num, $instance['api_key']);
            if ($result) return $result;

            // Fallback: se era grupo com @g.us, tentar sem o sufixo
            if (strpos($number, '@g.us') !== false) {
                $numOnly = preg_replace('/@.*/', '', $number);
                $result = $this->doFetchPicRequest($url, $numOnly, $instance['api_key']);
                if ($result) return $result;
            }

            return null;
        } catch (Exception $e) {
            return null;
        }
    }

    private function doFetchPicRequest($url, $num, $apiKey)
    {
        // Tentar via POST (formato padrão Evolution API v2)
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['number' => $num]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['apikey: ' . $apiKey, 'Content-Type: application/json'],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode >= 400 || empty($response)) return null;
        $data = json_decode($response, true);
        if (!is_array($data)) return null;
        $result = $data['profilePictureUrl'] ?? $data['url'] ?? $data['profilePicUrl'] ?? $data['picture'] ?? null;
        if ($result) return $result;

        // Tentar via GET com query param (formato alternativo)
        $getUrl = $url . '?number=' . urlencode($num);
        $ch = curl_init($getUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['apikey: ' . $apiKey],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode >= 400 || empty($response)) return null;
        $data = json_decode($response, true);
        if (!is_array($data)) return null;
        return $data['profilePictureUrl'] ?? $data['url'] ?? $data['profilePicUrl'] ?? $data['picture'] ?? null;
    }

    /**
     * Processa atualização de status (ack) das mensagens enviadas.
     * Atualiza o checkzinho: sent (1), delivered (2), read (2 azul).
     */
    private function handleMessageUpdate($payload)
    {
        @file_put_contents(PUBLIC_PATH . '/uploads/ack_debug.log', '[' . date('Y-m-d H:i:s') . '] ' . json_encode($payload) . "\n", FILE_APPEND);

        $items = [];
        if (isset($payload['data']['messages'])) {
            $items = $payload['data']['messages'];
        } elseif (isset($payload['data'][0])) {
            $items = $payload['data'];
        } elseif (isset($payload['data'])) {
            $items = [$payload['data']];
        }

        $db = Database::getInstance();
        foreach ($items as $item) {
            $msgId = $item['key']['id'] ?? ($item['keyId'] ?? ($item['id'] ?? null));
            if (!$msgId) continue;

            // Detectar mensagem deletada/revogada
            $messageStubType = $item['messageStubType'] ?? ($item['update']['messageStubType'] ?? null);
            $status = $item['status'] ?? $item['update']['status'] ?? ($item['ack'] ?? null);

            // messageStubType REVOKE = mensagem apagada
            // Também: status 5 pode indicar deleção em algumas versões
            if ($messageStubType === 'REVOKE' || $messageStubType === 1 || $status === 5) {
                try {
                    $db->query(
                        "UPDATE whatsapp_messages SET is_deleted = 1 WHERE message_id = ?",
                        [$msgId]
                    );
                } catch (Exception $e) {}
                continue;
            }

            // Ack status update (checkzinhos)
            $raw = $status;
            $ack = $this->mapAckStatus($raw);
            if (!$ack) continue;

            try {
                $db->query(
                    "UPDATE whatsapp_messages SET ack_status = ? WHERE message_id = ? AND from_me = 1",
                    [$ack, $msgId]
                );
            } catch (Exception $e) {
                // Coluna ainda não migrada — ignora
            }
        }
    }

    /**
     * Processa evento de mensagem deletada (messages.delete)
     */
    private function handleMessageDelete($payload)
    {
        $db = Database::getInstance();

        // Formato 1: { data: { key: { id: "xxx", remoteJid: "..." } } }
        // Formato 2: { data: { message: { key: { id: "xxx" } } } }
        // Formato 3: { data: [{ key: { id: "xxx" } }] }
        $items = [];
        if (isset($payload['data']['key'])) {
            $items = [$payload['data']];
        } elseif (isset($payload['data']['message']['key'])) {
            $items = [$payload['data']['message']];
        } elseif (isset($payload['data'][0])) {
            $items = $payload['data'];
        } elseif (isset($payload['data']['id'])) {
            $items = [['key' => ['id' => $payload['data']['id']]]];
        }

        foreach ($items as $item) {
            $msgId = $item['key']['id'] ?? ($item['id'] ?? null);
            if (!$msgId) continue;

            try {
                $db->query("UPDATE whatsapp_messages SET is_deleted = 1 WHERE message_id = ?", [$msgId]);
            } catch (Exception $e) {}
        }
    }

    /**
     * Atualiza o ack_status de forma segura (ignora se a coluna ainda não existe).
     */
    private function setAckStatusSafe($messageId, $status)
    {
        try {
            Database::getInstance()->query(
                "UPDATE whatsapp_messages SET ack_status = ? WHERE id = ?",
                [$status, $messageId]
            );
        } catch (Exception $e) {
            // Coluna ainda não migrada — ignora silenciosamente
        }
    }

    /**
     * Mapeia o status recebido da Evolution para o enum interno.
     */
    private function mapAckStatus($raw)
    {
        if ($raw === null) return null;
        if (is_numeric($raw)) {
            // Padrão Baileys: 1=sent, 2=delivered, 3/4=read
            $n = (int)$raw;
            if ($n >= 4) return 'read';
            if ($n === 3) return 'read';
            if ($n === 2) return 'delivered';
            if ($n === 1) return 'sent';
            return null;
        }
        $s = strtoupper((string)$raw);
        $map = [
            'PENDING' => 'pending',
            'SERVER_ACK' => 'sent',
            'SENT' => 'sent',
            'DELIVERY_ACK' => 'delivered',
            'DELIVERED' => 'delivered',
            'READ' => 'read',
            'PLAYED' => 'read',
        ];
        return $map[$s] ?? null;
    }

    /**
     * Processa atualização de grupo (foto, nome, etc.) via webhook.
     * Captura automaticamente fotos de grupo quando o WhatsApp as disponibiliza.
     */
    private function handleGroupUpdate($payload)
    {
        $instanceName = $payload['instance'] ?? $payload['instanceName'] ?? '';
        $db = Database::getInstance();
        $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE instance_name = ?", [$instanceName]);
        if (!$instance) return;

        $data = $payload['data'] ?? [];
        $items = isset($data[0]) ? $data : [$data];

        foreach ($items as $item) {
            $jid = $item['id'] ?? $item['jid'] ?? $item['remoteJid'] ?? '';
            if (empty($jid)) continue;

            $contact = $db->fetch(
                "SELECT id, profile_picture_url FROM whatsapp_contacts WHERE instance_id = ? AND remote_jid = ? AND is_group = 1",
                [$instance['id'], $jid]
            );
            if (!$contact) continue;

            $updateData = [];

            // Atualizar nome do grupo se veio
            $subject = $item['subject'] ?? $item['name'] ?? null;
            if (!empty($subject)) {
                $updateData['contact_name'] = $subject;
            }

            // Atualizar foto se veio
            $picture = $item['pictureUrl'] ?? $item['profilePictureUrl'] ?? $item['picture'] ?? null;
            if (!empty($picture)) {
                $updateData['profile_picture_url'] = $picture;
            }

            if (!empty($updateData)) {
                $db->update('whatsapp_contacts', $updateData, 'id = ?', [$contact['id']]);
            }
        }
    }

    /**
     * Processa atualização de conexão
     */
    private function handleConnectionUpdate($payload)
    {
        $instanceName = $payload['instance'] ?? $payload['instanceName'] ?? '';
        $state = $payload['data']['state'] ?? $payload['state'] ?? '';

        if (empty($instanceName) || empty($state)) return;

        $db = Database::getInstance();
        $db->update('whatsapp_instances', ['connection_status' => $state], 'instance_name = ?', [$instanceName]);

        // (Re)conectou: o número pode ter mudado. Atualiza o telefone pelo wuid
        // (quando vier) e esquece o LID, que é redescoberto na próxima menção.
        if ($state === 'open') {
            try {
                $data = ['owner_phone' => WhatsappMentionRules::phoneDigits((string) ($payload['data']['wuid'] ?? '')) ?: null];
                $hasLid = $db->fetch(
                    "SELECT 1 FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_instances' AND COLUMN_NAME = 'owner_lid'"
                );
                if ($hasLid) $data['owner_lid'] = null;
                $db->update('whatsapp_instances', $data, 'instance_name = ?', [$instanceName]);
            } catch (\Throwable $e) { /* nunca quebra o webhook */ }
        }
    }

    /**
     * Processa atualização de QR Code
     */
    private function handleQrCodeUpdate($payload)
    {
        $instanceName = $payload['instance'] ?? $payload['instanceName'] ?? '';
        $qrCode = $payload['data']['qrcode'] ?? $payload['qrcode'] ?? '';

        if (empty($instanceName)) return;

        $db = Database::getInstance();
        $db->update('whatsapp_instances', [
            'qr_code' => $qrCode,
            'connection_status' => 'connecting',
        ], 'instance_name = ?', [$instanceName]);
    }

    /**
     * API: Iniciar conversa com um novo número.
     * Cria/localiza o contato e o retorna. Se o nome não for informado,
     * tenta usar o nome do perfil do WhatsApp (pushName) via Evolution API.
     */
    public function startConversation()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $user = $this->currentUser();

        if (empty($phone)) {
            $this->json(['error' => 'Informe o número.'], 400);
        }

        // Usar instância selecionada pelo usuário, ou fallback para getUserInstance()
        $db = Database::getInstance();
        if (!empty($_POST['instance_id'])) {
            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [intval($_POST['instance_id'])]);
        }
        if (empty($instance)) {
            $instance = $this->getUserInstance();
        }
        if (!$instance) {
            $this->json(['error' => 'Nenhuma instância de WhatsApp disponível.'], 400);
        }

        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
        $jid = $api->normalizeJid($api->normalizeNumber($phone));
        $phoneOnly = $api->extractPhone($jid);

        // Verificar se o número tem WhatsApp e obter JID real
        try {
            $check = $api->checkIsWhatsapp([$phoneOnly]);
            if (is_array($check)) {
                foreach ($check as $item) {
                    if (!empty($item['exists']) && !empty($item['jid'])) {
                        $jid = $api->normalizeJid($item['jid']);
                        $phoneOnly = $api->extractPhone($jid);
                    }
                }
            }
        } catch (Exception $e) {
            // segue com o jid normalizado
        }

        // Se não informou nome, tentar descobrir o nome do perfil do WhatsApp
        if (empty($name)) {
            $name = $this->fetchProfileName($instance, $phoneOnly);
        }

        // Buscar a foto de perfil
        $picUrl = $this->fetchProfilePicUrl($instance, $phoneOnly);

        // Criar/localizar o contato
        $contactId = $this->contactModel->upsert($instance['id'], $jid, [
            'phone' => $phoneOnly,
            'is_group' => 0,
            'last_message_at' => date('Y-m-d H:i:s'),
        ], $name ?: null);

        // Garantir visível, com nome e foto (quando disponíveis)
        $update = ['is_archived' => 0];
        if (!empty($name)) $update['contact_name'] = $name;
        if (!empty($picUrl)) $update['profile_picture_url'] = $picUrl;
        // Auto-atribuir ao usuário que iniciou a conversa (sempre, mesmo se contato já existir)
        $update['assigned_to'] = $user['id'];
        $db = Database::getInstance();
        $db->update('whatsapp_contacts', $update, 'id = ?', [$contactId]);

        $contact = $this->contactModel->findById($contactId);
        $this->json(['success' => true, 'contact' => $contact]);
    }

    /**
     * API: Excluir contato permanentemente (apenas super_admin).
     * Remove o contato, suas mensagens, etiquetas e briefing.
     */
    public function deleteContact($contactId = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$contactId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        $db = Database::getInstance();
        // Dependências (mensagens e vínculos de etiqueta saem por cascade via FK,
        // mas removemos explicitamente para garantir consistência)
        $db->delete('whatsapp_messages', 'contact_id = ?', [$contactId]);
        $db->delete('whatsapp_contact_labels', 'contact_id = ?', [$contactId]);
        $db->query("DELETE FROM commercial_briefings WHERE contact_id = ?", [$contactId]);
        // Desvincular de cards do CRM (não apaga o card)
        $db->query("UPDATE crm_cards SET contact_id = NULL WHERE contact_id = ?", [$contactId]);
        $db->delete('whatsapp_contacts', 'id = ?', [$contactId]);

        $this->json(['success' => true]);
    }

    /**
     * API: Obter briefing comercial de um contato
     */
    public function getBriefing($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if (!$contactId) $this->json(['error' => 'ID obrigatório'], 400);

        $briefing = $this->contactModel->getBriefing($contactId);
        $this->json(['briefing' => $briefing ?: null]);
    }

    /**
     * API: Salvar briefing comercial de um contato
     */
    public function saveBriefing($contactId = null)
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$contactId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        $temp = $_POST['lead_temperature'] ?? '';
        $data = [
            'need' => trim($_POST['need'] ?? ''),
            'main_pain' => trim($_POST['main_pain'] ?? ''),
            'current_solution' => trim($_POST['current_solution'] ?? ''),
            'expected_goal' => trim($_POST['expected_goal'] ?? ''),
            'urgency' => trim($_POST['urgency'] ?? ''),
            'investment_range' => trim($_POST['investment_range'] ?? ''),
            'decision_level' => trim($_POST['decision_level'] ?? ''),
            'lead_temperature' => in_array($temp, ['frio','morno','quente']) ? $temp : null,
            'main_objection' => trim($_POST['main_objection'] ?? ''),
            'next_step' => trim($_POST['next_step'] ?? ''),
            'next_contact_date' => !empty($_POST['next_contact_date']) ? $_POST['next_contact_date'] : null,
            'notes' => trim($_POST['notes'] ?? ''),
        ];

        $user = $this->currentUser();
        $this->contactModel->saveBriefing($contactId, $data, $user['id']);

        $this->json(['success' => true]);
    }

    /**
     * API: Adicionar contato ao CRM
     */
    public function addToCrm()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $contactId = $_POST['contact_id'] ?? null;
        $columnId = $_POST['column_id'] ?? null;
        $boardId = $_POST['board_id'] ?? null;

        if (!$contactId || (!$columnId && !$boardId)) {
            $this->json(['error' => 'Contato e coluna/board obrigatórios'], 400);
        }

        $contact = $this->contactModel->findById($contactId);
        if (!$contact) $this->json(['error' => 'Contato não encontrado'], 404);

        $crmModel = new CrmBoard();

        // Se só passou board, pegar primeira coluna
        if (!$columnId && $boardId) {
            $columns = $crmModel->getColumns($boardId);
            if (empty($columns)) $this->json(['error' => 'Board sem colunas'], 400);
            $columnId = $columns[0]['id'];
        }

        // Se houver briefing, usar a faixa de investimento como valor do card.
        // Usa o parser BR (respeita milhar '.' e decimal ',') — antes "R$ 5.000,00"
        // virava 500000 (inflava o valor 100x por remover a vírgula decimal).
        $briefing = $this->contactModel->getBriefing($contactId);
        $cardValue = null;
        if ($briefing && !empty($briefing['investment_range'])) {
            $cardValue = CrmRules::parseMoneyBR($briefing['investment_range']);
        }

        // Um card por lead no board: se já existe, devolve o card existente.
        $column = $crmModel->findColumn($columnId);
        $existingCard = $crmModel->findContactCardInBoard($contactId, $column['board_id'] ?? null);
        if ($existingCard) {
            $this->json(['success' => true, 'card_id' => $existingCard, 'already_exists' => true]);
        }

        $user = $this->currentUser();
        $cardId = $crmModel->createCard([
            'column_id' => $columnId,
            'contact_id' => $contactId,
            'title' => $contact['contact_name'] ?: $contact['push_name'] ?: $contact['phone'],
            'phone' => $contact['phone'],
            'value' => $cardValue,
            'assigned_to' => $contact['assigned_to'],
            'created_by' => $user['id'],
        ]);

        $this->json(['success' => true, 'card_id' => $cardId]);
    }

    /**
     * API: Notificações de novas mensagens (para polling global em outras telas)
     * Retorna mensagens não lidas de contatos atribuídos ao usuário ou em_atendimento
     */
    public function notifications()
    {
        $this->requireRole(['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']);
        $user = $this->currentUser();

        $db = Database::getInstance();

        // Menções ao nosso número em grupos ("@"). Grupos não têm dono, então o
        // aviso vai para quem usa a instância: a vinculada ao usuário ou as
        // compartilhadas (sem usuário vinculado).
        $notifications = [];
        $mentionContactIds = [];
        try {
            $mentionInstances = array_column($db->fetchAll(
                "SELECT id FROM whatsapp_instances WHERE user_id = ? OR user_id IS NULL",
                [$user['id']]
            ), 'id');
            foreach ($this->contactModel->getUnreadMentionNotifications($mentionInstances, 5) as $row) {
                $preview = $row['message_text'] ?: ('[' . $row['message_type'] . ']');
                if (mb_strlen($preview) > 60) $preview = mb_substr($preview, 0, 60) . '...';
                $mentionContactIds[(int) $row['contact_id']] = true;
                $notifications[] = [
                    'contact_id' => $row['contact_id'],
                    'contact_name' => $row['contact_name'] ?: ($row['phone'] ?: 'Grupo'),
                    'message' => $preview,
                    'sender_name' => $row['sender_name'],
                    'timestamp' => $row['timestamp'],
                    'unread_count' => $row['unread_count'],
                    'mention_count' => (int) $row['mention_count'],
                    'is_mention' => true,
                ];
            }
        } catch (\Throwable $e) { /* sem menções: segue com as não lidas */ }

        $instance = $this->getUserInstance();
        if (!$instance) {
            $this->json($notifications);
            return;
        }

        // Buscar contatos com mensagens não lidas atribuídos a mim (ou em_atendimento sem atribuição)
        $contacts = $db->fetchAll(
            "SELECT c.id, c.contact_name, c.push_name, c.phone, c.unread_count
             FROM whatsapp_contacts c
             WHERE c.instance_id = ? AND c.unread_count > 0 
             AND (c.assigned_to = ? OR (c.assigned_to IS NULL AND c.service_status = 'em_atendimento'))
             ORDER BY c.last_message_at DESC
             LIMIT 5",
            [$instance['id'], $user['id']]
        );

        foreach ($contacts as $contact) {
            // A conversa já saiu como menção: não repete o mesmo aviso.
            if (isset($mentionContactIds[(int) $contact['id']])) continue;

            // Pegar última mensagem não lida
            $lastMsg = $db->fetch(
                "SELECT message_text, message_type, sender_name, timestamp 
                 FROM whatsapp_messages 
                 WHERE contact_id = ? AND from_me = 0 AND is_read = 0
                 ORDER BY id DESC LIMIT 1",
                [$contact['id']]
            );

            if ($lastMsg) {
                $name = $contact['contact_name'] ?: $contact['push_name'] ?: $contact['phone'] ?: 'Desconhecido';
                $preview = $lastMsg['message_text'] ?: ('[' . $lastMsg['message_type'] . ']');
                if (mb_strlen($preview) > 60) $preview = mb_substr($preview, 0, 60) . '...';

                $notifications[] = [
                    'contact_id' => $contact['id'],
                    'contact_name' => $name,
                    'message' => $preview,
                    'sender_name' => $lastMsg['sender_name'],
                    'timestamp' => $lastMsg['timestamp'],
                    'unread_count' => $contact['unread_count'],
                ];
            }
        }

        $this->json($notifications);
    }

    // =====================================================================
    // WEBHOOKS DE ENTRADA (empresas externas disparam envios de WhatsApp)
    // =====================================================================

    /** Papéis da equipe que administram os webhooks (mesma régua do módulo). */
    private const WEBHOOK_ADMIN_ROLES = ['super_admin', 'developer', 'attendant', 'analyst', 'comercial', 'marketing', 'whatsapp_agent'];

    /**
     * API: lista os webhooks (com empresas e instâncias disponíveis para os
     * selects do formulário). Usado para montar a tela de gestão.
     */

    /**
     * TELA dedicada de gestão de webhooks de entrada (não é mais modal).
     * Renderiza a view; os dados são carregados via webhooksData() (AJAX).
     */
    public function webhooks()
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        $user = $this->currentUser();
        $db = Database::getInstance();

        $companies = $db->fetchAll("SELECT id, name FROM companies ORDER BY name");
        $instances = $db->fetchAll(
            "SELECT id, display_name, instance_name FROM whatsapp_instances ORDER BY is_default DESC, display_name"
        );

        $this->view('whatsapp/webhooks', [
            'user'      => $user,
            'companies' => $companies,
            'instances' => $instances,
        ]);
    }

    /** API (JSON): lista os webhooks (opcionalmente por empresa) para a tela. */
    public function webhooksData()
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        $model = new WhatsappWebhook();

        $companyId = isset($_GET['company_id']) && $_GET['company_id'] !== '' ? (int)$_GET['company_id'] : null;
        $webhooks = $model->getByCompany($companyId);

        foreach ($webhooks as &$w) {
            $w['public_url'] = baseUrl('whatsapp/incoming/' . $w['token']);
            $w['active'] = (int)$w['active'];
            $w['company_id'] = (int)$w['company_id'];
            $w['instance_id'] = $w['instance_id'] !== null ? (int)$w['instance_id'] : null;
        }
        unset($w);

        $this->json(['webhooks' => $webhooks]);
    }

    /**
     * API: cria um webhook JÁ com link gerado, com o mínimo (empresa). Nome
     * automático "Webhook N", inativo (modo teste), mapeamento padrão. Devolve o
     * registro completo para a tela abrir o detalhe e mostrar a URL na hora.
     */
    public function quickCreateWebhook()
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }
        $user = $this->currentUser();
        $model = new WhatsappWebhook();
        $db = Database::getInstance();

        $companyId = (int)($_POST['company_id'] ?? 0);
        if ($companyId <= 0) $this->json(['error' => 'Selecione a empresa.'], 400);

        // Nome automático sequencial por empresa (editável depois).
        $count = $db->fetch("SELECT COUNT(*) AS c FROM whatsapp_webhooks WHERE company_id = ?", [$companyId]);
        $n = (int)($count['c'] ?? 0) + 1;

        $id = (int) $model->create([
            'company_id'       => $companyId,
            'instance_id'      => null,
            'name'             => 'Webhook ' . $n,
            'token'            => $model->generateUniqueToken(),
            'phone_field'      => 'phone',
            'name_field'       => 'name',
            'email_field'      => 'email',
            'message_field'    => 'message',
            'message_template' => null,
            'active'           => 0, // nasce em modo teste
            'created_by'       => $user['id'],
        ]);

        $w = $model->findById($id);
        $w['public_url'] = baseUrl('whatsapp/incoming/' . $w['token']);
        $w['active'] = (int)$w['active'];
        $w['company_id'] = (int)$w['company_id'];
        $w['instance_id'] = $w['instance_id'] !== null ? (int)$w['instance_id'] : null;

        $this->json(['success' => true, 'webhook' => $w]);
    }

    /**
     * API: dispara um POST de TESTE no próprio endpoint de recebimento do
     * webhook (simula o sistema externo), para o usuário ver a requisição
     * chegar na tela e mapear os campos. Usa um payload de exemplo (ou o enviado
     * no corpo em 'payload'). Server-side, então não depende de o navegador
     * alcançar a URL pública.
     */
    public function sendTestPayload($id = null)
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $model = new WhatsappWebhook();
        $webhook = $model->findById($id);
        if (!$webhook) $this->json(['error' => 'Webhook não encontrado.'], 404);

        // Payload de teste: usa o enviado pelo usuário (campo 'payload' com JSON)
        // ou um exemplo padrão com os campos mais comuns.
        $custom = trim($_POST['payload'] ?? '');
        if ($custom !== '') {
            $payload = json_decode($custom, true);
            if (!is_array($payload)) $this->json(['error' => 'JSON de teste inválido.'], 400);
        } else {
            $payload = [
                'phone'   => '11999998888',
                'name'    => 'Cliente Teste',
                'email'   => 'teste@exemplo.com',
                'message' => 'Mensagem de teste do webhook',
            ];
        }

        $url = baseUrl('whatsapp/incoming/' . $webhook['token']);
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'User-Agent: helpdeskON-webhook-test/1'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            $this->json(['error' => 'Falha ao enviar teste: ' . $err], 502);
        }
        $this->json(['success' => true, 'http_code' => $httpCode, 'response' => json_decode((string)$resp, true)]);
    }

    /** API: cria ou atualiza um webhook (POST, JSON de resposta). */
    public function saveWebhook()
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $user = $this->currentUser();
        $model = new WhatsappWebhook();

        $id         = $_POST['id'] ?? null;
        $companyId  = (int)($_POST['company_id'] ?? 0);
        $name       = trim($_POST['name'] ?? '');
        $instanceId = ($_POST['instance_id'] ?? '') !== '' ? (int)$_POST['instance_id'] : null;

        if ($companyId <= 0) $this->json(['error' => 'Selecione a empresa.'], 400);
        if ($name === '')    $this->json(['error' => 'Informe um nome para o webhook.'], 400);

        $data = [
            'company_id'       => $companyId,
            'instance_id'      => $instanceId,
            'name'             => $name,
            // Mapeamento de campos (padrões sensatos quando não informados).
            'phone_field'      => trim($_POST['phone_field'] ?? '') ?: 'phone',
            'name_field'       => trim($_POST['name_field'] ?? '') ?: null,
            'email_field'      => trim($_POST['email_field'] ?? '') ?: null,
            'message_field'    => trim($_POST['message_field'] ?? '') ?: null,
            'message_template' => trim($_POST['message_template'] ?? '') ?: null,
            'active'           => isset($_POST['active']) ? (!empty($_POST['active']) ? 1 : 0) : 1,
        ];

        if ($id) {
            if (!$model->findById($id)) $this->json(['error' => 'Webhook não encontrado.'], 404);
            $model->update($id, $data);
        } else {
            $data['token'] = $model->generateUniqueToken();
            $data['created_by'] = $user['id'];
            $id = $model->create($data);
        }

        $saved = $model->findById($id);
        $this->json([
            'success'    => true,
            'id'         => (int)$id,
            'token'      => $saved['token'],
            'public_url' => baseUrl('whatsapp/incoming/' . $saved['token']),
        ]);
    }

    /** API: ativa/inativa um webhook. */
    public function toggleWebhook($id = null)
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $model = new WhatsappWebhook();
        $new = $model->toggleActive($id);
        if ($new === false) $this->json(['error' => 'Webhook não encontrado.'], 404);
        $this->json(['success' => true, 'active' => (int)$new]);
    }

    /** API: exclui um webhook (as requests caem por cascade). */
    public function deleteWebhook($id = null)
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        (new WhatsappWebhook())->delete($id);
        $this->json(['success' => true]);
    }

    /**
     * API: lista as requisições recebidas de um webhook, para a visualização ao
     * vivo. Suporta ?after_id= para o polling incremental.
     */
    public function webhookRequests($id = null)
    {
        $this->requireRole(self::WEBHOOK_ADMIN_ROLES);
        if (!$id) $this->json(['error' => 'ID obrigatório'], 400);

        $afterId = (int)($_GET['after_id'] ?? 0);
        $rows = (new WhatsappWebhookRequest())->getByWebhook($id, $afterId);

        // Contadores do dia (volume real): em produção não gravamos cada
        // sucesso, então estes números refletem o tráfego mesmo quando a lista
        // de requisições mostra só as falhas.
        $stats = (new WhatsappWebhookStat())->today((int)$id);

        // No modo incremental devolvemos em ordem crescente; na carga inicial o
        // model devolve DESC — o front sabe lidar com ambos pelo id.
        $this->json(['requests' => $rows, 'stats' => $stats]);
    }

    /**
     * ENDPOINT PÚBLICO: recebe o POST de um sistema externo.
     *
     * NÃO exige login/CSRF/API key (é chamado por sistemas de terceiros). A
     * autorização é pelo TOKEN na URL, que identifica o webhook/empresa. Aceita
     * JSON no corpo (ou form-urlencoded como fallback). Grava a request e
     * dispara o processamento (envio) de forma best-effort, respondendo rápido.
     *
     * Rota: POST /whatsapp/incoming/{token}
     */
    public function incoming($token = null)
    {
        // Resposta sempre JSON e sem depender de sessão.
        header('Content-Type: application/json; charset=utf-8');

        $token = trim((string)$token);
        if ($token === '') {
            http_response_code(400);
            echo json_encode(['error' => 'token ausente']);
            exit;
        }

        // Resolve por token (ATIVO ou INATIVO). Webhook inativo funciona como
        // MODO TESTE: registra a requisição para o usuário mapear os campos a
        // partir do payload real, mas NÃO envia nada no WhatsApp.
        $webhookModel = new WhatsappWebhook();
        $webhook = $webhookModel->findByToken($token);
        if (!$webhook) {
            http_response_code(404);
            echo json_encode(['error' => 'webhook não encontrado']);
            exit;
        }
        $isActive = ((int)($webhook['active'] ?? 0) === 1);

        // Lê o corpo: tenta JSON; cai para form-urlencoded ($_POST) se necessário.
        $raw = file_get_contents('php://input');
        $payload = json_decode((string)$raw, true);
        if (!is_array($payload)) {
            $payload = $_POST ?: [];
            if (empty($raw) && !empty($_POST)) {
                $raw = json_encode($_POST, JSON_UNESCAPED_UNICODE);
            }
        }

        $reqModel  = new WhatsappWebhookRequest();
        $statModel = new WhatsappWebhookStat();
        $webhookId = (int)$webhook['id'];

        // Interpreta já na entrada (para extrair telefone/nome/mensagem).
        $interpreted = WebhookRules::interpret(is_array($payload) ? $payload : [], $webhook);
        $sendable = WebhookRules::isSendable($interpreted);

        // Toda requisição conta no resumo diário (barato, uma linha por dia).
        $statModel->bump($webhookId, 'received');

        // Helper: grava a requisição completa (payload + extraídos) com um status.
        // Usado no MODO TESTE (tudo) e em PRODUÇÃO só quando FALHA.
        $persist = function (string $status, ?string $errMsg, int $sentCount = 0) use ($reqModel, $webhookId, $raw, $interpreted) {
            return (int) $reqModel->create([
                'webhook_id'     => $webhookId,
                'source_ip'      => $this->clientIp(),
                'raw_payload'    => mb_substr((string)$raw, 0, 65000),
                'parsed_phones'  => json_encode($interpreted['phones'], JSON_UNESCAPED_UNICODE),
                'parsed_name'    => mb_substr($interpreted['name'], 0, 255) ?: null,
                'parsed_email'   => mb_substr($interpreted['email'], 0, 255) ?: null,
                'parsed_message' => $interpreted['message'] ?: null,
                'status'         => $status,
                'sent_count'     => $sentCount,
                'error_message'  => $errMsg,
                'processed_at'   => date('Y-m-d H:i:s'),
            ]);
        };

        // ───────── MODO TESTE (webhook inativo) ─────────
        // Registra a requisição (para o usuário ver o payload e mapear) e NÃO
        // envia nada. É o único modo em que gravamos requisições de sucesso.
        if (!$isActive) {
            $requestId = $persist('received', null);
            http_response_code(200);
            echo json_encode([
                'status'     => 'received',
                'mode'       => 'test',
                'processed'  => false,
                'request_id' => $requestId,
                'note'       => 'Webhook inativo (modo teste): requisição registrada, nada enviado. Ative para enviar no WhatsApp.',
            ]);
            exit;
        }

        // ───────── PRODUÇÃO (webhook ativo) ─────────
        // Alto volume: NÃO gravamos requisições de sucesso. Só registramos as
        // que FALHAM (para investigação). Sempre atualizamos o contador diário.

        // Sem telefone/mensagem válidos: é uma falha de payload -> registra.
        if (!$sendable) {
            $statModel->bump($webhookId, 'failed');
            $persist('failed', 'Sem telefone e/ou mensagem válidos no payload.');
            http_response_code(202);
            echo json_encode(['status' => 'received', 'processed' => false, 'reason' => 'skipped']);
            exit;
        }

        // Envia direto (sem gravar request antes).
        $r = ['sent' => 0, 'total' => count($interpreted['phones']), 'errors' => $interpreted['phones']];
        try {
            $r = $this->dispatchSend($webhook, $interpreted['phones'], $interpreted['message'], $interpreted['name']);
        } catch (\Throwable $e) {
            if (class_exists('Logger')) {
                Logger::error('[Webhook incoming] falha ao enviar', ['webhook' => $webhookId, 'error' => $e->getMessage()]);
            }
        }

        if ($r['sent'] > 0) {
            $statModel->bump($webhookId, 'sent', $r['sent']);
        }
        $failedCount = max(0, $r['total'] - $r['sent']);
        if ($failedCount > 0) {
            // Houve falha (parcial ou total): conta e GRAVA a requisição para análise.
            $statModel->bump($webhookId, 'failed', $failedCount);
            $errMsg = 'Falha ao enviar para: ' . implode(', ', array_slice($r['errors'], 0, 10));
            $persist('failed', mb_substr($errMsg, 0, 500), $r['sent']);
        }

        http_response_code(200);
        echo json_encode([
            'status'    => 'received',
            'processed' => true,
            'sent'      => $r['sent'],
            'total'     => $r['total'],
        ]);
        exit;
    }

    /**
     * Processa UMA request já registrada: monta a mensagem (já em parsed_message)
     * e envia para cada telefone. Atualiza status/attempts/sent_count. Reusável
     * pelo endpoint inline e pelo cron. Retorna ['sent'=>int,'total'=>int].
     */
    public function processWebhookRequest(int $requestId): array
    {
        $reqModel = new WhatsappWebhookRequest();
        $req = $reqModel->findById($requestId);
        if (!$req) return ['sent' => 0, 'total' => 0];

        $webhook = (new WhatsappWebhook())->findById($req['webhook_id']);
        if (!$webhook) {
            $reqModel->updateStatus($requestId, [
                'status' => 'failed',
                'attempts' => (int)$req['attempts'] + 1,
                'error_message' => 'Webhook do request não existe mais.',
                'processed_at' => date('Y-m-d H:i:s'),
            ]);
            return ['sent' => 0, 'total' => 0];
        }

        $phones = json_decode((string)($req['parsed_phones'] ?? '[]'), true);
        if (!is_array($phones)) $phones = [];
        $message = (string)($req['parsed_message'] ?? '');
        $name = $req['parsed_name'] ?? null;

        if (empty($phones) || trim($message) === '') {
            $reqModel->updateStatus($requestId, [
                'status' => 'skipped',
                'attempts' => (int)$req['attempts'] + 1,
                'error_message' => 'Sem telefone e/ou mensagem para enviar.',
                'processed_at' => date('Y-m-d H:i:s'),
            ]);
            return ['sent' => 0, 'total' => count($phones)];
        }

        // Marca em processamento (evita reprocessamento concorrente simples).
        $reqModel->updateStatus($requestId, ['status' => 'processing', 'attempts' => (int)$req['attempts'] + 1]);

        $r = $this->dispatchSend($webhook, $phones, $message, $name);

        $status = $r['sent'] === 0 ? 'failed' : 'sent';
        $errMsg = $r['errors'] ? ('Falha ao enviar para: ' . implode(', ', array_slice($r['errors'], 0, 10))) : null;

        $reqModel->updateStatus($requestId, [
            'status'        => $status,
            'sent_count'    => $r['sent'],
            'error_message' => $errMsg ? mb_substr($errMsg, 0, 500) : null,
            'processed_at'  => date('Y-m-d H:i:s'),
        ]);

        return ['sent' => $r['sent'], 'total' => $r['total']];
    }

    /**
     * Envia a mensagem para a lista de telefones e devolve o resultado SEM tocar
     * no banco (não grava request). Usado tanto no caminho de produção do
     * incoming() (que só grava quando falha) quanto por processWebhookRequest().
     *
     * @return array{sent:int,total:int,errors:array}
     */
    private function dispatchSend(array $webhook, array $phones, string $message, ?string $name): array
    {
        $sent = 0;
        $errors = [];
        foreach ($phones as $phone) {
            try {
                if ($this->sendWebhookMessage($webhook, (string)$phone, $message, $name)) {
                    $sent++;
                } else {
                    $errors[] = $phone;
                }
            } catch (\Throwable $e) {
                $errors[] = $phone;
                if (class_exists('Logger')) {
                    Logger::error('[Webhook] envio falhou', ['phone' => $phone, 'error' => $e->getMessage()]);
                }
            }
        }
        return ['sent' => $sent, 'total' => count($phones), 'errors' => $errors];
    }

    /**
     * Envia a mensagem do webhook para um número. Usa a instância configurada no
     * webhook quando houver; caso contrário, cai no envio pela instância padrão
     * (WhatsappNotifier). Retorna bool de sucesso.
     */
    private function sendWebhookMessage(array $webhook, string $phone, string $message, ?string $name): bool
    {
        // Sem instância específica -> instância padrão (grava no chat também).
        if (empty($webhook['instance_id'])) {
            return WhatsappNotifier::sendToPhone($phone, $message, $name);
        }

        // Instância específica da empresa.
        $api = EvolutionApi::fromInstance((int)$webhook['instance_id']);
        if (!$api) {
            // Fallback defensivo: tenta a padrão.
            return WhatsappNotifier::sendToPhone($phone, $message, $name);
        }
        $jid = $api->normalizeJid($api->normalizeNumber($phone));
        $result = $api->sendText($jid, $message);
        if (!empty($result['error']) || empty($result['key'])) {
            return false;
        }
        return true;
    }

    // =====================================================================
    // TESTE DE ENVIO: mensagem repetida a cada N minutos por uma ou mais conexões
    // (migration 181; regras em WhatsappSendTestRules; execução em WhatsappSendTestRunner).
    // =====================================================================

    private const SEND_TEST_ROLES = ['super_admin'];

    /** Tela de configuração dos testes de envio. */
    public function sendTests()
    {
        $this->requireRole(self::SEND_TEST_ROLES);
        $this->view('whatsapp/send_tests', ['user' => $this->currentUser()]);
    }

    /** JSON: testes, conexões disponíveis e se a migration 181 já foi aplicada. */
    public function sendTestsData()
    {
        $this->requireRole(self::SEND_TEST_ROLES);
        $model = new WhatsappSendTest();
        if (!$model->isInstalled()) {
            $this->json(['installed' => false, 'tests' => [], 'instances' => []]);
        }

        $instances = $model->instances();
        $labels = [];
        foreach ($instances as $i) {
            $labels[(int)$i['id']] = (string)($i['display_name'] ?: $i['instance_name']);
        }

        $tests = [];
        foreach ($model->all() as $t) {
            $tests[] = $this->sendTestRow($t, $labels);
        }
        $this->json([
            'installed' => true,
            'tests' => $tests,
            'instances' => array_map(fn($i) => [
                'id' => (int)$i['id'],
                'label' => $labels[(int)$i['id']],
                'phone' => $i['owner_phone'],
                'status' => $i['connection_status'],
            ], $instances),
            'defaults' => [
                'interval' => WhatsappSendTestRules::DEFAULT_INTERVAL,
                'message' => WhatsappSendTestRules::defaultMessage(),
            ],
        ]);
    }

    /** Linha do teste no formato que a tela consome. */
    private function sendTestRow(array $t, array $instanceLabels): array
    {
        $ids = WhatsappSendTestRules::parseInstanceIds($t['instance_ids']);
        return [
            'id' => (int)$t['id'],
            'name' => $t['name'],
            'phone' => $t['phone'],
            'message' => $t['message'],
            'instance_ids' => $ids,
            'instance_labels' => array_map(fn($id) => $instanceLabels[$id] ?? ('conexão #' . $id . ' (removida)'), $ids),
            'mode' => $t['mode'],
            'interval_minutes' => (int)$t['interval_minutes'],
            'interval_label' => WhatsappSendTestRules::intervalLabel((int)$t['interval_minutes']),
            'is_active' => (int)$t['is_active'],
            'next_run_at' => $t['next_run_at'],
            'last_run_at' => $t['last_run_at'],
            'sent_count' => (int)$t['sent_count'],
            'fail_count' => (int)$t['fail_count'],
        ];
    }

    /** Cria (sem id) ou edita (com id) um teste. Novo teste nasce desligado. */
    public function saveSendTest()
    {
        $this->requireRole(self::SEND_TEST_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }
        $model = new WhatsappSendTest();
        if (!$model->isInstalled()) {
            $this->json(['error' => 'Aplique a migration 181 (tabelas do teste de envio) antes de usar.'], 409);
        }

        $validIds = array_map(fn($i) => (int)$i['id'], $model->instances());
        $v = WhatsappSendTestRules::validate($_POST, $validIds);
        if (!$v['ok']) {
            $this->json(['error' => $v['error']], 422);
        }

        $id = (int)($_POST['id'] ?? 0);
        $now = new \DateTimeImmutable();
        if ($id > 0) {
            $current = $model->findById($id);
            if (!$current) {
                $this->json(['error' => 'Teste não encontrado.'], 404);
            }
            $data = $v['data'];
            // Teste ligado: o próximo envio nunca fica além de "agora + novo intervalo".
            if ((int)$current['is_active'] === 1) {
                $cap = WhatsappSendTestRules::nextRunAt($now, (int)$data['interval_minutes']);
                $cur = $current['next_run_at'];
                $data['next_run_at'] = ($cur === null || $cur > $cap) ? $cap : $cur;
            }
            $model->update($id, $data);
        } else {
            $id = $model->create($v['data'], (int)($this->currentUser()['id'] ?? 0) ?: null);
        }
        $this->json(['success' => true, 'id' => $id]);
    }

    /** Liga ou desliga o teste. Ao ligar, o primeiro envio sai no próximo ciclo do cron. */
    public function toggleSendTest($id = null)
    {
        $this->requireRole(self::SEND_TEST_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $model = new WhatsappSendTest();
        $test = $model->findById($id);
        if (!$test) {
            $this->json(['error' => 'Teste não encontrado.'], 404);
        }
        $active = !((int)$test['is_active'] === 1);
        $model->setActive($id, $active, new \DateTimeImmutable());
        $this->json(['success' => true, 'is_active' => $active ? 1 : 0]);
    }

    public function deleteSendTest($id = null)
    {
        $this->requireRole(self::SEND_TEST_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        (new WhatsappSendTest())->delete($id);
        $this->json(['success' => true]);
    }

    /** "Enviar agora": faz um disparo na hora (segue o rodízio) sem mudar o horário do próximo. */
    public function runSendTestNow($id = null)
    {
        $this->requireRole(self::SEND_TEST_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $model = new WhatsappSendTest();
        if (!$model->findById($id)) {
            $this->json(['error' => 'Teste não encontrado.'], 404);
        }
        $r = (new WhatsappSendTestRunner(null, $model))->runNow((int)$id);
        $this->json(['success' => true, 'sent' => $r['sent'], 'failed' => $r['failed'], 'results' => $r['results']]);
    }

    /** Últimos envios do teste (sucesso ou falha, com o motivo). */
    public function sendTestLogs($id = null)
    {
        $this->requireRole(self::SEND_TEST_ROLES);
        if (!$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $rows = (new WhatsappSendTest())->logs((int)$id, 50);
        $this->json(['logs' => array_map(fn($l) => [
            'id' => (int)$l['id'],
            'at' => $l['created_at'],
            'instance' => $l['instance_label'],
            'phone' => $l['phone'],
            'message' => $l['message'],
            'ok' => (int)$l['ok'],
            'error' => $l['error'],
            'source' => $l['source'],
        ], $rows)]);
    }

    /** IP de origem da requisição (considera proxies comuns, de forma defensiva). */
    private function clientIp(): string
    {
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
            // X-Forwarded-For pode conter lista; pega o primeiro.
            trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]),
            $_SERVER['REMOTE_ADDR'] ?? '',
        ];
        foreach ($candidates as $ip) {
            $ip = trim((string)$ip);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return mb_substr($ip, 0, 45);
            }
        }
        return '';
    }
}

