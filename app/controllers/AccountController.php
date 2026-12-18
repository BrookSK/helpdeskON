<?php

class AccountController extends Controller
{
    private $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    public function index()
    {
        $this->requireLogin();
        $user = $this->currentUser();
        $userData = $this->userModel->findById($user['id']);
        $this->view('account/index', ['user' => $user, 'userData' => $userData, 'mcp' => $this->mcpData($userData)]);
    }

    /** Dados do cartão do MCP, ou null para quem não tem acesso (cliente) ou sem a migration 186. */
    private function mcpData(array $userData): ?array
    {
        $new = $_SESSION['mcp_new_token'] ?? null; // aparece uma vez
        unset($_SESSION['mcp_new_token']);
        $tokens = new McpToken();
        if (!McpToken::roleAllowed($userData['role']) || !$tokens->available()) return null;
        return ['new' => $new, 'tokens' => $tokens->listFor((int) $userData['id']), 'recent' => $tokens->recentFor((int) $userData['id']),
            // Permissão de alteração: só com a migration 187 e para quem edita cards.
            'write' => $tokens->writeAvailable() && PlanningCardEditor::canEdit($userData['role'])];
    }

    public function createMcpToken()
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->redirect('account');
        $user = $this->currentUser();
        $name = trim($_POST['name'] ?? '');
        // "Ver como" não cria acesso permanente em nome de outra pessoa.
        if (!McpToken::roleAllowed($user['role']) || !empty($_SESSION['impersonator'])) {
            flash('error', 'Você não pode criar um token nesta sessão.');
        } elseif ($name === '') {
            flash('error', 'Dê um nome ao token.');
        } else {
            $days = (int) ($_POST['days'] ?? 90);
            $_SESSION['mcp_new_token'] = (new McpToken())->issue((int) $user['id'], $name, in_array($days, [90, 365], true) ? $days : ($days === 0 ? null : 90),
                !empty($_POST['can_write']) && PlanningCardEditor::canEdit($user['role']));
        }
        $this->redirect('account#mcp-card');
    }

    /** Liga ou desliga "Permitir alterações" de um token do próprio usuário. */
    public function setMcpTokenWrite()
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->redirect('account');
        $user = $this->currentUser();
        $on = !empty($_POST['on']);
        if (!empty($_SESSION['impersonator']) || ($on && !PlanningCardEditor::canEdit($user['role']))) {
            flash('error', 'Você não pode mudar essa permissão nesta sessão.');
        } elseif ((new McpToken())->setWrite((int) ($_POST['id'] ?? 0), (int) $user['id'], $on)) {
            flash('success', $on ? 'O Claude pode alterar cards com este token. Reconecte o MCP no Claude Code para ver as novas ferramentas.'
                : 'Este token voltou a só consultar.');
        }
        $this->redirect('account#mcp-card');
    }

    public function revokeMcpToken()
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->redirect('account');
        if ((new McpToken())->revoke((int) ($_POST['id'] ?? 0), (int) $this->currentUser()['id'])) flash('success', 'Token revogado.');
        $this->redirect('account#mcp-card');
    }

    public function update()
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('account');
        }

        $user = $this->currentUser();
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if (empty($name) || empty($email)) {
            flash('error', 'Nome e email são obrigatórios.');
            $this->redirect('account');
        }

        $existing = $this->userModel->findByEmail($email);
        if ($existing && $existing['id'] != $user['id']) {
            flash('error', 'Este email já está em uso.');
            $this->redirect('account');
        }

        $data = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
        ];

        $this->userModel->update($user['id'], $data);

        // Atualizar sessão
        $_SESSION['user_name'] = $name;
        $_SESSION['user_email'] = $email;

        flash('success', 'Dados atualizados com sucesso!');
        $this->redirect('account');
    }

    public function changePassword()
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('account');
        }

        $user = $this->currentUser();
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            flash('error', 'Preencha todos os campos de senha.');
            $this->redirect('account');
        }

        if ($newPassword !== $confirmPassword) {
            flash('error', 'A nova senha e a confirmação não coincidem.');
            $this->redirect('account');
        }

        if (strlen($newPassword) < 6) {
            flash('error', 'A nova senha deve ter no mínimo 6 caracteres.');
            $this->redirect('account');
        }

        $userData = $this->userModel->findById($user['id']);
        if (!password_verify($currentPassword, $userData['password'])) {
            flash('error', 'Senha atual incorreta.');
            $this->redirect('account');
        }

        $this->userModel->update($user['id'], ['password' => $newPassword]);
        flash('success', 'Senha alterada com sucesso!');
        $this->redirect('account');
    }

    /**
     * Permite ao próprio usuário (qualquer papel) definir/alterar seu PIN de
     * acesso de 4 dígitos, usado para entrar pela opção "Entrar com PIN".
     */
    public function updateClientPin()
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('account');
        }

        $user = $this->currentUser();

        $pin = trim($_POST['client_pin'] ?? '');
        if (!ClientPinRules::isValidFormat($pin)) {
            flash('error', 'O PIN deve ter exatamente 4 dígitos numéricos.');
            $this->redirect('account');
        }
        if ($this->userModel->clientPinExists($pin, $user['id'])) {
            flash('error', 'Este PIN já está em uso. Escolha outro.');
            $this->redirect('account');
        }

        $saved = $this->userModel->setClientPin($user['id'], $pin);
        if ($saved === null) {
            flash('error', 'Não foi possível salvar o PIN. Tente outro.');
            $this->redirect('account');
        }

        flash('success', 'PIN de acesso atualizado com sucesso!');
        $this->redirect('account');
    }
}
