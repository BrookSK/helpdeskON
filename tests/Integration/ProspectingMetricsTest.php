<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use ProspectingMetrics;

/**
 * Dashboard Comercial → números de leads na mesma fonte das telas Prospecção
 * automática (captados), Sequências (inscritos) e Dashboard CRM (adicionados).
 * Usa dias de 2032 para não misturar com outros dados.
 */
final class ProspectingMetricsTest extends TestCase
{
    private Database $db;
    private ProspectingMetrics $m;
    private string $u;
    private int $evelyn;
    private int $bruno;
    private int $seqA;
    private int $seqB;
    private int $campaign;
    /** @var int[] */
    private array $contacts = [];

    private const D1 = '2032-07-10';
    private const D2 = '2032-07-11';

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->m = new ProspectingMetrics();
        $this->u = uniqid();
        $this->evelyn = $this->user('Evelyn');
        $this->bruno = $this->user('Bruno');
        $this->seqA = (int) $this->db->insert('email_sequences', ['name' => "SeqA {$this->u}", 'graph' => '{}', 'is_active' => 0]);
        $this->seqB = (int) $this->db->insert('email_sequences', ['name' => "SeqB {$this->u}", 'graph' => '{}', 'is_active' => 0]);
        $this->campaign = (int) $this->db->insert('apollo_campaigns', [
            'name' => "Camp {$this->u}", 'is_active' => 0, 'sequence_id' => $this->seqA, 'assigned_to' => $this->bruno,
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->contacts as $c) {
            foreach (['apollo_prospecting_log', 'lead_timeline', 'sequence_participants'] as $t) {
                try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$c]); } catch (\Throwable $e) {}
            }
            $this->db->delete('whatsapp_contacts', 'id = ?', [$c]);
        }
        $this->db->delete('apollo_campaigns', 'id = ?', [$this->campaign]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seqA]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seqB]);
        foreach ([$this->evelyn, $this->bruno] as $id) {
            try { $this->db->delete('users', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
    }

    private function user(string $name): int
    {
        return (int) $this->db->insert('users', [
            'name' => "{$name} {$this->u}", 'email' => strtolower($name) . "_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'comercial',
        ]);
    }

    private function lead(?int $owner): int
    {
        $id = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => 'pm_' . uniqid() . '@s.whatsapp.net', 'contact_name' => 'Lead ' . uniqid(), 'assigned_to' => $owner,
        ]);
        $this->contacts[] = $id;
        return $id;
    }

    private function enroll(int $contactId, int $seq, string $day): void
    {
        $this->db->insert('sequence_participants', [
            'sequence_id' => $seq, 'contact_id' => $contactId, 'status' => 'active', 'created_at' => $day . ' 09:00:00',
        ]);
    }

    private function captured(int $contactId, string $day): void
    {
        $this->db->insert('apollo_prospecting_log', [
            'campaign_id' => $this->campaign, 'contact_id' => $contactId, 'action' => 'enrolled', 'created_at' => $day . ' 08:00:00',
        ]);
    }

    public function testCaptadosContaLeadsDistintosQueEstaoEmSequencia(): void
    {
        $a = $this->lead($this->evelyn);
        $this->captured($a, self::D1);
        $this->captured($a, self::D1); // reinscrição no log não conta de novo
        $this->enroll($a, $this->seqA, self::D1);

        $semSeq = $this->lead($this->evelyn);
        $this->captured($semSeq, self::D1); // recusado: não entrou em sequência

        $out = $this->m->leadsCaptured(self::D1, self::D1);
        $this->assertSame(1, $out[$this->evelyn] ?? null);
    }

    public function testCaptadoSemDonoVaiParaOResponsavelDaCampanha(): void
    {
        $a = $this->lead(null);
        $this->captured($a, self::D1);
        $this->enroll($a, $this->seqA, self::D1);

        $out = $this->m->leadsCaptured(self::D1, self::D1);
        $this->assertSame(1, $out[$this->bruno] ?? null);
    }

    public function testCaptadosBateComOTotalDaCampanhaNaTelaDeProspeccao(): void
    {
        foreach ([$this->evelyn, $this->evelyn, null] as $owner) {
            $c = $this->lead($owner);
            $this->captured($c, self::D1);
            $this->enroll($c, $this->seqA, self::D1);
        }
        // Mesma consulta do "Campanha: N no total" (CrmController::prospecting).
        $screen = (int) $this->db->fetch(
            "SELECT COUNT(DISTINCT l.contact_id) n FROM apollo_prospecting_log l
             WHERE l.campaign_id = ? AND l.action='enrolled'
               AND EXISTS (SELECT 1 FROM sequence_participants sp WHERE sp.contact_id = l.contact_id)",
            [$this->campaign]
        )['n'];
        $this->assertSame(3, $screen);
        $out = $this->m->leadsCaptured(self::D1, self::D1);
        $this->assertSame($screen, array_sum($out));
        $this->assertSame([2, 1], [$out[$this->evelyn] ?? 0, $out[$this->bruno] ?? 0]);
    }

    public function testInscricoesBatemComOsCartoesDaTelaSequencias(): void
    {
        $a = $this->lead($this->evelyn);
        $this->enroll($a, $this->seqA, self::D1);
        $this->enroll($a, $this->seqB, self::D2); // mesmo lead em 2 sequências = 2 inscrições
        $b = $this->lead(null);
        $this->enroll($b, $this->seqB, self::D2);

        $out = $this->m->seqEnrollments(self::D1, self::D2);
        $this->assertSame(2, $out[$this->evelyn] ?? null);
        $this->assertSame(1, $out[0] ?? null, 'sem responsável');

        // Tela Sequências: "N leads" de cada cartão (EmailSequence::all → total_participants).
        $cards = 0;
        foreach ((new \EmailSequence())->all() as $s) {
            if (in_array((int) $s['id'], [$this->seqA, $this->seqB], true)) $cards += (int) $s['total_participants'];
        }
        $this->assertSame($cards, ($out[$this->evelyn] ?? 0) + ($out[0] ?? 0));

        $this->assertSame(1, $this->m->seqEnrollments(self::D1, self::D1)[$this->evelyn] ?? null, 'respeita o período');
        $this->assertSame([$this->evelyn], array_keys($this->m->seqEnrollments(self::D1, self::D2, $this->evelyn)));
    }

    public function testLeadsAdicionadosBatemComODashboardCrm(): void
    {
        $a = $this->lead($this->evelyn);
        $b = $this->lead(null);
        foreach ([[$a, self::D1], [$a, self::D1], [$b, self::D2]] as [$c, $d]) {
            $this->db->insert('lead_timeline', ['contact_id' => $c, 'event_type' => 'created', 'description' => 'Lead criado', 'created_at' => $d . ' 08:00:00']);
        }
        $out = $this->m->leadsNew(self::D1, self::D2);
        $this->assertSame(1, $out[$this->evelyn] ?? null, 'mesmo lead 2x no mesmo dia conta 1, como no CRM');
        $this->assertSame(1, $out[0] ?? null);

        $crm = (new \EmailReport())->build(self::D1, self::D2);
        $this->assertSame($crm['totals']['leads_new'], array_sum($out));
        $this->assertSame($crm['totals']['seq_started'], array_sum($this->m->seqEnrollments(self::D1, self::D2)));
    }
}
