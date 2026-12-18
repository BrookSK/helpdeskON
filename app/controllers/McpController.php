<?php

/**
 * Endpoint MCP do helpdesk, usado pelo Claude Code. Consulta; altera cards só com
 * "Permitir alterações" ligado no token (migration 187).
 *
 *   POST /mcp   uma mensagem JSON-RPC por requisição, com o header X-Helpdesk-Token
 *
 * Não usa a sessão do site: quem autentica é o token pessoal de Minha Conta.
 */
class McpController extends Controller
{
    private const MAX_BODY = 262144; // 256 KB

    public function index()
    {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            $this->json(['error' => 'Este endereço é do MCP do helpdesk e só aceita POST.'], 405);
        }
        // O Claude Code não manda Origin; uma página de outro site, sim.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
            $this->json(['error' => 'Origem não permitida.'], 403);
        }

        $tokens = new McpToken();
        if (!$tokens->available()) $this->json(['error' => 'MCP não instalado: aplique a migration 186.'], 503);
        $user = $tokens->resolve($this->token());
        if (!$user) $this->json(['error' => 'Token ausente, inválido, vencido ou revogado. Crie outro em Minha Conta.'], 401);

        $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($raw) > self::MAX_BODY) $this->json(McpServer::error(null, -32600, 'Mensagem grande demais.'), 413);
        $msg = json_decode($raw, true);
        if ($msg === null) $this->json(McpServer::error(null, -32700, 'JSON inválido.'), 400);

        $server = new McpServer(new HelpdeskMcpTools($user, [$tokens, 'log']));
        // Lista de mensagens (versão 2025-03-26 do protocolo).
        if (is_array($msg) && $msg && array_keys($msg) === range(0, count($msg) - 1)) {
            $out = array_values(array_filter(array_map([$server, 'handle'], array_slice($msg, 0, 20))));
        } else {
            $out = $server->handle($msg);
        }
        if (!$out) {
            http_response_code(202);
            exit;
        }
        $this->json($out);
    }

    /** X-Helpdesk-Token ou Authorization: Bearer (este o Apache pode descartar). */
    private function token(): string
    {
        $own = trim((string) ($_SERVER['HTTP_X_HELPDESK_TOKEN'] ?? ''));
        if ($own !== '') return $own;
        $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        return preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $m) ? $m[1] : '';
    }
}
