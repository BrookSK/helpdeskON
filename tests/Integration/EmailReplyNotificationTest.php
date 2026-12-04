<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SchemaInfo;
use SequenceEngine;
use EmailMessageService;

/**
 * Integração (helpdesk_on_test): o lead responde por e-mail.
 *  - o dono do lead recebe o aviso no sino (notifications);
 *  - a mesma mensagem (mesma conta + UID) não avisa duas vezes;
 *  - a condição "Se respondeu?" enxerga a resposta mesmo quando ela foi a um
 *    e-mail anterior ao último enviado.
 */
final class EmailReplyNotificationTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $ownerId;
    private int $adderId;
    private int $contactId;
    private int $seqId;
    private int $accountId;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        if (!SchemaInfo::hasColumn('email_messages', 'received_at')) $this->markTestSkipped('Migration 140 não aplicada.');
        $this->u = uniqid();
        $mkUser = fn($n) => (int) $this->db->insert('users', [
            'name' => "Rep {$n} {$this->u}", 'email' => "rep_{$n}_{$this->u}@example.test",
            'password' => 'x', 'role' => 'comercial', 'is_active' => 1,
        ]);
        $this->ownerId = $mkUser('owner');
        $this->adderId = $mkUser('adder');
        $this->contactId = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => '5599' . random_int(10000000, 99999999) . '@s.whatsapp.net',
            'contact_name' => "Bia Lead {$this->u}", 'phone' => '5599' . random_int(10000000, 99999999),
            'lead_email' => "bia_{$this->u}@cliente.test", 'assigned_to' => $this->ownerId,
        ]);
        $this->seqId = (int) $this->db->insert('email_sequences', [
            'name' => "Seq Rep {$this->u}", 'graph' => json_encode(['start' => null, 'nodes' => []]),
            'is_active' => 1, 'created_by' => $this->adderId,
        ]);
        $this->accountId = (int) $this->db->insert('email_accounts', [
            'email' => "contato_{$this->u}@onsolutions.test", 'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        $this->db->query("DELETE FROM notifications WHERE user_id IN (?, ?)", [$this->ownerId, $this->adderId]);
        try { $this->db->query("DELETE FROM sales_activities WHERE contact_id = ?", [$this->contactId]); } catch (\Throwable $e) {}
        $this->db->query("DELETE FROM email_events WHERE contact_id = ?", [$this->contactId]);
        $this->db->query("DELETE FROM email_messages WHERE contact_id = ?", [$this->contactId]);
        $this->db->query("DELETE FROM sequence_executions WHERE participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)", [$this->contactId]);
        $this->db->query("DELETE FROM sequence_participants WHERE contact_id = ?", [$this->contactId]);
        foreach (['lead_timeline', 'lead_score', 'prospecting_lead_outcome', 'prospecting_message_log'] as $t) {
            try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$this->contactId]); } catch (\Throwable $e) {}
        }
        $this->db->delete('whatsapp_contacts', 'id = ?', [$this->contactId]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seqId]);
        $this->db->delete('email_accounts', 'id = ?', [$this->accountId]);
        $this->db->query("DELETE FROM users WHERE email LIKE ?", ["rep_%_{$this->u}@example.test"]);
    }

    private function participant(string $startedAt): array
    {
        $id = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $this->seqId, 'contact_id' => $this->contactId, 'status' => 'active',
            'started_at' => $startedAt, 'next_run_at' => date('Y-m-d H:i:s', time() + 86400),
            'added_by' => $this->adderId,
        ]);
        return $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$id]);
    }

    private function outbound(string $token, int $secondsAgo): int
    {
        return (int) $this->db->insert('email_messages', [
            'contact_id' => $this->contactId, 'email_account_id' => $this->accountId,
            'direction' => 'outbound', 'origin' => 'sequence', 'recipient_email' => "bia_{$this->u}@cliente.test",
            'subject' => 'Proposta On Solutions', 'track_token' => $token, 'status' => 'sent',
            'sent_at' => date('Y-m-d H:i:s', time() - $secondsAgo),
        ]);
    }

    private function reply(int $uid): array
    {
        return [
            'uid' => $uid, 'from_email' => "bia_{$this->u}@cliente.test", 'subject' => 'Re: Proposta On Solutions',
            'date' => date('Y-m-d H:i:s'), 'message_id' => "<r{$uid}@cliente.test>", 'in_reply_to' => '',
            'references' => '', 'snippet' => 'Tenho interesse, pode me ligar?', 'reply_text' => 'Tenho interesse, pode me ligar?',
        ];
    }

    private function notifications(?int $userId = null): array
    {
        return $this->db->fetchAll("SELECT * FROM notifications WHERE user_id = ? ORDER BY id", [$userId ?? $this->ownerId]);
    }

    private function evalReplied(array $participant): bool
    {
        $m = new \ReflectionMethod(SequenceEngine::class, 'evalCondition');
        return (bool) $m->invoke(new SequenceEngine(), 'replied', $this->contactId, $participant);
    }

    public function testRespostaCasadaAvisaODonoDoLeadNoSino(): void
    {
        $this->participant(date('Y-m-d H:i:s', time() - 7200));
        $token = bin2hex(random_bytes(16));
        $this->outbound($token, 3600);

        $this->assertTrue((new EmailMessageService())->registerMatchedReply($this->reply(9001), $token, $this->accountId));

        $ns = $this->notifications();
        $this->assertCount(1, $ns);
        $this->assertSame("Resposta de e-mail: Bia Lead {$this->u}", $ns[0]['title']);
        $this->assertStringContainsString('"Re: Proposta On Solutions"', $ns[0]['message']);
        $this->assertStringContainsString('Tenho interesse, pode me ligar?', $ns[0]['message']);
        $this->assertSame('email', $ns[0]['type']);
        $this->assertSame(0, (int) $ns[0]['is_read']);
        $this->assertCount(0, $this->notifications($this->adderId), 'só o dono recebe');
    }

    public function testMesmaMensagemNaoAvisaDuasVezes(): void
    {
        $this->participant(date('Y-m-d H:i:s', time() - 7200));
        $token = bin2hex(random_bytes(16));
        $this->outbound($token, 3600);
        $svc = new EmailMessageService();

        $this->assertTrue($svc->registerMatchedReply($this->reply(9002), $token, $this->accountId));
        $this->assertFalse($svc->registerMatchedReply($this->reply(9002), $token, $this->accountId), 'cron releu o mesmo UID');
        $this->assertCount(1, $this->notifications());
    }

    public function testLeadSemDonoAvisaQuemColocouNaSequencia(): void
    {
        $this->db->update('whatsapp_contacts', ['assigned_to' => null], 'id = ?', [$this->contactId]);
        $this->participant(date('Y-m-d H:i:s', time() - 7200));
        $token = bin2hex(random_bytes(16));
        $this->outbound($token, 3600);

        (new EmailMessageService())->registerMatchedReply($this->reply(9003), $token, $this->accountId);
        $this->assertCount(1, $this->notifications($this->adderId));
        $this->assertCount(0, $this->notifications());
    }

    public function testEmailDoLeadForaDeSequenciaTambemAvisa(): void
    {
        $this->assertTrue((new EmailMessageService())->recordLeadEmail($this->reply(9004), $this->contactId, $this->accountId));
        $this->assertFalse((new EmailMessageService())->recordLeadEmail($this->reply(9004), $this->contactId, $this->accountId));
        $this->assertCount(1, $this->notifications());
    }

    public function testCondicaoRespondeuVeRespostaAoPrimeiroEmailMesmoComSegundoJaEnviado(): void
    {
        $p = $this->participant(date('Y-m-d H:i:s', time() - 7200));
        $first = bin2hex(random_bytes(16));
        $this->outbound($first, 3600);
        (new EmailMessageService())->registerMatchedReply($this->reply(9005), $first, $this->accountId);
        // A sequência mandou o 2º e-mail depois; ele não tem resposta.
        $this->outbound(bin2hex(random_bytes(16)), 60);

        $this->assertTrue($this->evalReplied($p));
    }

    public function testCondicaoRespondeuIgnoraRespostaDeAntesDaParticipacao(): void
    {
        // Resposta antiga (de outra campanha), antes do lead entrar nesta sequência.
        $old = bin2hex(random_bytes(16));
        $this->outbound($old, 90000);
        $this->db->update('email_messages', ['replied_at' => date('Y-m-d H:i:s', time() - 86400)], 'track_token = ?', [$old]);
        $p = $this->participant(date('Y-m-d H:i:s', time() - 7200));
        $this->outbound(bin2hex(random_bytes(16)), 3600);

        $this->assertFalse($this->evalReplied($p));
    }

    public function testCondicaoRespondeuSemRespostaContinuaFalsa(): void
    {
        $p = $this->participant(date('Y-m-d H:i:s', time() - 7200));
        $this->outbound(bin2hex(random_bytes(16)), 3600);
        $this->assertFalse($this->evalReplied($p));
    }
}
