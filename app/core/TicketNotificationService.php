<?php

/**
 * Serviço de notificação de NOVO ticket, compartilhado entre a criação interna
 * (TicketsController::store) e a criação via API (ApiController).
 *
 * A lógica aqui é uma extração fiel de TicketsController::sendNewTicketNotification()
 * (e do triggerWebhook/priorityLabelText que ele usa), para que ambos os fluxos
 * disparem exatamente as mesmas notificações:
 *  - notificação no sistema para atendentes com acesso à empresa do ticket;
 *  - notificação no sistema para todos os super_admin ativos;
 *  - webhook (se habilitado nas configurações).
 *
 * Importante: NÃO depende de $_SESSION nem de estado do controller, então pode
 * ser chamado tanto por uma requisição autenticada por sessão quanto por uma
 * requisição de API autenticada por X-Api-Key.
 */
class TicketNotificationService
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Dispara as notificações de criação de um novo ticket.
     * Mesmo comportamento de TicketsController::sendNewTicketNotification().
     */
    public function notifyNewTicket(int $ticketId): void
    {
        $ticket = (new Ticket())->findById($ticketId);
        if (!$ticket) {
            return;
        }

        $notificationTitle = "Nova demanda: {$ticket['title']}";
        $notificationMessage = "O cliente {$ticket['client_name']} abriu uma nova demanda.";

        // Descobrir empresa do cliente
        $clientUser = $this->db->fetch("SELECT company_id FROM users WHERE id = ?", [$ticket['client_id']]);
        $ticketCompanyId = $clientUser['company_id'] ?? null;

        // Notificar atendentes que têm acesso a essa empresa
        $userModel = new User();
        $attendants = $userModel->getAttendants();

        foreach ($attendants as $att) {
            $allowedCompanies = PlanningCard::getUserAllowedCompanies($att['id'], 'attendant');
            if ($allowedCompanies !== null && $ticketCompanyId) {
                if (!in_array($ticketCompanyId, $allowedCompanies)) {
                    continue; // atendente sem acesso a esta empresa
                }
            }

            $this->db->insert('notifications', [
                'user_id' => $att['id'],
                'ticket_id' => $ticketId,
                'title' => $notificationTitle,
                'message' => $notificationMessage,
                'type' => 'system',
            ]);
        }

        // Notificar super admins (sempre veem tudo)
        $admins = $this->db->fetchAll("SELECT id FROM users WHERE role = 'super_admin' AND is_active = 1");
        foreach ($admins as $admin) {
            $this->db->insert('notifications', [
                'user_id' => $admin['id'],
                'ticket_id' => $ticketId,
                'title' => $notificationTitle,
                'message' => $notificationMessage,
                'type' => 'system',
            ]);
        }

        // Webhook
        $this->triggerWebhook($notificationMessage, '', $ticket);

        // Card criado por CLIENTE: avisa também a equipe técnica (desenvolvedores e
        // analistas) e dispara WhatsApp/e-mail para quem tem canal cadastrado, para
        // ninguém descobrir o card dias depois na tela de Planejamento.
        try {
            $this->notifyClientCreated($ticket, (int) $ticketId, $ticketCompanyId);
        } catch (\Throwable $e) {
            Logger::error('TicketNotificationService notifyClientCreated', ['ticket' => $ticketId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Quem recebe o aviso de card criado por cliente: super_admin, atendentes com
     * acesso à empresa, desenvolvedores e analistas (ativos).
     *
     * @return array<int,array> id, name, email, phone, role
     */
    public function clientCardRecipients($companyId = null): array
    {
        $roles = PlanningTriageRules::TEAM_ROLES;
        $ph = implode(',', array_fill(0, count($roles), '?'));
        $users = $this->db->fetchAll(
            "SELECT id, name, email, phone, role FROM users WHERE is_active = 1 AND role IN ($ph)",
            $roles
        );
        $out = [];
        foreach ($users as $u) {
            if ($u['role'] === 'attendant' && $companyId) {
                $allowed = PlanningCard::getUserAllowedCompanies($u['id'], 'attendant');
                if ($allowed !== null && !in_array((int) $companyId, array_map('intval', $allowed), true)) continue;
            }
            $out[] = $u;
        }
        return $out;
    }

    /** Ambiente de teste (PHPUnit ou servidor E2E): não dispara WhatsApp/e-mail de verdade. */
    public static function externalAlertsDisabled(): bool
    {
        return (defined('APP_ENV') && APP_ENV === 'testing') || getenv('HELPDESK_E2E') === '1';
    }

    /** Avisa a equipe de que um cliente criou um card (só quando o criador é cliente). */
    private function notifyClientCreated(array $ticket, int $ticketId, $companyId): void
    {
        $creator = $this->db->fetch("SELECT name, role FROM users WHERE id = ?", [$ticket['client_id']]);
        if (!$creator || !PlanningTriageRules::isClientCreator($creator['role'])) return;

        $companyName = null;
        if ($companyId) {
            $co = $this->db->fetch("SELECT name FROM companies WHERE id = ?", [$companyId]);
            $companyName = $co['name'] ?? null;
        }
        [$title, $message] = PlanningTriageRules::notificationText((string) $ticket['title'], (string) $creator['name'], $companyName);

        $card = $this->db->fetch("SELECT id FROM planning_cards WHERE ticket_id = ? ORDER BY id DESC LIMIT 1", [$ticketId]);
        $link = baseUrl('planning' . ($card ? '?card=' . (int) $card['id'] : ''));

        foreach ($this->clientCardRecipients($companyId) as $u) {
            // Admin e atendente já recebem o aviso "Nova demanda" acima; a equipe técnica
            // (desenvolvedor/analista) ainda não, então recebe o aviso no sistema aqui.
            if (in_array($u['role'], ['developer', 'analyst'], true)) {
                $this->db->insert('notifications', [
                    'user_id' => $u['id'],
                    'ticket_id' => $ticketId,
                    'title' => $title,
                    'message' => $message,
                    'type' => 'system',
                ]);
            }
        }

        // Canais externos (WhatsApp/e-mail) nunca em testes: nem no PHPUnit (APP_ENV=testing)
        // nem no servidor dos testes E2E (HELPDESK_E2E=1, definido em playwright.config.ts),
        // que usa o banco local com dados reais de equipe.
        if (self::externalAlertsDisabled()) return;
        foreach ($this->clientCardRecipients($companyId) as $u) {
            if (!empty($u['phone'])) {
                try {
                    WhatsappNotifier::sendToPhone($u['phone'], "🆕 *{$title}*\n\n{$message}\n\n🔗 {$link}", $u['name']);
                } catch (\Throwable $e) { /* canal complementar */ }
            }
            if (!empty($u['email'])) {
                try {
                    $body = '<p>Olá, <strong>' . htmlspecialchars($u['name']) . '</strong>!</p>'
                          . '<p>' . htmlspecialchars($message) . '</p>'
                          . '<p style="margin-top:20px;"><a href="' . htmlspecialchars($link) . '" style="display:inline-block;background:#00BFA6;color:#fff;padding:10px 24px;border-radius:6px;text-decoration:none;font-weight:600;">Abrir no Planejamento</a></p>';
                    Mailer::send($u['email'], $title, Mailer::template('Card criado por cliente', $body));
                } catch (\Throwable $e) { /* canal complementar */ }
            }
        }
    }

    /**
     * Dispara o webhook configurado (mesma lógica de TicketsController::triggerWebhook).
     * Não faz nada se o webhook estiver desabilitado ou sem URL.
     */
    private function triggerWebhook(string $message, string $phone = '', array $ticketData = []): void
    {
        $webhookEnabled = Config::get('webhook_enabled');
        if (!$webhookEnabled) {
            return;
        }

        $webhookUrl = Config::get('webhook_url');
        if (empty($webhookUrl)) {
            return;
        }

        $phonesRaw = Config::get('webhook_phones') ?: Config::get('webhook_phone') ?: $phone;
        $namesRaw = Config::get('webhook_names') ?: Config::get('webhook_name') ?: 'Admin';
        $template = Config::get('webhook_message_template') ?: '';

        $phones = array_map('trim', explode(',', $phonesRaw));
        $names = array_map('trim', explode(',', $namesRaw));

        $formattedMessage = $message;
        if (!empty($template) && !empty($ticketData)) {
            $formattedMessage = str_replace(
                ['{ticket_id}', '{ticket_title}', '{client_name}', '{priority}', '{category}', '{date}', '{message}'],
                [
                    $ticketData['id'] ?? '',
                    $ticketData['title'] ?? '',
                    $ticketData['client_name'] ?? '',
                    $this->priorityLabelText($ticketData['priority'] ?? 'medium'),
                    $ticketData['category'] ?? 'Não definida',
                    date('d/m/Y H:i'),
                    $message,
                ],
                $template
            );
        }

        foreach ($phones as $index => $phoneNumber) {
            $phoneNumber = preg_replace('/[^0-9]/', '', $phoneNumber);
            if (empty($phoneNumber)) continue;

            $recipientName = $names[$index] ?? ($names[0] ?? 'Admin');
            $finalMessage = str_replace('{name}', $recipientName, $formattedMessage);

            $payload = json_encode([
                'phone' => $phoneNumber,
                'name' => $recipientName,
                'message' => $finalMessage,
            ]);

            $ch = curl_init($webhookUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
            ]);
            curl_exec($ch);
            curl_close($ch);
        }
    }

    private function priorityLabelText($priority): string
    {
        $labels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
        return $labels[$priority] ?? $priority;
    }
}
