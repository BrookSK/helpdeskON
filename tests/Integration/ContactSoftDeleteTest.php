<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use ContactDeletion;
use CrmBoard;
use LeadResolver;
use SequenceEngine;
use SchemaInfo;
use WhatsappContact;
use Database;

/**
 * Integração (helpdesk_on_test): exclusão LÓGICA de leads/contatos.
 * - permissão por usuário (users.can_delete_leads; o administrador sempre pode);
 * - o excluído some de Meus Leads, do chat, do quadro e dos números do CRM;
 * - não entra em sequência, sai da que estava e não recebe e-mail;
 * - os dados ficam guardados e o histórico registra contato, usuário, data e hora;
 * - volta a ser usado quando é importado/captado de novo (LeadResolver).
 */
final class ContactSoftDeleteTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $adminId;
    private int $salesId;
    private int $instanceId;
    private int $boardId;
    private int $colId;
    private array $contactIds = [];
    private array $seqIds = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') {
            $this->markTestSkipped('Banco de teste (helpdesk_on_test) não configurado.');
        }
        SchemaInfo::reset();
        if (!ContactDeletion::available()) $this->markTestSkipped('Migration 183 não aplicada no banco de teste.');
        $this->db = Database::getInstance();
        $this->u = uniqid();
        $mk = fn($role, $flag) => (int) $this->db->insert('users', [
            'name' => "Del {$role} {$this->u}", 'email' => "del_{$role}_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => $role, 'is_active' => 1, 'can_delete_leads' => $flag,
        ]);
        $this->adminId = $mk('super_admin', 0);
        $this->salesId = $mk('comercial', 0);
        $this->instanceId = (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "del_{$this->u}", 'api_url' => 'http://localhost', 'api_key' => 'k', 'is_default' => 0,
        ]);
        $this->boardId = (int) $this->db->insert('crm_boards', ['name' => "Del {$this->u}", 'created_by' => $this->adminId]);
        $this->colId = (int) $this->db->insert('crm_columns', ['board_id' => $this->boardId, 'name' => 'Novo', 'position' => 0]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->contactIds as $cid) {
            foreach (['sequence_executions' => "participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)",
                      'sequence_participants' => 'contact_id = ?', 'lead_timeline' => 'contact_id = ?', 'lead_score' => 'contact_id = ?',
                      'contact_deletions' => 'contact_id = ?', 'crm_cards' => 'contact_id = ?', 'commercial_briefings' => 'contact_id = ?',
                      'whatsapp_contacts' => 'id = ?'] as $t => $w) {
                try { $this->db->delete($t, $w, [$cid]); } catch (\Throwable $e) {}
            }
        }
        foreach ($this->seqIds as $sid) { try { $this->db->delete('email_sequences', 'id = ?', [$sid]); } catch (\Throwable $e) {} }
        try { $this->db->delete('crm_columns', 'id = ?', [$this->colId]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_boards', 'id = ?', [$this->boardId]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_instances', 'id = ?', [$this->instanceId]); } catch (\Throwable $e) {}
        foreach ([$this->adminId, $this->salesId] as $id) { try { $this->db->delete('users', 'id = ?', [$id]); } catch (\Throwable $e) {} }
    }

    private function lead(array $over = []): int
    {
        $n = count($this->contactIds);
        $id = (int) $this->db->insert('whatsapp_contacts', $over + [
            'instance_id' => $this->instanceId, 'remote_jid' => "del{$this->u}{$n}@s.whatsapp.net",
            'contact_name' => "Lead Del {$this->u} {$n}", 'lead_email' => "del{$n}_{$this->u}@example.test",
            'phone' => '55119' . substr(str_pad((string) crc32($this->u . $n), 8, '7'), 0, 8), 'is_group' => 0,
        ]);
        $this->contactIds[] = $id;
        return $id;
    }

    private function admin(): array { return ['id' => $this->adminId, 'name' => "Del super_admin {$this->u}"]; }

    public function testPermissaoPorUsuario(): void
    {
        $svc = new ContactDeletion();
        $this->assertTrue($svc->userCanDelete(['id' => $this->adminId, 'role' => 'super_admin']));
        $sales = ['id' => $this->salesId, 'role' => 'comercial'];
        $this->assertFalse($svc->userCanDelete($sales), 'sem a permissão no cadastro');
        $this->db->update('users', ['can_delete_leads' => 1], 'id = ?', [$this->salesId]);
        $this->assertTrue($svc->userCanDelete($sales), 'com a permissão no cadastro');
        $this->db->update('users', ['is_active' => 0], 'id = ?', [$this->salesId]);
        $this->assertFalse($svc->userCanDelete($sales), 'usuário inativo não exclui');
    }

    public function testExcluidoSomeDasListasEDoCrmMasOsDadosFicam(): void
    {
        $lead = $this->lead();
        $fica = $this->lead();
        $this->db->insert('commercial_briefings', ['contact_id' => $lead, 'lead_temperature' => 'quente', 'created_by' => $this->adminId]);
        foreach ([$lead, $fica] as $i => $cid) {
            $this->db->insert('crm_cards', ['column_id' => $this->colId, 'title' => "Card {$i}", 'contact_id' => $cid, 'position' => $i, 'value' => 100]);
        }
        $this->assertTrue((new ContactDeletion())->delete($lead, $this->admin(), 'meus_leads'));
        $this->assertFalse((new ContactDeletion())->delete($lead, $this->admin(), 'meus_leads'), 'já estava excluído');

        $m = new WhatsappContact();
        $ids = array_map('intval', array_column($m->getManagedLeads(['search' => "Lead Del {$this->u}", 'archived' => 0, 'unsubscribed' => 0, 'limit' => 50, 'offset' => 0]), 'id'));
        $this->assertSame([$fica], $ids, 'Meus Leads');
        $this->db->update('whatsapp_contacts', ['crm_archived' => 1], 'id = ?', [$lead]);
        $archived = array_map('intval', array_column($m->getManagedLeads(['search' => "Lead Del {$this->u}", 'archived' => 1, 'limit' => 50, 'offset' => 0]), 'id'));
        $this->assertNotContains($lead, $archived, 'nem em Arquivados');
        $this->assertNotContains($lead, $m->getManagedLeadIds(['search' => "Lead Del {$this->u}", 'archived' => 0, 'unsubscribed' => 0]), 'nem nas ações em massa');
        $chat = array_map('intval', array_column($m->getAll($this->instanceId, ['search' => "Lead Del {$this->u}"]), 'id'));
        $this->assertNotContains($lead, $chat, 'chat');
        $this->assertNotContains($lead, array_map('intval', array_column($m->getLeadsForSelect(), 'id')), 'seleção de leads (Agenda/CRM)');

        $board = new CrmBoard();
        $cards = array_map('intval', array_column($board->getCards($this->colId), 'contact_id'));
        $this->assertSame([$fica], $cards, 'quadro do CRM');
        $this->assertSame(1, $board->countCards($this->colId));

        // Os dados continuam no banco
        $this->assertNotFalse($this->db->fetch("SELECT id FROM whatsapp_contacts WHERE id = ?", [$lead]));
        $this->assertNotFalse($this->db->fetch("SELECT 1 AS x FROM commercial_briefings WHERE contact_id = ?", [$lead]));
        $this->assertNotFalse($this->db->fetch("SELECT 1 AS x FROM crm_cards WHERE contact_id = ?", [$lead]));
    }

    public function testHistoricoTemContatoUsuarioDataEHora(): void
    {
        $lead = $this->lead(['contact_name' => "Maria Del {$this->u}"]);
        $this->db->insert('crm_cards', ['column_id' => $this->colId, 'title' => 'Card Maria', 'contact_id' => $lead, 'position' => 0, 'value' => 250]);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $antes = date('Y-m-d H:i:s');
        (new ContactDeletion())->delete($lead, $this->admin(), 'chat');
        unset($_SERVER['REMOTE_ADDR']);

        $svc = new ContactDeletion();
        $rows = $svc->history(['q' => "Maria Del {$this->u}"]);
        $this->assertCount(1, $rows);
        $r = $rows[0];
        $this->assertSame("Maria Del {$this->u}", $r['contact_name']);
        $this->assertSame($this->adminId, (int) $r['deleted_by']);
        $this->assertSame("Del super_admin {$this->u}", $r['deleted_by_name']);
        $this->assertGreaterThanOrEqual($antes, $r['deleted_at']);
        $this->assertSame('chat', $r['origin']);
        $this->assertSame('203.0.113.9', $r['ip']);
        $snap = json_decode($r['snapshot'], true);
        $this->assertSame($lead, (int) $snap['contact']['id']);
        $this->assertSame('Card Maria', $snap['cards'][0]['title']);
        $this->assertSame(1, $svc->countHistory(['user' => (string) $this->adminId, 'q' => "Maria Del {$this->u}"]));
        $this->assertSame(0, $svc->countHistory(['user' => (string) $this->salesId, 'q' => "Maria Del {$this->u}"]));
    }

    public function testExcluidoNaoEntraEmSequenciaESaiDaQueEstava(): void
    {
        $seq = (int) $this->db->insert('email_sequences', [
            'name' => "Del {$this->u}", 'channel_type' => 'email', 'is_active' => 1, 'created_by' => $this->adminId,
            'graph' => json_encode(['start' => 's1', 'nodes' => [
                ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'x', 'body' => 'y'], 'next' => 'f1'], ['id' => 'f1', 'type' => 'end'],
            ]]),
        ]);
        $this->seqIds[] = $seq;
        $ativo = $this->lead();
        $engine = new SequenceEngine();
        $this->assertTrue($engine->enroll($seq, $ativo, $this->adminId)['success']);

        (new ContactDeletion())->delete($ativo, $this->admin(), 'meus_leads');
        $p = $this->db->fetch("SELECT status, stop_reason FROM sequence_participants WHERE sequence_id = ? AND contact_id = ?", [$seq, $ativo]);
        $this->assertSame(['finished', 'removed'], [$p['status'], $p['stop_reason']], 'saiu da sequência');

        $r = $engine->enroll($seq, $ativo, $this->adminId, true);
        $this->assertFalse($r['success'], 'nem o disparo manual reinscreve');
        $this->assertStringContainsString('excluído', $r['error']);

        $mail = (new \EmailMessageService())->send(['contact_id' => $ativo, 'account' => [], 'to' => 'x@example.test', 'subject' => 's', 'body_html' => 'b']);
        $this->assertFalse($mail['success'], 'não recebe e-mail');
    }

    public function testImportarDeNovoVoltaAUsarERegistraNoHistorico(): void
    {
        $email = "volta_{$this->u}@example.test";
        $lead = $this->lead(['lead_email' => $email]);
        (new ContactDeletion())->delete($lead, $this->admin(), 'meus_leads');

        $resolver = new LeadResolver();
        $id = $resolver->resolve(['email' => $email, 'name' => 'Volta', 'source' => 'import'], $this->salesId);

        $this->assertSame($lead, (int) $id, 'o mesmo contato volta (sem duplicar)');
        $this->assertNull($this->db->fetch("SELECT deleted_at FROM whatsapp_contacts WHERE id = ?", [$lead])['deleted_at']);
        $h = $this->db->fetch("SELECT restored_at, restored_by, restored_via FROM contact_deletions WHERE contact_id = ? ORDER BY id DESC LIMIT 1", [$lead]);
        $this->assertNotNull($h['restored_at']);
        $this->assertSame($this->salesId, (int) $h['restored_by']);
        $this->assertSame('import', $h['restored_via']);
    }

    public function testCaptacaoPrefereOContatoAtivoQuandoHaUmExcluidoIgual(): void
    {
        $email = "dup_{$this->u}@example.test";
        $velho = $this->lead(['lead_email' => $email]);
        (new ContactDeletion())->delete($velho, $this->admin(), 'meus_leads');
        $novo = $this->lead(['lead_email' => $email]);

        $id = (new LeadResolver())->resolve(['email' => $email, 'source' => 'apollo'], $this->salesId);
        $this->assertSame($novo, (int) $id);
        $this->assertNotNull($this->db->fetch("SELECT deleted_at FROM whatsapp_contacts WHERE id = ?", [$velho])['deleted_at'], 'o excluído continua excluído');
    }
}
