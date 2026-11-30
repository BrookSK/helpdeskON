<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SchemaInfo;
use SequenceEngine;

/**
 * Integração (helpdesk_on_test): Caixa de Entrada → quantos e-mails das
 * sequências ainda saem até o fim do dia pela conta.
 */
final class ScheduledEmailsTodayTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $accountId;
    private int $otherAccountId;
    private array $seqs = [];
    private array $contacts = [];

    /** Graph: e-mail direto; ou condição "respondeu?" que leva ao e-mail no "não". */
    private const GRAPH_SEND = ['start' => 's1', 'nodes' => [
        ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'Oi', 'body' => 'Oi'], 'next' => 'e1'],
        ['id' => 'e1', 'type' => 'end'],
    ]];
    private const GRAPH_COND = ['start' => 'c1', 'nodes' => [
        ['id' => 'c1', 'type' => 'condition', 'data' => ['kind' => 'replied'], 'nextYes' => 'e1', 'nextNo' => 't1'],
        ['id' => 't1', 'type' => 'tag', 'data' => ['label' => 'x'], 'next' => 's1'],
        ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'Follow-up', 'body' => 'Oi'], 'next' => 'e1'],
        ['id' => 'w1', 'type' => 'wait', 'data' => ['amount' => 2, 'unit' => 'days'], 'next' => 's1'],
        ['id' => 'e1', 'type' => 'end'],
    ]];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        $this->u = uniqid();
        $mkAcc = fn($n) => (int) $this->db->insert('email_accounts', [
            'email' => "sched_{$n}_{$this->u}@example.test", 'display_name' => "Conta {$n}",
            'smtp_host' => 'smtp.example.test', 'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1,
        ]);
        $this->accountId = $mkAcc('a');
        $this->otherAccountId = $mkAcc('b');
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->seqs as $s) $this->db->query("DELETE FROM sequence_participants WHERE sequence_id = ?", [$s]);
        foreach ($this->contacts as $c) $this->db->delete('whatsapp_contacts', 'id = ?', [$c]);
        foreach ($this->seqs as $s) $this->db->delete('email_sequences', 'id = ?', [$s]);
        $this->db->query("DELETE FROM email_accounts WHERE id IN (?, ?)", [$this->accountId, $this->otherAccountId]);
    }

    private function seq(array $graph, ?int $accountId, int $dailyLimit = 100, array $extra = []): int
    {
        $id = (int) $this->db->insert('email_sequences', array_merge([
            'name' => "Seq Sched {$this->u} " . count($this->seqs), 'graph' => json_encode($graph), 'is_active' => 1,
            'channel_type' => 'email', 'email_account_id' => $accountId, 'daily_limit' => $dailyLimit,
            'window_start' => '00:00:00', 'window_end' => '23:59:59', 'send_weekends' => 1,
        ], $extra));
        $this->seqs[] = $id;
        return $id;
    }

    private function lead(int $seqId, ?string $currentNode, string $nextRun, bool $withEmail = true): void
    {
        $c = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => 'lead_' . uniqid() . '@s.whatsapp.net', 'contact_name' => "Lead {$this->u}",
            'lead_email' => $withEmail ? 'l' . uniqid() . '@example.test' : null,
        ]);
        $this->contacts[] = $c;
        $this->db->insert('sequence_participants', [
            'sequence_id' => $seqId, 'contact_id' => $c, 'status' => 'active', 'current_node' => $currentNode, 'next_run_at' => $nextRun,
        ]);
    }

    private function mine(array $r): array
    {
        return array_values(array_filter($r['sequences'], fn($s) => in_array($s['id'], $this->seqs, true)));
    }

    public function testContaOsEmailsDeHojeDaConta(): void
    {
        $now = date('Y-m-d H:i:s');
        $tonight = date('Y-m-d') . ' 23:30:00';
        $tomorrow = date('Y-m-d H:i:s', strtotime('+1 day 09:00'));
        $a = $this->seq(self::GRAPH_SEND, $this->accountId);
        $this->lead($a, null, $now);          // começa agora pelo e-mail
        $this->lead($a, 's1', $tonight);      // marcado para hoje à noite
        $this->lead($a, 's1', $tomorrow);     // amanhã: não conta
        $this->lead($a, 's1', $now, false);   // sem e-mail: não conta
        $b = $this->seq(self::GRAPH_COND, $this->accountId);
        $this->lead($b, 'c1', $now);          // condição "não respondeu" → e-mail: conta
        $this->lead($b, 'w1', $now);          // espera de 2 dias antes do e-mail: não conta
        $other = $this->seq(self::GRAPH_SEND, $this->otherAccountId);
        $this->lead($other, 's1', $now);      // outra conta: não conta

        $r = $this->mine((new SequenceEngine())->scheduledEmailsToday($this->accountId));
        $byId = array_column($r, null, 'id');
        $this->assertSame(2, $byId[$a]['today']);
        $this->assertSame(1, $byId[$b]['today']);
        $this->assertArrayNotHasKey($other, $byId);
    }

    public function testLimiteDiarioEHorario(): void
    {
        $now = date('Y-m-d H:i:s');
        $lim = $this->seq(self::GRAPH_SEND, $this->accountId, 2);
        for ($i = 0; $i < 3; $i++) $this->lead($lim, 's1', $now);
        // Janela que já fechou hoje (00:00–00:01): tudo fica para depois
        $closed = $this->seq(self::GRAPH_SEND, $this->accountId, 100, ['window_start' => '00:00:00', 'window_end' => '00:01:00', 'send_weekends' => 1]);
        $this->lead($closed, 's1', $now);

        $byId = array_column($this->mine((new SequenceEngine())->scheduledEmailsToday($this->accountId, strtotime(date('Y-m-d') . ' 12:00:00'))), null, 'id');
        $this->assertSame(2, $byId[$lim]['today']);
        $this->assertSame(1, $byId[$lim]['later']);
        $this->assertSame('limite diário da sequência', $byId[$lim]['reason']);
        $this->assertSame(0, $byId[$closed]['today']);
        $this->assertSame('fora do horário de envio hoje', $byId[$closed]['reason']);
    }

    public function testSequenciaSemContaUsaAPrimeiraContaAtiva(): void
    {
        $s = $this->seq(self::GRAPH_SEND, null);
        $this->lead($s, 's1', date('Y-m-d H:i:s'));
        $first = (int) $this->db->fetch("SELECT id FROM email_accounts WHERE is_active = 1 ORDER BY id ASC LIMIT 1")['id'];
        $engine = new SequenceEngine();
        $forFirst = array_column($this->mine($engine->scheduledEmailsToday($first)), null, 'id');
        $this->assertSame(1, $forFirst[$s]['today'] ?? null, 'sai pela primeira conta ativa');
        $notFirst = $first === $this->otherAccountId ? $this->accountId : $this->otherAccountId;
        $this->assertArrayNotHasKey($s, array_column($this->mine($engine->scheduledEmailsToday($notFirst)), null, 'id'));
    }
}
