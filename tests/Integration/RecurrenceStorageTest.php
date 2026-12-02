<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use PlanningCard;
use RecurrenceRules;
use SchemaInfo;
use GoogleUserCalendar;

/**
 * Migration 177: colunas de recorrência existem e gravam o grupo da série; a
 * tabela da conexão Google por usuário aceita um registro por usuário e o
 * status só mostra "configurado" com Client ID e Secret.
 */
final class RecurrenceStorageTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $user;
    /** @var int[] */
    private array $cardIds = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        $this->u = uniqid();
        $this->user = (int) $this->db->insert('users', [
            'name' => "U {$this->u}", 'email' => "u_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'developer',
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->cardIds as $id) { try { $this->db->delete('planning_cards', 'id = ?', [$id]); } catch (\Throwable $e) {} }
        try { $this->db->delete('user_google_accounts', 'user_id = ?', [$this->user]); } catch (\Throwable $e) {}
        try { $this->db->delete('users', 'id = ?', [$this->user]); } catch (\Throwable $e) {}
    }

    public function testColunasDeRecorrenciaExistem(): void
    {
        $this->assertTrue(SchemaInfo::hasColumn('planning_cards', 'recurrence_group'));
        $this->assertTrue(SchemaInfo::hasColumn('agenda_meetings', 'recurrence_group'));
    }

    public function testSerieDeCardsQuinzenaisFicaNoMesmoGrupoComDatasDeslocadas(): void
    {
        $cards = new PlanningCard();
        $dates = RecurrenceRules::occurrences('2032-07-01 09:00:00', ['unit' => 'week', 'interval' => 2, 'count' => 3, 'until' => null]);
        $group = RecurrenceRules::newGroup();
        foreach ($dates as $d) {
            $delta = RecurrenceRules::dayDelta($dates[0], $d);
            $this->cardIds[] = (int) $cards->create([
                'title' => "Série {$this->u}", 'created_by' => $this->user, 'priority' => 'medium', 'status' => 'open', 'position' => 0,
                'start_date' => RecurrenceRules::shift('2032-07-01T09:00', $delta),
                'due_date' => RecurrenceRules::shift('2032-07-03T18:00', $delta),
                'recurrence_group' => $group,
            ]);
        }

        $rows = $this->db->fetchAll("SELECT start_date, due_date FROM planning_cards WHERE recurrence_group = ? ORDER BY start_date", [$group]);
        $this->assertSame(['2032-07-01 09:00:00', '2032-07-15 09:00:00', '2032-07-29 09:00:00'], array_column($rows, 'start_date'));
        $this->assertSame(['2032-07-03 18:00:00', '2032-07-17 18:00:00', '2032-07-31 18:00:00'], array_column($rows, 'due_date'));
    }

    public function testUmaConexaoGooglePorUsuario(): void
    {
        $this->db->insert('user_google_accounts', ['user_id' => $this->user, 'refresh_token' => 'x']);
        $this->expectException(\PDOException::class);
        $this->db->insert('user_google_accounts', ['user_id' => $this->user, 'refresh_token' => 'y']);
    }

    public function testStatusSemConfiguracaoNaoMostraBotao(): void
    {
        $status = (new GoogleUserCalendar())->statusFor($this->user);
        // O banco de teste não tem Client ID/Secret: o botão não pode aparecer.
        if (!GoogleUserCalendar::oauthConfigured()) {
            $this->assertFalse($status['configured']);
            $this->assertFalse($status['connected']);
            $this->assertSame(['connected' => false, 'events' => []], (new GoogleUserCalendar())->eventsForUser($this->user, '2032-01-01 00:00:00', '2032-01-31 23:59:59'));
        } else {
            $this->assertTrue($status['configured']);
        }
    }
}
