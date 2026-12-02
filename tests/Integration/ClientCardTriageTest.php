<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use PlanningCard;
use Ticket;
use TicketNotificationService;

/**
 * Card criado por cliente: aparece em destaque (sem responsável/sem data) até a
 * triagem, e a equipe técnica (desenvolvedores e analistas) é avisada na criação.
 */
final class ClientCardTriageTest extends TestCase
{
    private Database $db;
    private PlanningCard $cards;
    private string $u;
    private int $company;
    private int $otherCompany;
    private int $client;
    private int $dev;
    private int $analyst;
    private int $attendant;
    private int $admin;
    private int $teamDev;
    /** @var int[] */
    private array $cardIds = [];
    /** @var int[] */
    private array $ticketIds = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->cards = new PlanningCard();
        $this->u = uniqid();

        $this->company = (int) $this->db->insert('companies', ['name' => "Empresa A {$this->u}"]);
        $this->otherCompany = (int) $this->db->insert('companies', ['name' => "Empresa B {$this->u}"]);
        $this->client    = $this->user('Cliente', 'client', $this->company);
        $this->dev       = $this->user('Dev', 'developer');
        $this->analyst   = $this->user('Analista', 'analyst');
        $this->attendant = $this->user('Atendente', 'attendant');
        $this->admin     = $this->user('Admin', 'super_admin');
        $this->teamDev   = $this->user('Dev interno', 'developer');
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->cardIds as $id) { try { $this->db->delete('planning_cards', 'id = ?', [$id]); } catch (\Throwable $e) {} }
        foreach ($this->ticketIds as $id) {
            try { $this->db->delete('notifications', 'ticket_id = ?', [$id]); } catch (\Throwable $e) {}
            try { $this->db->delete('tickets', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        foreach ([$this->client, $this->dev, $this->analyst, $this->attendant, $this->admin, $this->teamDev] as $id) {
            try { $this->db->delete('notifications', 'user_id = ?', [$id]); } catch (\Throwable $e) {}
            try { $this->db->delete('users', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        foreach ([$this->company, $this->otherCompany] as $id) { try { $this->db->delete('companies', 'id = ?', [$id]); } catch (\Throwable $e) {} }
    }

    private function user(string $name, string $role, ?int $company = null): int
    {
        return (int) $this->db->insert('users', [
            'name' => "{$name} {$this->u}", 'email' => strtolower(str_replace(' ', '', $name)) . "_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => $role, 'is_active' => 1, 'company_id' => $company,
        ]);
    }

    private function card(array $over = []): int
    {
        $id = (int) $this->cards->create(array_merge([
            'title' => 'Card ' . uniqid(), 'description' => 'x', 'company_id' => $this->company,
            'created_by' => $this->client, 'priority' => 'medium', 'status' => 'open', 'position' => 0,
        ], $over));
        $this->cardIds[] = $id;
        return $id;
    }

    private function ids(array $res): array
    {
        return array_map(fn($c) => (int) $c['id'], $res['cards']);
    }

    // ---------- destaque ----------

    public function testCardNovoDoClienteSemResponsavelNemDataApareceNoDestaque(): void
    {
        $id = $this->card();
        $res = $this->cards->getPendingClientCards([$this->company], 50);
        $this->assertContains($id, $this->ids($res));
        $this->assertGreaterThanOrEqual(1, $res['total']);
    }

    public function testSomeDoDestaqueQuandoTemResponsavelEData(): void
    {
        $semData = $this->card(['assigned_to' => $this->dev]);
        $semResp = $this->card(['due_date' => date('Y-m-d H:i:s', strtotime('+3 days'))]);
        $pronto  = $this->card(['assigned_to' => $this->dev, 'start_date' => date('Y-m-d 09:00:00', strtotime('+1 day'))]);

        $ids = $this->ids($this->cards->getPendingClientCards([$this->company], 100));
        $this->assertContains($semData, $ids, 'responsável sem data ainda precisa de triagem');
        $this->assertContains($semResp, $ids, 'data sem responsável ainda precisa de triagem');
        $this->assertNotContains($pronto, $ids);
    }

    public function testCardCriadoPelaEquipeNaoEntra(): void
    {
        $doTime = $this->card(['created_by' => $this->admin]);
        $this->assertNotContains($doTime, $this->ids($this->cards->getPendingClientCards(null, 100)));
    }

    public function testStatusEncerradoNaoEntra(): void
    {
        $ids = [];
        foreach (['completed', 'denied', 'archived'] as $st) $ids[] = $this->card(['status' => $st]);
        $res = $this->ids($this->cards->getPendingClientCards(null, 200));
        foreach ($ids as $id) $this->assertNotContains($id, $res);
    }

    public function testRespeitaOEscopoDeEmpresas(): void
    {
        $daA = $this->card(['company_id' => $this->company]);
        $daB = $this->card(['company_id' => $this->otherCompany]);
        $semEmpresa = $this->card(['company_id' => null]);

        $soA = $this->ids($this->cards->getPendingClientCards([$this->company], 200));
        $this->assertContains($daA, $soA);
        $this->assertNotContains($daB, $soA);
        $this->assertContains($semEmpresa, $soA, 'card sem empresa vale para todos');

        $nenhuma = $this->ids($this->cards->getPendingClientCards([0], 200));
        $this->assertNotContains($daA, $nenhuma);
        $this->assertContains($semEmpresa, $nenhuma);

        $todas = $this->ids($this->cards->getPendingClientCards(null, 200));
        $this->assertContains($daB, $todas);
    }

    public function testLimiteEOTotalSaoIndependentes(): void
    {
        for ($i = 0; $i < 3; $i++) $this->card();
        $res = $this->cards->getPendingClientCards([$this->company], 2);
        $this->assertCount(2, $res['cards']);
        $this->assertGreaterThanOrEqual(3, $res['total']);
    }

    // ---------- notificações ----------

    private function ticketByClient(int $clientId): int
    {
        $number = ((int) ($this->db->fetch("SELECT MAX(client_ticket_number) n FROM tickets WHERE client_id = ?", [$clientId])['n'] ?? 0)) + 1;
        $id = (int) (new Ticket())->create([
            'client_id' => $clientId, 'title' => 'Erro na nota ' . $this->u, 'description' => 'Descrição',
            'category' => 'suporte', 'priority' => 'high', 'status' => 'open', 'client_ticket_number' => $number,
        ]);
        $this->ticketIds[] = $id;
        return $id;
    }

    private function notificationsFor(int $userId, int $ticketId): array
    {
        return $this->db->fetchAll("SELECT * FROM notifications WHERE user_id = ? AND ticket_id = ?", [$userId, $ticketId]);
    }

    public function testClienteCriouCardAvisaDesenvolvedoresEAnalistas(): void
    {
        $ticketId = $this->ticketByClient($this->client);
        (new TicketNotificationService())->notifyNewTicket($ticketId);

        foreach ([$this->dev, $this->teamDev, $this->analyst] as $uid) {
            $n = $this->notificationsFor($uid, $ticketId);
            $this->assertCount(1, $n, 'equipe técnica recebe um aviso no sistema');
            $this->assertStringStartsWith('Cliente criou um card:', $n[0]['title']);
            $this->assertStringContainsString("Empresa A {$this->u}", $n[0]['message']);
        }
        // Admin continua recebendo o aviso "Nova demanda" de sempre, uma vez só.
        $adminNotifs = $this->notificationsFor($this->admin, $ticketId);
        $this->assertCount(1, $adminNotifs);
        $this->assertStringStartsWith('Nova demanda', $adminNotifs[0]['title']);
        // O cliente nunca é avisado.
        $this->assertCount(0, $this->notificationsFor($this->client, $ticketId));
    }

    public function testDemandaCriadaPelaEquipeNaoDisparaOAvisoDeCliente(): void
    {
        $ticketId = $this->ticketByClient($this->dev);
        (new TicketNotificationService())->notifyNewTicket($ticketId);

        $this->assertCount(0, $this->notificationsFor($this->analyst, $ticketId));
        $this->assertCount(0, $this->notificationsFor($this->teamDev, $ticketId));
    }

    public function testCanaisExternosFicamDesligadosEmTestes(): void
    {
        // PHPUnit roda com APP_ENV=testing: nenhum WhatsApp/e-mail de verdade sai daqui.
        $this->assertTrue(TicketNotificationService::externalAlertsDisabled());
    }

    public function testDestinatariosDoAviso(): void
    {
        $roles = array_column((new TicketNotificationService())->clientCardRecipients($this->company), 'role', 'id');
        foreach ([$this->dev, $this->analyst, $this->admin, $this->teamDev] as $uid) $this->assertArrayHasKey($uid, $roles);
        $this->assertArrayNotHasKey($this->client, $roles);
    }
}
