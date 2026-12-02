<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use Unavailability;
use UnavailabilityRules;

/**
 * Indisponibilidade por pessoa: gravação, consulta por período/pessoa, ordem,
 * exclusão e mural, contra o banco de teste.
 */
final class UnavailabilityTest extends TestCase
{
    private Database $db;
    private Unavailability $model;
    private string $u;
    private int $lucas;
    private int $isaac;
    /** @var int[] */
    private array $ids = [];

    private const DAY = '2032-06-15';

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->model = new Unavailability();
        $this->u = uniqid();
        $this->lucas = $this->user('Lucas', 'super_admin');
        $this->isaac = $this->user('Isaac', 'analyst');
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->ids as $id) {
            try { $this->db->delete('user_unavailabilities', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        foreach ([$this->lucas, $this->isaac] as $id) {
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

    /** Cria pelo mesmo caminho do controller: formulário -> regra -> model. */
    private function create(int $userId, array $form): int
    {
        $parsed = UnavailabilityRules::parse($form);
        $this->assertNull($parsed['error'], (string) $parsed['error']);
        $id = (int) $this->model->create($parsed['data'] + ['user_id' => $userId, 'created_by' => $userId]);
        $this->ids[] = $id;
        return $id;
    }

    public function testGravaEDevolveComONomeDaPessoa(): void
    {
        $id = $this->create($this->lucas, [
            'start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '20:00', 'reason' => 'Compromisso pessoal',
        ]);

        $row = $this->model->findById($id);
        $this->assertSame("Lucas {$this->u}", $row['user_name']);
        $this->assertSame(self::DAY . ' 16:30:00', $row['start_at']);
        $this->assertSame(self::DAY . ' 20:00:00', $row['end_at']);
        $this->assertSame(0, (int) $row['all_day']);
        $this->assertSame('Compromisso pessoal', $row['reason']);
        $this->assertSame($this->lucas, (int) $row['created_by']);
    }

    public function testDiaInteiroOcupaOsDiasTodos(): void
    {
        $id = $this->create($this->isaac, ['start_date' => self::DAY, 'end_date' => '2032-06-17', 'all_day' => '1', 'reason' => 'Férias']);
        $row = $this->model->findById($id);
        $this->assertSame(1, (int) $row['all_day']);
        $this->assertSame(self::DAY . ' 00:00:00', $row['start_at']);
        $this->assertSame('2032-06-17 23:59:59', $row['end_at']);

        // Aparece em qualquer dia do meio.
        $mid = $this->model->getForRange('2032-06-16 00:00:00', '2032-06-16 23:59:59', [$this->isaac]);
        $this->assertSame([$id], array_map(fn($r) => (int) $r['id'], $mid));
    }

    public function testConsultaPorPeriodoTrazOQueTocaAFaixaEIgnoraOResto(): void
    {
        $dentro = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']);
        $this->create($this->lucas, ['start_date' => '2032-06-16', 'start_time' => '10:00', 'end_time' => '11:00']);   // outro dia
        // Começa na véspera e termina dentro do dia: toca a faixa.
        $viraDia = $this->create($this->lucas, [
            'start_date' => '2032-06-14', 'start_time' => '22:00', 'end_date' => self::DAY, 'end_time' => '02:00',
        ]);

        $rows = $this->model->getForRange(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59');
        $mine = array_values(array_filter($rows, fn($r) => in_array((int) $r['id'], $this->ids, true)));
        $this->assertSame([$viraDia, $dentro], array_map(fn($r) => (int) $r['id'], $mine), 'ordenado por início');
    }

    public function testFiltroPorPessoa(): void
    {
        $l = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']);
        $i = $this->create($this->isaac, ['start_date' => self::DAY, 'start_time' => '12:00', 'end_time' => '13:00']);
        $from = self::DAY . ' 00:00:00';
        $to = self::DAY . ' 23:59:59';

        $this->assertSame([$l], array_map(fn($r) => (int) $r['id'], $this->model->getForRange($from, $to, [$this->lucas])));
        $both = array_map(fn($r) => (int) $r['id'], $this->model->getForRange($from, $to, [$this->lucas, $this->isaac]));
        $this->assertSame([$l, $i], $both);
        $this->assertSame([], $this->model->getForRange($from, $to, []), 'lista vazia = ninguém');
    }

    public function testFimExatoNoInicioDaFaixaNaoConta(): void
    {
        // Termina às 10:00; a faixa começa às 10:00:01: não toca.
        $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '09:00', 'end_time' => '10:00']);
        $this->assertSame([], $this->model->getForRange(self::DAY . ' 10:00:01', self::DAY . ' 11:00:00', [$this->lucas]));
    }

    public function testProximasIgnoraOQueJaTerminouEFiltraPorPessoa(): void
    {
        $this->create($this->lucas, ['start_date' => '2032-06-10', 'start_time' => '10:00', 'end_time' => '11:00']);   // passado
        $futuro = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']);
        $outro = $this->create($this->isaac, ['start_date' => self::DAY, 'start_time' => '12:00', 'end_time' => '13:00']);

        $now = '2032-06-12 08:00:00';
        $mine = array_map(fn($r) => (int) $r['id'], $this->model->getUpcoming($now, $this->lucas));
        $this->assertSame([$futuro], $mine);

        $all = array_map(fn($r) => (int) $r['id'], $this->model->getUpcoming($now));
        $this->assertContains($futuro, $all);
        $this->assertContains($outro, $all);
    }

    public function testEditarAlteraOMesmoRegistroSemCriarOutro(): void
    {
        $id = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '20:00', 'reason' => 'Compromisso pessoal']);
        $outro = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '08:00', 'end_time' => '09:00', 'reason' => 'Não mexer']);

        // Mesmo caminho do controller: formulário -> regra -> model.
        $parsed = UnavailabilityRules::parse([
            'start_date' => self::DAY, 'start_time' => '17:00', 'end_date' => '2032-06-16', 'end_time' => '09:00', 'reason' => 'Remarcado',
        ]);
        $this->assertNull($parsed['error']);
        $this->model->update($id, $parsed['data'] + ['user_id' => $this->lucas]);

        $row = $this->model->findById($id);
        $this->assertSame(self::DAY . ' 17:00:00', $row['start_at']);
        $this->assertSame('2032-06-16 09:00:00', $row['end_at']);
        $this->assertSame('Remarcado', $row['reason']);
        $this->assertSame(0, (int) $row['all_day']);
        $this->assertSame($this->lucas, (int) $row['user_id']);

        // O outro registro continua intacto e não surgiu registro novo.
        $this->assertSame('Não mexer', $this->model->findById($outro)['reason']);
        $mine = $this->model->getForRange(self::DAY . ' 00:00:00', '2032-06-16 23:59:59', [$this->lucas]);
        $this->assertCount(2, $mine);
    }

    public function testEditarParaDiaInteiroELimparOMotivo(): void
    {
        $id = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00', 'reason' => 'Médico']);

        $parsed = UnavailabilityRules::parse(['start_date' => self::DAY, 'all_day' => '1', 'reason' => '']);
        $this->model->update($id, $parsed['data'] + ['user_id' => $this->lucas]);

        $row = $this->model->findById($id);
        $this->assertSame(1, (int) $row['all_day']);
        $this->assertSame(self::DAY . ' 00:00:00', $row['start_at']);
        $this->assertSame(self::DAY . ' 23:59:59', $row['end_at']);
        $this->assertNull($row['reason']);
    }

    public function testEditarPodeTrocarAPessoaDona(): void
    {
        $id = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']);
        $parsed = UnavailabilityRules::parse(['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']);
        $this->model->update($id, $parsed['data'] + ['user_id' => $this->isaac]);

        $this->assertSame($this->isaac, (int) $this->model->findById($id)['user_id']);
        $this->assertSame([], $this->model->getForRange(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', [$this->lucas]));
    }

    // ---- repetição ----

    /** Terça 15/06/2032 (DAY) a segunda a sexta, das 16:30 às 17:30. */
    private function fisio(array $over = []): int
    {
        return $this->create($this->lucas, array_merge([
            'start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '17:30',
            'repeat' => 'weekdays', 'reason' => 'Fisioterapia',
        ], $over));
    }

    private function occDays(array $rows, string $from, string $to): array
    {
        $days = [];
        foreach ($rows as $r) {
            foreach (UnavailabilityRules::occurrences($r, $from, $to) as $o) $days[] = substr($o['start_at'], 0, 10);
        }
        return $days;
    }

    public function testBancoSuportaRepeticao(): void
    {
        $this->assertTrue($this->model->supportsRepeat());
    }

    public function testRepeticaoGravaOsDiasEADataFinal(): void
    {
        $id = $this->fisio(['repeat_until' => '2032-06-30']);
        $row = $this->model->findById($id);
        $this->assertSame('1,2,3,4,5', $row['repeat_days']);
        $this->assertSame('2032-06-30', $row['repeat_until']);
        $this->assertTrue(UnavailabilityRules::isRecurring($row));
        // Sem repetição os campos ficam nulos.
        $simple = $this->model->findById($this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']));
        $this->assertNull($simple['repeat_days']);
        $this->assertNull($simple['repeat_until']);
    }

    public function testRepeticaoAparecePeriodosFuturosEExpandeSoOsDiasUteis(): void
    {
        $id = $this->fisio();
        // Semana de 20/06/2032 (domingo) a 26/06/2032 (sábado): bem depois do primeiro dia.
        $rows = $this->model->getForRange('2032-06-20 00:00:00', '2032-06-26 23:59:59', [$this->lucas]);
        $this->assertSame([$id], array_map(fn($r) => (int) $r['id'], $rows));
        $this->assertSame(
            ['2032-06-21', '2032-06-22', '2032-06-23', '2032-06-24', '2032-06-25'],
            $this->occDays($rows, '2032-06-20 00:00:00', '2032-06-26 23:59:59'),
            'segunda a sexta, sem domingo (20) nem sábado (26)'
        );
    }

    public function testRepeticaoNaoApareceAntesDoInicioNemDepoisDaDataFinal(): void
    {
        $id = $this->fisio(['repeat_until' => '2032-06-18']);   // terça 15 a sexta 18
        $before = $this->model->getForRange('2032-06-01 00:00:00', '2032-06-14 23:59:59', [$this->lucas]);
        $this->assertSame([], $before);
        $after = $this->model->getForRange('2032-06-19 00:00:00', '2032-06-30 23:59:59', [$this->lucas]);
        $this->assertSame([], $after, 'repetição já terminou');
        $during = $this->model->getForRange('2032-06-14 00:00:00', '2032-06-30 23:59:59', [$this->lucas]);
        $this->assertSame([$id], array_map(fn($r) => (int) $r['id'], $during));
        $this->assertSame(['2032-06-15', '2032-06-16', '2032-06-17', '2032-06-18'], $this->occDays($during, '2032-06-14 00:00:00', '2032-06-30 23:59:59'));
    }

    public function testProximasInclueRepeticaoQueContinuaEExcluiOQueJaAcabou(): void
    {
        $semFim = $this->fisio();
        $acabou = $this->fisio(['repeat_until' => '2032-06-18', 'reason' => 'Acabou']);

        // Em 20/06 o primeiro dia (15/06) já passou: a repetição sem fim continua na lista; a que acabou em 18/06, não.
        $ids = array_map(fn($r) => (int) $r['id'], $this->model->getUpcoming('2032-06-20 08:00:00', $this->lucas));
        $this->assertContains($semFim, $ids);
        $this->assertNotContains($acabou, $ids);
        // No último dia da repetição ela ainda está na lista.
        $ids = array_map(fn($r) => (int) $r['id'], $this->model->getUpcoming('2032-06-18 20:00:00', $this->lucas));
        $this->assertContains($acabou, $ids);
    }

    public function testEditarDaRepeticaoParaUmaVezSoLimpaOsCampos(): void
    {
        $id = $this->fisio(['repeat_until' => '2032-06-30']);
        $parsed = UnavailabilityRules::parse(['start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '17:30', 'reason' => 'Só hoje']);
        $this->model->update($id, $parsed['data'] + ['user_id' => $this->lucas]);

        $row = $this->model->findById($id);
        $this->assertNull($row['repeat_days']);
        $this->assertNull($row['repeat_until']);
        $this->assertSame([], $this->model->getForRange('2032-06-22 00:00:00', '2032-06-26 23:59:59', [$this->lucas]), 'não repete mais');
    }

    public function testEditarUmaVezSoParaRepeticaoENaoApagaOutrasPessoas(): void
    {
        $id = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '17:30']);
        $outro = $this->create($this->isaac, ['start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '17:30', 'repeat' => 'daily']);
        $parsed = UnavailabilityRules::parse(['start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '17:30', 'repeat' => 'custom', 'repeat_days' => ['2', '4']]);
        $this->model->update($id, $parsed['data'] + ['user_id' => $this->lucas]);

        $this->assertSame('2,4', $this->model->findById($id)['repeat_days']);
        $this->assertSame('1,2,3,4,5,6,7', $this->model->findById($outro)['repeat_days']);
    }

    public function testMuralComRepeticaoDeDadosReais(): void
    {
        $this->fisio();
        // Sexta 18/06/2032 às 18:00: a de hoje acabou; a próxima é a segunda 21/06.
        $now = '2032-06-18 18:00:00';
        $rows = $this->model->getForRange($now, '2032-06-24 23:59:59', [$this->lucas]);
        $items = UnavailabilityRules::boardItems($rows, $now);
        $this->assertCount(1, $items);
        $this->assertSame('seg 21/06', $items[0]['day_label']);
        $this->assertSame('16:30–17:30', $items[0]['range_label']);
        $this->assertSame('seg a sex', $items[0]['repeat_label']);
    }

    public function testExcluirRemoveSoOAlvo(): void
    {
        $a = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']);
        $b = $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '14:00', 'end_time' => '15:00']);

        $this->model->delete($a);
        $this->assertFalse($this->model->findById($a));
        $this->assertNotFalse($this->model->findById($b));
    }

    public function testApagarAPessoaApagaAsIndisponibilidades(): void
    {
        $id = $this->create($this->isaac, ['start_date' => self::DAY, 'start_time' => '10:00', 'end_time' => '11:00']);
        $this->db->delete('users', 'id = ?', [$this->isaac]);
        $this->assertFalse($this->model->findById($id), 'ON DELETE CASCADE');
    }

    public function testMuralMontadoComDadosReais(): void
    {
        $this->create($this->lucas, ['start_date' => self::DAY, 'start_time' => '16:30', 'end_time' => '20:00', 'reason' => 'Médico']);

        $now = self::DAY . ' 17:00:00';
        $rows = $this->model->getForRange($now, self::DAY . ' 23:59:59', [$this->lucas]);
        $items = UnavailabilityRules::boardItems($rows, $now);

        $this->assertCount(1, $items);
        $this->assertTrue($items[0]['is_now']);
        $this->assertSame("Lucas {$this->u}", $items[0]['user_name']);
        $this->assertSame('16:30–20:00', $items[0]['range_label']);
        $this->assertSame('Médico', $items[0]['reason']);
    }
}
