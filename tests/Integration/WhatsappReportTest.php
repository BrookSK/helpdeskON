<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use WhatsappReport;

/**
 * Integração (helpdesk_on_test): números de WhatsApp do Dashboard CRM contados das
 * tabelas reais. Usa dias de 2032 para não misturar com outros dados.
 */
final class WhatsappReportTest extends TestCase
{
    private const D1 = '2032-05-10';
    private const D2 = '2032-05-11';

    private Database $db;
    private string $u;
    private int $inst;
    private int $seq;
    /** @var array<string,int> */
    private array $c = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->u = uniqid();
        $this->inst = (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "warep_{$this->u}", 'api_url' => 'http://127.0.0.1:1', 'api_key' => 'k',
        ]);
        $this->seq = (int) $this->db->insert('email_sequences', [
            'name' => "Seq WA rep {$this->u}", 'channel_type' => 'whatsapp', 'is_active' => 0,
            'graph' => json_encode(['start' => 'w', 'nodes' => [['id' => 'w', 'type' => 'whatsapp']]]),
        ]);
        foreach (['Ana', 'Bia', 'Caio', 'Duda', 'Eva', 'Fabi', 'Grupo'] as $n) {
            $this->c[$n] = (int) $this->db->insert('whatsapp_contacts', [
                'instance_id' => $this->inst, 'remote_jid' => strtolower($n) . "{$this->u}@s.whatsapp.net",
                'contact_name' => "{$n} {$this->u}", 'is_group' => $n === 'Grupo' ? 1 : 0,
            ]);
        }
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->c as $id) {
            $this->db->query("DELETE FROM whatsapp_messages WHERE contact_id = ?", [$id]);
            $this->db->query("DELETE FROM sequence_participants WHERE contact_id = ?", [$id]);
            $this->db->delete('whatsapp_contacts', 'id = ?', [$id]);
        }
        $this->db->delete('email_sequences', 'id = ?', [$this->seq]);
        $this->db->delete('whatsapp_instances', 'id = ?', [$this->inst]);
    }

    private function msg(string $who, int $fromMe, string $at, ?string $sender = null): void
    {
        $this->db->insert('whatsapp_messages', [
            'instance_id' => $this->inst, 'contact_id' => $this->c[$who], 'remote_jid' => strtolower($who) . "{$this->u}@s.whatsapp.net",
            'message_id' => uniqid('wr_'), 'from_me' => $fromMe, 'message_type' => 'text', 'message_text' => 'oi',
            'sender_name' => $sender, 'timestamp' => $at,
        ]);
    }

    private function seed(): void
    {
        foreach (['Ana', 'Bia', 'Caio', 'Duda'] as $i => $n) $this->msg($n, 1, self::D1 . " 09:0{$i}:00", 'Prospecção');
        $this->msg('Eva', 1, self::D1 . ' 10:00:00', 'Evelyn');      // equipe pelo chat
        $this->msg('Fabi', 1, self::D1 . ' 10:30:00', 'Sistema');    // aviso interno: não conta
        $this->msg('Grupo', 1, self::D1 . ' 11:00:00', 'Evelyn');    // grupo: não conta
        $this->msg('Ana', 0, self::D1 . ' 12:00:00');                 // Ana responde
        $this->msg('Bia', 0, self::D2 . ' 08:00:00');                 // Bia responde no dia seguinte
        $this->msg('Caio', 0, self::D1 . ' 08:00:00');                // Caio falou ANTES de receber: não é resposta
        $this->msg('Caio', 1, self::D2 . ' 09:00:00', 'Prospecção'); // follow-up
        $p = (int) $this->db->insert('sequence_participants', ['sequence_id' => $this->seq, 'contact_id' => $this->c['Fabi'], 'status' => 'active']);
        $this->db->insert('sequence_executions', ['participant_id' => $p, 'node_id' => 'w', 'node_type' => 'whatsapp', 'attempt' => 1,
            'result' => 'failed', 'detail' => 'Número sem WhatsApp', 'executed_at' => self::D1 . ' 10:30:00']);
    }

    public function testContaEnviosRespostasEFalhasDoPeriodo(): void
    {
        $this->seed();
        $t = (new WhatsappReport())->build(self::D1, self::D2, 11);
        $this->assertSame(6, $t['sent'], '5 pela sequência + 1 da equipe; aviso interno e grupo fora');
        $this->assertSame(5, $t['seq_sent']);
        $this->assertSame(1, $t['team_sent']);
        $this->assertSame(5, $t['reached']);
        $this->assertSame(2, $t['replied'], 'Ana e Bia; Caio falou antes de receber');
        $this->assertSame(40.0, $t['reply_rate']);
        $this->assertSame(3, $t['received']);
        $this->assertSame(1, $t['failed']);
        $this->assertSame(17, $t['all_sent']);
    }

    public function testSoODiaEscolhido(): void
    {
        $this->seed();
        $t = (new WhatsappReport())->build(self::D2, self::D2);
        $this->assertSame(1, $t['sent'], 'só o follow-up do Caio');
        $this->assertSame(1, $t['reached']);
        $this->assertSame(0, $t['replied'], 'Caio não respondeu depois do follow-up');
        $this->assertSame(1, $t['received'], 'resposta da Bia');
        $this->assertSame(0, $t['failed']);
    }
}
