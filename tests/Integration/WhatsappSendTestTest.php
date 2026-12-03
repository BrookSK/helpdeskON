<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use WhatsappSendTest;
use WhatsappSendTestRules;
use WhatsappSendTestRunner;

/**
 * Teste de envio do WhatsApp (migration 181): gravação, vencimento, reserva do
 * disparo, rodízio entre conexões, modo "todas", falhas e histórico. O envio é
 * simulado (nada sai de verdade).
 */
final class WhatsappSendTestTest extends TestCase
{
    private Database $db;
    private WhatsappSendTest $model;
    private string $u;
    /** @var int[] */
    private array $instances = [];
    /** @var int[] */
    private array $tests = [];
    /** @var array<int,array{instance:string,phone:string,text:string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->model = new WhatsappSendTest();
        if (!$this->model->isInstalled()) $this->markTestSkipped('Rode a migration 181.');
        $this->u = uniqid();
        $this->instances = [$this->instance('A'), $this->instance('B'), $this->instance('C')];
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->tests as $id) {
            try { $this->db->delete('whatsapp_send_test_logs', 'test_id = ?', [$id]); } catch (\Throwable $e) {}
            try { $this->db->delete('whatsapp_send_tests', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        foreach ($this->instances as $id) {
            try { $this->db->delete('whatsapp_instances', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
    }

    private function instance(string $label): int
    {
        return (int)$this->db->insert('whatsapp_instances', [
            'instance_name' => "wst_{$label}_{$this->u}",
            'display_name' => "Conexão {$label} {$this->u}",
            'api_url' => 'http://127.0.0.1:1', 'api_key' => 'x',
        ]);
    }

    private function makeTest(array $over = []): int
    {
        $data = $over + [
            'name' => 'T ' . $this->u, 'phone' => '5551999991234', 'message' => 'Msg {numero} {conexao}',
            'instance_ids' => implode(',', array_slice($this->instances, 0, 2)),
            'mode' => 'alternate', 'interval_minutes' => 15,
        ];
        $active = $data['is_active'] ?? 0;
        $id = $this->model->create($data);
        $this->tests[] = $id;
        if ($active) $this->model->update($id, ['is_active' => 1]);
        return $id;
    }

    /** Sender que anota o envio e devolve ok (ou o resultado fixo passado). */
    private function runner(?array $fixed = null, ?callable $custom = null): WhatsappSendTestRunner
    {
        return new WhatsappSendTestRunner($custom ?? function (array $inst, string $phone, string $text) use ($fixed) {
            $this->sent[] = ['instance' => $inst['instance_name'], 'phone' => $phone, 'text' => $text];
            return $fixed ?? ['ok' => true, 'error' => null];
        }, $this->model, 0);
    }

    private function row(int $id): array
    {
        return $this->model->findById($id);
    }

    public function testGravaELeOTeste(): void
    {
        $id = $this->makeTest();
        $t = $this->row($id);
        $this->assertSame('5551999991234', $t['phone']);
        $this->assertSame(15, (int)$t['interval_minutes']);
        $this->assertSame(0, (int)$t['is_active'], 'nasce desligado');
        $this->assertSame(0, (int)$t['sent_count']);
    }

    public function testListaAsConexoesCadastradas(): void
    {
        $ids = array_map(fn($i) => (int)$i['id'], $this->model->instances());
        foreach ($this->instances as $id) $this->assertContains($id, $ids);
    }

    public function testSoVenceTesteLigadoComHorarioPassado(): void
    {
        $now = new \DateTimeImmutable('2026-12-02 12:00:00');
        $off = $this->makeTest();
        $past = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 11:59:00']);
        $exact = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 12:00:00']);
        $future = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 12:00:01']);
        $nullRun = $this->makeTest(['is_active' => 1]);

        $due = array_map(fn($t) => (int)$t['id'], $this->model->due($now, 500));
        $this->assertContains($past, $due);
        $this->assertContains($exact, $due);
        $this->assertContains($nullRun, $due);
        $this->assertNotContains($off, $due, 'desligado nunca vence');
        $this->assertNotContains($future, $due);
    }

    public function testReservaDoDisparoValeParaUmaExecucaoSo(): void
    {
        $id = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 11:00:00']);
        $stale = $this->row($id);
        $this->assertTrue($this->model->claim($stale, '2026-12-02 12:15:00'));
        $this->assertFalse($this->model->claim($stale, '2026-12-02 12:15:00'), 'segunda execução com a mesma leitura não pode reservar');
        $this->assertSame('2026-12-02 12:15:00', $this->row($id)['next_run_at']);

        $nullId = $this->makeTest(['is_active' => 1]);
        $staleNull = $this->row($nullId);
        $this->assertTrue($this->model->claim($staleNull, '2026-12-02 12:15:00'));
        $this->assertFalse($this->model->claim($staleNull, '2026-12-02 12:30:00'));
    }

    public function testAlternaEntreAsConexoesACadaIntervalo(): void
    {
        $id = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 12:00:00']);
        [$a, $b] = $this->instances;
        $runner = $this->runner();

        $t0 = new \DateTimeImmutable('2026-12-02 12:00:00');
        $s = $runner->runDue($t0);
        $this->assertSame(1, $s['sent']);
        $this->assertSame('2026-12-02 12:15:00', $this->row($id)['next_run_at']);
        $this->assertSame($a, (int)$this->row($id)['last_instance_id']);

        $again = $runner->runDue($t0->modify('+5 minutes'));
        $this->assertSame(0, $again['sent'], 'antes de vencer não envia');

        $runner->runDue($t0->modify('+15 minutes'));
        $this->assertSame($b, (int)$this->row($id)['last_instance_id']);
        $runner->runDue($t0->modify('+30 minutes'));
        $this->assertSame($a, (int)$this->row($id)['last_instance_id'], 'volta à primeira');

        $this->assertCount(3, $this->sent);
        $this->assertSame("wst_A_{$this->u}", $this->sent[0]['instance']);
        $this->assertSame("wst_B_{$this->u}", $this->sent[1]['instance']);
        $this->assertSame("wst_A_{$this->u}", $this->sent[2]['instance']);
        $this->assertSame('5551999991234', $this->sent[0]['phone']);
        $this->assertSame("Msg 1 Conexão A {$this->u}", $this->sent[0]['text']);
        $this->assertSame("Msg 2 Conexão B {$this->u}", $this->sent[1]['text'], '{numero} conta os envios do teste');
        $t = $this->row($id);
        $this->assertSame(3, (int)$t['sent_count']);
        $this->assertSame(0, (int)$t['fail_count']);
    }

    public function testModoTodasEnviaPorCadaConexaoNoMesmoCiclo(): void
    {
        $id = $this->makeTest([
            'is_active' => 1, 'next_run_at' => '2026-12-02 12:00:00', 'mode' => 'all',
            'instance_ids' => implode(',', $this->instances),
        ]);
        $s = $this->runner()->runDue(new \DateTimeImmutable('2026-12-02 12:00:00'));
        $this->assertSame(3, $s['sent']);
        $this->assertSame(['A', 'B', 'C'], array_map(fn($x) => substr($x['instance'], 4, 1), $this->sent));
        $this->assertSame(3, (int)$this->row($id)['sent_count']);
        $this->assertCount(3, $this->model->logs($id));
    }

    public function testFalhaFicaNoHistoricoComOMotivoEContaComoFalha(): void
    {
        $id = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 12:00:00']);
        $s = $this->runner(['ok' => false, 'error' => 'HTTP 400 Connection Closed'])->runDue(new \DateTimeImmutable('2026-12-02 12:00:00'));
        $this->assertSame(['sent' => 0, 'failed' => 1], ['sent' => $s['sent'], 'failed' => $s['failed']]);
        $t = $this->row($id);
        $this->assertSame(1, (int)$t['fail_count']);
        $this->assertSame(0, (int)$t['sent_count']);
        $log = $this->model->logs($id)[0];
        $this->assertSame(0, (int)$log['ok']);
        $this->assertSame('HTTP 400 Connection Closed', $log['error']);
        $this->assertSame('cron', $log['source']);
        $this->assertSame('2026-12-02 12:15:00', $t['next_run_at'], 'falha não trava o ciclo');
    }

    public function testExcecaoNoEnvioNaoDerrubaOCron(): void
    {
        $id = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 12:00:00']);
        $r = $this->runner(null, function () { throw new \RuntimeException('rede caiu'); })
            ->runDue(new \DateTimeImmutable('2026-12-02 12:00:00'));
        $this->assertSame(1, $r['failed']);
        $this->assertStringContainsString('rede caiu', $this->model->logs($id)[0]['error']);
    }

    public function testConexaoRemovidaViraFalhaSemTravar(): void
    {
        $gone = $this->instance('X');
        $id = $this->makeTest([
            'is_active' => 1, 'next_run_at' => '2026-12-02 12:00:00', 'instance_ids' => (string)$gone, 'mode' => 'all',
        ]);
        $this->db->delete('whatsapp_instances', 'id = ?', [$gone]);
        $r = $this->runner()->runDue(new \DateTimeImmutable('2026-12-02 12:00:00'));
        $this->assertSame(1, $r['failed']);
        $this->assertSame([], $this->sent, 'nada foi enviado');
        $this->assertSame('Conexão não existe mais.', $this->model->logs($id)[0]['error']);
    }

    public function testTesteDesligadoNaoEnvia(): void
    {
        $this->makeTest(['next_run_at' => '2026-12-02 11:00:00']);
        $r = $this->runner()->runDue(new \DateTimeImmutable('2026-12-02 12:00:00'), 500);
        $this->assertSame([], array_filter($this->sent, fn($s) => str_contains($s['text'], 'Msg ')));
    }

    public function testEnviarAgoraSegueORodizioMasNaoMudaOProximoHorario(): void
    {
        $id = $this->makeTest(['is_active' => 1, 'next_run_at' => '2026-12-02 18:00:00']);
        $runner = $this->runner();
        $r = $runner->runNow($id, new \DateTimeImmutable('2026-12-02 12:00:00'));
        $this->assertSame(1, $r['sent']);
        $t = $this->row($id);
        $this->assertSame('2026-12-02 18:00:00', $t['next_run_at']);
        $this->assertSame($this->instances[0], (int)$t['last_instance_id']);
        $runner->runNow($id, new \DateTimeImmutable('2026-12-02 12:01:00'));
        $this->assertSame($this->instances[1], (int)$this->row($id)['last_instance_id']);
        $this->assertSame('manual', $this->model->logs($id)[0]['source']);
        $this->assertSame(['sent' => 0, 'failed' => 0, 'results' => []], $runner->runNow(999999999));
    }

    public function testLigarMarcaOProximoEnvioParaAgoraEDesligarLimpa(): void
    {
        $id = $this->makeTest();
        $now = new \DateTimeImmutable('2026-12-02 12:00:00');
        $this->model->setActive($id, true, $now);
        $t = $this->row($id);
        $this->assertSame(1, (int)$t['is_active']);
        $this->assertSame('2026-12-02 12:00:00', $t['next_run_at']);
        $this->model->setActive($id, false, $now);
        $t = $this->row($id);
        $this->assertSame(0, (int)$t['is_active']);
        $this->assertNull($t['next_run_at']);
    }

    public function testHistoricoGuardaSoOsMaisRecentes(): void
    {
        $id = $this->makeTest();
        $now = new \DateTimeImmutable('2026-12-02 12:00:00');
        $total = WhatsappSendTest::LOG_KEEP + 5;
        for ($i = 1; $i <= $total; $i++) {
            $this->model->recordSend($id, $this->instances[0], 'A', '5551999991234', "m{$i}", true, null, 'cron', $now);
        }
        $n = (int)$this->db->fetch("SELECT COUNT(*) AS n FROM whatsapp_send_test_logs WHERE test_id = ?", [$id])['n'];
        $this->assertSame(WhatsappSendTest::LOG_KEEP, $n);
        $this->assertSame("m{$total}", $this->model->logs($id, 1)[0]['message'], 'o mais recente fica');
        $this->assertSame($total, (int)$this->row($id)['sent_count'], 'contador não perde os apagados');
    }

    public function testExcluirApagaOHistorico(): void
    {
        $id = $this->makeTest();
        $this->model->recordSend($id, $this->instances[0], 'A', '5551999991234', 'x', true, null, 'cron', new \DateTimeImmutable());
        $this->model->delete($id);
        $this->assertNull($this->model->findById($id));
        $this->assertSame([], $this->model->logs($id));
    }

    public function testEnvioRealFicaBloqueadoNoAmbienteDeTeste(): void
    {
        $r = WhatsappSendTestRunner::sendViaEvolution(['api_url' => 'http://127.0.0.1:1', 'api_key' => 'x', 'instance_name' => 'x'], '5551999991234', 'oi');
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('Ambiente de teste', $r['error']);
    }

    public function testRegraDoFormularioGravaOQueOModelLe(): void
    {
        $valid = array_map(fn($i) => (int)$i['id'], $this->model->instances());
        $v = WhatsappSendTestRules::validate([
            'name' => '', 'phone' => '+55 51 99999-1234', 'message' => '', 'mode' => 'all',
            'instance_ids' => array_map('strval', $this->instances), 'interval_minutes' => '10',
        ], $valid);
        $this->assertTrue($v['ok'], (string)$v['error']);
        $id = $this->model->create($v['data']);
        $this->tests[] = $id;
        $t = $this->row($id);
        $this->assertSame(implode(',', $this->instances), $t['instance_ids']);
        $this->assertSame('all', $t['mode']);
        $this->assertSame(10, (int)$t['interval_minutes']);
    }
}
