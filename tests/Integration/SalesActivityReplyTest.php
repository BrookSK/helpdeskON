<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SchemaInfo;
use SequenceEngine;
use SalesActivity;

/**
 * Integração (helpdesk_on_test): o lead responde com sequência ativa e a
 * sequência cria a atividade "Responder o cliente" em Atividades do dia,
 * para o dono do lead, sem repetir para a mesma resposta.
 */
final class SalesActivityReplyTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $ownerId;
    private int $adderId;
    private int $contactId;
    private int $seqId;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        if (!SalesActivity::isAvailable()) $this->markTestSkipped('Migration 176 não aplicada.');
        $this->u = uniqid();
        $mkUser = fn($n) => (int) $this->db->insert('users', [
            'name' => "Act {$n} {$this->u}", 'email' => "act_{$n}_{$this->u}@example.test",
            'password' => 'x', 'role' => 'comercial', 'is_active' => 1,
        ]);
        $this->ownerId = $mkUser('owner');
        $this->adderId = $mkUser('adder');
        $this->contactId = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => '5599' . random_int(10000000, 99999999) . '@s.whatsapp.net',
            'contact_name' => "Ana Lead {$this->u}", 'phone' => '5599' . random_int(10000000, 99999999),
            'assigned_to' => $this->ownerId,
        ]);
        $this->seqId = (int) $this->db->insert('email_sequences', [
            'name' => "Seq Act {$this->u}", 'graph' => json_encode(['start' => null, 'nodes' => []]),
            'is_active' => 1, 'created_by' => $this->adderId, 'reply_creates_activity' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        $this->db->query("DELETE FROM sales_activities WHERE contact_id = ?", [$this->contactId]);
        $this->db->query("DELETE FROM sequence_executions WHERE participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)", [$this->contactId]);
        $this->db->query("DELETE FROM sequence_participants WHERE contact_id = ?", [$this->contactId]);
        foreach (['lead_timeline', 'lead_score', 'prospecting_lead_outcome', 'prospecting_message_log'] as $t) {
            try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$this->contactId]); } catch (\Throwable $e) {}
        }
        $this->db->query("DELETE FROM whatsapp_messages WHERE contact_id = ?", [$this->contactId]);
        $this->db->delete('whatsapp_contacts', 'id = ?', [$this->contactId]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seqId]);
        $this->db->query("DELETE FROM users WHERE email LIKE ?", ["act_%_{$this->u}@example.test"]);
    }

    private function participant(): array
    {
        $id = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $this->seqId, 'contact_id' => $this->contactId, 'status' => 'active',
            'next_run_at' => date('Y-m-d H:i:s', time() + 86400), 'added_by' => $this->adderId,
        ]);
        return $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$id]);
    }

    private function inbound(string $text, int $secondsAgo = 0): void
    {
        $this->db->insert('whatsapp_messages', [
            'contact_id' => $this->contactId, 'remote_jid' => 'x@s.whatsapp.net', 'message_id' => uniqid('in_'),
            'from_me' => 0, 'message_type' => 'text', 'message_text' => $text,
            'timestamp' => date('Y-m-d H:i:s', time() - $secondsAgo),
        ]);
    }

    private function activities(): array
    {
        return $this->db->fetchAll("SELECT * FROM sales_activities WHERE contact_id = ? ORDER BY id", [$this->contactId]);
    }

    public function testRespostaPorWhatsappCriaAtividadeParaODonoDoLead(): void
    {
        $this->participant();
        $this->inbound('Oi, tenho interesse sim!', 5);
        (new SequenceEngine())->routeReplyToTriage($this->contactId, 'replied');

        $acts = $this->activities();
        $this->assertCount(1, $acts);
        $a = $acts[0];
        $this->assertSame("Responder Ana Lead {$this->u} (WhatsApp)", $a['title']);
        $this->assertSame('reply', $a['activity_type']);
        $this->assertSame('whatsapp', $a['channel']);
        $this->assertSame('open', $a['status']);
        $this->assertSame('sequence_reply', $a['source']);
        $this->assertSame($this->ownerId, (int) $a['assigned_to'], 'vai para o dono do lead');
        $this->assertSame($this->seqId, (int) $a['sequence_id']);
        $this->assertStringContainsString('Oi, tenho interesse sim!', $a['notes']);
        $this->assertStringContainsString("Seq Act {$this->u}", $a['notes']);
        $this->assertLessThanOrEqual(5, abs(strtotime($a['due_at']) - time()), 'marcada para agora');
        // Aparece em Atividades do dia (hoje) do dono e conta no menu
        $m = new SalesActivity();
        $this->assertCount(1, $m->listForDay(date('Y-m-d'), $this->ownerId, true));
        $this->assertSame(1, $m->countOpenUntilToday($this->ownerId));
        $this->assertSame(0, $m->countOpenUntilToday($this->adderId));
    }

    public function testVariasMensagensSeguidasGeramUmaAtividadeSo(): void
    {
        $p = $this->participant();
        $engine = new SequenceEngine();
        $this->inbound('Oi', 30);
        $this->assertNotNull($engine->createReplyActivity($this->contactId, [$p]));
        $this->inbound('Como funciona?', 10);
        $this->assertNull($engine->createReplyActivity($this->contactId, [$p]), 'já tem uma aberta');
        $this->assertCount(1, $this->activities());
    }

    public function testConcluidaNaoVoltaPelaMesmaRespostaMasVoltaComRespostaNova(): void
    {
        $p = $this->participant();
        $engine = new SequenceEngine();
        $this->inbound('Oi', 30);
        $id = $engine->createReplyActivity($this->contactId, [$p]);
        (new SalesActivity())->markDone($id, $this->ownerId);
        // O cron reconfere a mesma resposta: não cria outra
        $this->assertNull($engine->createReplyActivity($this->contactId, [$p]));
        // O lead manda mensagem nova (áudio, sem texto) depois de concluída
        $this->db->insert('whatsapp_messages', [
            'contact_id' => $this->contactId, 'remote_jid' => 'x@s.whatsapp.net', 'message_id' => uniqid('in_'),
            'from_me' => 0, 'message_type' => 'audio', 'message_text' => '', 'timestamp' => date('Y-m-d H:i:s', time() + 2),
        ]);
        $this->assertNotNull($engine->createReplyActivity($this->contactId, [$p]));
        $this->assertCount(2, $this->activities());
    }

    public function testOpcaoDesligadaNaSequenciaNaoCria(): void
    {
        $this->db->update('email_sequences', ['reply_creates_activity' => 0], 'id = ?', [$this->seqId]);
        $p = $this->participant();
        $this->inbound('Oi');
        $this->assertNull((new SequenceEngine())->createReplyActivity($this->contactId, [$p]));
        $this->assertCount(0, $this->activities());
    }

    public function testLeadSemDonoVaiParaQuemColocouNaSequencia(): void
    {
        $this->db->update('whatsapp_contacts', ['assigned_to' => null], 'id = ?', [$this->contactId]);
        $p = $this->participant();
        $this->inbound('Oi');
        (new SequenceEngine())->createReplyActivity($this->contactId, [$p]);
        $this->assertSame($this->adderId, (int) $this->activities()[0]['assigned_to']);
    }

    public function testSemSequenciaAtivaNaoCria(): void
    {
        $this->inbound('Oi');
        $this->assertSame(0, (new SequenceEngine())->routeReplyToTriage($this->contactId, 'replied'));
        $this->assertCount(0, $this->activities());
    }
}
