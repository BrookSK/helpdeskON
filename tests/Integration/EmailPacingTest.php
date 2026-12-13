<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SchemaInfo;
use SequenceEngine;

/** Dublê do envio que grava o e-mail como enviado (é o que o ritmo conta). */
final class RecordingEmailSender
{
    public int $calls = 0;
    public function __construct(private Database $db) {}

    public function send(array $p): array
    {
        $this->calls++;
        $this->db->insert('email_messages', [
            'contact_id' => $p['contact_id'], 'email_account_id' => $p['account']['id'] ?? null,
            'direction' => 'outbound', 'origin' => $p['origin'] ?? 'sequence',
            'sequence_participant_id' => $p['sequence_participant_id'] ?? null,
            'recipient_email' => $p['to'], 'subject' => $p['subject'], 'body' => $p['body_html'],
            'track_token' => bin2hex(random_bytes(16)), 'status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'),
        ]);
        return ['success' => true];
    }
}

/**
 * Integração (helpdesk_on_test): ritmo de envio de e-mail das sequências.
 * No máximo N e-mails de sequência por conta a cada M minutos; o lead que
 * passa do lote é reagendado para quando o lote libera.
 */
final class EmailPacingTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $accountId;
    private int $otherAccountId;
    private int $seq;
    private array $contacts = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        if (!SchemaInfo::hasColumn('email_sequences', 'email_batch_size')) $this->markTestSkipped('Migration 184 não aplicada.');
        $this->u = uniqid();
        $mkAcc = fn($n) => (int) $this->db->insert('email_accounts', [
            'email' => "pacing_{$n}_{$this->u}@example.test", 'display_name' => "Pacing {$n}",
            'smtp_host' => 'smtp.example.test', 'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1,
        ]);
        $this->accountId = $mkAcc('a');
        $this->otherAccountId = $mkAcc('b');
        $this->seq = (int) $this->db->insert('email_sequences', [
            'name' => "Seq Pacing {$this->u}", 'is_active' => 1, 'channel_type' => 'email',
            'graph' => json_encode(['start' => 's1', 'nodes' => [
                ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'Oi', 'body' => 'Olá'], 'next' => 'w1'],
                ['id' => 'w1', 'type' => 'wait', 'data' => ['amount' => 2, 'unit' => 'days'], 'next' => null],
            ]]),
            'email_account_id' => $this->accountId, 'daily_limit' => 100,
            'window_start' => '00:00:00', 'window_end' => '23:59:59', 'send_weekends' => 1,
            'email_batch_size' => 8, 'email_batch_interval_minutes' => 10,
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        $this->db->query("DELETE FROM email_messages WHERE email_account_id IN (?, ?)", [$this->accountId, $this->otherAccountId]);
        foreach ($this->contacts as $c) {
            foreach (['prospecting_message_log', 'prospecting_lead_outcome', 'lead_timeline'] as $t) {
                try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$c]); } catch (\Throwable $e) {}
            }
        }
        $this->db->query("DELETE FROM sequence_executions WHERE participant_id IN (SELECT id FROM sequence_participants WHERE sequence_id = ?)", [$this->seq]);
        $this->db->query("DELETE FROM sequence_participants WHERE sequence_id = ?", [$this->seq]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seq]);
        foreach ($this->contacts as $c) $this->db->delete('whatsapp_contacts', 'id = ?', [$c]);
        $this->db->query("DELETE FROM email_accounts WHERE id IN (?, ?)", [$this->accountId, $this->otherAccountId]);
    }

    private function contact(): int
    {
        $c = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => 'pace_' . uniqid() . '@s.whatsapp.net', 'contact_name' => "Lead Pacing {$this->u}",
            'lead_email' => 'lead_' . uniqid() . '@example.test', 'is_group' => 0,
        ]);
        $this->contacts[] = $c;
        return $c;
    }

    private function sent(int $accountId, int $secondsAgo, string $origin = 'sequence'): void
    {
        $this->db->insert('email_messages', [
            'contact_id' => $this->contacts[0] ?? $this->contact(), 'email_account_id' => $accountId,
            'direction' => 'outbound', 'origin' => $origin, 'recipient_email' => 'x@example.test',
            'subject' => 'x', 'body' => 'x', 'track_token' => bin2hex(random_bytes(16)),
            'status' => 'sent', 'sent_at' => date('Y-m-d H:i:s', time() - $secondsAgo),
        ]);
    }

    private function seqRow(array $extra = []): array
    {
        return array_merge($this->db->fetch("SELECT * FROM email_sequences WHERE id = ?", [$this->seq]), $extra);
    }

    public function testAbaixoDoLotePodeEnviar(): void
    {
        for ($i = 0; $i < 7; $i++) $this->sent($this->accountId, 30 + $i);
        $this->assertNull((new SequenceEngine())->emailPacingWaitUntil($this->seqRow()));
    }

    public function testLoteCheioEsperaOMaisAntigoCompletarOIntervalo(): void
    {
        $now = time();
        for ($i = 0; $i < 8; $i++) $this->sent($this->accountId, 120 - $i * 10); // mais antigo há 120 s
        $wait = (new SequenceEngine())->emailPacingWaitUntil($this->seqRow(), $now);
        $this->assertNotNull($wait);
        $this->assertEqualsWithDelta($now - 120 + 600, $wait, 2);
    }

    public function testOutraContaEEnvioManualNaoContam(): void
    {
        for ($i = 0; $i < 8; $i++) $this->sent($this->otherAccountId, 30);
        for ($i = 0; $i < 8; $i++) $this->sent($this->accountId, 30, 'manual');
        $this->assertNull((new SequenceEngine())->emailPacingWaitUntil($this->seqRow()));
    }

    public function testRitmoDesligadoNaoEspera(): void
    {
        for ($i = 0; $i < 20; $i++) $this->sent($this->accountId, 30);
        $this->assertNull((new SequenceEngine())->emailPacingWaitUntil($this->seqRow(['email_batch_size' => 0])));
    }

    public function testNoveLeadsDevidosSaemOitoEONonoEspera(): void
    {
        $pids = [];
        for ($i = 0; $i < 9; $i++) {
            $pids[] = (int) $this->db->insert('sequence_participants', [
                'sequence_id' => $this->seq, 'contact_id' => $this->contact(), 'status' => 'active',
                'next_run_at' => date('Y-m-d H:i:s', time() - 60 + $i), // ordem de chegada
            ]);
        }
        $sender = new RecordingEmailSender($this->db);
        (new SequenceEngine($sender))->processDue(50, $this->seq);

        $this->assertSame(8, $sender->calls);
        $last = $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [end($pids)]);
        $this->assertSame('s1', $last['current_node'] ?: 's1', 'o 9º continua no bloco de e-mail');
        $this->assertGreaterThan(time() + 500, strtotime($last['next_run_at']), 'reagendado para ~10 min');
        $log = $this->db->fetch("SELECT detail FROM sequence_executions WHERE participant_id = ? ORDER BY id DESC LIMIT 1", [end($pids)]);
        $this->assertStringContainsString('ritmo de envio de e-mail (8 a cada 10 min', $log['detail'] ?? '');
    }
}
