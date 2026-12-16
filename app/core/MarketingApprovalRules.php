<?php

/**
 * Regras puras (sem banco/HTTP) dos avisos de aprovação do Marketing: quem recebe,
 * quais posts entram no lembrete e o texto das mensagens.
 */
class MarketingApprovalRules
{
    /** Horário em que o lembrete pode sair (hora cheia, fim exclusivo). */
    public const REMINDER_FROM = 8;
    public const REMINDER_UNTIL = 20;

    /** Post enviado há menos que isto não entra no lembrete (o aviso do envio acabou de sair). */
    public const REMINDER_GRACE_HOURS = 3;

    /** Aprovado há mais que isto e sem post na Zernio = envio interrompido. */
    public const STUCK_MINUTES = 30;

    /** Ids gravados na configuração ("3,7"). */
    public static function parseIds($raw): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $raw)))));
    }

    /**
     * Administradores que recebem o aviso.
     * $selected vazio, ou só com ids que não são mais administradores ativos = todos.
     * O aprovador designado recebe sempre; quem agiu não recebe o próprio aviso.
     */
    public static function recipients(array $admins, array $selected, array $approverIds = [], ?int $actorId = null): array
    {
        $valid = array_intersect($selected, array_map(fn($a) => (int) $a['id'], $admins));
        $approverIds = array_map('intval', $approverIds);
        $out = [];
        foreach ($admins as $a) {
            $id = (int) $a['id'];
            if ($actorId !== null && $id === $actorId) continue;
            if (!$valid || in_array($id, $valid, true) || in_array($id, $approverIds, true)) $out[] = $a;
        }
        return $out;
    }

    public static function inReminderHours(string $now): bool
    {
        $h = (int) date('G', strtotime($now));
        return $h >= self::REMINDER_FROM && $h < self::REMINDER_UNTIL;
    }

    /**
     * O post entra no lembrete agora?
     * $item: status, scheduled_at, submitted_at (último envio), reminded_at (último lembrete).
     */
    public static function needsReminder(array $item, string $now): bool
    {
        if (($item['status'] ?? '') !== 'aguardando_aprovacao' || empty($item['scheduled_at'])) return false;
        $t = strtotime($now);
        $when = strtotime($item['scheduled_at']);
        if ($when <= $t || date('Y-m-d', $when) > date('Y-m-d', strtotime('+1 day', $t))) return false;
        if (!empty($item['reminded_at']) && substr($item['reminded_at'], 0, 10) >= date('Y-m-d', $t)) return false;
        if (!empty($item['submitted_at']) && $t - strtotime($item['submitted_at']) < self::REMINDER_GRACE_HOURS * 3600) return false;
        return true;
    }

    /** "hoje às 10:00", "amanhã às 09:30" ou "20/12/2026 às 09:00". */
    public static function whenLabel(?string $scheduledAt, string $now): string
    {
        if (!$scheduledAt) return 'sem data';
        $w = strtotime($scheduledAt);
        $day = date('Y-m-d', $w);
        $label = date('d/m/Y', $w);
        if ($day === date('Y-m-d', strtotime($now))) $label = 'hoje';
        elseif ($day === date('Y-m-d', strtotime('+1 day', strtotime($now)))) $label = 'amanhã';
        return $label . ' às ' . date('H:i', $w);
    }

    /** Aviso de posts enviados para aprovação. $link: fn(int $id): string */
    public static function requestMessage(array $items, string $actorName, string $now, callable $link): string
    {
        $n = count($items);
        $head = $n === 1 ? "{$actorName} enviou um post para aprovação." : "{$actorName} enviou {$n} posts para aprovação.";
        return "🔔 *Aprovação de Marketing*\n\n{$head}\n\n" . self::itemLines($items, $now, $link);
    }

    public static function reminderMessage(array $items, string $now, callable $link): string
    {
        $n = count($items);
        $head = $n === 1 ? 'Tem 1 post perto da data e ainda sem aprovação:' : "Tem {$n} posts perto da data e ainda sem aprovação:";
        return "⏰ *Posts esperando aprovação*\n\n{$head}\n\n" . self::itemLines($items, $now, $link)
            . "\n\nSem aprovação, eles não são publicados.";
    }

    private static function itemLines(array $items, string $now, callable $link): string
    {
        return implode("\n\n", array_map(function ($it) use ($now, $link) {
            $net = ($it['zernio_account_name'] ?? '') ?: (($it['social_network'] ?? '') ?: 'Rede não definida');
            return "*{$it['title']}*\n{$net} · publica " . self::whenLabel($it['scheduled_at'] ?? null, $now)
                . "\nVer e aprovar: " . $link((int) $it['id']);
        }, $items));
    }
}
