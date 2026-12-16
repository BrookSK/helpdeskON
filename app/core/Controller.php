<?php

class Controller
{
    protected function view($view, $data = [])
    {
        extract($data);
        $viewFile = APP_PATH . '/views/' . $view . '.php';
        if (file_exists($viewFile)) {
            require_once $viewFile;
        } else {
            die("View não encontrada: {$view}");
        }
    }

    protected function redirect($url)
    {
        header('Location: ' . baseUrl($url));
        exit;
    }

    protected function json($data, $code = 200)
    {
        http_response_code($code);
        header('Content-Type: application/json');
        // Texto com bytes inválidos (ex.: e-mail recebido) não pode zerar a resposta inteira.
        echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /**
     * Envia a resposta JSON e libera o navegador imediatamente, permitindo que
     * o restante do script (notificações lentas) continue em segundo plano.
     *
     * Em FPM usa fastcgi_finish_request(); fora dele, fecha a conexão via
     * Content-Length + flush. Também encerra a sessão (session_write_close) para
     * não travar outras requisições do mesmo usuário enquanto os avisos saem.
     *
     * Observação: NÃO dá exit aqui — o chamador segue executando o trabalho de
     * segundo plano e encerra com exit ao final.
     */
    protected function respondAndContinue($data, int $code = 200): void
    {
        $payload = json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);

        @set_time_limit(0);
        @ignore_user_abort(true);

        // Saída perdida antes do JSON (aviso, BOM de um arquivo) quebraria o Content-Length.
        while (ob_get_level() > 0 && @ob_end_clean()) { /* descarta */ }

        http_response_code($code);
        header('Content-Type: application/json');

        // Libera o lock da sessão: já lemos o usuário e não gravamos mais nela.
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        if (function_exists('fastcgi_finish_request')) {
            echo $payload;
            fastcgi_finish_request();
        } else {
            // Fallback (Apache mod_php / CLI server): declara o tamanho e manda
            // fechar a conexão para o cliente não ficar aguardando o restante.
            header('Connection: close');
            header('Content-Length: ' . strlen($payload));
            echo $payload;
            @ob_end_flush();
            @flush();
        }
    }

    /**
     * Resposta de erro padronizada para a API (JSON).
     * Formato: { "success": false, "error": { "code": ..., "message": ..., ... } }
     */
    protected function jsonError(string $code, string $message, int $httpStatus, array $extra = [])
    {
        $this->json([
            'success' => false,
            'error' => array_merge(['code' => $code, 'message' => $message], $extra),
        ], $httpStatus);
    }

    /**
     * Autenticação de requisições de API por chave (header X-Api-Key).
     *
     * Diferente de requireLogin(), NÃO usa sessão: é a autenticação de sistemas
     * externos. Em caso de falha, responde JSON e encerra a requisição:
     *   - 401 missing_api_key  : header ausente/vazio
     *   - 401 invalid_api_key  : chave não corresponde a nenhuma registrada
     *
     * Em caso de sucesso, atualiza last_used_at e retorna a linha de api_keys
     * (contém company_id e integration_user_id).
     */
    protected function requireApiKey(): array
    {
        $plain = $this->apiKeyFromRequest();
        if ($plain === '') {
            $this->jsonError('missing_api_key', 'Cabeçalho X-Api-Key ausente.', 401);
        }

        $model = new ApiKey();
        $key = $model->resolveByPlainKey($plain);
        if (!$key) {
            $this->jsonError('invalid_api_key', 'Chave de API inválida.', 401);
        }

        $model->touchLastUsed((int)$key['id']);
        return $key;
    }

    /** Lê a chave de API do header X-Api-Key (única forma aceita na v1). */
    protected function apiKeyFromRequest(): string
    {
        // O PHP expõe headers custom como HTTP_X_API_KEY. Cobrimos também
        // getallheaders() quando disponível (servidor embutido/Apache).
        $key = $_SERVER['HTTP_X_API_KEY'] ?? '';
        if ($key === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strtolower($name) === 'x-api-key') {
                    $key = $value;
                    break;
                }
            }
        }
        return trim((string)$key);
    }

    protected function isAjax()
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
            || !empty($_SERVER['HTTP_FETCH']);
    }

    protected function isLoggedIn()
    {
        return isset($_SESSION['user_id']);
    }

    /** Caminho interno (rota + parâmetros) do pedido, ou null. Nunca aceita outro site. */
    private static function internalPath(array $get): ?string
    {
        $route = trim((string) ($get['url'] ?? ''), '/');
        if (!preg_match('#^[A-Za-z][A-Za-z0-9_-]*(/[A-Za-z0-9_.-]+)*$#', $route)) return null;
        if (in_array(strtolower(explode('/', $route)[0]), ['login', 'dashboard'], true)) return null;
        unset($get['url']);
        return $route . ($get ? '?' . http_build_query($get) : '');
    }

    protected function requireLogin()
    {
        if (!$this->isLoggedIn()) {
            // Requisição AJAX/JSON recebe 401 JSON (não um redirect HTML que o
            // fetch não sabe interpretar). Navegação normal continua indo ao login.
            if ($this->isAjax()) {
                $this->json(['error' => 'Sessão expirada. Faça login novamente.'], 401);
            }
            // Guarda o endereço pedido (ex.: link do WhatsApp) para abrir depois do login.
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                $_SESSION['intended_url'] = self::internalPath($_GET);
            }
            $this->redirect('login');
        }
        // Toda ação autenticada que muda estado (POST) exige token CSRF válido.
        // Webhooks/cron não passam por aqui, então ficam naturalmente isentos.
        $this->verifyCsrf();
    }

    /**
     * Verificação central de CSRF para requisições POST. Lê o token de
     * $_POST['csrf_token'] (formulários) ou do header X-CSRF-Token (fetch/AJAX).
     * Só age em POST; GET/HEAD passam direto. Em falha: 403 JSON para AJAX ou
     * uma página de erro simples para navegação.
     *
     * O token é por-sessão (helper csrf_token()), compatível com múltiplas abas
     * e com o polling do rodapé.
     */
    protected function verifyCsrf()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        $token = $_POST['csrf_token']
            ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!verify_csrf($token)) {
            if ($this->isAjax()) {
                $this->json(['error' => 'Sessão expirada ou requisição inválida (CSRF). Recarregue a página.'], 419);
            }
            http_response_code(419);
            die('Requisição inválida (token de segurança ausente ou expirado). Volte, recarregue a página e tente novamente.');
        }
    }

    protected function requireRole($roles)
    {
        $this->requireLogin();
        if (!is_array($roles)) {
            $roles = [$roles];
        }
        // Papéis com acesso total (super_admin, developer) passam em qualquer
        // requireRole — o developer é "quase super_admin". As restrições finas
        // de escopo (ex.: RDO só o próprio) ficam nas regras do módulo, não aqui.
        if (Permissions::hasFullAccess($_SESSION['user_role'] ?? null)) {
            return;
        }
        if (!in_array($_SESSION['user_role'], $roles)) {
            // Sem permissão: AJAX/JSON recebe 403 JSON; navegação vai ao dashboard.
            if ($this->isAjax()) {
                $this->json(['error' => 'Você não tem permissão para esta ação.'], 403);
            }
            $this->redirect('dashboard');
        }
    }

    /**
     * Exige que o papel do usuário tenha acesso ao MÓDULO informado, usando a
     * fonte única Permissions. Preferir este método a requireRole() com listas
     * de papéis soltas — assim o acesso não diverge do sidebar.
     */
    protected function requireModule($module)
    {
        $this->requireLogin();
        if (!Permissions::canAccess($_SESSION['user_role'] ?? null, $module)) {
            if ($this->isAjax()) {
                $this->json(['error' => 'Você não tem permissão para esta ação.'], 403);
            }
            $this->redirect('dashboard');
        }
    }

    /**
     * Exige super_admin DE VERDADE (developer não passa). Para módulos
     * exclusivos do dono — ex.: Controle Financeiro (dinheiro da empresa).
     */
    protected function requireSuperAdmin()
    {
        $this->requireLogin();
        if (!Permissions::isSuperAdmin($_SESSION['user_role'] ?? null)) {
            if ($this->isAjax()) {
                $this->json(['error' => 'Área exclusiva do super administrador.'], 403);
            }
            $this->redirect('dashboard');
        }
    }

    protected function currentUser()
    {
        if (!$this->isLoggedIn()) return null;
        return [
            'id' => $_SESSION['user_id'],
            'name' => $_SESSION['user_name'],
            'email' => $_SESSION['user_email'],
            'role' => $_SESSION['user_role'],
        ];
    }

    /**
     * Empresa ativa (contexto) do usuário logado.
     * Em uma sessão "Ver como" Multi-Empresas, retorna a empresa escolhida.
     * Caso contrário, cai no company_id da sessão. Retorna null se não houver.
     */
    protected function activeCompanyId()
    {
        if (!empty($_SESSION['active_company_id'])) {
            return (int)$_SESSION['active_company_id'];
        }
        if (!empty($_SESSION['user_company_id'])) {
            return (int)$_SESSION['user_company_id'];
        }
        return null;
    }
}
