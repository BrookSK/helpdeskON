<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SequenceStats;

/**
 * Resumo de andamento da sequência (números que respondem "está rodando?"),
 * contra o banco de teste.
 */
final class SequenceStatsTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $inst;
    private int $seq;
    /** @var int[] */
    private array $contacts = [];
    /** @var array<string,int> */
    private array $p = [];
    private bool $hasInstanceCol = false;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->u = uniqid();
        $this->inst = (int)$this->db->insert('whatsapp_instances', [
            'instance_name' => "ss_{$this->u}", 'display_name' => "Conta SS {$this->u}",
            'api_url' => 'http://localhost', 'api_key' => 'k', 'connection_status' => 'close',
        ]);
        \SchemaInfo::reset();
        // Colunas das migrations 138 (conexão da sequência) e 139 (dias da semana): só se existirem neste banco.
        $this->hasInstanceCol = \SchemaInfo::hasColumn('email_sequences', 'whatsapp_instance_id');
        $extra = [];
        if ($this->hasInstanceCol) $extra['whatsapp_instance_id'] = $this->inst;
        if (\SchemaInfo::hasColumn('email_sequences', 'days_of_week')) $extra['days_of_week'] = '1,2,3,4,5';
        $this->seq = (int)$this->db->insert('email_sequences', $extra + [
            'name' => "Seq stats {$this->u}", 'channel_type' => 'whatsapp', 'is_active' => 1, 'daily_limit' => 50,
            'window_start' => '09:00:00', 'window_end' => '18:00:00', 'send_weekends' => 0,
            'graph' => json_encode(['start' => 'w', 'nodes' => [['id' => 'w', 'type' => 'whatsapp', 'next' => 'e'], ['id' => 'e', 'type' => 'end']]]),
        ]);

        $future = date('Y-m-d H:i:s', time() + 3600);
        $past = date('Y-m-d H:i:s', time() - 600);
        // P1: ativo, WhatsApp enviado hoje, conversa no chat e respondeu
        $this->add('P1', 'active', $future, '5511911110001', ['out' => 1, 'in' => 1]);
        $this->exec('P1', 'done', null, date('Y-m-d H:i:s'));
        // P2: ativo, esperando a vez (horário futuro)
        $this->add('P2', 'active', $future, '5511911110002');
        // P3: ativo, pronto para enviar agora
        $this->add('P3', 'active', $past, '5511911110003');
        // P4: finalizado depois de falha (número sem WhatsApp)
        $this->add('P4', 'finished', null, '5511911110004');
        $this->exec('P4', 'failed', 'Número sem WhatsApp: 5511911110004 não possui conta no WhatsApp.', date('Y-m-d H:i:s', time() - 86400));
        // P5: ativo, sem telefone, esperando
        $this->add('P5', 'active', $future, null);
        // P6: ativo, com nova tentativa pendente
        $this->add('P6', 'active', $future, '5511911110006');
        $this->exec('P6', 'retry', 'Nova tentativa em 10 min: A instância não está conectada.', date('Y-m-d H:i:s', time() - 300));
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->p as $pid) { try { $this->db->delete('sequence_executions', 'participant_id = ?', [$pid]); } catch (\Throwable $e) {} }
        try { $this->db->delete('sequence_participants', 'sequence_id = ?', [$this->seq]); } catch (\Throwable $e) {}
        foreach ($this->contacts as $cid) {
            try { $this->db->delete('whatsapp_messages', 'contact_id = ?', [$cid]); } catch (\Throwable $e) {}
            try { $this->db->delete('whatsapp_contacts', 'id = ?', [$cid]); } catch (\Throwable $e) {}
        }
        try { $this->db->delete('email_sequences', 'id = ?', [$this->seq]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_instances', 'id = ?', [$this->inst]); } catch (\Throwable $e) {}
    }

    private function add(string $key, string $status, ?string $nextRun, ?string $phone, array $msgs = []): void
    {
        $cid = (int)$this->db->insert('whatsapp_contacts', [
            'instance_id' => $this->inst, 'remote_jid' => "{$key}{$this->u}@s.whatsapp.net", 'contact_name' => "{$key} {$this->u}",
            'phone' => $phone, 'is_group' => 0,
        ]);
        $this->contacts[] = $cid;
        foreach (['out' => 1, 'in' => 0] as $k => $fromMe) {
            if (!empty($msgs[$k])) {
                $this->db->insert('whatsapp_messages', [
                    'instance_id' => $this->inst, 'contact_id' => $cid, 'remote_jid' => "{$key}{$this->u}@s.whatsapp.net",
                    'message_id' => uniqid('s_'), 'from_me' => $fromMe, 'message_type' => 'text', 'message_text' => 'x', 'timestamp' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        $this->p[$key] = (int)$this->db->insert('sequence_participants', [
            'sequence_id' => $this->seq, 'contact_id' => $cid, 'status' => $status, 'next_run_at' => $nextRun,
        ]);
    }

    private function exec(string $key, string $result, ?string $detail, string $at): void
    {
        $this->db->insert('sequence_executions', [
            'participant_id' => $this->p[$key], 'node_id' => 'w', 'node_type' => 'whatsapp', 'result' => $result, 'detail' => $detail, 'executed_at' => $at,
        ]);
    }

    public function testNumerosDaSequencia(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $this->assertSame(6, $s['total']);
        $this->assertSame(5, $s['active']);
        $this->assertSame(1, $s['finished']);
        $this->assertSame(1, $s['wa_sent'], 'só P1 recebeu');
        $this->assertSame(1, $s['sent_today']);
        $this->assertNotNull($s['last_sent_at']);
        // Ativos sem WhatsApp enviado: P2, P3, P5, P6 (P1 já recebeu)
        $this->assertSame(4, $s['wa_pending']);
        $this->assertSame(1, $s['wa_ready_now'], 'P3');
        $this->assertSame(3, $s['wa_waiting']);
        $this->assertNotNull($s['next_send_at']);
        $this->assertSame(1, $s['wa_failed'], 'P4');
        $this->assertSame(1, $s['wa_retrying'], 'P6');
        $this->assertSame(1, $s['no_phone'], 'P5');
        $this->assertSame(1, $s['in_chat']);
        $this->assertSame(1, $s['replied']);
    }

    public function testMotivosDeFalhaAgrupados(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $texts = array_column($s['reasons'], 'text');
        $this->assertTrue((bool)array_filter($texts, fn($t) => str_contains($t, 'Número sem WhatsApp')));
        $this->assertTrue((bool)array_filter($texts, fn($t) => str_contains($t, 'Nova tentativa em 10 min')));
        $this->assertSame(1, array_sum(array_column(array_filter($s['reasons'], fn($r) => str_contains($r['text'], 'Número sem WhatsApp')), 'count')));
    }

    public function testConfiguracaoEDicas(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $this->assertSame(50, $s['config']['daily_limit']);
        $this->assertSame('seg a sex, 09:00 às 18:00', SequenceStats::windowLabel($s['config']));
        $hints = implode(' ', SequenceStats::hints($s));
        if ($this->hasInstanceCol) {
            $this->assertSame("Conta SS {$this->u}", $s['config']['instance']);
            $this->assertSame('close', $s['config']['instance_status']);
            $this->assertStringContainsString('desconectada', $hints, 'conexão fechada aparece como dica');
        } else {
            $this->assertNull($s['config']['instance'], 'sem a coluna da migration 138 não há conexão própria');
        }
        $this->assertStringContainsString('1 lead(s) estão sem telefone', $hints);
        $this->assertStringContainsString('1 lead(s) tiveram falha', $hints);
    }

    public function testSequenciaInexistenteVoltaZerada(): void
    {
        $s = SequenceStats::forSequence(999999999);
        $this->assertSame(0, $s['total']);
        $this->assertSame(0, $s['wa_sent']);
        $this->assertSame([], $s['config']);
    }
}
