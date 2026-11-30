<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SchemaInfo;
use EmailReport;

/**
 * Integração (helpdesk_on_test): relatório de e-mails do Dashboard CRM conta
 * direto das tabelas reais. Usa dias de 2031 para não misturar com outros dados.
 */
final class EmailReportTest extends TestCase
{
    private Database $db;
    private string $u;
    private array $ids = ['contacts' => [], 'seqs' => [], 'parts' => [], 'camps' => []];
    private int $accountId;

    private const D1 = '2031-03-01';
    private const D2 = '2031-03-02';

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        SchemaInfo::reset();
        $this->u = uniqid();
        $this->accountId = (int) $this->db->insert('email_accounts', [
            'email' => "rep_{$this->u}@example.test", 'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->ids['contacts'] as $c) {
            foreach (['email_events', 'email_messages', 'email_prospections', 'lead_timeline', 'apollo_prospecting_log'] as $t) {
                try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$c]); } catch (\Throwable $e) {}
            }
        }
        foreach ($this->ids['parts'] as $p) $this->db->delete('sequence_participants', 'id = ?', [$p]);
        foreach ($this->ids['contacts'] as $c) $this->db->delete('whatsapp_contacts', 'id = ?', [$c]);
        foreach ($this->ids['seqs'] as $s) $this->db->delete('email_sequences', 'id = ?', [$s]);
        foreach ($this->ids['camps'] as $c) $this->db->delete('apollo_campaigns', 'id = ?', [$c]);
        $this->db->delete('email_accounts', 'id = ?', [$this->accountId]);
    }

    private function contact(string $name): int
    {
        $id = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => 'lead_' . uniqid() . '@s.whatsapp.net', 'contact_name' => "{$name} {$this->u}",
            'lead_email' => strtolower($name) . "_{$this->u}@example.test",
        ]);
        $this->ids['contacts'][] = $id;
        return $id;
    }

    private function mail(int $contactId, ?int $partId, ?string $node, string $at, array $extra = []): int
    {
        return (int) $this->db->insert('email_messages', array_merge([
            'contact_id' => $contactId, 'email_account_id' => $this->accountId, 'direction' => 'outbound',
            'origin' => $partId ? 'sequence' : 'manual', 'sequence_participant_id' => $partId, 'node_id' => $node,
            'subject' => 'Assunto ' . uniqid(), 'track_token' => bin2hex(random_bytes(12)), 'status' => 'sent', 'sent_at' => $at,
        ], $extra));
    }

    public function testContaOsEnviosReaisPorDiaEtapaEmailECampanha(): void
    {
        $graph = ['start' => 'e1', 'nodes' => [
            ['id' => 'e1', 'type' => 'send', 'data' => ['subject' => 'Oi {{primeiro_nome}}'], 'next' => 'w1'],
            ['id' => 'w1', 'type' => 'wait', 'data' => ['amount' => 2, 'unit' => 'days'], 'next' => 'e2'],
            ['id' => 'e2', 'type' => 'send', 'data' => ['subject' => 'Retomando'], 'next' => 'fim'],
            ['id' => 'fim', 'type' => 'end'],
        ]];
        $seq = (int) $this->db->insert('email_sequences', ['name' => "Seq Rep {$this->u}", 'graph' => json_encode($graph), 'is_active' => 1]);
        $this->ids['seqs'][] = $seq;
        $camp = (int) $this->db->insert('apollo_campaigns', ['name' => "Camp Rep {$this->u}", 'is_active' => 0, 'sequence_id' => $seq]);
        $this->ids['camps'][] = $camp;

        $ana = $this->contact('Ana'); $bia = $this->contact('Bia'); $caio = $this->contact('Caio');
        $part = function ($c) use ($seq) {
            $id = (int) $this->db->insert('sequence_participants', ['sequence_id' => $seq, 'contact_id' => $c, 'status' => 'active']);
            $this->ids['parts'][] = $id;
            return $id;
        };
        $pa = $part($ana); $pb = $part($bia);
        // Ana e Bia vieram da campanha
        foreach ([$ana, $bia] as $c) {
            $this->db->insert('apollo_prospecting_log', ['campaign_id' => $camp, 'contact_id' => $c, 'action' => 'enrolled', 'created_at' => self::D1 . ' 08:00:00']);
            $this->db->insert('lead_timeline', ['contact_id' => $c, 'event_type' => 'created', 'description' => 'Lead criado', 'created_at' => self::D1 . ' 08:00:00']);
        }

        // Dia 1: E-mail 1 para Ana (abriu e respondeu) e Bia (devolvido)
        $this->mail($ana, $pa, 'e1', self::D1 . ' 09:00:00', ['first_open_at' => self::D1 . ' 10:00:00', 'replied_at' => self::D2 . ' 11:00:00']);
        $mb = $this->mail($bia, $pb, 'e1', self::D1 . ' 09:05:00');
        $this->db->insert('email_events', ['message_id' => $mb, 'contact_id' => $bia, 'event_type' => 'bounce']);
        // Dia 2: follow-up para Ana (abriu, clicou), manual para Caio, uma falha de envio
        $this->mail($ana, $pa, 'e2', self::D2 . ' 09:00:00', ['first_open_at' => self::D2 . ' 09:30:00', 'first_click_at' => self::D2 . ' 09:31:00']);
        $this->mail($caio, null, null, self::D2 . ' 15:00:00', ['subject' => 'Proposta']);
        $this->mail($caio, null, null, self::D2 . ' 15:10:00', ['status' => 'failed', 'sent_at' => null, 'created_at' => self::D2 . ' 15:10:00']);
        // Fora do período: não conta
        $this->mail($ana, $pa, 'e2', '2031-03-05 09:00:00');
        // Resposta digitada na Caixa de Entrada (só no histórico, sem rastreio)
        $this->db->insert('email_prospections', ['user_id' => $this->anyUser(), 'email_account_id' => $this->accountId, 'contact_id' => $caio,
            'recipient_email' => 'caio@example.test', 'subject' => 'Re: dúvida', 'body' => 'x', 'status' => 'sent', 'sent_at' => self::D2 . ' 16:00:00']);

        $r = (new EmailReport())->build(self::D1, self::D2);
        $t = $r['totals'];
        $this->assertSame([4, 2, 1, 1], [$t['sent'], $t['first'], $t['followups'], $t['manual']]);
        $this->assertSame([2, 1, 1, 1, 1], [$t['opened'], $t['clicked'], $t['replied'], $t['bounced'], $t['failed']]);
        $this->assertSame(2, $t['invalid']);
        $this->assertSame(2, $t['leads_new']);
        $this->assertSame(1, $t['untracked'], 'resposta pela Caixa de Entrada sem registro rastreado');

        $daily = array_column($r['daily'], null, 'day');
        $this->assertSame([2, 2, 1, 1], [$daily[self::D1]['sent'], $daily[self::D1]['first'], $daily[self::D1]['replied'], $daily[self::D1]['bounced']],
            'resposta que chegou no dia 2 conta no dia em que o e-mail saiu');
        $this->assertSame([2, 1, 1, 1], [$daily[self::D2]['sent'], $daily[self::D2]['followups'], $daily[self::D2]['manual'], $daily[self::D2]['failed']]);

        $steps = array_column($r['steps'], null, 'label');
        $this->assertSame(2, $steps['E-mail 1 (primeiro contato)']['sent']);
        $this->assertSame(1, $steps['E-mail 2 (1º follow-up)']['sent']);

        $emails = array_column($r['emails'], null, 'key');
        $this->assertSame('Oi {{primeiro_nome}}', $emails["s{$seq}|e1|"]['subject']);
        $this->assertSame([2, 1, 1], [$emails["s{$seq}|e1|"]['sent'], $emails["s{$seq}|e1|"]['opened'], $emails["s{$seq}|e1|"]['replied']]);
        $this->assertSame('Proposta', $emails['m|proposta']['subject']);

        $camps = [];
        foreach ($r['campaigns'] as $c) $camps[(int) $c['campaign_id']] = $c;
        $this->assertSame("Camp Rep {$this->u}", $camps[$camp]['name']);
        $this->assertSame([3, 2, 2, 1], [$camps[$camp]['sent'], $camps[$camp]['leads_captured'], $camps[$camp]['leads_emailed'], $camps[$camp]['leads_replied']]);
        $this->assertSame(1, $camps[0]['sent'], 'manual do Caio fica em "Sem campanha"');
    }

    private function anyUser(): int
    {
        $u = $this->db->fetch("SELECT id FROM users ORDER BY id LIMIT 1");
        if ($u) return (int) $u['id'];
        $this->markTestSkipped('Sem usuário no banco de teste.');
    }
}
