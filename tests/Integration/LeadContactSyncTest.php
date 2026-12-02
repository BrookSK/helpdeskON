<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use CrmBoard;
use Database;
use LeadContactSync;

/**
 * Editar nome/telefone/e-mail do lead (pelo card do CRM ou por Meus Leads) atualiza
 * o contato e leva a mudança para o card, o registro do Apollo e as sequências.
 */
final class LeadContactSyncTest extends TestCase
{
    private Database $db;
    private CrmBoard $crm;
    private string $u;
    private int $owner;
    private int $boardId;
    private int $columnId;
    private int $contactId;
    private int $cardId;
    private int $seqId;
    /** @var int[] */
    private array $partIds = [];
    private ?int $apolloId = null;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->crm = new CrmBoard();
        $this->u = uniqid();

        $this->owner = (int) $this->db->insert('users', [
            'name' => "Dono {$this->u}", 'email' => "dono_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'comercial',
        ]);
        $this->boardId = (int) $this->crm->create(['name' => "Board {$this->u}", 'created_by' => $this->owner]);
        $this->columnId = (int) $this->crm->createColumn(['board_id' => $this->boardId, 'name' => 'Novo']);

        $this->contactId = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => 'lead_' . $this->u . '@s.whatsapp.net', 'contact_name' => 'Fulano de Tal',
            'phone' => '5511999990000', 'lead_email' => 'fulano@antigo.com', 'assigned_to' => $this->owner,
        ]);
        $this->cardId = (int) $this->crm->createCard([
            'column_id' => $this->columnId, 'title' => 'Fulano de Tal', 'phone' => '5511999990000',
            'contact_id' => $this->contactId, 'created_by' => $this->owner,
        ]);
        $this->seqId = (int) $this->db->insert('email_sequences', ['name' => "Seq {$this->u}", 'graph' => '{}', 'is_active' => 1]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->partIds as $p) $this->db->delete('sequence_participants', 'id = ?', [$p]);
        if ($this->apolloId) $this->db->delete('apollo_leads', 'id = ?', [$this->apolloId]);
        try { $this->db->query("DELETE FROM lead_timeline WHERE contact_id = ?", [$this->contactId]); } catch (\Throwable $e) {}
        try { $this->db->query("DELETE FROM crm_card_activities WHERE card_id = ?", [$this->cardId]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_cards', 'contact_id = ?', [$this->contactId]); } catch (\Throwable $e) {}
        $this->db->delete('whatsapp_contacts', 'id = ?', [$this->contactId]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seqId]);
        try { $this->db->delete('crm_columns', 'board_id = ?', [$this->boardId]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_boards', 'id = ?', [$this->boardId]); } catch (\Throwable $e) {}
        try { $this->db->delete('users', 'id = ?', [$this->owner]); } catch (\Throwable $e) {}
    }

    private function contact(): array
    {
        return $this->db->fetch("SELECT * FROM whatsapp_contacts WHERE id = ?", [$this->contactId]);
    }

    private function card(): array
    {
        return $this->db->fetch("SELECT * FROM crm_cards WHERE id = ?", [$this->cardId]);
    }

    public function testEditarEmailTrocaNoContatoEQuemLeEstaNaMesmaFonte(): void
    {
        $r = (new LeadContactSync())->apply($this->contactId, ['lead_email' => 'fulano@novo.com'], $this->owner);

        $this->assertTrue($r['success']);
        $this->assertSame(['lead_email'], $r['changed']);
        $this->assertSame('fulano@novo.com', $this->contact()['lead_email']);
        // O card do CRM lê o e-mail do mesmo contato (Meus Leads e sequências também).
        $this->assertSame('fulano@novo.com', $this->crm->findCard($this->cardId)['lead_email']);
    }

    public function testNomeETelefoneAcompanhamNoCard(): void
    {
        $r = (new LeadContactSync())->apply($this->contactId, ['contact_name' => 'Fulano Silva', 'phone' => '(11) 98888-7777'], $this->owner);

        $this->assertTrue($r['success']);
        $card = $this->card();
        $this->assertSame('Fulano Silva', $card['title']);
        $this->assertSame('11988887777', $card['phone']);
        $this->assertSame('Fulano Silva', $this->contact()['contact_name']);
        $this->assertSame('11988887777', $this->contact()['phone']);
    }

    public function testRegistroDoApolloTambemAcompanha(): void
    {
        $this->apolloId = (int) $this->db->insert('apollo_leads', [
            'apollo_id' => 'ap_' . $this->u, 'full_name' => 'Fulano de Tal', 'email' => 'fulano@antigo.com',
            'phone' => '5511999990000', 'contact_id' => $this->contactId,
        ]);
        (new LeadContactSync())->apply($this->contactId, ['lead_email' => 'fulano@novo.com'], $this->owner);

        $this->assertSame('fulano@novo.com', $this->db->fetch("SELECT email FROM apollo_leads WHERE id = ?", [$this->apolloId])['email']);
    }

    public function testTrocarOEmailLiberaOBloqueioDeEmailDevolvidoEReativaASequencia(): void
    {
        $this->db->update('whatsapp_contacts', ['email_bounced' => 1], 'id = ?', [$this->contactId]);
        $bounced = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $this->seqId, 'contact_id' => $this->contactId, 'status' => 'finished',
            'stop_reason' => 'bounce', 'current_node' => 'n2', 'finished_at' => date('Y-m-d H:i:s'),
        ]);
        $this->partIds[] = $bounced;

        $r = (new LeadContactSync())->apply($this->contactId, ['lead_email' => 'fulano@novo.com'], $this->owner);

        $this->assertSame(1, $r['reactivated']);
        $this->assertSame(0, (int) $this->contact()['email_bounced']);
        $p = $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$bounced]);
        $this->assertSame('active', $p['status']);
        $this->assertNull($p['stop_reason']);
        $this->assertSame('n2', $p['current_node'], 'volta de onde parou');
        $this->assertNotNull($p['next_run_at']);
    }

    public function testQuemParouPorOutroMotivoNaoVoltaParaASequencia(): void
    {
        $replied = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $this->seqId, 'contact_id' => $this->contactId, 'status' => 'stopped',
            'stop_reason' => 'replied', 'finished_at' => date('Y-m-d H:i:s'),
        ]);
        $this->partIds[] = $replied;

        $r = (new LeadContactSync())->apply($this->contactId, ['lead_email' => 'fulano@novo.com'], $this->owner);

        $this->assertSame(0, $r['reactivated']);
        $this->assertSame('stopped', $this->db->fetch("SELECT status FROM sequence_participants WHERE id = ?", [$replied])['status']);
    }

    public function testEmailInvalidoNaoAlteraNada(): void
    {
        $r = (new LeadContactSync())->apply($this->contactId, ['lead_email' => 'nao-e-email', 'contact_name' => 'Outro'], $this->owner);

        $this->assertFalse($r['success']);
        $this->assertSame('fulano@antigo.com', $this->contact()['lead_email']);
        $this->assertSame('Fulano de Tal', $this->contact()['contact_name'], 'nada é salvo pela metade');
    }

    public function testLeadInexistente(): void
    {
        $r = (new LeadContactSync())->apply(999999999, ['lead_email' => 'a@b.com']);
        $this->assertFalse($r['success']);
    }

    public function testSemMudancaNaoMexeEmNada(): void
    {
        $r = (new LeadContactSync())->apply($this->contactId, ['lead_email' => 'fulano@antigo.com', 'contact_name' => 'Fulano de Tal']);
        $this->assertTrue($r['success']);
        $this->assertSame([], $r['changed']);
    }
}
