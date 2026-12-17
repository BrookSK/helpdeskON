<?php
namespace Tests\Integration;

use ContactDeletion;
use CrmBoard;
use CrmCardLeadLink;
use Database;
use LeadResolver;
use PHPUnit\Framework\TestCase;

/**
 * Integração (helpdesk_on_test): o e-mail digitado no card do CRM cria ou encontra
 * o lead, sem duplicar card nem perder o e-mail.
 */
final class CrmCardLeadLinkTest extends TestCase
{
    private Database $db;
    private CrmBoard $board;
    private int $userId;
    private int $instanceId;
    private int $boardId;
    private int $columnId;
    private string $u;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->board = new CrmBoard();
        $this->u = uniqid();
        $this->userId = (int) $this->db->insert('users', [
            'name' => "Link {$this->u}", 'email' => "link_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'comercial',
        ]);
        $this->instanceId = (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "linkinst_{$this->u}", 'api_url' => 'http://localhost', 'api_key' => 'k', 'is_default' => 1,
        ]);
        $this->boardId = (int) $this->board->create(['name' => "Board link {$this->u}", 'created_by' => $this->userId]);
        $this->columnId = (int) $this->board->createColumn(['board_id' => $this->boardId, 'name' => 'Novo Lead']);
    }

    protected function tearDown(): void
    {
        $this->db->query("DELETE a FROM crm_card_activities a JOIN crm_cards c ON c.id = a.card_id WHERE c.column_id = ?", [$this->columnId]);
        $this->db->delete('crm_cards', 'column_id = ?', [$this->columnId]);
        foreach ($this->contacts() as $c) {
            foreach (['lead_timeline', 'lead_score', 'commercial_briefings', 'contact_deletions'] as $t) {
                try { $this->db->delete($t, 'contact_id = ?', [$c['id']]); } catch (\Throwable $e) {}
            }
            $this->db->delete('whatsapp_contacts', 'id = ?', [$c['id']]);
        }
        $this->db->delete('crm_columns', 'board_id = ?', [$this->boardId]);
        $this->db->delete('crm_boards', 'id = ?', [$this->boardId]);
        $this->db->delete('whatsapp_instances', 'id = ?', [$this->instanceId]);
        $this->db->delete('users', 'id = ?', [$this->userId]);
    }

    private function contacts(): array
    {
        return $this->db->fetchAll("SELECT * FROM whatsapp_contacts WHERE lead_email LIKE ?", ["%{$this->u}@example.test"]);
    }

    private function email(string $name): string { return "{$name}.{$this->u}@example.test"; }

    private function link(array $data, bool $allowReuse = false): array
    {
        return (new CrmCardLeadLink())->link($data + ['name' => 'Laerte', 'assigned_to' => $this->userId], $this->boardId, $this->userId, $allowReuse);
    }

    private function card(int $contactId): int
    {
        return (int) $this->board->createCard([
            'column_id' => $this->columnId, 'title' => 'Laerte', 'contact_id' => $contactId, 'created_by' => $this->userId,
        ]);
    }

    private function phone(): string { return '5541' . random_int(910000000, 999999999); }

    public function testSoComEmailCriaOLead(): void
    {
        $r = $this->link(['email' => ' ' . strtoupper($this->email('laerte'))]);

        $this->assertNull($r['error']);
        $card = $this->board->findCard($this->card($r['contact_id']));
        $this->assertSame($this->email('laerte'), $card['lead_email']);
        $this->assertSame('Laerte', $card['contact_name']);
        $c = $this->contacts();
        $this->assertCount(1, $c);
        $this->assertSame($this->userId, (int) $c[0]['assigned_to']);
        $this->assertSame(0, (int) $this->db->fetch("SELECT COUNT(*) n FROM sequence_participants WHERE contact_id = ?", [$r['contact_id']])['n']);
    }

    public function testEmailOuTelefoneInvalidoNaoCriaNada(): void
    {
        $this->assertStringContainsString('E-mail inválido', $this->link(['email' => "laerte.{$this->u}"])['error']);
        $this->assertStringContainsString('Telefone inválido', $this->link(['email' => $this->email('laerte'), 'phone' => '123'])['error']);
        $this->assertNotNull($this->link(['email' => ''])['error']);
        $this->assertCount(0, $this->contacts());
    }

    public function testLeadSemCardEhAproveitadoEComCardEhRecusado(): void
    {
        $first = $this->link(['email' => $this->email('laerte')]);
        $again = $this->link(['email' => $this->email('laerte')]);
        $this->assertSame($first['contact_id'], $again['contact_id']);

        $this->card($first['contact_id']);
        $r = $this->link(['email' => $this->email('laerte'), 'name' => 'Outro nome'], true);
        $this->assertStringContainsString('"Laerte", na coluna "Novo Lead"', $r['error']);
        $this->assertNull($r['contact_id']);
        $this->assertCount(1, $this->contacts());
    }

    public function testTelefoneDeLeadComOutroEmailNaoPerdeOEmailDigitado(): void
    {
        $phone = $this->phone();
        $this->link(['email' => $this->email('ana'), 'phone' => $phone, 'name' => 'Ana']);

        $r = $this->link(['email' => $this->email('laerte'), 'phone' => $phone]);

        $this->assertStringContainsString($this->email('ana'), $r['error']);
        $this->assertCount(1, $this->contacts());
    }

    public function testLeadDoTelefoneSemEmailGanhaOEmail(): void
    {
        $phone = $this->phone();
        $id = (int) (new LeadResolver())->resolve(['name' => 'Laerte', 'phone' => $phone, 'source' => 'manual'], $this->userId);

        $r = $this->link(['email' => $this->email('laerte'), 'phone' => $phone]);

        $this->assertSame($id, $r['contact_id']);
        $this->assertSame($this->email('laerte'), $this->contacts()[0]['lead_email']);
    }

    public function testLeadExcluidoVoltaComOCardQueTinha(): void
    {
        if (!ContactDeletion::available()) $this->markTestSkipped('Banco de teste sem a migration 183_contact_soft_delete.');
        $id = $this->link(['email' => $this->email('laerte')])['contact_id'];
        $cardId = $this->card($id);
        (new ContactDeletion())->delete($id, ['id' => $this->userId, 'name' => 'Teste'], 'crm');

        // Num card que já existe não junta os dois: avisa e o lead continua excluído.
        $this->assertStringContainsString('foi excluído', $this->link(['email' => $this->email('laerte')])['error']);
        $this->assertTrue(ContactDeletion::isDeleted($id));

        $r = $this->link(['email' => $this->email('laerte')], true);
        $this->assertSame($cardId, $r['reuse_card_id']);
        $this->assertSame($id, $r['contact_id']);
        $this->assertFalse(ContactDeletion::isDeleted($id));
    }
}
