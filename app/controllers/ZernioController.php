<?php

/**
 * Integração Zernio: contas Zernio (API keys), contas sociais, aprovação por conta,
 * sincronização de status de publicação e métricas.
 */
class ZernioController extends Controller
{
    /** Públicos só para o cron: não podem ser chamados pela URL (ver Router::isInternal). */
    public const INTERNAL_METHODS = ['syncAllMetrics', 'handleWebhook'];

    /**
     * POST zernio/webhook/{conexão}: aviso da Zernio (comment.received).
     * Público (sem sessão); vale só com a assinatura HMAC do segredo da conexão.
     */
    public function webhook($connectionId = null)
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        $raw = (string) file_get_contents('php://input');
        [$code, $body] = self::handleWebhook((int) $connectionId, $raw, $_SERVER['HTTP_X_ZERNIO_SIGNATURE'] ?? null);
        $this->json($body, $code);
    }

    /** @return array{0:int,1:array} código HTTP e resposta */
    public static function handleWebhook(int $connectionId, string $raw, ?string $signature): array
    {
        $svc = new SocialCommentService();
        $secret = $connectionId ? $svc->webhookSecret($connectionId) : null;
        if (!$secret || !SocialCommentRules::signatureValid($raw, $secret, $signature)) {
            return [401, ['error' => 'Assinatura inválida']];
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload)) return [400, ['error' => 'JSON inválido']];
        try {
            return [200, $svc->ingestWebhook($payload)];
        } catch (\Throwable $e) {
            Logger::error('Zernio webhook falhou', ['error' => $e->getMessage()]);
            return [500, ['error' => 'Falha ao processar']];
        }
    }

    private $connections;
    private $accounts;

    public function __construct()
    {
        $this->connections = new ZernioConnection();
        $this->accounts = new ZernioAccount();
    }

    // Lista contas Zernio + contas sociais (admin)
    public function overview()
    {
        $this->requireRole(['super_admin']);
        try {
            $this->json([
                'connections' => $this->connections->all(false),
                'accounts' => $this->accounts->all(false),
            ]);
        } catch (\Throwable $e) {
            $this->json(['error' => 'Tabelas da Zernio não encontradas. Execute a migration 183_zernio_integration.sql.'], 500);
        }
    }

    // Adiciona uma conta Zernio (valida a chave listando as contas)
    public function addConnection()
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        $name = trim($_POST['name'] ?? '');
        $key = trim($_POST['api_key'] ?? '');
        if ($name === '' || $key === '') $this->json(['error' => 'Informe o nome e a API key da conta Zernio.'], 400);

        $res = (new ZernioApi($key))->listAccounts();
        if (!$res['ok']) $this->json(['error' => $res['error'] ?: 'Não foi possível validar a API key.'], 422);

        $id = $this->connections->create($name, $key);
        $count = $this->importAccounts($id, $res['data']);
        $this->connections->update($id, ['last_sync_at' => date('Y-m-d H:i:s'), 'last_error' => null]);
        $this->json(['success' => true, 'id' => $id, 'accounts' => $count]);
    }

    // Atualiza nome / chave de uma conta Zernio
    public function updateConnection($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        if (!$this->connections->findById($id)) $this->json(['error' => 'Conta Zernio não encontrada'], 404);
        $data = [];
        if (isset($_POST['name']) && trim($_POST['name']) !== '') $data['name'] = trim($_POST['name']);
        if (!empty($_POST['api_key'])) {
            $res = (new ZernioApi(trim($_POST['api_key'])))->listAccounts();
            if (!$res['ok']) $this->json(['error' => $res['error'] ?: 'API key inválida.'], 422);
            $data['api_key'] = trim($_POST['api_key']);
        }
        if (isset($_POST['is_active'])) $data['is_active'] = $_POST['is_active'] ? 1 : 0;
        if (!$data) $this->json(['error' => 'Nada para atualizar'], 400);
        $this->connections->update($id, $data);
        $this->json(['success' => true]);
    }

    public function deleteConnection($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        $inUse = Database::getInstance()->fetch(
            "SELECT COUNT(*) AS t FROM marketing_items mi JOIN zernio_accounts za ON za.id = mi.zernio_account_id WHERE za.connection_id = ?",
            [$id]
        );
        if (!empty($inUse['t'])) {
            $this->json(['error' => 'Esta conta Zernio tem demandas vinculadas. Desative-a em vez de excluir.'], 409);
        }
        $this->connections->delete($id);
        $this->json(['success' => true]);
    }

    // Rebusca as contas sociais de uma conta Zernio
    public function syncConnection($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        $api = $this->connections->apiFor($id);
        if (!$api) $this->json(['error' => 'Conta Zernio não encontrada ou chave ilegível.'], 404);
        $res = $api->listAccounts();
        if (!$res['ok']) {
            $this->connections->update($id, ['last_error' => mb_substr((string)$res['error'], 0, 480)]);
            $this->json(['error' => $res['error']], 502);
        }
        $count = $this->importAccounts((int)$id, $res['data']);
        $this->connections->update($id, ['last_sync_at' => date('Y-m-d H:i:s'), 'last_error' => null]);
        $this->json(['success' => true, 'accounts' => $count]);
    }

    // Liga/desliga a exigência de aprovação de uma conta social
    public function toggleApproval($accountId = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$accountId) $this->json(['error' => 'Requisição inválida'], 400);
        if (!$this->accounts->findById($accountId)) $this->json(['error' => 'Conta não encontrada'], 404);
        $value = !empty($_POST['requires_approval']) && $_POST['requires_approval'] !== '0';
        $this->accounts->setRequiresApproval($accountId, $value);
        $this->json(['success' => true, 'requires_approval' => $value ? 1 : 0]);
    }

    // Consulta a Zernio e atualiza itens agendados (publicado/falhou). POST (botão) ou GET com token (cron)
    public function syncPosts()
    {
        $this->authManualOrCron();
        $this->json(['success' => true] + ZernioPublisher::syncStatuses());
    }

    // Atualiza seguidores e métricas das contas (POST botão / GET cron)
    public function syncMetrics()
    {
        $this->authManualOrCron();
        @set_time_limit(180);
        $this->json(['success' => true] + self::syncAllMetrics());
    }

    /** Sincroniza métricas de todas as contas ativas. Reutilizável pelo cron. */
    public static function syncAllMetrics(): array
    {
        $connModel = new ZernioConnection();
        $accModel = new ZernioAccount();
        $from = date('Y-m-d', strtotime('-30 days'));
        $to = date('Y-m-d');
        $updated = 0; $errors = [];
        $apis = [];
        $dashCache = [];
        foreach ($accModel->all(true) as $acc) {
            $cid = $acc['connection_id'];
            if (!array_key_exists($cid, $apis)) $apis[$cid] = $connModel->apiFor($cid);
            if (!$apis[$cid] || empty($acc['zernio_profile_id'])) continue;
            $ck = $cid . '|' . $acc['zernio_profile_id'] . '|' . $acc['platform'];
            if (!isset($dashCache[$ck])) {
                $dashCache[$ck] = $apis[$cid]->analyticsDashboard($acc['zernio_profile_id'], $from, $to, $acc['platform']);
            }
            $res = $dashCache[$ck];
            if (!$res['ok']) { $errors[] = ($acc['display_name'] ?: $acc['platform']) . ': ' . $res['error']; continue; }
            $d = $res['data'];
            $followers = null;
            $gained = null;
            foreach (($d['followers']['byAccount'] ?? []) as $f) {
                if (($f['accountId'] ?? null) === $acc['zernio_account_id']) { $followers = $f['current'] ?? null; $gained = $f['gained'] ?? null; }
            }
            $accModel->saveMetrics($acc['id'], $followers, [
                'totals' => $d['totals'] ?? [],
                'previousTotals' => $d['previousTotals'] ?? [],
                'followers_gained' => $gained ?? null,
                'daily' => $d['daily'] ?? [],
                'topPosts' => $d['topPosts'] ?? [],
                'recentPosts' => $d['recentPosts'] ?? [],
                'period' => ['from' => $from, 'to' => $to],
                'shared_profile' => ($d['followers']['byAccount'] ?? null) && count($d['followers']['byAccount']) > 1,
            ]);
            $updated++;
        }
        return ['updated' => $updated, 'errors' => $errors];
    }

    private function importAccounts(int $connectionId, array $remote): int
    {
        $keep = [];
        $n = 0;
        foreach ($remote as $a) {
            $norm = ZernioRules::normalizeRemoteAccount($a);
            if (!$norm) continue;
            $this->accounts->upsertRemote($connectionId, $norm);
            $keep[] = $norm['zernio_account_id'];
            $n++;
        }
        $this->accounts->deactivateMissing($connectionId, $keep);
        return $n;
    }

    private function authManualOrCron()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->requireRole(['super_admin', 'marketing']);
            return;
        }
        $expected = Config::get('cron_token');
        if (!$expected || !hash_equals((string)$expected, (string)($_GET['token'] ?? ''))) {
            $this->json(['error' => 'Token inválido'], 403);
        }
    }
}
