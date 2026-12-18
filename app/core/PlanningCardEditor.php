<?php

/**
 * Edição de card do Planejamento, compartilhada pela tela (PlanningController) e
 * pelo MCP (HelpdeskMcpTools): validação dos responsáveis, salvamento com histórico
 * e recálculo dos dependentes, avisos, comentários e tarefas. As regras são as
 * mesmas nos dois caminhos; só muda quem responde e quando.
 */
class PlanningCardEditor
{
    /** Papéis que editam cards (os mesmos que o PlanningController aceita). */
    public const EDIT_ROLES = ['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial'];

    private $cards;
    private $db;

    public function __construct()
    {
        $this->cards = new PlanningCard();
        $this->db = Database::getInstance();
    }

    public static function canEdit(?string $role): bool
    {
        return in_array($role, self::EDIT_ROLES, true);
    }

    /**
     * Grava os campos e registra o que mudou. $source = 'manual' (tela) ou
     * 'claude' (MCP). Zera o lembrete de prazo se o prazo mudou e recalcula em
     * cascata as datas dos dependentes, com histórico próprio ('cascade').
     * $data volta com o que foi gravado de fato. Retorna os dependentes afetados.
     */
    public function save(array $card, array &$data, ?array $user, string $source = 'manual'): array
    {
        $id = (int) $card['id'];
        // Novo prazo volta a ser elegível ao aviso de <24h do cron.
        if (PlanningRules::dueDateChanged($card, $data)) {
            $data['due_reminder_sent_at'] = null;
        }

        // Datas dos dependentes antes da cascata, para o histórico explicar a mudança "sozinha".
        $scheduleChanged = PlanningRules::scheduleChanged($card, $data);
        $dependentsBefore = [];
        if ($scheduleChanged) {
            foreach ($this->cards->getDependentsDeep($id) as $dep) {
                $dependentsBefore[(int) $dep['id']] = $dep;
            }
        }

        $this->cards->update($id, $data);

        $changes = PlanningRules::diffCardChanges($card, $data);
        if (!empty($changes)) {
            $this->cards->logHistory($id, $user['id'] ?? null, $changes, $source);
        }

        $affected = [];
        if ($scheduleChanged) {
            $affected = $this->cards->cascadeRecalcDependents($id);
            foreach ($affected as $aff) {
                $before = $dependentsBefore[(int) $aff['id']] ?? null;
                if (!$before) continue;
                $cascade = PlanningRules::diffCardChanges($before, [
                    'start_date' => $aff['start_date'] ?? null,
                    'end_date'   => $aff['end_date'] ?? null,
                ]);
                if (!empty($cascade)) {
                    $this->cards->logHistory((int) $aff['id'], $user['id'] ?? null, $cascade, 'cascade');
                }
            }
        }
        return $affected;
    }

    /** Avisos depois de salvar: novo responsável, administradores (datas) e a demanda vinculada (status). */
    public function notifyAfterSave(array $card, array $data, array $user): void
    {
        $id = (int) $card['id'];
        if (isset($data['assigned_to']) && $data['assigned_to'] != $card['assigned_to'] && $data['assigned_to'] != $user['id']) {
            $this->notifyAssignment($id, $data['assigned_to'], $user, $card['title']);
        }
        if (PlanningRules::scheduleChanged($card, $data)) {
            $this->notifySuperAdminsScheduleChange($id, $card, $data, $user);
        }
        if (isset($data['status']) && $card['ticket_id']) {
            (new Ticket())->updateStatus($card['ticket_id'], $data['status']);
        }
    }

    /** Comentário, avisando o responsável e o criador do card (menos quem comentou). */
    public function addComment(array $card, array $user, string $message): int
    {
        $commentId = (int) $this->cards->addComment($card['id'], $user['id'], $message);
        $notice = [
            'title' => 'Novo comentário no card',
            'message' => "{$user['name']} comentou no card \"{$card['title']}\"",
            'type' => 'system',
        ];
        if ($card['assigned_to'] && $card['assigned_to'] != $user['id']) {
            $this->db->insert('notifications', ['user_id' => $card['assigned_to']] + $notice);
        }
        if ($card['created_by'] && $card['created_by'] != $user['id'] && $card['created_by'] != $card['assigned_to']) {
            $this->db->insert('notifications', ['user_id' => $card['created_by']] + $notice);
        }
        return $commentId;
    }

    /** Nova tarefa, avisando o responsável e o técnico (sistema e WhatsApp), menos quem criou. */
    public function addTask(array $card, array $user, string $title, ?string $description, int $position = 0): int
    {
        $taskId = (int) $this->cards->createTask([
            'card_id' => $card['id'],
            'title' => $title,
            'description' => $description,
            'created_by' => $user['id'],
            'position' => $position,
        ]);

        $notify = [];
        if ($card['assigned_to'] && $card['assigned_to'] != $user['id']) $notify[] = $card['assigned_to'];
        if (!empty($card['technical_responsible_id']) && $card['technical_responsible_id'] != $user['id']
            && $card['technical_responsible_id'] != ($card['assigned_to'] ?? null)) {
            $notify[] = $card['technical_responsible_id'];
        }
        $userModel = new User();
        foreach ($notify as $to) {
            $this->db->insert('notifications', [
                'user_id' => $to,
                'title' => 'Nova task no card',
                'message' => "{$user['name']} criou a task \"{$title}\" no card \"{$card['title']}\"",
                'type' => 'system',
            ]);
            $person = $userModel->findById($to);
            if ($person && !empty($person['phone'])) {
                WhatsappNotifier::sendToPhone($person['phone'], "📋 *Nova Task no Card*\n\n"
                    . "*Card:* #{$card['id']} — {$card['title']}\n"
                    . "*Task:* {$title}\n"
                    . "*Criada por:* {$user['name']}\n\n"
                    . "Acesse o planejamento para ver os detalhes.", $person['name']);
            }
        }
        return $taskId;
    }

    /** Marca (true) ou desmarca (false) a tarefa. Retorna se mudou. */
    public function setTaskDone(array $task, array $user, bool $done): bool
    {
        if ((bool) $task['is_completed'] === $done) return false;
        $this->cards->toggleTaskComplete($task['id'], $user['id']);
        return true;
    }

    /**
     * Valida os responsáveis informados para um card contra AssignmentRules.
     *
     * $assignments: mapa campo (AssignmentRules::FIELD_*) => id do usuário (ou
     * null/'' = sem atribuição, que é sempre permitido). Para cada id não-vazio,
     * busca o papel real do usuário e checa se ele pode ocupar aquele campo.
     *
     * Retorna null quando tudo é válido, ou a mensagem do primeiro problema.
     */
    public function validateAssignments(array $assignments): ?string
    {
        $labels = [
            AssignmentRules::FIELD_ATTENDANT => 'Atendente',
            AssignmentRules::FIELD_TECHNICAL => 'Técnico',
            AssignmentRules::FIELD_ANALYST   => 'Analista',
        ];
        $userModel = new User();

        foreach ($assignments as $field => $userId) {
            // Sem atribuição (vazio/null) é permitido: significa "não atribuído".
            if (empty($userId)) {
                continue;
            }
            $assignee = $userModel->findById((int) $userId);
            if (!$assignee) {
                return 'Usuário selecionado para ' . ($labels[$field] ?? $field) . ' não existe.';
            }
            if (!AssignmentRules::canAssign($field, $assignee['role'] ?? null)) {
                return 'O usuário "' . ($assignee['name'] ?? '')
                    . '" (' . roleLabel($assignee['role'] ?? '')
                    . ') não pode ser vinculado como ' . ($labels[$field] ?? $field) . '.';
            }
        }

        return null;
    }

    /** Notificação de atribuição (sistema, WhatsApp, e-mail e webhook). */
    public function notifyAssignment($cardId, $assignedTo, $currentUser, $cardTitle)
    {
        $db = Database::getInstance();
        $card = $this->cards->findById($cardId);

        // Link individual do card (abre direto o card em um modal).
        $cardLink = baseUrl('planning?card=' . $cardId);

        // Notificação no sistema
        $db->insert('notifications', [
            'user_id' => $assignedTo,
            'title' => 'Card atribuído a você',
            'message' => "{$currentUser['name']} atribuiu o card \"{$cardTitle}\" para você.",
            'type' => 'system',
        ]);

        // Email para o responsável
        $userModel = new User();
        $assignedUser = $userModel->findById($assignedTo);

        // WhatsApp direto para o telefone do atendente atribuído (mesma conexão do chat).
        // Complementa o webhook: garante que o responsável selecionado seja avisado.
        if ($assignedUser && !empty($assignedUser['phone'])) {
            $startStr = $card['start_date'] ? date('d/m/Y', strtotime($card['start_date'])) : 'Não definido';
            $endStr = $card['end_date'] ? date('d/m/Y', strtotime($card['end_date'])) : 'Não definido';
            $dueStr = $card['due_date'] ? date('d/m/Y H:i', strtotime($card['due_date'])) : 'Não definido';
            $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
            $priorityLabel = $priorityLabels[$card['priority']] ?? $card['priority'];

            $whatsMessage = "📋 *Novo Card Atribuído a Você*\n\n"
                . "*Card:* #{$card['id']} — {$cardTitle}\n"
                . "*Empresa:* " . ($card['company_name'] ?? 'N/A') . "\n"
                . "*Prioridade:* {$priorityLabel}\n"
                . "*Desenvolvimento:* {$startStr} até {$endStr}\n"
                . "*Entrega:* {$dueStr}\n"
                . "*Atribuído por:* {$currentUser['name']}\n\n"
                . "🔗 *Link do card:* {$cardLink}\n\n"
                . "Acesse o link acima para ver os detalhes.";

            try {
                WhatsappNotifier::sendToPhone($assignedUser['phone'], $whatsMessage, $assignedUser['name']);
            } catch (\Throwable $e) {
                // Silencioso — WhatsApp é canal complementar
            }
        }

        if ($assignedUser && $assignedUser['email']) {
            $startStr = $card['start_date'] ? date('d/m/Y', strtotime($card['start_date'])) : 'Não definido';
            $endStr = $card['end_date'] ? date('d/m/Y', strtotime($card['end_date'])) : 'Não definido';
            $dueStr = $card['due_date'] ? date('d/m/Y H:i', strtotime($card['due_date'])) : 'Não definido';
            $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
            $priorityLabel = $priorityLabels[$card['priority']] ?? $card['priority'];

            $emailBody = "
                <p>Olá, <strong>{$assignedUser['name']}</strong>!</p>
                <p>Uma nova tarefa foi atribuída a você:</p>
                <div style='background:#f8fafc;border-radius:8px;padding:16px 20px;margin:16px 0;border-left:4px solid #00BFA6;'>
                    <table style='width:100%;border-collapse:collapse;'>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Card</td><td style='padding:6px 0;font-weight:600;color:#333;'>#{$card['id']} — {$cardTitle}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Empresa</td><td style='padding:6px 0;color:#333;'>" . ($card['company_name'] ?? 'Não definida') . "</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Prioridade</td><td style='padding:6px 0;color:#333;'>{$priorityLabel}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Desenvolvimento</td><td style='padding:6px 0;color:#333;'>{$startStr} até {$endStr}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Prazo de Entrega</td><td style='padding:6px 0;font-weight:600;color:#e65100;'>{$dueStr}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Atribuído por</td><td style='padding:6px 0;color:#333;'>{$currentUser['name']}</td></tr>
                    </table>
                </div>
                <p style='margin-top:20px;'>
                    <a href='" . $cardLink . "' style='display:inline-block;background:#00BFA6;color:#fff;padding:10px 24px;border-radius:6px;text-decoration:none;font-weight:600;font-size:0.9rem;'>Abrir Card</a>
                </p>
            ";
            $htmlBody = Mailer::template('Nova Tarefa Atribuída', $emailBody);
            Mailer::send($assignedUser['email'], "Nova tarefa: {$cardTitle}", $htmlBody);
        }

        // Webhook WhatsApp
        $webhookEnabled = Config::get('webhook_enabled');
        if ($webhookEnabled) {
            $webhookUrl = Config::get('webhook_url');
            if (!empty($webhookUrl)) {
                $startStr = $card['start_date'] ? date('d/m/Y', strtotime($card['start_date'])) : '?';
                $endStr = $card['end_date'] ? date('d/m/Y', strtotime($card['end_date'])) : '?';
                $dueStr = $card['due_date'] ? date('d/m/Y', strtotime($card['due_date'])) : '?';
                $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];

                $webhookMessage = "📋 *Nova Tarefa Atribuída*\n\n"
                    . "*Card:* #{$card['id']} — {$cardTitle}\n"
                    . "*Empresa:* " . ($card['company_name'] ?? 'N/A') . "\n"
                    . "*Prioridade:* " . ($priorityLabels[$card['priority']] ?? '') . "\n"
                    . "*Desenvolvimento:* {$startStr} até {$endStr}\n"
                    . "*Entrega:* {$dueStr}\n"
                    . "*Atribuído por:* {$currentUser['name']}\n"
                    . "*Responsável:* " . ($assignedUser['name'] ?? '') . "\n\n"
                    . "🔗 *Link do card:* {$cardLink}\n\n"
                    . "Acesse o link acima para ver os detalhes.";

                // Enviar diretamente via cURL para cada telefone configurado
                $phonesRaw = Config::get('webhook_phones') ?: Config::get('webhook_phone') ?: '';
                $namesRaw = Config::get('webhook_names') ?: Config::get('webhook_name') ?: 'Admin';
                $phones = array_map('trim', explode(',', $phonesRaw));
                $names = array_map('trim', explode(',', $namesRaw));

                foreach ($phones as $index => $phone) {
                    $phone = preg_replace('/[^0-9]/', '', $phone);
                    if (empty($phone)) continue;
                    $recipientName = $names[$index] ?? ($names[0] ?? 'Admin');

                    $payload = json_encode([
                        'phone' => $phone,
                        'name' => $recipientName,
                        'message' => $webhookMessage,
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
        }
    }

    /**
     * Avisa TODOS os superadmins ativos, por WhatsApp, que a data/horário de um
     * card mudou. Mostra os campos de data que efetivamente mudaram (de → para).
     * $old = card antes do update; $new = campos gravados; $byUser = quem alterou.
     */
    public function notifySuperAdminsScheduleChange($cardId, $old, $new, $byUser)
    {
        $admins = (new User())->getByRoles(['super_admin']);
        if (empty($admins)) return;

        $labels = [
            'due_date'   => 'Prazo de entrega',
            'start_date' => 'Início do desenvolvimento',
            'end_date'   => 'Fim do desenvolvimento',
        ];

        // Monta a lista "campo: antes → depois" só dos que mudaram.
        $lines = [];
        foreach ($labels as $field => $label) {
            if (!array_key_exists($field, $new)) continue;
            $before = PlanningRules::normalizeDateTime($old[$field] ?? null);
            $after = PlanningRules::normalizeDateTime($new[$field]);
            if ($before === $after) continue;
            $beforeStr = $before ? date('d/m/Y H:i', strtotime($before)) : 'Não definido';
            $afterStr = $after ? date('d/m/Y H:i', strtotime($after)) : 'Não definido';
            $lines[] = "*{$label}:* {$beforeStr} → {$afterStr}";
        }
        if (empty($lines)) return;

        // Atendente = responsável atual pela demanda. Se o assigned_to mudou no
        // mesmo salvamento, usa o novo; senão, o que já estava no card.
        $attendantName = 'Não atribuído';
        $assignedId = array_key_exists('assigned_to', $new) ? ($new['assigned_to'] ?: null) : ($old['assigned_to'] ?? null);
        if (!empty($assignedId)) {
            if (array_key_exists('assigned_to', $new) && $new['assigned_to'] && $new['assigned_to'] != ($old['assigned_to'] ?? null)) {
                $assignedUser = (new User())->findById($assignedId);
                $attendantName = $assignedUser['name'] ?? 'Não atribuído';
            } else {
                $attendantName = $old['assigned_name'] ?? 'Não atribuído';
            }
        }

        $title = $old['title'] ?? ('#' . $cardId);
        $cardLink = baseUrl('planning?card=' . $cardId);
        $msg = "🗓️ *Data/horário de card alterado*\n\n"
            . "*Card:* #{$cardId} — {$title}\n"
            . "*Empresa:* " . ($old['company_name'] ?? 'N/A') . "\n"
            . "*Atendente:* {$attendantName}\n"
            . "*Alterado por:* " . ($byUser['name'] ?? 'Sistema') . "\n\n"
            . implode("\n", $lines) . "\n\n"
            . "🔗 *Link do card:* {$cardLink}";

        $db = Database::getInstance();
        foreach ($admins as $admin) {
            // Notificação no sistema (sempre) — WhatsApp só se tiver telefone.
            try {
                $db->insert('notifications', [
                    'user_id' => $admin['id'],
                    'title' => 'Data de card alterada',
                    'message' => ($byUser['name'] ?? 'Alguém') . " alterou a data do card \"{$title}\".",
                    'type' => 'system',
                ]);
            } catch (\Throwable $e) {}

            if (empty($admin['phone'])) continue;
            try {
                WhatsappNotifier::sendToPhone($admin['phone'], $msg, $admin['name']);
            } catch (\Throwable $e) {
                // Silencioso — WhatsApp é canal complementar.
            }
        }
    }}
