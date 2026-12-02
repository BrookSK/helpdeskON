<?php

/**
 * Conexão de cada usuário com o PRÓPRIO Google Agenda (leitura).
 *
 *   GET  google/connect     leva ao Google para autorizar
 *   GET  google/callback    volta do Google com o code
 *   POST google/disconnect  remove a conexão do usuário logado
 *
 * Tudo exige login. Sem Client ID/Secret em Configurações nada disso responde
 * (e a tela nem mostra o botão).
 */
class GoogleController extends Controller
{
    /** Telas para onde se pode voltar depois de conectar (evita redirecionamento aberto). */
    private const RETURN_PAGES = ['planning', 'agenda'];

    public function connect()
    {
        $this->requireLogin();
        $return = $this->safeReturn($_GET['return'] ?? 'planning');

        if (!GoogleUserCalendar::oauthConfigured()) {
            flash('error', 'O Google Agenda ainda não foi configurado pelo administrador.');
            $this->redirect($return);
        }

        $state = bin2hex(random_bytes(16));
        $_SESSION['google_oauth_state'] = $state;
        $_SESSION['google_oauth_return'] = $return;

        header('Location: ' . (new GoogleUserCalendar())->authUrl($state));
        exit;
    }

    public function callback()
    {
        $this->requireLogin();
        $return = $this->safeReturn($_SESSION['google_oauth_return'] ?? 'planning');
        $expected = $_SESSION['google_oauth_state'] ?? null;
        unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_return']);

        if (!empty($_GET['error'])) {
            flash('error', 'Conexão com o Google cancelada.');
            $this->redirect($return);
        }
        if (!GoogleUserCalendar::stateMatches($expected, $_GET['state'] ?? null) || empty($_GET['code'])) {
            flash('error', 'Não foi possível validar a conexão com o Google. Tente conectar novamente.');
            $this->redirect($return);
        }

        $res = (new GoogleUserCalendar())->connectWithCode((int) $_SESSION['user_id'], (string) $_GET['code']);
        if (!empty($res['success'])) {
            flash('success', 'Google Agenda conectado' . (!empty($res['email']) ? ' (' . $res['email'] . ')' : '') . '.');
        } else {
            flash('error', 'Não foi possível conectar o Google Agenda: ' . ($res['error'] ?? 'erro desconhecido'));
        }
        $this->redirect($return);
    }

    public function disconnect()
    {
        $this->requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }
        (new GoogleUserCalendar())->disconnect((int) $_SESSION['user_id']);
        $this->json(['success' => true]);
    }

    private function safeReturn($page): string
    {
        $page = strtolower(trim((string) $page, '/'));
        return in_array($page, self::RETURN_PAGES, true) ? $page : 'planning';
    }
}
