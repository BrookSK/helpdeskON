<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use EmailSendRetryRules;
use SchemaInfo;
use SequenceEngine;

/** Dublê do envio: devolve o resultado programado e anota cada tentativa (não usa SMTP). */
final class FakeEmailSender
{
    /** @var array<int,array> */
    public array $calls = [];
    /** @var callable(array):array */
    public $reply;

    public function __construct(callable $reply) { $this->reply = $reply; }

    public function send(array $params): array
    {
        $this->calls[] = $params;
        return ($this->reply)($params);
    }
}

/**
 * Integração (helpdesk_on_test): e-mail de sequência que não sai (ex.: limite de envio do
 * servidor) não pode ser perdido nem pulado. O lead fica no mesmo e-mail, o reenvio vai na
 * frente dos envios novos da conta e a sequência segue na ordem certa depois que sair.
 */
final class SequenceEmailRetryTest extends TestCase
{
    private const LIMIT = 'Erro no envio: 554 5.7.0 Your message could not be sent. The limit on the number of allowed outgoing messages was exceeded. Try again later.';

    /** E-mail 1 → espera 2 dias → e-mail 2 → fim. */
    private const GRAPH = ['start' => 's1', 'nodes' => [
        ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'Email 1', 'body' => 'Primeiro'], 'next' => 'w1'],
        ['id' => 'w1', 'type' => 'wait', 'data' => ['amount' => 2, 'unit' => 'days'], 'next' => 's2'],
        ['id' => 's2', 'type' => 'send', 'data' => ['subject' => 'Email 2', 'body' => 'Segundo'], 'next' => 'e1'],
        ['id' => 'e1', 'type' => 'end'],
    ]];

    private Database $db;
    private string $u;
    private int $accountId;
    private int $seq;
    /** @var int[] */
    private array $contacts = [];
    /** @var int[] */
    private array $seqs = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        $this->u = uniqid();
        $this->accountId = (int) $this->db->insert('email_accounts', [
            'email' => "retry_{$this->u}@example.test", 'display_name' => 'Conta Retry',
            'smtp_host' => 'smtp.example.test', 'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1,
        ]);
        $this->seq = $this->newSeq(self::GRAPH);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->contacts as $c) {
            foreach (['prospecting_message_log', 'prospecting_lead_outcome', 'lead_timeline'] as $t) {
                try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$c]); } catch (\Throwable $e) {}
            }
        }
        foreach ($this->seqs as $s) {
            $this->db->query("DELETE FROM sequence_executions WHERE participant_id IN (SELECT id FROM sequence_participants WHERE sequence_id = ?)", [$s]);
            $this->db->query("DELETE FROM sequence_participants WHERE sequence_id = ?", [$s]);
            $this->db->delete('email_sequences', 'id = ?', [$s]);
        }
        foreach ($this->contacts as $c) $this->db->delete('whatsapp_contacts', 'id = ?', [$c]);
        $this->db->delete('email_accounts', 'id = ?', [$this->accountId]);
    }

    private function newSeq(array $graph): int
    {
        $id = (int) $this->db->insert('email_sequences', [
            'name' => "Seq Retry {$this->u} " . count($this->seqs), 'graph' => json_encode($graph), 'is_active' => 1,
            'channel_type' => 'email', 'email_account_id' => $this->accountId, 'daily_limit' => 100,
            'window_start' => '00:00:00', 'window_end' => '23:59:59', 'send_weekends' => 1,
        ]);
        $this->seqs[] = $id;
        return $id;
    }

    /** Lead inscrito, pronto para rodar em $nextRun. @return int id do participante */
    private function lead(string $name, string $nextRun, ?string $node = null, ?int $seq = null): int
    {
        $c = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => 'lead_' . uniqid() . '@s.whatsapp.net', 'contact_name' => "{$name} {$this->u}",
            'lead_email' => strtolower($name) . "_{$this->u}@example.test", 'is_group' => 0,
        ]);
        $this->contacts[] = $c;
        return (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $seq ?? $this->seq, 'contact_id' => $c, 'status' => 'active',
            'current_node' => $node, 'next_run_at' => $nextRun,
        ]);
    }

    private function part(int $pid): array
    {
        return $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$pid]);
    }

    private function lastExec(int $pid, string $node): ?array
    {
        return $this->db->fetch("SELECT * FROM sequence_executions WHERE participant_id = ? AND node_id = ? ORDER BY id DESC LIMIT 1", [$pid, $node]) ?: null;
    }

    private function runEngine(FakeEmailSender $sender, ?int $seq = null): void
    {
        (new SequenceEngine($sender))->processDue(50, $seq ?? $this->seq, true);
    }

    private static function ago(int $minutes): string { return date('Y-m-d H:i:s', time() - $minutes * 60); }
    private static function in(int $minutes): string { return date('Y-m-d H:i:s', time() + $minutes * 60); }
    private static function ok(): FakeEmailSender { return new FakeEmailSender(fn() => ['success' => true, 'message_id' => 1]); }
    private static function failing(string $error): FakeEmailSender { return new FakeEmailSender(fn() => ['success' => false, 'error' => $error]); }

    public function testLimiteDoServidorNaoPulaOEmailEAgendaOReenvio(): void
    {
        $a = $this->lead('Ana', self::ago(5));
        $b = $this->lead('Bia', self::ago(4));
        $sender = self::failing(self::LIMIT);
        $this->runEngine($sender);

        $this->assertCount(1, $sender->calls, 'bateu no limite: não tenta de novo pela mesma conta nesta passada');
        $pa = $this->part($a);
        $this->assertSame('active', $pa['status']);
        $this->assertSame('s1', $pa['current_node'], 'continua no e-mail 1: não foi para a espera nem para o e-mail 2');
        $pb = $this->part($b);
        $this->assertSame('active', $pb['status']);
        $this->assertNull($pb['current_node'], 'B nem começou: a conta estava no limite');
        foreach ([$pa, $pb] as $p) {
            $this->assertGreaterThan(time() + 50 * 60, strtotime($p['next_run_at']), 'tenta de novo daqui a ~1 hora');
        }
        $ex = $this->lastExec($a, 's1');
        $this->assertSame('retry', $ex['result'], 'o registro não diz mais "enviado"');
        $this->assertStringContainsString('limit on the number of allowed outgoing', $ex['detail']);
        $this->assertNull($this->lastExec($a, 'w1'), 'a espera não rodou');
    }

    public function testReenvioSaiAntesDosEnviosNovosESegueNaOrdem(): void
    {
        $retry = $this->lead('Retry', self::ago(1), 's1');
        $this->db->insert('sequence_executions', ['participant_id' => $retry, 'node_id' => 's1', 'node_type' => 'send', 'attempt' => 1,
            'result' => 'retry', 'detail' => EmailSendRetryRules::retryLabel(1, 60, self::LIMIT)]);
        // Lead novo esperando há mais tempo: mesmo assim sai DEPOIS do reenvio
        $new = $this->lead('Novo', self::ago(120));

        $sender = self::ok();
        $this->runEngine($sender);

        $this->assertCount(2, $sender->calls);
        $this->assertSame((int) $this->part($retry)['contact_id'], (int) $sender->calls[0]['contact_id'], 'o e-mail que falhou vai primeiro');
        $this->assertSame('Email 1', $sender->calls[0]['subject'], 'reenvia o MESMO e-mail (o 1º), não pula para o 2º');
        $this->assertSame('Email 1', $sender->calls[1]['subject']);

        $p = $this->part($retry);
        $this->assertSame('s2', $p['current_node'], 'depois de sair, segue para a espera e o e-mail 2');
        $this->assertGreaterThan(time() + 47 * 3600, strtotime($p['next_run_at']), 'a espera de 2 dias conta a partir do envio de verdade');
        $this->assertSame('done', $this->lastExec($retry, 's1')['result']);
        $this->assertSame('s2', $this->part($new)['current_node']);
    }

    public function testEnviosNovosEsperamOsReenviosPendentesDaConta(): void
    {
        $retry = $this->lead('Retry', self::in(30), 's1');
        $this->db->insert('sequence_executions', ['participant_id' => $retry, 'node_id' => 's1', 'node_type' => 'send', 'attempt' => 1,
            'result' => 'retry', 'detail' => EmailSendRetryRules::retryLabel(1, 60, self::LIMIT)]);
        $new = $this->lead('Novo', self::ago(1));

        $sender = self::ok();
        $this->runEngine($sender);

        $this->assertCount(0, $sender->calls, 'a cota que voltar é dos e-mails que falharam');
        $p = $this->part($new);
        $this->assertNull($p['current_node'], 'o lead novo não começou a sequência');
        $this->assertGreaterThan(time() + 29 * 60, strtotime($p['next_run_at']), 'reagendado para depois do reenvio');
        $this->assertStringContainsString('Aguardando o reenvio', (string) $this->lastExec($new, 's1')['detail']);
    }

    public function testErroDeUmDestinatarioNaoSeguraOsOutros(): void
    {
        $retry = $this->lead('Cheia', self::in(30), 's1');
        $this->db->insert('sequence_executions', ['participant_id' => $retry, 'node_id' => 's1', 'node_type' => 'send', 'attempt' => 1,
            'result' => 'retry', 'detail' => EmailSendRetryRules::retryLabel(1, 30, '452 4.2.2 Mailbox full')]);
        $new = $this->lead('Novo', self::ago(1));

        $sender = self::ok();
        $this->runEngine($sender);
        $this->assertCount(1, $sender->calls, 'caixa cheia de um lead não é problema da conta');
        $this->assertSame('s2', $this->part($new)['current_node']);
    }

    public function testUltimoEmailQueFalhaNaoEncerraASequencia(): void
    {
        $seq = $this->newSeq(['start' => 's1', 'nodes' => [
            ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'Último', 'body' => 'Fim'], 'next' => 'e1'],
            ['id' => 'e1', 'type' => 'end'],
        ]]);
        $pid = $this->lead('Fim', self::ago(1), null, $seq);

        $this->runEngine(self::failing(self::LIMIT), $seq);
        $p = $this->part($pid);
        $this->assertSame('active', $p['status'], 'não encerra (nem vira "Sem resposta") sem o lead ter recebido');
        $this->assertSame('s1', $p['current_node']);

        $this->db->update('sequence_participants', ['next_run_at' => self::ago(1)], 'id = ?', [$pid]);
        $sender = self::ok();
        $this->runEngine($sender, $seq);
        $this->assertCount(1, $sender->calls);
        $p = $this->part($pid);
        $this->assertSame(['finished', 'completed'], [$p['status'], $p['stop_reason']]);
    }

    public function testDestinatarioInexistenteSegueOFluxoComFalhaRegistrada(): void
    {
        $pid = $this->lead('Inexistente', self::ago(1));
        $this->runEngine(self::failing('550 5.1.1 User unknown'));
        $p = $this->part($pid);
        $this->assertSame('s2', $p['current_node'], 'reenviar não adianta: segue como antes');
        $ex = $this->lastExec($pid, 's1');
        $this->assertSame('failed', $ex['result']);
        $this->assertStringContainsString('User unknown', $ex['detail']);
    }

    public function testTentativasEsgotadasParamOLeadComFalhaVisivel(): void
    {
        $pid = $this->lead('Teto', self::ago(1), 's1');
        for ($i = 1; $i <= EmailSendRetryRules::MAX_RETRIES; $i++) {
            $this->db->insert('sequence_executions', ['participant_id' => $pid, 'node_id' => 's1', 'node_type' => 'send', 'attempt' => $i,
                'result' => 'retry', 'detail' => EmailSendRetryRules::retryLabel($i, 60, self::LIMIT)]);
        }
        $this->runEngine(self::failing(self::LIMIT));
        $p = $this->part($pid);
        $this->assertSame(['failed', 'email_failed', 's1'], [$p['status'], $p['stop_reason'], $p['current_node']]);
        $this->assertSame('failed', $this->lastExec($pid, 's1')['result']);
    }
}
