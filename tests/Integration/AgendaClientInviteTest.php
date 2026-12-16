<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use AgendaController;
use AgendaMeeting;
use AgendaRules;
use Database;

/** Controller real, com os dois envios trocados por um registro. */
class AgendaControllerSpy extends AgendaController
{
    public array $emails = [];
    public array $whats = [];
    public string $waError = '';
    protected function deliverInviteEmail(string $to, string $subject, string $body): string { $this->emails[] = $to; return ''; }
    protected function deliverInviteWhatsapp(string $phone, string $message, string $name, string $jid): string { $this->whats[] = [$phone, $name, $jid]; return $this->waError; }
}

/**
 * Integração (helpdesk_on_test): cliente escolhido pelo CRM não recebia o convite, porque a
 * reunião era salva sem o e-mail dele e o cadastro do lead não era consultado.
 */
final class AgendaClientInviteTest extends TestCase
{
    private Database $db;
    private AgendaMeeting $model;
    private string $u;
    private int $user;
    private array $contacts = [];
    private array $meetings = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->model = new AgendaMeeting();
        $this->u = uniqid();
        $this->user = (int) $this->db->insert('users', ['name' => "U {$this->u}", 'email' => "u_{$this->u}@example.test", 'password' => 'x', 'role' => 'comercial']);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->meetings as $id) $this->db->delete('agenda_meetings', 'id = ?', [$id]);
        foreach ($this->contacts as $id) $this->db->delete('whatsapp_contacts', 'id = ?', [$id]);
        $this->db->delete('users', 'id = ?', [$this->user]);
    }

    private function lead(?string $email, ?string $phone): int
    {
        $n = count($this->contacts);
        return $this->contacts[] = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => "lead_{$this->u}_{$n}", 'contact_name' => "Frederico {$n}", 'lead_email' => $email, 'phone' => $phone, 'is_group' => 0,
        ]);
    }

    private function reuniao(array $clients, array $extra = []): int
    {
        $id = (int) $this->model->create($extra + [
            'title' => 'Diagnóstico', 'meeting_type' => 'comercial', 'created_by' => $this->user, 'assigned_to' => $this->user, 'urgency' => 'media',
            'status' => 'agendada', 'position' => 0, 'meeting_at' => date('Y-m-d H:i:s', strtotime('+1 day')), 'contact_id' => $clients[0]['contact_id'] ?? null,
        ]);
        $this->meetings[] = $id;
        $this->model->setClients($id, $clients);
        return $id;
    }

    private function convidar(AgendaControllerSpy $c, int $id): array
    {
        return (new \ReflectionMethod(AgendaController::class, 'createGoogleEventAndInvites'))->invoke($c, $id, false);
    }

    public function testClienteDoCrmRecebePeloCadastroDoLead(): void
    {
        $email = "fred_{$this->u}@cliente.test";
        $lead = $this->lead($email, '(11) 98888-7777');
        // Exatamente como o modal salvava: lead do CRM sem e-mail nem telefone.
        $id = $this->reuniao([['contact_id' => $lead, 'name' => 'Frederico', 'email' => '', 'phone' => '']]);
        $c = new AgendaControllerSpy();
        $r = $this->convidar($c, $id);
        $this->assertContains($email, $c->emails);
        $this->assertSame([['11988887777', 'Frederico', "lead_{$this->u}_0"]], $c->whats);
        $this->assertTrue(AgendaRules::inviteSummary($r)['ok']);
    }

    public function testEmailDaReuniaoVenceODoCadastro(): void
    {
        $lead = $this->lead("antigo_{$this->u}@cliente.test", null);
        $id = $this->reuniao([['contact_id' => $lead, 'name' => 'F', 'email' => "novo_{$this->u}@cliente.test", 'phone' => '']]);
        $c = new AgendaControllerSpy();
        $this->convidar($c, $id);
        $this->assertContains("novo_{$this->u}@cliente.test", $c->emails);
        $this->assertNotContains("antigo_{$this->u}@cliente.test", $c->emails);
    }

    public function testResultadoDizOQueFaltou(): void
    {
        $id = $this->reuniao([
            ['contact_id' => $this->lead(null, null), 'name' => 'Sem dados', 'email' => '', 'phone' => ''],
            ['contact_id' => $this->lead("b_{$this->u}@cliente.test", '11977776666'), 'name' => 'Beto', 'email' => '', 'phone' => ''],
        ]);
        $c = new AgendaControllerSpy();
        $c->waError = 'o número 5511977776666 não tem WhatsApp';
        $s = AgendaRules::inviteSummary($this->convidar($c, $id));
        $this->assertFalse($s['ok']);
        $this->assertStringContainsString('Sem dados: e-mail NÃO enviado: cliente sem e-mail cadastrado; WhatsApp NÃO enviado: cliente sem telefone cadastrado.', $s['text']);
        $this->assertStringContainsString("Beto: e-mail enviado (b_{$this->u}@cliente.test); WhatsApp NÃO enviado: o número 5511977776666 não tem WhatsApp.", $s['text']);
    }

    public function testMesmoTelefoneEmDoisClientesRecebeUmaMensagemSo(): void
    {
        $a = $this->lead("a_{$this->u}@cliente.test", '11977776666');
        $b = $this->lead("a_{$this->u}@cliente.test", '11977776666');
        $c = new AgendaControllerSpy();
        $r = $this->convidar($c, $this->reuniao([['contact_id' => $a, 'name' => 'A'], ['contact_id' => $b, 'name' => 'B']]));
        $this->assertCount(1, $c->whats);
        $this->assertCount(1, array_keys($c->emails, "a_{$this->u}@cliente.test"));
        $this->assertTrue(AgendaRules::inviteSummary($r)['ok']);
    }

    public function testReuniaoAntigaSemListaUsaOCadastroDoLead(): void
    {
        $lead = $this->lead("velho_{$this->u}@cliente.test", '11966665555');
        $id = (int) $this->model->create(['title' => 'Antiga', 'meeting_type' => 'comercial', 'created_by' => $this->user, 'assigned_to' => $this->user,
            'urgency' => 'media', 'status' => 'agendada', 'position' => 0, 'meeting_at' => date('Y-m-d H:i:s', strtotime('+1 day')), 'contact_id' => $lead]);
        $this->meetings[] = $id;
        $c = new AgendaControllerSpy();
        $this->convidar($c, $id);
        $this->assertContains("velho_{$this->u}@cliente.test", $c->emails);
        $this->assertSame('11966665555', $c->whats[0][0]);
    }
}
