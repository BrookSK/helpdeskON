<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use SequenceEngine;
use SequenceStats;
use WhatsappContact;
use Database;

/**
 * Integração (helpdesk_on_test):
 * - bloco "Conectar a outra sequência" passa o lead adiante mesmo para outra sequência
 *   do mesmo canal, e quem segue na outra sequência não vira "Sem resposta" (antes ficava
 *   descadastrado e a sequência de destino parava no primeiro passo);
 * - "Acompanhar estado" mostra onde os leads terminaram e o motivo de saída com o código
 *   que leva a Meus Leads;
 * - Meus Leads acha os leads pelo motivo de saída (e-mail inválido, pediu para sair),
 *   descadastrados ou não.
 */
final class SequenceHandoffTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $userId;
    private int $instanceId;
    private int $boardId;
    private array $col = [];
    private array $seqIds = [];
    private array $contactIds = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') {
            $this->markTestSkipped('Banco de teste (helpdesk_on_test) não configurado.');
        }
        $this->db = Database::getInstance();
        $this->u = uniqid();
        $this->userId = (int) $this->db->insert('users', [
            'name' => "Handoff {$this->u}", 'email' => "handoff_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'super_admin', 'is_active' => 1,
        ]);
        $this->instanceId = (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "hand_{$this->u}", 'api_url' => 'http://localhost', 'api_key' => 'k',
        ]);
        $this->boardId = (int) $this->db->insert('crm_boards', ['name' => "Handoff {$this->u}", 'created_by' => $this->userId]);
        foreach (['Novo' => 0, 'Sem Resposta' => 1] as $name => $pos) {
            $this->col[$name] = (int) $this->db->insert('crm_columns', ['board_id' => $this->boardId, 'name' => $name, 'position' => $pos]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->contactIds as $cid) {
            foreach (['sequence_executions' => "participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)",
                      'sequence_participants' => 'contact_id = ?', 'lead_timeline' => 'contact_id = ?', 'crm_cards' => 'contact_id = ?',
                      'whatsapp_contact_labels' => 'contact_id = ?', 'whatsapp_contacts' => 'id = ?'] as $t => $w) {
                try { $this->db->delete($t, $w, [$cid]); } catch (\Throwable $e) {}
            }
        }
        foreach ($this->seqIds as $sid) {
            try { $this->db->delete('email_sequences', 'id = ?', [$sid]); } catch (\Throwable $e) {}
        }
        try { $this->db->delete('crm_columns', 'board_id = ?', [$this->boardId]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_boards', 'id = ?', [$this->boardId]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_instances', 'id = ?', [$this->instanceId]); } catch (\Throwable $e) {}
        try { $this->db->delete('users', 'id = ?', [$this->userId]); } catch (\Throwable $e) {}
    }

    private function seq(array $graph, string $channel = 'email'): int
    {
        $id = (int) $this->db->insert('email_sequences', [
            'name' => "Handoff {$this->u} " . count($this->seqIds), 'channel_type' => $channel,
            'graph' => json_encode($graph), 'is_active' => 1, 'created_by' => $this->userId,
        ]);
        $this->seqIds[] = $id;
        return $id;
    }

    private function lead(array $over = []): int
    {
        $n = count($this->contactIds);
        $id = (int) $this->db->insert('whatsapp_contacts', $over + [
            'instance_id' => $this->instanceId, 'remote_jid' => "hand{$this->u}{$n}@s.whatsapp.net",
            'contact_name' => "Lead Handoff {$this->u} {$n}", 'lead_email' => "hand{$n}_{$this->u}@example.test", 'is_group' => 0,
        ]);
        $this->contactIds[] = $id;
        // Card no CRM, para ver se vira "Sem Resposta"
        $this->db->insert('crm_cards', ['column_id' => $this->col['Novo'], 'title' => "Card {$n}", 'contact_id' => $id, 'position' => $n]);
        return $id;
    }

    private function card(int $contactId): array
    {
        return $this->db->fetch("SELECT column_id, lead_outcome FROM crm_cards WHERE contact_id = ? ORDER BY id DESC LIMIT 1", [$contactId]);
    }

    public function testConectarSemEncerrarPassaOLeadENaoViraSemResposta(): void
    {
        $destino = $this->seq(['start' => 's1', 'nodes' => [
            ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'x', 'body' => 'y'], 'next' => 'f1'],
            ['id' => 'f1', 'type' => 'end'],
        ]]);
        // Origem do mesmo canal (e-mail): antes o "Conectar" falhava por conflito de canal.
        $origem = $this->seq(['start' => 'k1', 'nodes' => [
            ['id' => 'k1', 'type' => 'connect', 'data' => ['sequence_id' => $destino, 'stop_current' => 0], 'next' => 'f1'],
            ['id' => 'f1', 'type' => 'end'],
        ]]);
        $lead = $this->lead();
        $engine = new SequenceEngine();
        $this->assertTrue($engine->enroll($origem, $lead, $this->userId)['success']);

        $engine->processDue(50, $origem, true);

        $o = $this->db->fetch("SELECT status, stop_reason FROM sequence_participants WHERE sequence_id = ? AND contact_id = ?", [$origem, $lead]);
        $d = $this->db->fetch("SELECT status FROM sequence_participants WHERE sequence_id = ? AND contact_id = ?", [$destino, $lead]);
        $this->assertSame(['finished', 'completed'], [$o['status'], $o['stop_reason']]);
        $this->assertNotFalse($d, 'o lead entrou na sequência de destino');
        $this->assertSame('active', $d['status']);

        // Segue sendo trabalhado na outra sequência: não vai para "Sem Resposta" nem é descadastrado
        $this->assertSame(0, (int) $this->db->fetch("SELECT unsubscribed FROM whatsapp_contacts WHERE id = ?", [$lead])['unsubscribed']);
        $card = $this->card($lead);
        $this->assertSame($this->col['Novo'], (int) $card['column_id']);
        $this->assertSame('open', $card['lead_outcome'] ?? 'open');
    }

    public function testQuemTerminaSemOutraSequenciaContinuaIndoParaSemResposta(): void
    {
        $seq = $this->seq(['start' => 'f1', 'nodes' => [['id' => 'f1', 'type' => 'end']]]);
        $lead = $this->lead();
        $engine = new SequenceEngine();
        $this->assertTrue($engine->enroll($seq, $lead, $this->userId)['success']);
        $engine->processDue(50, $seq, true);

        $card = $this->card($lead);
        $this->assertSame($this->col['Sem Resposta'], (int) $card['column_id'], 'regra de antes mantida');
        $this->assertSame('lost', $card['lead_outcome']);
    }

    public function testAcompanharEstadoMostraOndeTerminaramEOMotivo(): void
    {
        $seq = $this->seq(['start' => 'f1', 'nodes' => [['id' => 'f1', 'type' => 'end']]]);
        $lead = $this->lead();
        $engine = new SequenceEngine();
        $engine->enroll($seq, $lead, $this->userId);
        $engine->processDue(50, $seq, true);

        $s = SequenceStats::forSequence($seq);
        $reasons = array_column($s['stopped_reasons'], 'reason', 'label');
        $this->assertContains('completed', $reasons, 'o motivo leva ao filtro de Meus Leads');
        $this->assertSame(1, $s['endings'][0]['count']);
        $this->assertSame(0, $s['endings'][0]['emails']);
        $this->assertSame('f1', $s['endings'][0]['node_id']);
        $this->assertNull($s['endings'][0]['why'], 'chegou ao Encerrar');
        $this->assertContains('no_handoff', array_column($s['graph_issues'], 'code'));
    }

    public function testMeusLeadsAchaPeloMotivoDeSaidaDescadastradoOuNao(): void
    {
        $seq = $this->seq(['start' => 'f1', 'nodes' => [['id' => 'f1', 'type' => 'end']]]);
        $bounce = $this->lead(['email_bounced' => 1]);
        $saiu = $this->lead(['unsubscribed' => 1]);
        $outro = $this->lead();
        foreach ([$bounce => 'bounce', $saiu => 'unsubscribed', $outro => 'completed'] as $cid => $reason) {
            $this->db->insert('sequence_participants', [
                'sequence_id' => $seq, 'contact_id' => $cid, 'status' => 'finished', 'stop_reason' => $reason,
                'finished_at' => date('Y-m-d H:i:s'), 'added_by' => $this->userId,
            ]);
        }
        $m = new WhatsappContact();
        $ids = fn(array $f) => array_map('intval', array_column($m->getManagedLeads($f + ['archived' => 0, 'unsubscribed' => 0, 'limit' => 50, 'offset' => 0]), 'id'));

        $this->assertSame([$bounce], $ids(['sequence' => (string) $seq, 'stop' => 'bounce']));
        $this->assertSame([$saiu], $ids(['sequence' => (string) $seq, 'stop' => 'unsubscribed']), 'descadastrado aparece com o filtro');
        $this->assertSame(1, $m->countManagedLeads(['sequence' => (string) $seq, 'stop' => 'unsubscribed', 'archived' => 0, 'unsubscribed' => 0]));
        // Sem o filtro, a aba Ativos continua sem os descadastrados
        $this->assertNotContains($saiu, $ids(['sequence' => (string) $seq]));
        // Arquivado continua só na aba Arquivados
        $this->db->update('whatsapp_contacts', ['crm_archived' => 1], 'id = ?', [$bounce]);
        $this->assertSame([], $ids(['sequence' => (string) $seq, 'stop' => 'bounce']));
    }
}
