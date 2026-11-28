<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SchemaInfo;
use SequenceEngine;
use WhatsappContact;
use WhatsappContactBindingRules;

/**
 * Integração (helpdesk_on_test): WhatsApp das sequências.
 *  - A conversa do lead vai para a conta escolhida na sequência (antes ficava
 *    na conta padrão e a resposta caía numa conversa separada).
 *  - Lead da prospecção automática ainda sem telefone: o bloco de WhatsApp
 *    espera o telefone pedido à Apollo em vez de pular.
 */
final class SequenceWhatsappChannelTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $defaultInst;
    private int $seqInst;
    private string $jid;
    private array $contacts = [];
    private array $seqs = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        $this->u = uniqid();
        $mkInst = fn($n) => (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "chan_{$n}_{$this->u}", 'display_name' => "Conta {$n} {$this->u}",
            'api_url' => 'https://evolution.example.test', 'api_key' => 'x', 'connection_status' => 'open', 'is_default' => 0,
        ]);
        $this->defaultInst = $mkInst('padrao');
        $this->seqInst = $mkInst('comercial');
        $this->jid = '5599' . random_int(10000000, 99999999) . '@s.whatsapp.net';
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->contacts as $id) {
            foreach (['sequence_executions' => "participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)",
                      'sequence_participants' => 'contact_id = ?', 'crm_cards' => 'contact_id = ?', 'apollo_leads' => 'contact_id = ?',
                      'lead_timeline' => 'contact_id = ?', 'whatsapp_messages' => 'contact_id = ?'] as $t => $w) {
                try { $this->db->query("DELETE FROM {$t} WHERE {$w}", [$id]); } catch (\Throwable $e) {}
            }
            $this->db->delete('whatsapp_contacts', 'id = ?', [$id]);
        }
        foreach ($this->seqs as $id) $this->db->delete('email_sequences', 'id = ?', [$id]);
        $this->db->query("DELETE FROM whatsapp_instances WHERE id IN (?, ?)", [$this->defaultInst, $this->seqInst]);
    }

    private function contact(array $data): int
    {
        $id = (int) $this->db->insert('whatsapp_contacts', $data + ['contact_name' => "Lead {$this->u}"]);
        $this->contacts[] = $id;
        return $id;
    }

    private function row(int $id): array
    {
        return $this->db->fetch("SELECT * FROM whatsapp_contacts WHERE id = ?", [$id]);
    }

    public function testConversaDoLeadVaiParaAContaDaSequencia(): void
    {
        $lead = $this->contact(['instance_id' => $this->defaultInst, 'remote_jid' => 'lead_' . $this->u . '@s.whatsapp.net', 'phone' => preg_replace('/@.*/', '', $this->jid)]);
        $r = (new SequenceEngine())->bindContactToInstance($lead, $this->seqInst, $this->jid);
        $this->assertSame(WhatsappContactBindingRules::BIND, $r);
        $c = $this->row($lead);
        $this->assertSame($this->seqInst, (int) $c['instance_id']);
        $this->assertSame($this->jid, $c['remote_jid']);
        // A resposta do lead pela conta da sequência acha ESTA conversa
        $this->assertSame($lead, (int) (new WhatsappContact())->findByJid($this->seqInst, $this->jid)['id']);
        // Registrado no histórico do lead
        $this->assertNotEmpty($this->db->fetch("SELECT id FROM lead_timeline WHERE contact_id = ? AND description LIKE ?", [$lead, '%conta da sequência%']));
        // Enviar de novo pela mesma conta não muda nada
        $this->assertSame(WhatsappContactBindingRules::KEEP, (new SequenceEngine())->bindContactToInstance($lead, $this->seqInst, $this->jid));
    }

    public function testConversaEcoSeparadaEJuntadaNaDoLead(): void
    {
        $lead = $this->contact(['instance_id' => $this->defaultInst, 'remote_jid' => $this->jid, 'phone' => '5599', 'unread_count' => 1, 'lead_email' => "lead_{$this->u}@example.test"]);
        // Conversa criada pelo webhook na conta da sequência, com a resposta do lead
        $shadow = $this->contact(['instance_id' => $this->seqInst, 'remote_jid' => $this->jid, 'phone' => preg_replace('/@.*/', '', $this->jid), 'unread_count' => 2]);
        $msgId = (int) $this->db->insert('whatsapp_messages', [
            'instance_id' => $this->seqInst, 'contact_id' => $shadow, 'remote_jid' => $this->jid, 'message_id' => uniqid('sh_'),
            'from_me' => 0, 'message_type' => 'text', 'message_text' => 'Tenho interesse', 'timestamp' => date('Y-m-d H:i:s'),
        ]);

        $r = (new SequenceEngine())->bindContactToInstance($lead, $this->seqInst, $this->jid);
        $this->assertSame(WhatsappContactBindingRules::MERGE, $r);
        $this->assertSame($lead, (int) $this->db->fetch("SELECT contact_id FROM whatsapp_messages WHERE id = ?", [$msgId])['contact_id'], 'a resposta veio para a conversa do lead');
        $c = $this->row($lead);
        $this->assertSame($this->seqInst, (int) $c['instance_id']);
        $this->assertSame($this->jid, $c['remote_jid']);
        $this->assertSame(3, (int) $c['unread_count']);
        $s = $this->row($shadow);
        $this->assertSame(WhatsappContactBindingRules::mergedJid($shadow, $this->jid), $s['remote_jid'], 'a conversa vazia fica sem o número (não é apagada)');
        $this->assertSame(1, (int) $s['is_archived']);
        $this->assertNull($s['phone']);
        // A sequência agora enxerga a resposta do lead
        $this->assertNotEmpty($this->db->fetch("SELECT id FROM whatsapp_messages WHERE contact_id = ? AND from_me = 0", [$lead]));
    }

    public function testOutraConversaComDadosDoCrmNaoEMexida(): void
    {
        $lead = $this->contact(['instance_id' => $this->defaultInst, 'remote_jid' => $this->jid]);
        $other = $this->contact(['instance_id' => $this->seqInst, 'remote_jid' => $this->jid, 'lead_email' => "outro_{$this->u}@example.test"]);
        $r = (new SequenceEngine())->bindContactToInstance($lead, $this->seqInst, $this->jid);
        $this->assertSame(WhatsappContactBindingRules::CONFLICT, $r);
        $this->assertSame($this->defaultInst, (int) $this->row($lead)['instance_id']);
        $this->assertSame($this->jid, $this->row($other)['remote_jid']);
    }

    // ---- Lead sem telefone esperando a Apollo ----

    private function phoneFlow(?string $phoneStatus): array
    {
        $lead = $this->contact(['instance_id' => $this->defaultInst, 'remote_jid' => 'lead_' . uniqid() . '@s.whatsapp.net']);
        if ($phoneStatus !== null) {
            $this->db->insert('apollo_leads', ['apollo_id' => 'ap_' . uniqid(), 'contact_id' => $lead, 'phone_status' => $phoneStatus]);
        }
        $graph = ['start' => 'w1', 'nodes' => [
            ['id' => 'w1', 'type' => 'whatsapp', 'data' => ['body' => 'Oi {{nome}}'], 'next' => 'e1'],
            ['id' => 'e1', 'type' => 'end'],
        ]];
        $seq = (int) $this->db->insert('email_sequences', [
            'name' => "Seq Fone {$this->u}", 'graph' => json_encode($graph), 'is_active' => 1, 'channel_type' => 'whatsapp',
        ]);
        $this->seqs[] = $seq;
        $pid = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $seq, 'contact_id' => $lead, 'status' => 'active', 'current_node' => 'w1', 'next_run_at' => date('Y-m-d H:i:s', time() - 5),
        ]);
        return [$lead, $seq, $pid];
    }

    private function part(int $pid): array
    {
        return $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$pid]);
    }

    public function testTelefoneACaminhoOWhatsappEspera(): void
    {
        [, $seq, $pid] = $this->phoneFlow('pending');
        (new SequenceEngine())->processDue(50, $seq, true);
        $p = $this->part($pid);
        $this->assertSame('active', $p['status']);
        $this->assertSame('w1', $p['current_node'], 'continua no bloco de WhatsApp');
        $this->assertGreaterThan(time() + 500, strtotime($p['next_run_at']), 'confere de novo em ~10 min');
        $logs = $this->db->fetchAll("SELECT result, detail FROM sequence_executions WHERE participant_id = ?", [$pid]);
        $this->assertCount(1, $logs);
        $this->assertSame('waiting', $logs[0]['result']);
        $this->assertStringContainsString('telefone pedido à Apollo', $logs[0]['detail']);

        // Próxima conferência, ainda sem telefone: espera de novo sem encher o histórico
        $this->db->update('sequence_participants', ['next_run_at' => date('Y-m-d H:i:s', time() - 5)], 'id = ?', [$pid]);
        (new SequenceEngine())->processDue(50, $seq, true);
        $this->assertSame('w1', $this->part($pid)['current_node']);
        $this->assertCount(1, $this->db->fetchAll("SELECT id FROM sequence_executions WHERE participant_id = ?", [$pid]));
    }

    public function testApolloSemTelefonePulaComMotivo(): void
    {
        [, $seq, $pid] = $this->phoneFlow('received');
        (new SequenceEngine())->processDue(50, $seq, true);
        $log = $this->db->fetch("SELECT result, detail FROM sequence_executions WHERE participant_id = ? AND node_id = 'w1'", [$pid]);
        $this->assertSame('skipped', $log['result']);
        $this->assertStringContainsString('não encontrou o telefone', $log['detail']);
        $this->assertSame('finished', $this->part($pid)['status'], 'seguiu o fluxo até o fim');
    }

    public function testDepoisDe24hDesiste(): void
    {
        [, $seq, $pid] = $this->phoneFlow('pending');
        $this->db->insert('sequence_executions', ['participant_id' => $pid, 'node_id' => 'w1', 'node_type' => 'whatsapp', 'attempt' => 1, 'result' => 'waiting', 'detail' => 'x']);
        $this->db->query("UPDATE sequence_executions SET executed_at = NOW() - INTERVAL 25 HOUR WHERE participant_id = ?", [$pid]);
        (new SequenceEngine())->processDue(50, $seq, true);
        $log = $this->db->fetch("SELECT detail FROM sequence_executions WHERE participant_id = ? AND result = 'skipped'", [$pid]);
        $this->assertStringContainsString('24h', $log['detail']);
        $this->assertSame('finished', $this->part($pid)['status']);
    }

    public function testSemPedidoDeTelefonePulaComoAntes(): void
    {
        [, $seq, $pid] = $this->phoneFlow(null);
        (new SequenceEngine())->processDue(50, $seq, true);
        $log = $this->db->fetch("SELECT result, detail FROM sequence_executions WHERE participant_id = ? AND node_id = 'w1'", [$pid]);
        $this->assertSame('skipped', $log['result']);
        $this->assertStringContainsString('Revelar telefone', $log['detail']);
    }
}
