<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use AgendaMeeting;
use Database;

/**
 * Reuniões da Agenda no Planejamento: quem é responsável ou participante vê a
 * reunião no horário certo; cancelada e reunião de outras pessoas não aparecem.
 */
final class PlanningMeetingsTest extends TestCase
{
    private Database $db;
    private AgendaMeeting $agenda;
    private string $u;
    private int $lucas;
    private int $narciso;
    private int $outro;
    /** @var int[] */
    private array $meetingIds = [];

    private const DAY = '2032-06-15';

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->agenda = new AgendaMeeting();
        $this->u = uniqid();
        $this->lucas   = $this->user('Lucas', 'super_admin');
        $this->narciso = $this->user('Narciso', 'developer');
        $this->outro   = $this->user('Outro', 'analyst');
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->meetingIds as $id) {
            try { $this->db->delete('agenda_meeting_participants', 'meeting_id = ?', [$id]); } catch (\Throwable $e) {}
            try { $this->db->delete('agenda_meetings', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        foreach ([$this->lucas, $this->narciso, $this->outro] as $id) {
            try { $this->db->delete('users', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
    }

    private function user(string $name, string $role): int
    {
        return (int) $this->db->insert('users', [
            'name' => "{$name} {$this->u}", 'email' => strtolower($name) . "_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => $role, 'is_active' => 1,
        ]);
    }

    private function meeting(string $title, string $at, int $assigned, array $participants = [], array $over = []): int
    {
        $id = (int) $this->agenda->create(array_merge([
            'title' => $title, 'meeting_type' => 'operacional', 'assigned_to' => $assigned, 'created_by' => $assigned,
            'urgency' => 'media', 'status' => 'agendada', 'meeting_at' => $at, 'position' => 0,
        ], $over));
        $this->meetingIds[] = $id;
        if ($participants) $this->agenda->setParticipants($id, $participants);
        return $id;
    }

    private function titles(array $events): array
    {
        return array_column($events, 'title');
    }

    public function testParticipanteVeAReuniaoNoHorarioCerto(): void
    {
        $this->meeting('Alinhamento ' . $this->u, self::DAY . ' 14:00:00', $this->lucas, [$this->lucas, $this->narciso]);

        foreach ([$this->lucas, $this->narciso] as $uid) {
            $ev = $this->agenda->getForPlanning(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', [$uid]);
            $this->assertCount(1, $ev);
            $this->assertSame(self::DAY . ' 14:00:00', $ev[0]['meeting_at']);
            $this->assertSame(self::DAY . ' 15:00:00', $ev[0]['end_at']);
            $this->assertCount(2, $ev[0]['participants']);
        }
    }

    public function testQuemNaoParticipaNaoVe(): void
    {
        $this->meeting('Só dos dois ' . $this->u, self::DAY . ' 10:00:00', $this->lucas, [$this->narciso]);
        $this->assertSame([], $this->agenda->getForPlanning(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', [$this->outro]));
    }

    public function testResponsavelSemSerParticipanteTambemVe(): void
    {
        $this->meeting('Minha ' . $this->u, self::DAY . ' 09:00:00', $this->lucas);
        $ev = $this->agenda->getForPlanning(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', [$this->lucas]);
        $this->assertSame(['Minha ' . $this->u], $this->titles($ev));
    }

    public function testCanceladaEForaDoPeriodoNaoAparecem(): void
    {
        $this->meeting('Cancelada ' . $this->u, self::DAY . ' 11:00:00', $this->lucas, [], ['status' => 'cancelada']);
        $this->meeting('Outro dia ' . $this->u, '2032-06-16 11:00:00', $this->lucas);
        $this->assertSame([], $this->agenda->getForPlanning(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', [$this->lucas]));
    }

    public function testFiltroPorVariasPessoasEOrdemPorHorario(): void
    {
        $this->meeting('Tarde ' . $this->u, self::DAY . ' 16:00:00', $this->narciso);
        $this->meeting('Manhã ' . $this->u, self::DAY . ' 08:30:00', $this->lucas);
        $ev = $this->agenda->getForPlanning(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', [$this->lucas, $this->narciso]);
        $this->assertSame(['Manhã ' . $this->u, 'Tarde ' . $this->u], $this->titles($ev));
    }

    public function testListaVaziaDePessoasNaoTrazNada(): void
    {
        $this->meeting('Qualquer ' . $this->u, self::DAY . ' 08:30:00', $this->lucas);
        $this->assertSame([], $this->agenda->getForPlanning(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', []));
    }

    public function testSemFiltroTrazTodasAsReunioesDoPeriodo(): void
    {
        $this->meeting('Todas ' . $this->u, self::DAY . ' 08:30:00', $this->lucas);
        $ev = $this->agenda->getForPlanning(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', null);
        $this->assertContains('Todas ' . $this->u, $this->titles($ev));
    }
}
