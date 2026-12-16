<?php

class MarketingController extends Controller
{
    private $itemModel;

    // Papéis com acesso ao módulo
    private $accessRoles = ['super_admin', 'marketing'];

    // Status válidos, em ordem de fluxo. Fonte única: MarketingRules.
    public static $statuses = MarketingRules::STATUSES;

    // Rótulos amigáveis dos status (para mensagens de notificação)
    public static $statusLabels = MarketingRules::STATUS_LABELS;

    public function __construct()
    {
        $this->itemModel = new MarketingItem();
    }

    /** Trabalho lento (WhatsApp, Zernio) que roda depois de responder ao navegador. */
    private $deferred = [];

    private function defer(callable $work): void
    {
        $this->deferred[] = $work;
    }

    /** Responde e, se houver trabalho adiado, libera a tela antes de executá-lo. */
    protected function json($data, $code = 200)
    {
        if (!$this->deferred) parent::json($data, $code);
        $this->respondAndContinue($data, $code);
        $this->runDeferred();
        exit;
    }

    private function runDeferred(): void
    {
        while ($work = array_shift($this->deferred)) {
            try {
                $work();
            } catch (\Throwable $e) {
                Logger::error('marketing: tarefa depois da resposta', ['error' => $e->getMessage()]);
            }
        }
    }

    private function isAdmin()
    {
        return ($this->currentUser()['role'] ?? '') === 'super_admin';
    }

    // Verifica se o usuário pode editar o item (admin ou responsável)
    private function canManage($item)
    {
        $user = $this->currentUser();
        if ($user['role'] === 'super_admin') return true;
        return $item && $item['assigned_to'] == $user['id'];
    }

    // Página principal — Calendário | Pendências | Aprovações
    public function index()
    {
        $this->requireRole($this->accessRoles);
        $user = $this->currentUser();

        $userModel = new User();
        // Responsáveis possíveis: marketing + super_admin
        $team = $userModel->getByRoles(['super_admin', 'marketing']);
        // Aprovadores: sempre administradores
        $approvers = $userModel->getByRoles(['super_admin']);

        $this->view('marketing/index', [
            'user' => $user,
            'team' => $team,
            'approvers' => $approvers,
            'isAdmin' => $this->isAdmin(),
            'zernioAccounts' => $this->safeZernioAccounts(),
        ]);
    }

    /**
     * Tela "Nova publicação": várias contas, formato por rede, pré-visualização e
     * ajuste de mídia. Cada conta+formato vira um item (via create/upload/submit).
     * GET marketing/compose?date=Y-m-d
     */
    public function compose()
    {
        $this->requireRole($this->accessRoles);
        $accounts = $this->safeZernioAccounts();
        $date = (string) ($_GET['date'] ?? '');
        $this->view('marketing/compose', [
            'user' => $this->currentUser(),
            'isAdmin' => $this->isAdmin(),
            'accounts' => $accounts,
            'formats' => SocialFormatRules::catalog(array_column($accounts, 'platform')),
            'canReframe' => VideoReframer::available(),
            'prefillDate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '',
        ]);
    }

    /**
     * Tela de revisão de um post: edição, pré-visualização da rede e decisão.
     * GET marketing/review/{id}?from=aba
     */
    public function review($id = null)
    {
        $this->requireRole($this->accessRoles);
        $item = $id ? $this->itemModel->findById((int) $id) : null;
        if (!$item) $this->redirect('marketing');

        $accounts = $this->safeZernioAccounts();
        // Conta desativada depois: continua aparecendo no post que já a usa.
        if ($item['zernio_account_id'] && !in_array((int) $item['zernio_account_id'], array_map('intval', array_column($accounts, 'id')), true)) {
            $own = (new ZernioAccount())->findById($item['zernio_account_id']);
            if ($own) $accounts[] = $own;
        }
        $from = preg_match('/^[a-z_]{1,30}$/', (string) ($_GET['from'] ?? '')) ? $_GET['from'] : 'calendario';
        $this->view('marketing/review', [
            'user' => $this->currentUser(),
            'isAdmin' => $this->isAdmin(),
            'canManage' => $this->canManage($item),
            'item' => $item,
            'attachments' => $this->itemModel->getAttachments($item['id']),
            'history' => $this->itemModel->getHistory($item['id']),
            'accounts' => $accounts,
            'formats' => SocialFormatRules::catalog(array_merge(array_column($accounts, 'platform'), ['instagram'])),
            'from' => $from,
            'nextId' => $this->isAdmin() && $from === 'aprovacoes' ? $this->itemModel->nextAwaiting((int) $item['id']) : null,
        ]);
    }

    // API (admin): quem recebe os avisos de aprovação. GET lê; POST grava recipients[] e reminders.
    public function approvalAlerts()
    {
        $this->requireRole(['super_admin']);
        $admins = (new MarketingApprovalNotifier())->admins();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $ids = array_values(array_intersect(array_map('intval', (array) ($_POST['recipients'] ?? [])), array_map('intval', array_column($admins, 'id'))));
            if (!$ids) $this->json(['error' => 'Escolha ao menos um administrador.'], 422);
            // Todos marcados = vazio: administradores novos entram sozinhos.
            Config::set('marketing_approval_recipients', count($ids) === count($admins) ? '' : implode(',', $ids));
            Config::set('marketing_approval_reminders', !empty($_POST['reminders']) ? '1' : '0');
        }
        $on = array_map('intval', array_column(MarketingApprovalRules::recipients($admins, MarketingApprovalNotifier::selectedIds()), 'id'));
        $this->json([
            'success' => true,
            'reminders' => MarketingApprovalNotifier::remindersEnabled(),
            'admins' => array_map(fn($a) => [
                'id' => (int) $a['id'], 'name' => $a['name'], 'phone' => (string) $a['phone'],
                'receives' => in_array((int) $a['id'], $on, true),
            ], $admins),
        ]);
    }

    // API (admin): WhatsApp de teste para quem está logado, com o motivo quando falha.
    public function testApprovalAlert()
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        $me = (new User())->findById($this->currentUser()['id']);
        if (empty($me['phone'])) $this->json(['error' => 'Você não tem telefone cadastrado. Cadastre em Minha Conta.'], 422);
        $ok = WhatsappNotifier::sendToPhone($me['phone'], "🔔 *Teste*\n\nOs avisos de aprovação do Marketing chegam neste número.", $me['name']);
        if (!$ok) $this->json(['error' => 'Não enviado: ' . (WhatsappNotifier::lastError() ?: 'motivo desconhecido') . '.'], 502);
        $this->json(['success' => true]);
    }

    /**
     * Ajusta a proporção de um vídeo anexado ao formato (FFmpeg) e troca o arquivo.
     * POST marketing/reframeVideo/{attId}  w, h, fit (fill|fit), fx, fy (0..1)
     */
    public function reframeVideo($attId = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$attId) $this->json(['error' => 'Requisição inválida'], 400);
        $att = $this->itemModel->findAttachment($attId);
        if (!$att) $this->json(['error' => 'Anexo não encontrado'], 404);
        $item = $this->itemModel->findById($att['item_id']);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);
        if (ZernioRules::attachmentKind($att['file_name'], $att['file_type']) !== 'video') $this->json(['error' => 'O anexo não é um vídeo.'], 422);

        $w = (int) ($_POST['w'] ?? 0);
        $h = (int) ($_POST['h'] ?? 0);
        if ($w < 100 || $h < 100 || $w > 4096 || $h > 4096) $this->json(['error' => 'Tamanho inválido.'], 422);
        $fit = ($_POST['fit'] ?? 'fill') === 'fit' ? 'fit' : 'fill';

        $in = PUBLIC_PATH . '/' . ltrim($att['file_path'], '/');
        $rel = 'uploads/marketing/' . uniqid() . '_' . time() . '_' . $w . 'x' . $h . '.mp4';
        $r = VideoReframer::run($in, PUBLIC_PATH . '/' . $rel, $w, $h, $fit, (float) ($_POST['fx'] ?? 0.5), (float) ($_POST['fy'] ?? 0.5));
        if (!$r['ok']) $this->json(['error' => $r['error']], 422);

        $name = preg_replace('/\.[^.]+$/', '', (string) $att['file_name']) . '.mp4';
        Database::getInstance()->update('marketing_attachments', [
            'file_path' => $rel, 'file_name' => $name, 'file_type' => 'video/mp4', 'file_size' => (int) filesize(PUBLIC_PATH . '/' . $rel),
        ], 'id = ?', [(int) $attId]);
        @unlink($in);
        $this->itemModel->addHistory($att['item_id'], $this->currentUser()['id'], 'updated', "Vídeo ajustado para {$w}×{$h} (" . ($fit === 'fit' ? 'com bordas' : 'cortado') . ').');
        $this->json(['success' => true, 'attachment' => $this->itemModel->findAttachment($attId)]);
    }

    // API: eventos do calendário + datas comemorativas (JSON)
    public function calendar()
    {
        $this->requireRole($this->accessRoles);
        $user = $this->currentUser();

        $start = $_GET['start'] ?? date('Y-m-01');
        $end = $_GET['end'] ?? date('Y-m-t 23:59:59');

        $filters = [];
        // Marketing enxerga tudo do calendário, mas pode filtrar por si mesmo se quiser
        if (!empty($_GET['assigned_to'])) $filters['assigned_to'] = $_GET['assigned_to'];
        if (!empty($_GET['status'])) $filters['status'] = $_GET['status'];

        $items = $this->itemModel->getForCalendar($start . ' 00:00:00', $end . ' 23:59:59', $filters);
        $holidays = $this->itemModel->getHolidays(substr($start, 0, 10), substr($end, 0, 10));

        $events = array_map(function ($it) {
            return [
                'id' => $it['id'],
                'title' => $it['title'],
                'scheduled_at' => $it['scheduled_at'],
                'status' => $it['status'],
                'social_network' => $it['social_network'],
                'assigned_name' => $it['assigned_name'] ?? 'Sem responsável',
                // Sinaliza ajustes solicitados (em produção com observação de revisão)
                'has_changes' => ($it['status'] === 'em_producao' && !empty($it['review_notes'])) ? 1 : 0,
            ];
        }, $items);

        $this->json(['events' => $events, 'holidays' => $holidays]);
    }

    // API: listar itens por seção (pendencias/aprovacoes)
    public function items()
    {
        $this->requireRole($this->accessRoles);
        $user = $this->currentUser();
        $section = $_GET['section'] ?? 'pendencias';

        $filters = [];
        // Marketing só vê os próprios itens nas listas
        if ($user['role'] === 'marketing') {
            $filters['assigned_to'] = $user['id'];
        }

        // Painel visual: todos os itens em andamento, agrupados por status no front
        if ($section === 'painel') {
            $this->json(['items' => $this->itemModel->getBoard($filters)]);
        }

        // Pendências: datas comemorativas do mês + itens em ideia + ajustes solicitados
        if ($section === 'pendencias') {
            $ref = !empty($_GET['ref']) ? $_GET['ref'] : date('Y-m');
            $monthStart = $ref . '-01';
            $monthEnd = date('Y-m-t', strtotime($monthStart));
            $holidays = $this->itemModel->getHolidays($monthStart, $monthEnd);
            $items = $this->itemModel->getPendencias($filters);
            $this->json(['items' => $items, 'holidays' => $holidays, 'ref' => $ref]);
        }

        if (!empty($_GET['status']) && in_array($_GET['status'], self::$statuses)) {
            // Aba de um status específico
            $filters['status'] = $_GET['status'];
        } elseif ($section === 'aprovacoes') {
            // Aprovações: apenas super_admin vê a fila; itens aguardando aprovação
            $filters['status'] = 'aguardando_aprovacao';
        }

        $items = $this->itemModel->getList($filters);
        $this->json(['items' => $items]);
    }

    // API: obter um item com anexos
    public function get($id = null)
    {
        $this->requireRole($this->accessRoles);
        if (!$id) $this->json(['error' => 'ID não informado'], 400);

        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);

        $item['attachments'] = $this->itemModel->getAttachments($id);
        $item['history'] = $this->itemModel->getHistory($id);
        $item['has_image'] = $this->hasImageAttachment($id);
        $item['can_manage'] = $this->canManage($item);
        $item['is_admin'] = $this->isAdmin();
        $this->json(['item' => $item]);
    }

    // API: criar item
    public function create()
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $user = $this->currentUser();
        $title = trim($_POST['title'] ?? '');
        if ($title === '') $this->json(['error' => 'Título obrigatório'], 400);

        // Regra: marketing sempre vira responsável do próprio item.
        // Admin pode escolher; se não escolher, fica sem responsável.
        if ($user['role'] === 'marketing') {
            $assignedTo = $user['id'];
        } else {
            $assignedTo = !empty($_POST['assigned_to']) ? intval($_POST['assigned_to']) : null;
        }

        $isAdmin = $this->isAdmin();
        $status = MarketingRules::normalizeStatus($_POST['status'] ?? '', 'ideia');

        // Bloqueio de permissão: marketing não pode CRIAR já aprovado/rejeitado
        // (mesma regra do update; antes o create aceitava qualquer status válido,
        // furando o fluxo de aprovação).
        if (!MarketingRules::canSetStatus($user['role'], $status)) {
            $this->json(['error' => 'Somente o administrador pode aprovar ou rejeitar o conteúdo.'], 403);
        }

        // Sem imagem, um não-admin não pode criar direto em status avançado.
        // Na criação ainda não há anexo, então qualquer status que exige imagem
        // é rebaixado para rascunho (o upload acontece depois).
        if (!$isAdmin && MarketingRules::requiresImage($status)) {
            $status = 'rascunho';
        }

        // Valida o holiday_id: só grava se existir de fato (evita órfão).
        $holidayId = !empty($_POST['holiday_id']) ? intval($_POST['holiday_id']) : null;
        if ($holidayId && !$this->itemModel->findHoliday($holidayId)) {
            $holidayId = null;
        }

        $data = [
            'title' => $title,
            'scheduled_at' => !empty($_POST['scheduled_at']) ? $_POST['scheduled_at'] : null,
            'assigned_to' => $assignedTo,
            'approver_id' => $this->validApproverId($_POST['approver_id'] ?? null),
            'created_by' => $user['id'],
            'social_network' => trim($_POST['social_network'] ?? '') ?: null,
            'briefing' => trim($_POST['briefing'] ?? '') ?: null,
            'copy' => trim($_POST['copy'] ?? '') ?: null,
            'status' => $status,
            'holiday_id' => $holidayId,
        ];

        // Conta Zernio: a rede já vem da conta; o responsável é quem está logado.
        $zAccount = $this->validZernioAccount($_POST['zernio_account_id'] ?? null);
        if ($zAccount) {
            $data['zernio_account_id'] = $zAccount['id'];
            $data['social_network'] = ucfirst($zAccount['platform']);
            $data['assigned_to'] = $data['assigned_to'] ?: $user['id'];
            $assignedTo = $data['assigned_to'];
        }
        $data['post_type'] = ZernioRules::normalizeType($_POST['post_type'] ?? 'image');

        $id = $this->itemModel->create($data);
        $this->itemModel->addHistory($id, $user['id'], 'created', 'Demanda criada' . ($status === 'rascunho' ? ' como rascunho.' : '.'));
        $item = $this->itemModel->findById($id);

        // Notificar responsável, se houver e for diferente de quem criou
        if ($data['assigned_to'] && $data['assigned_to'] != $user['id']) {
            $this->notify($data['assigned_to'], 'Nova demanda de marketing', "{$user['name']} atribuiu a você a demanda \"{$title}\".");
            // E também no chat WhatsApp do responsável
            $this->notifyWhatsappResponsible($item, "📌 *Nova Demanda de Marketing*", "Você foi definido(a) como responsável por esta demanda.");
        }

        // Notificar o Grupo Padrão de Notificações sobre a nova demanda no calendário
        $this->notifyGroupNewItem($item, $user);

        // Notificar que há uma nova demanda disponível para avaliação.
        // (Rascunhos ainda não vão para avaliação — só demandas em fluxo.)
        if ($item['status'] === 'aguardando_aprovacao') {
            $this->notifyApprovalRequest([$item], $user);
        } elseif ($item['status'] !== 'rascunho') {
            if (!empty($item['approver_id'])) {
                $this->notifyApprover($item, 'nova_demanda', $user);
            } else {
                // Sem aprovador designado: avisa os admins (fila de avaliação).
                $this->notifyAdmins('Nova demanda de marketing', "{$user['name']} criou \"{$title}\" e está disponível para avaliação.");
            }
        }

        $this->json(['success' => true, 'item' => $item]);
    }

    // API: atualizar item
    public function update($id = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);

        $user = $this->currentUser();
        $isAdmin = $this->isAdmin();
        $data = [];

        if (isset($_POST['title'])) $data['title'] = trim($_POST['title']);
        if (isset($_POST['briefing'])) $data['briefing'] = trim($_POST['briefing']) ?: null;
        if (isset($_POST['copy'])) $data['copy'] = trim($_POST['copy']) ?: null;
        if (isset($_POST['social_network'])) $data['social_network'] = trim($_POST['social_network']) ?: null;

        // Conta Zernio e tipo de post: só enquanto o item ainda não foi aprovado/agendado.
        if (!in_array($item['status'], ['aprovado', 'agendado', 'publicado'], true)) {
            if (isset($_POST['zernio_account_id'])) {
                $zAccount = $this->validZernioAccount($_POST['zernio_account_id']);
                $data['zernio_account_id'] = $zAccount ? $zAccount['id'] : null;
                if ($zAccount) $data['social_network'] = ucfirst($zAccount['platform']);
            }
            if (isset($_POST['post_type'])) $data['post_type'] = ZernioRules::normalizeType($_POST['post_type']);
        }

        // Datas e responsáveis: somente admin pode alterar livremente
        if ($isAdmin) {
            if (isset($_POST['scheduled_at'])) $data['scheduled_at'] = $_POST['scheduled_at'] ?: null;
            if (isset($_POST['assigned_to'])) $data['assigned_to'] = $_POST['assigned_to'] ?: null;
        }
        // O responsável também reprograma a data enquanto o item não foi aprovado/agendado
        // (precisa ajustar o horário após uma rejeição ou pedido de ajustes).
        if (!$isAdmin && isset($_POST['scheduled_at']) && !in_array($item['status'], ['aprovado', 'agendado', 'publicado'], true)) {
            $data['scheduled_at'] = $_POST['scheduled_at'] ?: null;
        }
        // Aprovador: quem gerencia a demanda (marketing responsável ou admin) pode definir.
        // Validado no helper para garantir que é um administrador.
        if (isset($_POST['approver_id'])) {
            $data['approver_id'] = $this->validApproverId($_POST['approver_id']);
        }

        // Status: marketing pode mudar entre os status de produção, mas não pode "aprovar".
        $hasImage = $this->hasImageAttachment($id);
        if (isset($_POST['status']) && MarketingRules::isValidStatus($_POST['status'])) {
            $newStatus = $_POST['status'];
            if (!MarketingRules::canSetStatus($user['role'], $newStatus)) {
                $this->json(['error' => 'Somente o administrador pode aprovar ou rejeitar o conteúdo.'], 403);
            }
            // Uma demanda que já passou da aprovação (aprovado/agendado/publicado) NUNCA
            // volta para etapas anteriores por um salvamento comum (edição de conteúdo).
            // Isso evita o bug em que uma tela desatualizada reenvia o status antigo
            // ("aguardando_aprovacao") por cima do status atual. A única forma de reabrir
            // é uma ação explícita: returnToApproval() ou requestChanges().
            // Aqui apenas ignoramos silenciosamente o status recuado e preservamos o atual.
            if (MarketingRules::isBackwardFromApproved($item['status'], $newStatus)) {
                // Não altera o status: a edição de conteúdo (título/copy/briefing/anexos)
                // continua valendo, mas a demanda permanece no status atual.
                $newStatus = null;
            }

            if ($newStatus !== null) {
                // Regra: para sair de rascunho e seguir no fluxo (produção/aprovação) é
                // obrigatório ter ao menos uma imagem anexada. Sem imagem, fica em rascunho.
                if (!$isAdmin && MarketingRules::requiresImage($newStatus) && !$hasImage) {
                    $this->json(['error' => 'Anexe ao menos uma imagem para enviar a demanda. Sem imagem, só é possível salvar como rascunho.'], 422);
                }
                $data['status'] = $newStatus;
                // Ao reenviar para aprovação, limpa a observação de ajustes (some o destaque amarelo).
                if ($newStatus === 'aguardando_aprovacao') {
                    $data['review_notes'] = null;
                }
            }
        }

        if (empty($data)) $this->json(['error' => 'Nenhum campo para atualizar'], 400);

        $statusChanged = isset($data['status']) && $data['status'] !== $item['status'];
        $this->itemModel->update($id, $data);
        $updatedItem = $this->itemModel->findById($id);

        // Registra no histórico: alteração de conteúdo e/ou mudança de status.
        if ($statusChanged) {
            $label = self::$statusLabels[$data['status']] ?? $data['status'];
            $this->itemModel->addHistory($id, $user['id'], 'updated', "Status alterado para \"{$label}\".");
        } else {
            $this->itemModel->addHistory($id, $user['id'], 'updated', 'Conteúdo da demanda atualizado.');
        }

        // Se o item estava com ajustes solicitados e o responsável mexeu, avisa o aprovador.
        $wasInReview = !empty($item['review_notes']);
        if ($wasInReview && !$isAdmin) {
            $this->itemModel->addHistory($id, $user['id'], 'adjusted', 'Ajustes realizados pelo responsável.');
            $this->notifyApprover($updatedItem, 'ajustes_feitos', $user);
        }

        // Notificar admins quando enviado para aprovação.
        // Só dispara em uma transição REAL para "aguardando_aprovacao". Re-salvar uma
        // demanda que já estava aguardando não deve reenviar a notificação nem gerar
        // um histórico "submitted" duplicado.
        if ($statusChanged && ($data['status'] ?? '') === 'aguardando_aprovacao') {
            $this->itemModel->addHistory($id, $user['id'], 'submitted', 'Enviado para aprovação.');
            $this->notifyApprovalRequest([$updatedItem], $user);
        }

        // Sempre que o status mudar, avisar o responsável no chat WhatsApp.
        // (Quem alterou não precisa ser avisado do próprio ato.)
        if ($statusChanged && $updatedItem['assigned_to'] && $updatedItem['assigned_to'] != $user['id']) {
            $label = self::$statusLabels[$data['status']] ?? $data['status'];
            $this->notifyWhatsappResponsible(
                $updatedItem,
                "🔄 *Status Atualizado — Marketing*",
                "Novo status: *{$label}*\nAlterado por: {$user['name']}"
            );
        }

        $this->json(['success' => true, 'item' => $updatedItem]);
    }

    /** Verifica se o item possui ao menos um anexo de imagem. */
    private function hasImageAttachment($itemId)
    {
        foreach ($this->itemModel->getAttachments($itemId) as $att) {
            if (MarketingRules::isMediaAttachment($att['file_name'] ?? null, $att['file_type'] ?? null)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Valida que o aprovador informado é um administrador ativo.
     * Retorna o id (int) ou null se inválido/vazio.
     */
    private function validApproverId($id)
    {
        $id = intval($id);
        if (!$id) return null;
        $u = (new User())->findById($id);
        if ($u && ($u['role'] ?? '') === 'super_admin') return $id;
        return null;
    }

    /**
     * Notifica o aprovador designado da demanda via WhatsApp (e notificação interna).
     * $context: 'nova_demanda' | 'ajustes_feitos' (responsável ajustou). O envio para
     * aprovação avisa todos os administradores, por notifyApprovalRequest().
     */
    private function notifyApprover($item, $context, $actor)
    {
        if (empty($item['approver_id'])) return;
        // Não notifica se o próprio aprovador é quem agiu
        if ((int)$item['approver_id'] === (int)($actor['id'] ?? 0)) return;

        $approver = (new User())->findById($item['approver_id']);
        if (!$approver) return;

        if ($context === 'ajustes_feitos') {
            $sysTitle = 'Ajustes realizados';
            $sysMsg = "{$actor['name']} realizou ajustes na demanda \"{$item['title']}\". Revise novamente.";
            $waHeader = "✏️ *Ajustes Realizados — Marketing*";
            $waBody = "{$actor['name']} atualizou a demanda após a solicitação de ajustes.\nRevise novamente para aprovar.";
        } else {
            $sysTitle = 'Nova demanda de marketing';
            $sysMsg = "{$actor['name']} criou a demanda \"{$item['title']}\" e ela está disponível para avaliação.";
            $waHeader = "🆕 *Nova Demanda — Marketing*";
            $waBody = "{$actor['name']} criou uma nova demanda, disponível para sua avaliação.";
        }

        $this->notify($item['approver_id'], $sysTitle, $sysMsg);

        // WhatsApp para o aprovador
        if (!empty($approver['phone'])) {
            try {
                $rede = $item['social_network'] ?? 'Não definida';
                $dataAgendamento = !empty($item['scheduled_at']) ? date('d/m/Y H:i', strtotime($item['scheduled_at'])) : 'A definir';
                $msg = $waHeader . "\n\n"
                    . "*Título:* {$item['title']}\n"
                    . "*Rede social:* {$rede}\n"
                    . "*Agendamento:* {$dataAgendamento}\n\n"
                    . $waBody . "\n\n" . MarketingApprovalNotifier::link((int) $item['id']);
                $this->defer(fn() => WhatsappNotifier::sendToPhone($approver['phone'], $msg, $approver['name']));
            } catch (\Throwable $e) { /* silencioso */ }
        }
    }

    // API: aprovar (somente admin)
    public function approve($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);

        if (!$this->approveItemInternal($item, false)) {
            $this->json(['error' => 'Este post já foi aprovado ou arquivado.'], 409);
        }
        $this->json(['success' => true, 'item' => $this->itemModel->findById($id), 'publishing' => !empty($item['zernio_account_id'])]);
    }

    /**
     * Aprova um item (registra quem/quando/como). O agendamento na Zernio e os avisos
     * saem depois da resposta. $bulk = aprovação em massa. Retorna false se o item já
     * tinha sido aprovado.
     */
    private function approveItemInternal($item, $bulk): bool
    {
        $user = $this->currentUser();
        $id = (int)$item['id'];
        $ok = $this->itemModel->approveOnce($id, [
            'status' => 'aprovado',
            'review_notes' => null,
            'approval_type' => ZernioRules::approvalType((bool)$bulk),
            'approved_by' => $user['id'],
            'approved_at' => date('Y-m-d H:i:s'),
        ]);
        if (!$ok) return false;
        $this->itemModel->addHistory($id, $user['id'], 'approved', $bulk ? 'Demanda aprovada em massa.' : 'Demanda aprovada.');
        $this->defer(fn() => $this->publishApproved($item, $user));
        return true;
    }

    /** Depois da resposta: agenda na Zernio e avisa o responsável (e quem aprovou, se falhar). */
    private function publishApproved(array $item, array $user): void
    {
        $id = (int)$item['id'];
        $publishError = null;
        if (!empty($item['zernio_account_id'])) {
            $r = ZernioPublisher::schedule($id, (int)$user['id']);
            if (!empty($r['cancelled'])) return; // ajustes ou rejeição no meio do envio já avisaram
            if (!$r['ok']) {
                $publishError = $r['error'];
                $this->notify($user['id'], 'Falha ao publicar', "\"{$item['title']}\" foi aprovado, mas não foi para a Zernio: {$publishError}");
            }
        }
        $fresh = $this->itemModel->findById($id);

        if ($item['assigned_to']) {
            $msg = $publishError
                ? "Sua demanda \"{$item['title']}\" foi aprovada, mas a publicação falhou: {$publishError}"
                : "Sua demanda \"{$item['title']}\" foi aprovada" . (!empty($item['zernio_account_id']) ? ' e agendada para publicação.' : '. Já pode ser agendada.');
            $this->notify($item['assigned_to'], 'Conteúdo aprovado', $msg);
            if ($fresh) $this->notifyWhatsappApproval($fresh);
        }
    }

    // API: aprovar vários de uma vez (somente admin). POST ids[]
    public function bulkApprove()
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        $ids = $this->postedIds();
        if (!$ids) $this->json(['error' => 'Selecione ao menos um item.'], 400);

        $approved = 0; $skipped = 0; $publishing = 0;
        foreach ($ids as $id) {
            $item = $this->itemModel->findById($id);
            if (!$item || $item['status'] !== 'aguardando_aprovacao') { $skipped++; continue; }
            if (!$this->approveItemInternal($item, true)) { $skipped++; continue; }
            $approved++;
            if (!empty($item['zernio_account_id'])) $publishing++;
        }
        $this->json(['success' => true, 'approved' => $approved, 'skipped' => $skipped, 'publishing' => $publishing]);
    }

    // API: arquivar vários itens pendentes (somente admin). POST ids[]
    public function bulkArchive()
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        $ids = $this->postedIds();
        if (!$ids) $this->json(['error' => 'Selecione ao menos um item.'], 400);

        $user = $this->currentUser();
        $archived = 0; $skipped = 0;
        foreach ($ids as $id) {
            $item = $this->itemModel->findById($id);
            if (!$item || !ZernioRules::canArchive($item['status'])) { $skipped++; continue; }
            $this->itemModel->update($id, ['status' => 'arquivado']);
            $this->itemModel->addHistory($id, $user['id'], 'archived', 'Arquivado.');
            $archived++;
        }
        $this->json(['success' => true, 'archived' => $archived, 'skipped' => $skipped]);
    }

    // API: enviar para revisão/aprovação (valida mídia; aplica a regra da conta)
    public function submit($id = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);
        if (in_array($item['status'], ['aprovado', 'agendado', 'publicado', 'arquivado', 'aguardando_aprovacao'], true)) {
            $this->json(['error' => 'Este item já foi enviado.'], 409);
        }
        if (empty($item['scheduled_at'])) $this->json(['error' => 'Informe a data e o horário da publicação.'], 422);

        $account = !empty($item['zernio_account_id']) ? (new ZernioAccount())->findById($item['zernio_account_id']) : null;
        if (!$account) $this->json(['error' => 'Selecione a conta onde o post será publicado.'], 422);

        $type = ZernioRules::normalizeType($item['post_type'] ?? 'image');
        $media = ZernioRules::selectMedia($type, $this->itemModel->getAttachments($id));
        $err = ZernioRules::validateMedia($type, $media);
        if ($err) $this->json(['error' => $err], 422);

        $user = $this->currentUser();
        if (!ZernioRules::requiresApproval($account)) {
            // Conta dispensada de aprovação: aprova sozinho e já agenda na Zernio.
            $this->itemModel->update($id, [
                'status' => 'aprovado', 'review_notes' => null,
                'approval_type' => ZernioRules::APPROVAL_WAIVED, 'approved_by' => null, 'approved_at' => date('Y-m-d H:i:s'),
            ]);
            $this->itemModel->addHistory($id, $user['id'], 'approved', 'Aprovação dispensada: conta configurada sem aprovação.');
            $r = ZernioPublisher::schedule((int)$id, (int)$user['id']);
            $this->json(['success' => true, 'auto_approved' => true, 'publish_error' => $r['ok'] ? null : $r['error'], 'item' => $this->itemModel->findById($id)]);
        }

        $this->itemModel->update($id, ['status' => 'aguardando_aprovacao', 'review_notes' => null]);
        $this->itemModel->addHistory($id, $user['id'], 'submitted', 'Enviado para aprovação.');
        $fresh = $this->itemModel->findById($id);
        // batch=1: a tela de criação envia vários posts e avisa todos juntos em announceApproval.
        $this->notifyApprovalRequest([$fresh], $user, empty($_POST['batch']));
        $this->json(['success' => true, 'auto_approved' => false, 'item' => $fresh]);
    }

    // API: um WhatsApp só para vários posts enviados juntos. POST ids[]
    public function announceApproval()
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        $user = $this->currentUser();
        $items = [];
        foreach (array_slice($this->postedIds(), 0, 50) as $id) {
            $item = $this->itemModel->findById($id);
            if ($item && $item['status'] === 'aguardando_aprovacao' && $this->canManage($item)) $items[] = $item;
        }
        if ($items) $this->defer(fn() => (new MarketingApprovalNotifier())->notifyRequest($items, $user));
        $this->json(['success' => true, 'items' => count($items)]);
    }

    /** Posts que passaram a aguardar aprovação: aviso interno e WhatsApp aos administradores. */
    private function notifyApprovalRequest(array $items, array $user, bool $whatsapp = true): void
    {
        foreach ($items as $it) {
            $this->notifyAdmins('Conteúdo aguardando aprovação', "{$user['name']} enviou \"{$it['title']}\" para aprovação.");
        }
        if ($whatsapp) $this->defer(fn() => (new MarketingApprovalNotifier())->notifyRequest($items, $user));
    }

    // API: tentar publicar de novo um item que falhou na Zernio
    public function retryPublish($id = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);
        $r = ZernioPublisher::schedule((int)$id, (int)$this->currentUser()['id']);
        if (!$r['ok']) $this->json(['error' => $r['error']], 422);
        $this->json(['success' => true, 'item' => $this->itemModel->findById($id)]);
    }

    // API: relatório de aprovações (somente admin). ?start&end&account_id&format=csv
    public function report()
    {
        $this->requireRole(['super_admin']);
        $start = !empty($_GET['start']) ? substr($_GET['start'], 0, 10) : date('Y-m-01');
        $end = !empty($_GET['end']) ? substr($_GET['end'], 0, 10) : date('Y-m-t');
        $rows = $this->itemModel->getReportRows([
            'start' => $start, 'end' => $end, 'account_id' => $_GET['account_id'] ?? null,
        ]);
        $summary = [];
        foreach ($rows as &$r) {
            $r['bucket'] = ZernioRules::reportBucket($r);
            $r['bucket_label'] = ZernioRules::bucketLabel($r['bucket']);
            $summary[$r['bucket']] = ($summary[$r['bucket']] ?? 0) + 1;
        }
        unset($r);

        if (($_GET['format'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="relatorio-marketing-' . $start . '_' . $end . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Título', 'Conta', 'Tipo', 'Data', 'Situação', 'Status', 'Responsável', 'Aprovado por', 'Aprovado em', 'Observação'], ';');
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['title'], $r['zernio_account_name'], ZernioRules::TYPE_LABELS[$r['post_type']] ?? $r['post_type'],
                    $r['scheduled_at'], $r['bucket_label'], MarketingRules::label($r['status']), $r['assigned_name'],
                    $r['approved_by_name'] ?: ($r['approval_type'] === 'dispensada' ? 'Automático' : ($r['reviewed_by_name'] ?? '')),
                    $r['approved_at'], $r['review_notes'] ?: $r['zernio_error'],
                ], ';');
            }
            fclose($out);
            exit;
        }
        $this->json(['rows' => $rows, 'summary' => $summary, 'start' => $start, 'end' => $end]);
    }

    private function postedIds()
    {
        $ids = $_POST['ids'] ?? [];
        if (is_string($ids)) $ids = explode(',', $ids);
        return array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    }

    /** Conta Zernio ativa pelo id local, ou null. */
    private function validZernioAccount($id)
    {
        $id = (int)$id;
        if (!$id) return null;
        $a = (new ZernioAccount())->findById($id);
        return ($a && $a['is_active']) ? $a : null;
    }

    /** Contas Zernio para a tela; vazio se a migration 183 ainda não foi aplicada. */
    private function safeZernioAccounts()
    {
        try { return (new ZernioAccount())->all(true); } catch (\Throwable $e) { return []; }
    }

    // API: solicitar ajustes (somente admin)
    public function requestChanges($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);

        $cancel = ZernioPublisher::cancel($item);
        if (!$cancel['ok']) $this->json(['error' => $cancel['error']], 502);

        $notes = trim($_POST['review_notes'] ?? '');
        $this->itemModel->update($id, ['status' => 'em_producao', 'review_notes' => $notes ?: null, 'approval_type' => null, 'approved_by' => null, 'approved_at' => null]);
        $this->itemModel->addHistory($id, $this->currentUser()['id'], 'changes_requested', $notes ?: 'Ajustes solicitados.');

        if ($item['assigned_to']) {
            $this->notify($item['assigned_to'], 'Ajustes solicitados', "O admin solicitou ajustes em \"{$item['title']}\"." . ($notes ? " Observação: {$notes}" : ''));
            $this->notifyWhatsappResponsible(
                $this->itemModel->findById($id),
                "✏️ *Ajustes Solicitados — Marketing*",
                "O administrador solicitou ajustes nesta demanda." . ($notes ? "\n\n*Observação:* {$notes}" : '')
            );
        }
        $this->json(['success' => true, 'item' => $this->itemModel->findById($id)]);
    }

    // API: retornar uma demanda que já passou da aprovação (aprovada ou agendada) de
    // volta para a fila de Aprovações (somente admin). Esta é a ÚNICA forma de reverter
    // para "aguardando_aprovacao" — sempre por uma ação explícita e consciente, nunca
    // por um salvamento de edição desatualizado.
    public function returnToApproval($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);

        // Só faz sentido retornar para aprovações uma demanda que já foi aprovada/agendada.
        if (!MarketingRules::canReturnToApproval($item['status'])) {
            $this->json(['error' => 'Apenas demandas aprovadas ou agendadas podem ser retornadas para a fila de aprovações.'], 409);
        }

        $cancel = ZernioPublisher::cancel($item);
        if (!$cancel['ok']) $this->json(['error' => $cancel['error']], 502);

        $user = $this->currentUser();
        $this->itemModel->update($id, ['status' => 'aguardando_aprovacao', 'review_notes' => null, 'approval_type' => null, 'approved_by' => null, 'approved_at' => null]);
        $this->itemModel->addHistory($id, $user['id'], 'submitted', 'Demanda retornada para a fila de aprovações pelo administrador.');

        $updatedItem = $this->itemModel->findById($id);

        // Avisa os admins que a demanda voltou para a fila de aprovações.
        $this->notifyApprovalRequest([$updatedItem], $user);

        // Avisa o responsável no chat WhatsApp sobre a mudança de status.
        if ($updatedItem['assigned_to'] && $updatedItem['assigned_to'] != $user['id']) {
            $this->notifyWhatsappResponsible(
                $updatedItem,
                "🔄 *Status Atualizado — Marketing*",
                "Esta demanda retornou para a fila de aprovações.\nAlterado por: {$user['name']}"
            );
        }

        $this->json(['success' => true, 'item' => $updatedItem]);
    }

    // API: reenviar manualmente ao responsável a notificação da demanda via WhatsApp.
    // Serve como fallback para quando o disparo automático não ocorreu por algum motivo.
    // A mensagem é montada conforme o status atual da demanda.
    public function notifyResponsible($id = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);

        if (empty($item['assigned_to'])) {
            $this->json(['error' => 'Esta demanda não possui responsável para notificar.'], 400);
        }

        $userModel = new User();
        $assignedUser = $userModel->findById($item['assigned_to']);
        if (!$assignedUser || empty($assignedUser['phone'])) {
            $this->json(['error' => 'O responsável não possui telefone cadastrado para receber a notificação.'], 400);
        }

        $status = $item['status'];
        $notes = trim($item['review_notes'] ?? '');

        // Monta a mensagem conforme o status atual (mesmo conteúdo dos disparos automáticos)
        switch ($status) {
            case 'aprovado':
                $this->notifyWhatsappApproval($item);
                $sysTitle = 'Conteúdo aprovado';
                $sysMsg = "Sua demanda \"{$item['title']}\" foi aprovada. Já pode ser agendada.";
                break;

            case 'rejeitado':
                $this->notifyWhatsappResponsible(
                    $item,
                    "❌ *Conteúdo Rejeitado — Marketing*",
                    "Sua demanda foi rejeitada." . ($notes ? "\n\n*Motivo:* {$notes}" : '')
                );
                $sysTitle = 'Conteúdo rejeitado';
                $sysMsg = "Sua demanda \"{$item['title']}\" foi rejeitada." . ($notes ? " Motivo: {$notes}" : '');
                break;

            case 'em_producao':
                // Em produção com ajustes registrados = solicitação de ajustes
                if ($notes !== '') {
                    $this->notifyWhatsappResponsible(
                        $item,
                        "✏️ *Ajustes Solicitados — Marketing*",
                        "O administrador solicitou ajustes nesta demanda.\n\n*Ajustes:* {$notes}"
                    );
                    $sysTitle = 'Ajustes solicitados';
                    $sysMsg = "Ajustes na demanda \"{$item['title']}\": {$notes}";
                } else {
                    $label = self::$statusLabels[$status] ?? $status;
                    $this->notifyWhatsappResponsible(
                        $item,
                        "🔄 *Status Atualizado — Marketing*",
                        "Novo status: *{$label}*"
                    );
                    $sysTitle = 'Status atualizado';
                    $sysMsg = "A demanda \"{$item['title']}\" está com status: {$label}.";
                }
                break;

            default:
                $label = self::$statusLabels[$status] ?? $status;
                $this->notifyWhatsappResponsible(
                    $item,
                    "🔄 *Status Atualizado — Marketing*",
                    "Novo status: *{$label}*"
                );
                $sysTitle = 'Status atualizado';
                $sysMsg = "A demanda \"{$item['title']}\" está com status: {$label}.";
                break;
        }

        $this->notify($item['assigned_to'], $sysTitle, $sysMsg);

        $this->json(['success' => true]);
    }

    // API: rejeitar conteúdo (somente admin)
    public function reject($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);

        $cancel = ZernioPublisher::cancel($item);
        if (!$cancel['ok']) $this->json(['error' => $cancel['error']], 502);

        $notes = trim($_POST['review_notes'] ?? '');
        $this->itemModel->update($id, ['status' => 'rejeitado', 'review_notes' => $notes ?: null, 'approval_type' => null, 'approved_by' => null, 'approved_at' => null]);
        $this->itemModel->addHistory($id, $this->currentUser()['id'], 'rejected', $notes ?: 'Demanda rejeitada.');

        if ($item['assigned_to']) {
            $this->notify($item['assigned_to'], 'Conteúdo rejeitado', "Sua demanda \"{$item['title']}\" foi rejeitada." . ($notes ? " Motivo: {$notes}" : ''));
            $this->notifyWhatsappResponsible(
                $this->itemModel->findById($id),
                "❌ *Conteúdo Rejeitado — Marketing*",
                "Sua demanda foi rejeitada." . ($notes ? "\n\n*Motivo:* {$notes}" : '')
            );
        }
        $this->json(['success' => true, 'item' => $this->itemModel->findById($id)]);
    }

    // API: excluir item (admin ou responsável)
    public function delete($id = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);

        $err = $this->removeItem((int) $id);
        if ($err) $this->json(['error' => $err], 502);
        $this->json(['success' => true]);
    }

    /**
     * API: excluir vários itens de uma vez (seleção em massa nas abas de lista).
     * POST marketing/bulkDelete  ids[]. Mesma regra da exclusão de um item: só o que
     * o usuário pode gerenciar (admin ou responsável); os outros são contados à parte.
     */
    public function bulkDelete()
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Requisição inválida'], 400);
        $ids = BulkSelectionRules::ids($_POST['ids'] ?? []);
        if (!$ids) $this->json(['error' => 'Nenhum item selecionado.'], 422);

        $deleted = 0; $denied = 0; $missing = 0;
        foreach ($ids as $id) {
            $item = $this->itemModel->findById($id);
            if (!$item) { $missing++; continue; }
            if (!$this->canManage($item)) { $denied++; continue; }
            if ($this->removeItem($id)) { $denied++; continue; }
            $deleted++;
        }
        $this->json(['success' => true, 'deleted' => $deleted, 'denied' => $denied, 'missing' => $missing,
            'message' => BulkSelectionRules::summary($deleted, $denied, 'item(ns) excluído(s)')]);
    }

    /** Exclui o item e os arquivos dos anexos. */
    private function removeItem(int $id): ?string
    {
        // Item agendado na Zernio: cancela o post antes de excluir; se falhar, não exclui.
        $item = $this->itemModel->findById($id);
        if ($item && $item['status'] === 'agendado') {
            $cancel = ZernioPublisher::cancel($item);
            if (!$cancel['ok']) return $cancel['error'];
        }
        foreach ($this->itemModel->getAttachments($id) as $att) {
            $full = PUBLIC_PATH . '/' . $att['file_path'];
            if (is_file($full)) @unlink($full);
        }
        $this->itemModel->delete($id);
        return null;
    }

    // API: upload de anexo
    public function upload($id = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $item = $this->itemModel->findById($id);
        if (!$item) $this->json(['error' => 'Item não encontrado'], 404);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);

        if (empty($_FILES['file']['name']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->json(['error' => 'Nenhum arquivo enviado'], 400);
        }
        $file = $_FILES['file'];
        $isVideo = MarketingRules::isMediaAttachment($file['name'], $file['type']) && !MarketingRules::isImageAttachment($file['name'], $file['type']);
        $maxMb = $isVideo ? 200 : 20;
        if ($file['size'] > $maxMb * 1024 * 1024) {
            $this->json(['error' => "Arquivo muito grande (máx {$maxMb}MB)"], 400);
        }

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = uniqid() . '_' . time() . ($ext ? '.' . $ext : '');
        $uploadDir = PUBLIC_PATH . '/uploads/marketing';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $filePath = 'uploads/marketing/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], PUBLIC_PATH . '/' . $filePath)) {
            $this->json(['error' => 'Erro ao salvar arquivo'], 500);
        }

        $attId = $this->itemModel->addAttachment([
            'item_id' => $id,
            'user_id' => $this->currentUser()['id'],
            'file_name' => $file['name'],
            'file_path' => $filePath,
            'file_type' => $file['type'],
            'file_size' => $file['size'],
        ]);

        $this->itemModel->addHistory($id, $this->currentUser()['id'], 'updated', 'Anexo adicionado: ' . $file['name']);

        $this->json([
            'success' => true,
            'attachment' => [
                'id' => $attId,
                'file_name' => $file['name'],
                'file_path' => $filePath,
                'file_type' => $file['type'],
            ],
        ]);
    }

    // API: deletar anexo
    public function deleteAttachment($attId = null)
    {
        $this->requireRole($this->accessRoles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$attId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $att = $this->itemModel->findAttachment($attId);
        if (!$att) $this->json(['error' => 'Anexo não encontrado'], 404);

        $item = $this->itemModel->findById($att['item_id']);
        if (!$this->canManage($item)) $this->json(['error' => 'Sem permissão'], 403);

        $full = PUBLIC_PATH . '/' . $att['file_path'];
        if (is_file($full)) @unlink($full);
        $this->itemModel->deleteAttachment($attId);
        $this->json(['success' => true]);
    }

    // API (admin): pedir para a IA identificar datas comemorativas do período e inserir no calendário.
    // A IA NÃO cria briefing/copy — apenas datas relevantes para marketing.
    public function generateHolidays()
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $year = intval($_POST['year'] ?? date('Y'));
        if ($year < 2020 || $year > 2100) $year = intval(date('Y'));

        $apiKey = Config::get('openai_api_key');
        if (empty($apiKey)) {
            $this->json(['error' => 'Chave da API OpenAI não configurada em Configurações.'], 400);
        }

        $prompt = "Liste as principais datas comemorativas e datas relevantes para marketing no Brasil "
            . "durante TODO o ano de {$year} (de janeiro a dezembro). Inclua datas comerciais (ex: Black Friday, "
            . "Dia do Cliente, Dia das Mães, Dia dos Namorados, Natal), datas profissionais e comemorativas conhecidas. "
            . "Retorne o maior número possível de datas relevantes para marketing, cobrindo todos os meses. "
            . "Responda APENAS um JSON válido no formato: "
            . '{"dates":[{"title":"Dia do Cliente","date":"YYYY-MM-DD","category":"comercial"}]}. '
            . "Não invente datas sem relevância. Use a categoria: comercial, profissional ou comemorativa.";

        try {
            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $apiKey,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS => json_encode([
                    'model' => 'gpt-4o-mini',
                    'messages' => [
                        ['role' => 'system', 'content' => 'Você é um assistente que responde somente com JSON válido.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.2,
                    'max_tokens' => 4000,
                    'response_format' => ['type' => 'json_object'],
                ]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 120,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 400 || !$response) {
                $this->json(['error' => 'Falha ao consultar a IA.'], 500);
            }

            $body = json_decode($response, true);
            $content = $body['choices'][0]['message']['content'] ?? '';
            $parsed = json_decode($content, true);
            $dates = $parsed['dates'] ?? [];

            $inserted = 0;
            $skipped = 0;
            foreach ($dates as $d) {
                $title = trim($d['title'] ?? '');
                $date = trim($d['date'] ?? '');
                if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
                // Garante que a data pertence ao ano solicitado
                if (substr($date, 0, 4) !== (string)$year) continue;
                if ($this->itemModel->holidayExists($date, $title)) { $skipped++; continue; }
                $this->itemModel->addHoliday([
                    'title' => $title,
                    'holiday_date' => $date,
                    'category' => trim($d['category'] ?? '') ?: null,
                ]);
                $inserted++;
            }

            $this->json(['success' => true, 'inserted' => $inserted, 'skipped' => $skipped, 'year' => $year]);
        } catch (\Throwable $e) {
            $this->json(['error' => 'Erro: ' . $e->getMessage()], 500);
        }
    }

    // ===== Helpers de notificação =====

    /**
     * Envia notificação via WhatsApp para o responsável quando um post é aprovado.
     * Valida que o responsável existe e possui telefone cadastrado antes do envio.
     */
    private function notifyWhatsappApproval($item)
    {
        if (empty($item['assigned_to'])) return;

        try {
            $userModel = new User();
            $assignedUser = $userModel->findById($item['assigned_to']);

            // Validar: responsável precisa existir e ter telefone cadastrado
            if (!$assignedUser || empty($assignedUser['phone'])) return;

            $rede = $item['social_network'] ?? 'Não definida';
            $dataAgendamento = !empty($item['scheduled_at'])
                ? date('d/m/Y H:i', strtotime($item['scheduled_at']))
                : 'A definir';

            $whatsMessage = "✅ *Conteúdo Aprovado — Marketing*\n\n"
                . "*Título:* {$item['title']}\n"
                . "*Rede social:* {$rede}\n"
                . "*Agendamento:* {$dataAgendamento}\n\n"
                . "Sua demanda foi aprovada e já pode ser agendada para publicação.";

            $this->defer(fn() => WhatsappNotifier::sendToPhone($assignedUser['phone'], $whatsMessage, $assignedUser['name']));
        } catch (\Throwable $e) {
            // Silencioso — WhatsApp é canal complementar, não deve bloquear a aprovação
        }
    }

    /**
     * Envia uma mensagem no chat WhatsApp do responsável pela demanda.
     * $header e $body compõem a mensagem; os dados da demanda são anexados abaixo.
     */
    private function notifyWhatsappResponsible($item, $header, $body)
    {
        if (empty($item['assigned_to'])) return;

        try {
            $userModel = new User();
            $assignedUser = $userModel->findById($item['assigned_to']);
            if (!$assignedUser || empty($assignedUser['phone'])) return;

            $rede = $item['social_network'] ?? 'Não definida';
            $dataAgendamento = !empty($item['scheduled_at'])
                ? date('d/m/Y H:i', strtotime($item['scheduled_at']))
                : 'A definir';

            $whatsMessage = $header . "\n\n"
                . "*Título:* {$item['title']}\n"
                . "*Rede social:* {$rede}\n"
                . "*Agendamento:* {$dataAgendamento}\n\n"
                . $body;

            $this->defer(fn() => WhatsappNotifier::sendToPhone($assignedUser['phone'], $whatsMessage, $assignedUser['name']));
        } catch (\Throwable $e) {
            // Silencioso — WhatsApp é canal complementar
        }
    }

    /**
     * Notifica o Grupo Padrão de Notificações (WhatsApp) sobre uma nova demanda no calendário.
     */
    private function notifyGroupNewItem($item, $creator)
    {
        try {
            $rede = $item['social_network'] ?? 'Não definida';
            $dataAgendamento = !empty($item['scheduled_at'])
                ? date('d/m/Y H:i', strtotime($item['scheduled_at']))
                : 'A definir';
            $responsavel = $item['assigned_name'] ?? 'Sem responsável';
            $statusLabel = self::$statusLabels[$item['status']] ?? $item['status'];

            $msg = "🗓️ *Nova Demanda no Calendário de Marketing*\n\n"
                . "*Título:* {$item['title']}\n"
                . "*Rede social:* {$rede}\n"
                . "*Agendamento:* {$dataAgendamento}\n"
                . "*Responsável:* {$responsavel}\n"
                . "*Status:* {$statusLabel}\n"
                . "*Criada por:* {$creator['name']}";

            $this->defer(fn() => WhatsappNotifier::sendToDefaultGroup($msg));
        } catch (\Throwable $e) {
            // Silencioso
        }
    }

    private function notify($userId, $title, $message)
    {
        try {
            Database::getInstance()->insert('notifications', [
                'user_id' => $userId,
                'title' => $title,
                'message' => $message,
                'type' => 'system',
            ]);
        } catch (\Throwable $e) { /* ignora */ }
    }

    private function notifyAdmins($title, $message)
    {
        try {
            $admins = Database::getInstance()->fetchAll("SELECT id FROM users WHERE role = 'super_admin' AND is_active = 1");
            foreach ($admins as $a) {
                $this->notify($a['id'], $title, $message);
            }
        } catch (\Throwable $e) { /* ignora */ }
    }
}
