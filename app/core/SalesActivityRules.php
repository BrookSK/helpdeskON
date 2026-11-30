<?php

/**
 * Regras das "Atividades do dia" do comercial (pura, sem banco).
 *
 * Uma atividade é algo marcado para um dia/horário: responder o cliente,
 * ligar, follow-up, reunião ou tarefa. Pode ser criada à mão ou pela
 * sequência, quando o lead responde um e-mail ou WhatsApp.
 */
final class SalesActivityRules
{
    public const TYPES = [
        'reply'    => 'Responder cliente',
        'call'     => 'Ligar',
        'followup' => 'Follow-up',
        'meeting'  => 'Reunião',
        'task'     => 'Tarefa',
    ];

    public const ICONS = [
        'reply'    => 'bi-reply',
        'call'     => 'bi-telephone',
        'followup' => 'bi-arrow-repeat',
        'meeting'  => 'bi-people',
        'task'     => 'bi-check2-square',
    ];

    public const STATUS_OPEN = 'open';
    public const STATUS_DONE = 'done';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_REPLY = 'sequence_reply';

    public static function normalizeType($type): string
    {
        $type = is_string($type) ? strtolower(trim($type)) : '';
        return array_key_exists($type, self::TYPES) ? $type : 'task';
    }

    public static function typeLabel($type): string
    {
        return self::TYPES[self::normalizeType($type)];
    }

    public static function channelLabel($channel): string
    {
        if ($channel === 'whatsapp') return 'WhatsApp';
        if ($channel === 'email') return 'e-mail';
        return '';
    }

    /** Título da atividade criada quando o lead responde. */
    public static function replyTitle(?string $leadName, ?string $channel): string
    {
        $name = trim((string) $leadName);
        $name = $name !== '' ? $name : 'o cliente';
        $ch = self::channelLabel($channel);
        return 'Responder ' . $name . ($ch !== '' ? ' (' . $ch . ')' : '');
    }

    /** Observação da atividade de resposta: o começo do que o lead escreveu. */
    public static function replyNotes(?string $replyText, ?string $sequenceName): string
    {
        $lines = [];
        $text = trim(preg_replace('/\s+/u', ' ', (string) $replyText));
        if ($text !== '') {
            $lines[] = 'O lead escreveu: "' . (mb_strlen($text) > 300 ? mb_substr($text, 0, 300) . '…' : $text) . '"';
        }
        if (trim((string) $sequenceName) !== '') {
            $lines[] = 'Sequência: ' . trim((string) $sequenceName);
        }
        return implode("\n", $lines);
    }

    /**
     * A sequência deve criar a atividade "Responder o cliente"?
     * Só quando alguma sequência ativa do lead tem a opção ligada e ainda não
     * existe uma atividade de resposta aberta para ele (evita uma atividade
     * por mensagem quando o lead manda várias seguidas).
     */
    public static function shouldCreateReply(bool $anySequenceWantsIt, bool $hasOpenReply, bool $replyAlreadyCovered = false): bool
    {
        // $replyAlreadyCovered: já foi criada uma atividade depois desta mesma
        // resposta (o cron reconfere as respostas; concluir não pode fazer a
        // mesma resposta gerar outra atividade).
        return $anySequenceWantsIt && !$hasOpenReply && !$replyAlreadyCovered;
    }

    /**
     * Responsável da atividade de resposta: o dono do lead; senão quem
     * colocou o lead na sequência; senão quem criou a sequência.
     */
    public static function replyOwner($leadOwner, $addedBy, $sequenceCreator): ?int
    {
        foreach ([$leadOwner, $addedBy, $sequenceCreator] as $id) {
            if (!empty($id) && (int) $id > 0) return (int) $id;
        }
        return null;
    }

    /**
     * Em que grupo da tela a atividade aparece no dia $day (Y-m-d).
     * @return string overdue (dia anterior) | late_today (hoje, horário já
     *         passou) | today | upcoming (dia seguinte em diante) | done
     */
    public static function bucket(string $dueAt, string $status, string $day, int $now): string
    {
        if ($status === self::STATUS_DONE) return 'done';
        $dueTs = strtotime($dueAt) ?: 0;
        $dueDay = date('Y-m-d', $dueTs);
        if ($dueDay < $day) return 'overdue';
        if ($dueDay > $day) return 'upcoming';
        // Hoje: o horário marcado já passou?
        if ($day === date('Y-m-d', $now) && $dueTs < $now - 60) return 'late_today';
        return 'today';
    }

    /**
     * Valida e normaliza o formulário de nova atividade.
     * @return array ['data' => [...], 'errors' => string[]]
     */
    public static function validateInput(array $in, int $now): array
    {
        $errors = [];
        $title = trim((string) ($in['title'] ?? ''));
        if ($title === '') $errors[] = 'Informe o que precisa ser feito.';
        if (mb_strlen($title) > 255) $title = mb_substr($title, 0, 255);

        $date = trim((string) ($in['date'] ?? ''));
        $time = trim((string) ($in['time'] ?? ''));
        if ($date === '') $date = date('Y-m-d', $now);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            $errors[] = 'Data inválida.';
        }
        if ($time === '') $time = '09:00';
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $errors[] = 'Horário inválido.';
        }

        $contactId = (int) ($in['contact_id'] ?? 0);
        $notes = trim((string) ($in['notes'] ?? ''));

        return [
            'data' => [
                'title' => $title,
                'activity_type' => self::normalizeType($in['activity_type'] ?? 'task'),
                'notes' => $notes !== '' ? mb_substr($notes, 0, 5000) : null,
                'due_at' => $date . ' ' . $time . ':00',
                'contact_id' => $contactId > 0 ? $contactId : null,
            ],
            'errors' => $errors,
        ];
    }

    /** Quem pode mexer na atividade: o responsável, quem criou ou super_admin. */
    public static function canManage(array $activity, int $userId, ?string $role): bool
    {
        if ($role === 'super_admin') return true;
        return $userId > 0 && ((int) ($activity['assigned_to'] ?? 0) === $userId || (int) ($activity['created_by'] ?? 0) === $userId);
    }
}
