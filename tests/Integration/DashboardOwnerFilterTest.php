<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use AgendaMeeting;
use CrmBoard;
use Database;
use EmailReport;
use WhatsappReport;

/**
 * Integração (helpdesk_on_test): Dashboard CRM filtrado por pessoa (qualquer papel:
 * comercial, suporte...). Os números passam a ser só dos leads em que ela é a
 * responsável. E as reuniões do lead para a aba Agendamentos do card.
 * Usa dias de 2033 para não misturar com outros dados.
 */
final class DashboardOwnerFilterTest extends TestCase
{
    private const D1 = '2033-02-10';

    private Database $db;
    private string $u;
    private int $sales;
    private int $support;
    private int $inst;
    private int $board;
    private int $col;
    private int $acc;
    /** @var array<string,int> */
    private array $c = [];
    private array $meetings = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->u = uniqid();
        $mk = fn($n, $role) => (int) $this->db->insert('users', [
            'name' => "{$n} {$this->u}", 'email' => strtolower($n) . "_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => $role, 'is_active' => 1,
        ]);
        $this->sales = $mk('Vendas', 'comercial');
        $this->support = $mk('Suporte', 'attendant');
        $this->inst = (int) $this->db->insert('whatsapp_instances', ['instance_name' => "own_{$this->u}", 'api_url' => 'http://127.0.0.1:1', 'api_key' => 'k']);
        $this->acc = (int) $this->db->insert('email_accounts', ['email' => "own_{$this->u}@example.test", 'smtp_host' => 'x', 'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 0]);
        $this->board = (int) $this->db->insert('crm_boards', ['name' => "Own {$this->u}", 'created_by' => $this->sales]);
        $this->col = (int) $this->db->insert('crm_columns', ['board_id' => $this->board, 'name' => 'Novo', 'position' => 0]);

        // Lead da Vendas (2), do Suporte (1)
        foreach (['V1' => $this->sales, 'V2' => $this->sales, 'S1' => $this->support] as $k => $owner) {
            $this->c[$k] = (int) $this->db->insert('whatsapp_contacts', [
                'instance_id' => $this->inst, 'remote_jid' => strtolower($k) . "{$this->u}@s.whatsapp.net",
                'contact_name' => "{$k} {$this->u}", 'is_group' => 0, 'assigned_to' => $owner,
            ]);
            $this->db->insert('crm_cards', ['column_id' => $this->col, 'title' => $k, 'contact_id' => $this->c[$k],
                'assigned_to' => $owner, 'value' => $k === 'S1' ? 300 : 100, 'lead_outcome' => $k === 'V2' ? 'converted' : 'open']);
            $this->db->insert('email_messages', [
                'contact_id' => $this->c[$k], 'email_account_id' => $this->acc, 'direction' => 'outbound', 'origin' => 'manual',
                'subject' => "Oi {$k}", 'track_token' => bin2hex(random_bytes(10)), 'status' => 'sent', 'sent_at' => self::D1 . ' 10:00:00',
            ]);
            $this->db->insert('whatsapp_messages', [
                'instance_id' => $this->inst, 'contact_id' => $this->c[$k], 'remote_jid' => strtolower($k) . "{$this->u}@s.whatsapp.net",
                'message_id' => uniqid('own_'), 'from_me' => 1, 'message_type' => 'text', 'message_text' => 'oi',
                'sender_name' => 'Prospecção', 'timestamp' => self::D1 . ' 11:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->meetings as $m) {
            try { $this->db->delete('agenda_meeting_clients', 'meeting_id = ?', [$m]); } catch (\Throwable $e) {}
            $this->db->delete('agenda_meetings', 'id = ?', [$m]);
        }
        foreach ($this->c as $id) {
            foreach (['email_messages', 'whatsapp_messages', 'crm_cards'] as $t) $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$id]);
            $this->db->delete('whatsapp_contacts', 'id = ?', [$id]);
        }
        $this->db->delete('crm_columns', 'board_id = ?', [$this->board]);
        $this->db->delete('crm_boards', 'id = ?', [$this->board]);
        $this->db->delete('email_accounts', 'id = ?', [$this->acc]);
        $this->db->delete('whatsapp_instances', 'id = ?', [$this->inst]);
        foreach ([$this->sales, $this->support] as $u) $this->db->delete('users', 'id = ?', [$u]);
    }

    public function testLeadsEValoresDaPessoa(): void
    {
        $b = new CrmBoard();
        $s = $b->getDashboardStats($this->sales);
        $this->assertSame([2, 1, 1], [$s['total'], $s['open'], $s['converted']]);
        $this->assertSame(200.0, $s['quoted_value']);
        $this->assertSame(100.0, $s['converted_value']);

        $sup = $b->getDashboardStats($this->support);
        $this->assertSame(1, $sup['total'], 'pessoa do suporte também tem os próprios números');
        $this->assertSame(300.0, $sup['quoted_value']);

        $all = $b->getDashboardStats();
        $this->assertGreaterThanOrEqual(3, $all['total'], 'sem pessoa: todos');
    }

    public function testEmailsEWhatsappDaPessoa(): void
    {
        $this->assertSame(2, (new EmailReport())->build(self::D1, self::D1, $this->sales)['totals']['sent']);
        $this->assertSame(1, (new EmailReport())->build(self::D1, self::D1, $this->support)['totals']['sent']);
        $this->assertSame(3, (new EmailReport())->build(self::D1, self::D1)['totals']['sent']);

        $w = (new WhatsappReport())->build(self::D1, self::D1, 0, $this->sales);
        $this->assertSame([2, 2], [$w['sent'], $w['reached']]);
        $this->assertSame(1, (new WhatsappReport())->build(self::D1, self::D1, 0, $this->support)['sent']);
        $this->assertSame(3, (new WhatsappReport())->build(self::D1, self::D1)['sent']);
    }

    public function testBlocosDoCrmNaPerformanceSaoDaMesmaPessoa(): void
    {
        // A Performance Comercial monta os blocos do Dashboard CRM com CrmDashboardReport
        $period = CommercialDashboardRules::crmPeriod(self::D1, self::D1, date('Y-m-d'));
        $r = (new CrmDashboardReport())->build($this->sales, $period);
        $this->assertSame([2, 1], [$r['stats']['total'], $r['stats']['converted']]);
        $this->assertTrue($r['emailModuleReady']);
        $this->assertSame(2, $r['emailReport']['totals']['sent']);
        $this->assertSame(4, (int) $r['whatsappReport']['all_sent'], '2 e-mails + 2 WhatsApp');
        $this->assertCount(6, $r['trend']);
        $this->assertSame([self::D1, self::D1], [$r['period']['start'], $r['period']['end']]);

        $sup = (new CrmDashboardReport())->build($this->support, $period);
        $this->assertSame(1, $sup['stats']['total']);
        $this->assertSame(1, $sup['emailReport']['totals']['sent']);
    }

    public function testReunioesDoLeadParaAAbaAgendamentos(): void
    {
        $agenda = new AgendaMeeting();
        $mk = fn(array $d) => $this->meetings[] = (int) $agenda->create($d + ['meeting_type' => 'comercial', 'status' => 'agendada', 'created_by' => $this->sales]);
        $mk(['title' => "Principal {$this->u}", 'contact_id' => $this->c['V1'], 'meeting_at' => '2033-03-01 10:00:00']);
        $mk(['title' => "Outro lead {$this->u}", 'contact_id' => $this->c['S1'], 'meeting_at' => '2033-03-02 10:00:00']);
        // V1 como 2º cliente de uma reunião de S1
        $mk(['title' => "Conjunta {$this->u}", 'contact_id' => $this->c['S1'], 'meeting_at' => '2033-03-05 10:00:00']);
        $joint = end($this->meetings);
        try {
            $agenda->setClients($joint, [['contact_id' => $this->c['S1'], 'name' => 'S1'], ['contact_id' => $this->c['V1'], 'name' => 'V1']]);
        } catch (\Throwable $e) { $this->markTestSkipped('Sem a tabela de clientes da reunião (migration 162).'); }

        $titles = array_column($agenda->getForContact($this->c['V1']), 'title');
        $this->assertSame(["Conjunta {$this->u}", "Principal {$this->u}"], $titles, 'mais recente primeiro; inclui onde ele é um dos clientes');
        $this->assertSame([], $agenda->getForContact(0));
    }
}
