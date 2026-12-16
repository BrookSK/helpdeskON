<?php

/**
 * Avisos aos administradores sobre posts do Marketing que esperam aprovação: no
 * envio e no lembrete diário. Também reenvia à Zernio o post aprovado cujo envio
 * foi interrompido.
 */
class MarketingApprovalNotifier
{
    private $db;
    private $items;
    /** @var callable fn(string $phone, string $msg, string $name): bool */
    private $send;

    public function __construct(?callable $send = null)
    {
        $this->db = Database::getInstance();
        $this->items = new MarketingItem();
        $this->send = $send ?: fn($phone, $msg, $name) => WhatsappNotifier::sendToPhone($phone, $msg, $name);
    }

    public static function remindersEnabled(): bool
    {
        return (string) Config::get('marketing_approval_reminders', '1') === '1';
    }

    public static function selectedIds(): array
    {
        return MarketingApprovalRules::parseIds(Config::get('marketing_approval_recipients', ''));
    }

    public function admins(): array
    {
        return $this->db->fetchAll("SELECT id, name, phone FROM users WHERE role = 'super_admin' AND is_active = 1 ORDER BY name");
    }

    /** Link da revisão, como se viesse da fila (a decisão leva ao próximo). */
    public static function link(int $id): string
    {
        return baseUrl("marketing/review/{$id}?from=aprovacoes");
    }

    /** WhatsApp "enviou para aprovação". Retorna quantos administradores receberam. */
    public function notifyRequest(array $items, array $actor): int
    {
        if (!$items) return 0;
        $approvers = array_filter(array_map(fn($i) => (int) ($i['approver_id'] ?? 0), $items));
        $to = MarketingApprovalRules::recipients($this->admins(), self::selectedIds(), $approvers, (int) $actor['id']);
        $msg = MarketingApprovalRules::requestMessage($items, (string) $actor['name'], date('Y-m-d H:i:s'), [self::class, 'link']);
        return $this->broadcast($to, $msg);
    }

    /** Lembrete dos posts de hoje/amanhã sem aprovação. Uma vez por dia por post. */
    public function runReminders(?string $now = null): array
    {
        $now = $now ?: date('Y-m-d H:i:s');
        $out = ['items' => 0, 'sent' => 0];
        if (!self::remindersEnabled() || !MarketingApprovalRules::inReminderHours($now)) return $out;

        $until = date('Y-m-d 23:59:59', strtotime('+1 day', strtotime($now)));
        $due = array_values(array_filter(
            $this->items->getAwaitingApproval($now, $until),
            fn($i) => MarketingApprovalRules::needsReminder($i, $now)
        ));
        if (!$due) return $out;

        // Reserva antes de enviar: falha no WhatsApp não repete a mensagem a cada execução.
        foreach ($due as $i) $this->items->addHistory($i['id'], null, 'reminded', 'Lembrete de aprovação aos administradores.');

        $out['items'] = count($due);
        $to = MarketingApprovalRules::recipients($this->admins(), self::selectedIds(), array_filter(array_column($due, 'approver_id')));
        $titles = implode(', ', array_map(fn($i) => '"' . $i['title'] . '"', $due));
        foreach ($to as $a) {
            try {
                $this->db->insert('notifications', ['user_id' => $a['id'], 'title' => 'Posts esperando aprovação',
                    'message' => "Com publicação até amanhã e sem aprovação: {$titles}.", 'type' => 'system']);
            } catch (\Throwable $e) { /* o WhatsApp segue */ }
        }
        $out['sent'] = $this->broadcast($to, MarketingApprovalRules::reminderMessage($due, $now, [self::class, 'link']));
        return $out;
    }

    /** Aprovado que não chegou à Zernio (processo interrompido): envia de novo. */
    public function resendStuck(?string $now = null): int
    {
        $now = $now ?: date('Y-m-d H:i:s');
        $limit = date('Y-m-d H:i:s', strtotime($now) - MarketingApprovalRules::STUCK_MINUTES * 60);
        $n = 0;
        foreach ($this->items->getStuckApproved($limit, $now) as $it) {
            if (ZernioPublisher::schedule((int) $it['id'], $it['approved_by'] ? (int) $it['approved_by'] : null)['ok']) $n++;
        }
        return $n;
    }

    /** Rotina periódica completa, com trava contra execuções simultâneas. */
    public function runDue(): array
    {
        $lock = CronLock::tryAcquire('marketing-approvals');
        if ($lock === null) return ['skipped' => 'outra execução em andamento'];
        return $this->runReminders() + ['resent' => $this->resendStuck()];
    }

    private function broadcast(array $to, string $msg): int
    {
        $n = 0;
        $seen = [];
        foreach ($to as $a) {
            // Dois usuários com o mesmo número recebem uma mensagem só.
            $digits = preg_replace('/\D/', '', (string) $a['phone']);
            if ($digits === '' || isset($seen[$digits])) continue;
            $seen[$digits] = true;
            try {
                if (($this->send)($a['phone'], $msg, $a['name'])) $n++;
            } catch (\Throwable $e) {
                Logger::error('marketing: aviso de aprovação', ['user_id' => $a['id'], 'error' => $e->getMessage()]);
            }
        }
        return $n;
    }
}
