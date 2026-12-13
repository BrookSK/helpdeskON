<?php

/**
 * Agrupa os leads de uma sequência de WhatsApp em grupos que NÃO se sobrepõem
 * (cada lead cai em um só), com nome e explicação em português. Assim os números
 * somam o total da sequência. Pura (sem banco).
 */
final class SequenceBuckets
{
    public const SENT = 'sent';                 // já recebeu o WhatsApp
    public const QUEUED = 'queued';             // tem telefone e vai receber no ritmo da sequência
    public const RETRYING = 'retrying';         // falhou por algo temporário; o sistema tenta de novo
    public const PHONE_WAITING = 'phone_waiting'; // telefone pedido à Apollo, ainda não chegou
    public const NO_PHONE = 'no_phone';         // sem telefone (WhatsApp não tem como sair)
    public const PHONE_LATE = 'phone_late';     // WhatsApp foi pulado por falta de telefone, mas o telefone chegou depois
    public const PROBLEM = 'problem';           // o envio foi tentado e falhou
    public const STOPPED = 'stopped';           // saiu da sequência antes de receber

    /** Ordem de exibição. */
    public const ORDER = [
        self::SENT, self::QUEUED, self::RETRYING, self::PHONE_WAITING, self::PHONE_LATE, self::NO_PHONE, self::PROBLEM, self::STOPPED,
    ];

    public const LABELS = [
        self::SENT => 'Já receberam o WhatsApp',
        self::QUEUED => 'Na fila para enviar',
        self::RETRYING => 'Tentando de novo',
        self::PHONE_WAITING => 'Esperando o telefone chegar',
        self::PHONE_LATE => 'Ganharam telefone depois',
        self::NO_PHONE => 'Sem telefone',
        self::PROBLEM => 'Com problema no envio',
        self::STOPPED => 'Saíram da sequência antes',
    ];

    /** Explicação curta para quem não conhece o sistema. */
    public const HELP = [
        self::SENT => 'A mensagem saiu e o lead já aparece como conversa no WhatsApp do chat.',
        self::QUEUED => 'Têm telefone e vão receber. O sistema manda uma mensagem de cada vez, com um intervalo entre elas, só nos dias e horários permitidos da sequência (para o WhatsApp não bloquear o número).',
        self::RETRYING => 'O envio falhou por algo temporário (ex.: conexão do WhatsApp caída). O sistema tenta de novo sozinho a cada 30 minutos, até 6 vezes.',
        self::PHONE_WAITING => 'O telefone foi pedido à Apollo e ainda não voltou. O sistema confere a cada 10 minutos por até 24 horas; se chegar, o WhatsApp sai.',
        self::PHONE_LATE => 'Na hora de enviar não tinham telefone e o WhatsApp foi pulado, mas continuam na sequência. O telefone chegou depois: dá para enviar agora.',
        self::NO_PHONE => 'Não há número para enviar o WhatsApp (a Apollo não achou, ou o telefone nunca foi pedido). Esses leads seguem só pelos outros canais da sequência, se houver.',
        self::PROBLEM => 'O envio foi tentado e não deu certo. Veja abaixo o motivo de cada caso e como resolver.',
        self::STOPPED => 'Responderam, pediram para sair, tiveram e-mail inválido, foram retirados ou terminaram a sequência sem receber o WhatsApp (por exemplo, por falta de telefone). Para mandar o WhatsApp a quem terminou, reinscreva o lead na sequência em Meus Leads.',
    ];

    /**
     * Em qual grupo o lead está.
     *
     * @param array $r status, stop_reason, has_phone(bool), wa_done, wa_failed, wa_retry, wa_skipped_nophone (bool), phone_status(?string)
     */
    public static function classify(array $r): string
    {
        if (!empty($r['wa_done'])) return self::SENT;
        if (!empty($r['wa_failed'])) return self::PROBLEM;

        $hasPhone = !empty($r['has_phone']);
        if (!empty($r['wa_skipped_nophone'])) {
            // O WhatsApp foi pulado por falta de telefone. Se o telefone chegou depois (e o lead não saiu
            // por outro motivo), dá para refazer.
            if ($hasPhone && self::canRequeueStatus((string)($r['status'] ?? ''), $r['stop_reason'] ?? null)) return self::PHONE_LATE;
            if (!$hasPhone) return self::NO_PHONE;
        }

        $status = (string)($r['status'] ?? '');
        if ($status !== 'active') return self::STOPPED;

        if (!empty($r['wa_retry'])) return self::RETRYING;
        if (!$hasPhone) return (($r['phone_status'] ?? null) === 'pending') ? self::PHONE_WAITING : self::NO_PHONE;
        return self::QUEUED;
    }

    /**
     * O lead ainda pode voltar para o WhatsApp? Só quem segue ativo na sequência. Quem já terminou foi
     * movido para "Sem resposta" no CRM e bloqueado para novos envios; esses precisam ser reinscritos
     * à mão (Meus Leads), porque é uma decisão de reabrir o contato.
     */
    public static function canRequeueStatus(string $status, ?string $stopReason): bool
    {
        return $status === 'active';
    }

    /** Motivo de saída em português. */
    public static function stopReasonLabel(?string $status, ?string $reason): string
    {
        $map = [
            'replied' => 'Respondeu antes do WhatsApp',
            'unsubscribed' => 'Pediu para sair / sem interesse',
            'bounce' => 'E-mail voltou (inválido ou recusado)',
            'no_email' => 'Sem e-mail para a sequência',
            'no_account' => 'Sem conta de envio',
            'booked' => 'Agendou reunião',
            'connected' => 'Conectou (LinkedIn)',
            'removed' => 'Retirado da sequência',
            'manual' => 'Interrompido manualmente',
            'completed' => 'Terminou a sequência sem receber WhatsApp (foi para "Sem resposta" no CRM)',
            'error' => 'Erro durante a execução',
            'missing_node' => 'Pausado: o próximo bloco foi removido do fluxo',
            'email_failed' => 'E-mail não saiu após várias tentativas (veja o erro no histórico)',
        ];
        if ($reason !== null && $reason !== '' && isset($map[$reason])) return $map[$reason];
        if ($status === 'paused') return 'Pausado';
        if ($status === 'failed') return 'Erro durante a execução';
        return $reason ? ucfirst((string)$reason) : 'Interrompido';
    }

    /**
     * Previsão para esvaziar a fila no ritmo configurado.
     *
     * @param int   $queued   leads na fila
     * @param array $cfg      window_start, window_end, gap_min, gap_max, daily_limit
     * @return array{per_hour:int, per_day:int, days:int, hours:float}|null null quando não dá para estimar
     */
    public static function forecast(int $queued, array $cfg): ?array
    {
        if ($queued <= 0) return null;
        $ws = self::minutes($cfg['window_start'] ?? null);
        $we = self::minutes($cfg['window_end'] ?? null);
        if ($ws === null || $we === null || $we <= $ws) return null;
        $windowHours = ($we - $ws) / 60;

        $min = (int)($cfg['gap_min'] ?? 0);
        $max = (int)($cfg['gap_max'] ?? 0);
        $avg = $max > 0 ? max(1.0, ($min + $max) / 2) : 1.0;
        $perHour = max(1, (int)floor(60 / $avg));
        $perDay = (int)floor($perHour * $windowHours);
        $limit = (int)($cfg['daily_limit'] ?? 0);
        if ($limit > 0) $perDay = min($perDay, $limit);
        if ($perDay <= 0) return null;

        return [
            'per_hour' => $perHour,
            'per_day' => $perDay,
            'days' => (int)ceil($queued / $perDay),
            'hours' => round($queued / $perHour, 1),
        ];
    }

    /** "HH:MM[:SS]" em minutos desde 00:00. */
    private static function minutes($t): ?int
    {
        if (!is_string($t) || !preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) return null;
        return (int)$m[1] * 60 + (int)$m[2];
    }
}
