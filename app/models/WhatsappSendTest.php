<?php

/**
 * Testes de envio do WhatsApp (tabelas whatsapp_send_tests e whatsapp_send_test_logs,
 * migration 181). Regras de validação, rodízio e horários: WhatsappSendTestRules.
 */
class WhatsappSendTest
{
    /** Quantos registros de envio guardar por teste (os mais antigos são apagados). */
    public const LOG_KEEP = 200;

    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** As tabelas da migration 181 existem neste banco? */
    public function isInstalled(): bool
    {
        try {
            $this->db->query("SELECT 1 FROM whatsapp_send_tests LIMIT 1");
            $this->db->query("SELECT 1 FROM whatsapp_send_test_logs LIMIT 1");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Conexões de WhatsApp cadastradas (para escolher e validar). */
    public function instances(): array
    {
        return $this->db->fetchAll(
            "SELECT id, instance_name, display_name, owner_phone, connection_status, is_default
             FROM whatsapp_instances
             ORDER BY is_default DESC, display_name, instance_name"
        );
    }

    public function create(array $data, ?int $createdBy = null): int
    {
        return (int)$this->db->insert('whatsapp_send_tests', $data + [
            'is_active' => 0,
            'created_by' => $createdBy,
        ]);
    }

    public function findById($id): ?array
    {
        $row = $this->db->fetch("SELECT * FROM whatsapp_send_tests WHERE id = ?", [(int)$id]);
        return $row ?: null;
    }

    public function all(): array
    {
        return $this->db->fetchAll("SELECT * FROM whatsapp_send_tests ORDER BY is_active DESC, id DESC");
    }

    public function update($id, array $data): int
    {
        return $this->db->update('whatsapp_send_tests', $data, 'id = ?', [(int)$id]);
    }

    public function delete($id): int
    {
        // Os logs caem por ON DELETE CASCADE; apaga antes por garantia.
        $this->db->delete('whatsapp_send_test_logs', 'test_id = ?', [(int)$id]);
        return $this->db->delete('whatsapp_send_tests', 'id = ?', [(int)$id]);
    }

    /** Liga/desliga. Ao ligar, o primeiro envio é no próximo ciclo do cron. */
    public function setActive($id, bool $active, \DateTimeInterface $now): int
    {
        return $this->update($id, [
            'is_active' => $active ? 1 : 0,
            'next_run_at' => $active ? $now->format('Y-m-d H:i:s') : null,
        ]);
    }

    /** Testes ligados com disparo vencido, do mais atrasado ao mais recente. */
    public function due(\DateTimeInterface $now, int $limit = 20): array
    {
        $limit = max(1, (int)$limit);
        return $this->db->fetchAll(
            "SELECT * FROM whatsapp_send_tests
             WHERE is_active = 1 AND (next_run_at IS NULL OR next_run_at <= ?)
             ORDER BY next_run_at ASC, id ASC
             LIMIT {$limit}",
            [$now->format('Y-m-d H:i:s')]
        );
    }

    /**
     * Reserva o disparo antes de enviar: só UMA execução consegue mudar o horário
     * (o cron novo e o do runSequences nunca mandam a mesma mensagem duas vezes).
     */
    public function claim(array $test, string $newNextRunAt): bool
    {
        $old = $test['next_run_at'] ?? null;
        if ($old === null) {
            $n = $this->db->query(
                "UPDATE whatsapp_send_tests SET next_run_at = ? WHERE id = ? AND is_active = 1 AND next_run_at IS NULL",
                [$newNextRunAt, (int)$test['id']]
            )->rowCount();
        } else {
            $n = $this->db->query(
                "UPDATE whatsapp_send_tests SET next_run_at = ? WHERE id = ? AND is_active = 1 AND next_run_at = ?",
                [$newNextRunAt, (int)$test['id'], $old]
            )->rowCount();
        }
        return $n === 1;
    }

    /** Registra um envio e atualiza os contadores do teste. */
    public function recordSend(int $testId, ?int $instanceId, ?string $instanceLabel, string $phone, string $message, bool $ok, ?string $error, string $source, \DateTimeInterface $now): void
    {
        $this->db->insert('whatsapp_send_test_logs', [
            'test_id' => $testId,
            'instance_id' => $instanceId,
            'instance_label' => $instanceLabel !== null ? mb_substr($instanceLabel, 0, 150) : null,
            'phone' => $phone,
            'message' => $message,
            'ok' => $ok ? 1 : 0,
            'error' => $error !== null ? mb_substr($error, 0, 500) : null,
            'source' => $source,
            'created_at' => $now->format('Y-m-d H:i:s'),
        ]);
        $col = $ok ? 'sent_count' : 'fail_count';
        $this->db->query(
            "UPDATE whatsapp_send_tests SET {$col} = {$col} + 1, last_run_at = ?, last_instance_id = ? WHERE id = ?",
            [$now->format('Y-m-d H:i:s'), $instanceId, $testId]
        );
        $this->pruneLogs($testId);
    }

    public function logs(int $testId, int $limit = 50): array
    {
        $limit = max(1, min(200, (int)$limit));
        return $this->db->fetchAll(
            "SELECT * FROM whatsapp_send_test_logs WHERE test_id = ? ORDER BY id DESC LIMIT {$limit}",
            [$testId]
        );
    }

    private function pruneLogs(int $testId): void
    {
        $keep = (int)self::LOG_KEEP;
        $cut = $this->db->fetch(
            "SELECT id FROM whatsapp_send_test_logs WHERE test_id = ? ORDER BY id DESC LIMIT 1 OFFSET {$keep}",
            [$testId]
        );
        if ($cut) {
            $this->db->delete('whatsapp_send_test_logs', 'test_id = ? AND id <= ?', [$testId, (int)$cut['id']]);
        }
    }
}
