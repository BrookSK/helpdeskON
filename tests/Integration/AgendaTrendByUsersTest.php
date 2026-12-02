<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use AgendaMeeting;
use Database;

/**
 * Dashboard Comercial: a série mensal de reuniões pode ser restrita a um grupo
 * de pessoas (a equipe comercial), em vez de somar todo mundo que tem reunião.
 */
final class AgendaTrendByUsersTest extends TestCase
{
    private Database $db;
    private AgendaMeeting $agenda;
    private int $a;
    private int $b;
    /** @var int[] */
    private array $meetingIds = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->agenda = new AgendaMeeting();
        $u = uniqid();
        $this->a = (int) $this->db->insert('users', ['name' => "A {$u}", 'email' => "a_{$u}@example.test", 'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'comercial']);
        $this->b = (int) $this->db->insert('users', ['name' => "B {$u}", 'email' => "b_{$u}@example.test", 'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'super_admin']);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->meetingIds as $id) { try { $this->db->delete('agenda_meetings', 'id = ?', [$id]); } catch (\Throwable $e) {} }
        foreach ([$this->a, $this->b] as $id) { try { $this->db->delete('users', 'id = ?', [$id]); } catch (\Throwable $e) {} }
    }

    private function meeting(int $assigned, string $status, string $createdAt): void
    {
        $this->meetingIds[] = (int) $this->agenda->create([
            'title' => 'R', 'meeting_type' => 'comercial', 'assigned_to' => $assigned, 'created_by' => $assigned,
            'urgency' => 'media', 'status' => $status, 'position' => 0, 'created_at' => $createdAt,
        ]);
    }

    public function testSerieSoSomaAsPessoasInformadas(): void
    {
        $this->meeting($this->a, 'realizada', '2033-03-10 10:00:00');
        $this->meeting($this->b, 'realizada', '2033-03-11 10:00:00');
        $this->meeting($this->b, 'realizada', '2033-03-12 10:00:00');

        $soA = $this->agenda->getMonthlyTrend(1, null, '2033-03-31', [$this->a]);
        $this->assertSame(1, $soA[0]['realizada']);

        $ambos = $this->agenda->getMonthlyTrend(1, null, '2033-03-31', [$this->a, $this->b]);
        $this->assertSame(3, $ambos[0]['realizada']);
    }

    public function testListaVaziaZeraASerieEPessoaUnicaTemPrioridade(): void
    {
        $this->meeting($this->a, 'agendada', '2033-04-10 10:00:00');

        $vazia = $this->agenda->getMonthlyTrend(1, null, '2033-04-30', []);
        $this->assertSame(0, $vazia[0]['agendada']);

        $unica = $this->agenda->getMonthlyTrend(1, $this->a, '2033-04-30', [$this->b]);
        $this->assertSame(1, $unica[0]['agendada'], 'o filtro de uma pessoa vale sobre a lista');
    }
}
