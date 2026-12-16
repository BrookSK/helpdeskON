<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use CronController;
use Database;
use EmailAccount;
use EmailMessageService;
use SchemaInfo;

/** Caixa IMAP falsa: mesma interface que o CronController usa do ImapReader. */
final class FakeMailbox
{
    public array $messages = []; // uid => mensagem (+ 'bounce_text')
    public int $next = 0;
    public int $scanned = 0;
    public ?int $explodeAt = null; // queda de conexão ao buscar a partir deste UID

    public function uidNext(): int { return $this->next ?: (max([0, ...array_keys($this->messages)]) + 1); }
    public function lastScannedUid(): int { return $this->scanned; }
    public function fetchRepliesSince($min, $limit): array
    {
        $uids = array_filter(array_keys($this->messages), fn($u) => $u > $min);
        sort($uids);
        $uids = $min > 0 ? array_slice($uids, 0, $limit) : array_slice($uids, -$limit);
        foreach ($uids as $u) {
            if ($this->explodeAt && $u >= $this->explodeAt) throw new \RuntimeException('conexão caiu');
            $this->scanned = max($this->scanned, $u);
        }
        return array_values(array_map(fn($u) => ['uid' => $u] + $this->messages[$u], array_filter($uids, fn($u) => $this->messages[$u] !== null)));
    }
    public function fetchBounceText($uid) { return $this->messages[$uid]['bounce_text'] ?? ''; }
    public function fetchSnippet($uid, $n = 500) { return 'Tenho interesse'; }
    public function fetchReplyText($uid) { return 'Tenho interesse'; }
}

/**
 * Integração (helpdesk_on_test): a leitura automática alcança a devolução mesmo em caixa
 * cheia, migrada de servidor ou com execução interrompida, com os formatos do Postfix e do
 * Exchange/Office 365 (os que chegam na caixa da On Solutions).
 */
final class MailboxReadingTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $acc;
    private int $seq;
    private int $contact;
    private string $lead;
    private string $token;
    private bool $addedColumn = false;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        if (!SchemaInfo::hasColumn('email_accounts', 'last_imap_uid')) { // migration 140
            $this->db->query("ALTER TABLE email_accounts ADD COLUMN last_imap_uid INT NOT NULL DEFAULT 0");
            $this->addedColumn = true;
            SchemaInfo::reset();
        }
        $this->u = uniqid();
        $this->lead = "lead_{$this->u}@empresa.test";
        $this->token = bin2hex(random_bytes(16));
        $user = (int) ($this->db->fetch("SELECT id FROM users ORDER BY id LIMIT 1")['id'] ?? 0);
        $this->acc = (int) $this->db->insert('email_accounts', [
            'email' => "evelyn_{$this->u}@onsolutions.test", 'display_name' => 'Evelyn', 'smtp_host' => 'x', 'smtp_port' => 587,
            'smtp_encryption' => 'tls', 'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1, 'created_by' => $user ?: null,
        ]);
        $this->contact = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => "lead_{$this->u}", 'contact_name' => "Lead {$this->u}", 'lead_email' => $this->lead, 'is_group' => 0,
        ]);
        $this->seq = (int) $this->db->insert('email_sequences', ['name' => "Seq {$this->u}", 'graph' => '{"start":null,"nodes":[]}', 'is_active' => 1]);
        $this->db->insert('sequence_participants', ['sequence_id' => $this->seq, 'contact_id' => $this->contact, 'status' => 'active',
            'next_run_at' => date('Y-m-d H:i:s', time() + 3600)]);
        $this->db->insert('email_messages', ['contact_id' => $this->contact, 'email_account_id' => $this->acc, 'direction' => 'outbound',
            'recipient_email' => $this->lead, 'subject' => 'Automação', 'body' => 'x', 'track_token' => $this->token,
            'message_id' => "<seq-{$this->token}@onsolutions.test>", 'status' => 'sent', 'sent_at' => date('Y-m-d H:i:s', time() - 600)]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach (['notifications'] as $t) {
            try { $this->db->query("DELETE FROM {$t} WHERE title LIKE ?", ["%{$this->u}%"]); } catch (\Throwable $e) {}
        }
        foreach (['email_events', 'email_messages', 'lead_timeline', 'lead_score', 'sequence_participants'] as $t) {
            try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$this->contact]); } catch (\Throwable $e) {}
        }
        $this->db->delete('email_sequences', 'id = ?', [$this->seq]);
        $this->db->delete('whatsapp_contacts', 'id = ?', [$this->contact]);
        $this->db->delete('email_accounts', 'id = ?', [$this->acc]);
        if ($this->addedColumn) {
            $this->db->query("ALTER TABLE email_accounts DROP COLUMN last_imap_uid");
            SchemaInfo::reset();
        }
    }

    private function ler(FakeMailbox $box): int
    {
        $row = $this->db->fetch("SELECT * FROM email_accounts WHERE id = ?", [$this->acc]);
        return (new \ReflectionMethod(CronController::class, 'processMailbox'))
            ->invoke(new CronController(), $box, $row, [$this->lead => $this->contact], new EmailMessageService());
    }

    private function cursor(?int $set = null): int
    {
        if ($set !== null) $this->db->update('email_accounts', ['last_imap_uid' => $set], 'id = ?', [$this->acc]);
        return (int) $this->db->fetch("SELECT last_imap_uid c FROM email_accounts WHERE id = ?", [$this->acc])['c'];
    }

    private function situacao(): string
    {
        $r = $this->db->fetch("SELECT status, stop_reason FROM sequence_participants WHERE contact_id = ?", [$this->contact]);
        return $r['status'] . ':' . $r['stop_reason'];
    }

    private function comum(int $n): array
    {
        return ['from' => "Boletim <news{$n}@loja.test>", 'from_email' => "news{$n}@loja.test", 'subject' => "Oferta {$n}", 'message_id' => "<n{$n}.{$this->u}@loja.test>", 'date' => date('Y-m-d H:i:s')];
    }

    private function postfix(): array
    {
        return ['from' => 'Mail Delivery System <MAILER-DAEMON@mail.onsolutions.test>', 'from_email' => 'mailer-daemon@mail.onsolutions.test',
            'subject' => 'Undelivered Mail Returned to Sender', 'auto_submitted' => 'auto-replied', 'message_id' => "<p{$this->u}@mail>",
            'content_type' => 'multipart/report; report-type=delivery-status; boundary="X"',
            'bounce_text' => "This is the mail system at host mail.onsolutions.test.\r\n\r\n<{$this->lead}>: host mx.empresa.test[10.0.0.1] said: 550 5.1.1\r\n    <{$this->lead}>: Recipient address rejected: User unknown (in reply to RCPT TO command)\r\n\r\n--X\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; mail.onsolutions.test\r\n\r\nFinal-Recipient: rfc822; {$this->lead}\r\nAction: failed\r\nStatus: 5.1.1\r\n\r\n--X\r\nContent-Type: message/rfc822\r\n\r\nMessage-ID: <seq-{$this->token}@onsolutions.test>\r\n"];
    }

    private function exchange(): array
    {
        return ['from' => 'postmaster@empresa.test', 'from_email' => 'postmaster@empresa.test', 'subject' => 'Undeliverable: Automação de processos comerciais',
            'auto_submitted' => 'auto-replied', 'message_id' => "<x{$this->u}@exchange>", 'content_type' => 'multipart/report; report-type=delivery-status',
            'bounce_text' => "Delivery has failed to these recipients or groups:\r\n\r\n{$this->lead}\r\nThe email address you entered couldn't be found.\r\n\r\nRemote Server returned '550 5.1.10 RESOLVER.ADR.RecipientNotFound; Recipient not found by SMTP address lookup'\r\n\r\nFinal-Recipient: rfc822;{$this->lead}\r\nAction: failed\r\nStatus: 5.1.10\r\nDiagnostic-Code: smtp;550 5.1.10\r\n"];
    }

    public function testCaixaMovimentadaTrataADevolucaoNaMesmaExecucao(): void
    {
        $this->cursor(1000);
        $box = new FakeMailbox();
        for ($i = 1; $i <= 100; $i++) $box->messages[1000 + $i] = $this->comum($i);
        $box->messages[1101] = $this->postfix();
        $this->ler($box);
        $this->assertSame(1101, $this->cursor());
        $this->assertStringEndsWith(':bounce', $this->situacao());
        $this->assertSame(1, (int) $this->db->fetch("SELECT email_bounced b FROM whatsapp_contacts WHERE id = ?", [$this->contact])['b']);
    }

    public function testDevolucaoDoExchangeSemOMessageIdOriginal(): void
    {
        $box = new FakeMailbox();
        $box->messages[7] = $this->exchange();
        $this->ler($box);
        $this->assertStringEndsWith(':bounce', $this->situacao());
        $this->assertSame(7, $this->cursor());
    }

    public function testCaixaMigradaRecomecaPelasRecentes(): void
    {
        $this->cursor(50000);
        $box = new FakeMailbox();
        for ($i = 1; $i <= 30; $i++) $box->messages[$i] = $this->comum($i);
        $box->messages[31] = $this->postfix();
        $this->ler($box);
        $this->assertStringEndsWith(':bounce', $this->situacao());
        $this->assertSame(31, $this->cursor());
    }

    public function testApagarAsUltimasMensagensNaoFazRelerACaixa(): void
    {
        $this->cursor(40);
        $box = new FakeMailbox();
        $box->messages[10] = $this->postfix();
        $box->next = 41; // o servidor já entregou até a 40
        $this->ler($box);
        $this->assertSame(40, $this->cursor());
        $this->assertSame('active:', $this->situacao(), 'não releu mensagem antiga');
    }

    public function testExecucaoInterrompidaContinuaDoUltimoLote(): void
    {
        $this->cursor(1);
        $box = new FakeMailbox();
        for ($i = 2; $i <= 60; $i++) $box->messages[$i] = $this->comum($i);
        $box->messages[61] = $this->postfix();
        $box->explodeAt = 45;
        try { $this->ler($box); $this->fail('devia cair'); } catch (\RuntimeException $e) {}
        $this->assertSame(41, $this->cursor(), 'dois lotes concluídos');
        $box->explodeAt = null;
        $this->ler($box);
        $this->assertStringEndsWith(':bounce', $this->situacao());
    }

    public function testLoteIlegivelNaoTravaALeitura(): void
    {
        $this->cursor(1);
        $box = new FakeMailbox();
        for ($i = 2; $i <= 26; $i++) $box->messages[$i] = null; // servidor não devolve os dados
        $box->messages[27] = $this->postfix();
        $this->ler($box);
        $this->assertStringEndsWith(':bounce', $this->situacao());
    }

    public function testRelerAMesmaRespostaNaoDuplica(): void
    {
        $resposta = ['from' => "Lead <{$this->lead}>", 'from_email' => $this->lead, 'subject' => 'RE: Automação', 'date' => date('Y-m-d H:i:s'),
            'in_reply_to' => "<seq-{$this->token}@onsolutions.test>", 'references' => '', 'message_id' => "<r{$this->u}@empresa.test>"];
        $box = new FakeMailbox();
        $box->messages[5000] = $resposta;
        $this->assertSame(1, $this->ler($box));
        // Caixa migrada: a mesma resposta volta com outro número.
        $novo = new FakeMailbox();
        $novo->messages[3] = $resposta;
        $this->assertSame(0, $this->ler($novo));
        // E o número antigo agora é de outra resposta: essa é nova.
        $novo->messages[5000] = ['message_id' => "<r2{$this->u}@empresa.test>"] + $resposta;
        $this->assertSame(1, $this->ler($novo));
        $this->assertSame(2, (int) $this->db->fetch("SELECT COUNT(*) c FROM email_messages WHERE contact_id = ? AND direction = 'inbound'", [$this->contact])['c']);
    }
}
