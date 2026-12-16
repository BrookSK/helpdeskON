<?php

class Router
{
    private $url;
    private $controller;
    private $method;
    private $params;

    public function __construct()
    {
        $this->url = $this->parseUrl();
    }

    private function parseUrl()
    {
        $url = $_GET['url'] ?? 'login';
        return explode('/', filter_var(rtrim($url, '/'), FILTER_SANITIZE_URL));
    }

    public function dispatch()
    {
        // Endereços de descoberta (OAuth, certificados) não existem aqui.
        if ($this->url[0] === '.well-known') {
            $this->notFoundJson();
            return;
        }

        $controllerName = ucfirst($this->url[0]) . 'Controller';
        $controllerFile = APP_PATH . '/controllers/' . $controllerName . '.php';

        // Em FS case-sensitive (Linux/produção), um segmento de URL em
        // minúsculas (ex.: "servicecatalog") não casa com um arquivo em
        // camelCase (ex.: "ServiceCatalogController.php"). Resolvemos o
        // controller pelo nome REAL do arquivo, ignorando diferenças de caixa,
        // para não cair no fallback (que mandava o usuário ao dashboard).
        if (!file_exists($controllerFile)) {
            $resolved = $this->resolveControllerFile($controllerName);
            if ($resolved !== null) {
                $controllerName = $resolved;
                $controllerFile = APP_PATH . '/controllers/' . $controllerName . '.php';
            } elseif (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) {
                // Chamada de API a um endereço que não existe (ex.: o cliente MCP com token
                // inválido tenta POST /register): 404 em JSON, e não a tela de login.
                $this->notFoundJson();
                return;
            } else {
                $controllerName = 'LoginController';
                $controllerFile = APP_PATH . '/controllers/LoginController.php';
            }
        }

        require_once $controllerFile;
        $this->controller = new $controllerName();

        $this->method = $this->url[1] ?? 'index';
        if (!method_exists($this->controller, $this->method) || self::isInternal($controllerName, $this->method)) {
            $this->method = 'index';
        }

        $this->params = array_slice($this->url, 2);

        // Auditoria: registrar a ação do usuário logado (antes de executar).
        if (!empty($_SESSION['user_id'])) {
            ActivityLogger::logAction(
                $_SESSION['user_id'],
                $this->url[0],
                $this->method,
                $this->params
            );
        }

        call_user_func_array([$this->controller, $this->method], $this->params);
    }

    private function notFoundJson(): void
    {
        http_response_code(404);
        header('Content-Type: application/json');
        echo '{"error":"not_found"}';
    }

    /**
     * Método público que o controller marcou como interno (INTERNAL_METHODS):
     * existe para o cron ou para os testes e não pode ser chamado pela URL.
     * Compara sem caixa, como o PHP resolve nomes de método.
     */
    public static function isInternal(string $controllerName, string $method): bool
    {
        $const = $controllerName . '::INTERNAL_METHODS';
        if (!defined($const)) return false;
        return in_array(strtolower($method), array_map('strtolower', (array)constant($const)), true);
    }

    /**
     * Procura o arquivo de controller cujo nome bate com $wanted ignorando
     * diferenças de caixa (case-insensitive). Retorna o nome real do arquivo
     * (sem extensão) para que require_once e a instanciação funcionem em
     * sistemas de arquivos case-sensitive. Null se não houver correspondência.
     */
    private function resolveControllerFile(string $wanted): ?string
    {
        $dir = APP_PATH . '/controllers';
        $wantedLower = strtolower($wanted);
        foreach ((array) glob($dir . '/*Controller.php') as $path) {
            $base = basename($path, '.php');
            if (strtolower($base) === $wantedLower) {
                return $base;
            }
        }
        return null;
    }
}
