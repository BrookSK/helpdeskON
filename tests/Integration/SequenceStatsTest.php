<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SequenceBuckets;
use SequenceEngine;
use SequenceStats;

/**
 * Resumo de andamento da sequência de WhatsApp: cada lead em um só grupo (a soma fecha),
 * motivos de falha com a explicação, e "refazer" para quem ganhou telefone depois ou falhou
 * por motivo já resolvido. Contra o banco de teste.
 */
final class SequenceStatsTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $inst;
    private int $seq;
    private bool $hasInstanceCol = false;
    /** @var int[] */
    private array $contacts = [];
    /** @var array<string,int> participante por nome curto */
    private array $p = [];
    /** @var array<string,int> contato por nome curto */
    private array $c = [];
    /** @var array<int,int> tentativas por participante */
    private array $attempt = [];

    private const NOFOUND = 'Lead sem telefone: a Apollo não encontrou o telefone deste lead. Bloco de WhatsApp pulado.';
    private const NOTREQ = 'Lead sem telefone: bloco de WhatsApp pulado. Na prospecção automática, coloque o bloco "Revelar telefone (Apollo)" antes do WhatsApp.';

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
        // sent: recebeu, é conversa e respondeu
        $this->add('sent', 'active', $future, '5511911110001', ['out' => 1, 'in' => 1]);
        $this->exec('sent', 'done', null, date('Y-m-d H:i:s'));
        // queued: tem telefone, na fila
        $this->add('queued', 'active', $future, '5511911110002');
        // nophone: ativo, sem telefone, ainda não pulado
        $this->add('nophone', 'active', $future, null);
        // late: WhatsApp pulado por falta de telefone, mas o telefone chegou depois
        $this->add('late', 'active', $future, '5511911110004');
        $this->exec('late', 'skipped', self::NOTREQ, date('Y-m-d H:i:s', time() - 7200));
        // closed: pulado e já terminou (foi para "Sem resposta")
        $this->add('closed', 'finished', null, '5511911110005', [], 'completed');
        $this->exec('closed', 'skipped', self::NOTREQ, date('Y-m-d H:i:s', time() - 7200));
        // offline: falhou porque a conexão estava caída (dá para refazer)
        $this->add('offline', 'active', $future, '5511911110006');
        $this->exec('offline', 'failed', 'A instância de WhatsApp da sequência não está conectada. Conecte-a em WhatsApp.', date('Y-m-d H:i:s', time() - 3600));
        // nowa: número sem WhatsApp (problema do lead, não refaz)
        $this->add('nowa', 'active', $future, '5511911110007');
        $this->exec('nowa', 'failed', 'Número sem WhatsApp: 5511911110007 não possui conta no WhatsApp.', date('Y-m-d H:i:s', time() - 3600));
        // retry: tentando de novo
        $this->add('retry', 'active', $future, '5511911110008');
        $this->exec('retry', 'retry', 'Nova tentativa em 30 min: A instância de WhatsApp da sequência não está conectada.', date('Y-m-d H:i:s', time() - 300));
        // notfound: a Apollo respondeu que não tem telefone
        $this->add('notfound', 'finished', null, null, [], 'completed');
        $this->exec('notfound', 'skipped', self::NOFOUND, date('Y-m-d H:i:s', time() - 86400));
        // manual: foi retirado
        $this->add('manual', 'stopped', null, '5511911110010', [], 'manual');
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->p as $pid) { try { $this->db->delete('sequence_executions', 'participant_id = ?', [$pid]); } catch (\Throwable $e) {} }
        try { $this->db->delete('sequence_participants', 'sequence_id = ?', [$this->seq]); } catch (\Throwable $e) {}
        foreach ($this->contacts as $cid) {
            foreach (['whatsapp_messages', 'lead_timeline'] as $t) { try { $this->db->delete($t, 'contact_id = ?', [$cid]); } catch (\Throwable $e) {} }
            try { $this->db->delete('whatsapp_contacts', 'id = ?', [$cid]); } catch (\Throwable $e) {}
        }
        try { $this->db->delete('email_sequences', 'id = ?', [$this->seq]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_instances', 'id = ?', [$this->inst]); } catch (\Throwable $e) {}
    }

    private function add(string $key, string $status, ?string $nextRun, ?string $phone, array $msgs = [], ?string $stop = null): void
    {
        $cid = (int)$this->db->insert('whatsapp_contacts', [
            'instance_id' => $this->inst, 'remote_jid' => "{$key}{$this->u}@s.whatsapp.net", 'contact_name' => "{$key} {$this->u}",
            'phone' => $phone, 'is_group' => 0,
        ]);
        $this->contacts[] = $cid;
        $this->c[$key] = $cid;
        foreach (['out' => 1, 'in' => 0] as $k => $fromMe) {
            if (!empty($msgs[$k])) {
                $this->db->insert('whatsapp_messages', [
                    'instance_id' => $this->inst, 'contact_id' => $cid, 'remote_jid' => "{$key}{$this->u}@s.whatsapp.net",
                    'message_id' => uniqid('s_'), 'from_me' => $fromMe, 'message_type' => 'text', 'message_text' => 'x', 'timestamp' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        $this->p[$key] = (int)$this->db->insert('sequence_participants', [
            'sequence_id' => $this->seq, 'contact_id' => $cid, 'status' => $status, 'next_run_at' => $nextRun, 'stop_reason' => $stop,
        ]);
    }

    private function exec(string $key, string $result, ?string $detail, string $at): void
    {
        $pid = $this->p[$key];
        $this->attempt[$pid] = ($this->attempt[$pid] ?? 0) + 1;
        $this->db->insert('sequence_executions', [
            'participant_id' => $pid, 'node_id' => 'w', 'node_type' => 'whatsapp', 'attempt' => $this->attempt[$pid],
            'result' => $result, 'detail' => $detail, 'executed_at' => $at,
        ]);
    }

    private function bucketOf(string $key): string
    {
        foreach (SequenceStats::participants($this->seq) as $r) {
            if ((int)$r['id'] === $this->p[$key]) return $r['bucket'];
        }
        $this->fail("participante {$key} não encontrado");
    }

    public function testCadaLeadEmUmGrupoESomaOTotal(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $this->assertSame(10, $s['total']);
        $this->assertSame(10, array_sum($s['buckets']), 'os grupos não se sobrepõem: a soma é o total');
        $this->assertSame([
            'sent' => 1, 'queued' => 1, 'retrying' => 1, 'phone_waiting' => 0, 'phone_late' => 1, 'no_phone' => 2, 'problem' => 2, 'stopped' => 2,
        ], $s['buckets']);
        $this->assertSame('sent', $this->bucketOf('sent'));
        $this->assertSame('queued', $this->bucketOf('queued'));
        $this->assertSame('no_phone', $this->bucketOf('nophone'));
        $this->assertSame('phone_late', $this->bucketOf('late'));
        $this->assertSame('stopped', $this->bucketOf('closed'));
        $this->assertSame('problem', $this->bucketOf('offline'));
        $this->assertSame('problem', $this->bucketOf('nowa'));
        $this->assertSame('retrying', $this->bucketOf('retry'));
        $this->assertSame('no_phone', $this->bucketOf('notfound'));
        $this->assertSame('stopped', $this->bucketOf('manual'));
    }

    public function testNumerosGeraisDaSequencia(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $this->assertSame(1, $s['in_chat']);
        $this->assertSame(1, $s['replied']);
        $this->assertSame(1, $s['sent_today']);
        $this->assertNotNull($s['last_sent_at']);
        $this->assertNotNull($s['next_send_at']);
        $this->assertSame(7, $s['active']);
        $this->assertSame(2, $s['finished']);
        $this->assertSame(1, $s['stopped']);
    }

    public function testProblemasComExplicacaoEComoResolver(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $byKey = [];
        foreach ($s['problems'] as $p) $byKey[$p['bucket'] . '|' . $p['code']] = $p;
        $this->assertSame(['problem|disconnected', 'problem|no_whatsapp', 'retrying|disconnected'], array_values(array_intersect(['problem|disconnected', 'problem|no_whatsapp', 'retrying|disconnected'], array_keys($byKey))));
        $this->assertCount(3, $s['problems']);

        $off = $byKey['problem|disconnected'];
        $this->assertSame('Conexão de WhatsApp desconectada', $off['title']);
        $this->assertSame('config', $off['kind']);
        $this->assertTrue($off['retryable']);
        $this->assertSame(1, $off['count']);
        $this->assertSame(["offline {$this->u}"], $off['leads']);
        $this->assertStringContainsString('QR Code', $off['fix']);
        $this->assertStringContainsString('não está conectada', $off['sample']);

        $nowa = $byKey['problem|no_whatsapp'];
        $this->assertSame('lead', $nowa['kind']);
        $this->assertFalse($nowa['retryable']);
        $this->assertSame(["nowa {$this->u}"], $nowa['leads']);
    }

    public function testMotivosDeFaltaDeTelefone(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $codes = array_column($s['no_phone_reasons'], 'count', 'code');
        $this->assertSame(['not_yet' => 1, 'not_found' => 1], $codes);
        $stopped = array_column($s['stopped_reasons'], 'count', 'label');
        $this->assertSame(1, $stopped['Interrompido manualmente']);
        $this->assertSame(1, $stopped[SequenceBuckets::stopReasonLabel('finished', 'completed')]);
    }

    public function testAcoesDisponiveisCombinamComOsGrupos(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $actions = array_column($s['actions'], 'count', 'scope');
        $this->assertSame(['phone_late' => 1, 'problem' => 1], $actions, 'refazer só o que dá: o número sem WhatsApp não entra');
        $this->assertSame([$this->p['late']], SequenceStats::requeueCandidates($this->seq, 'phone_late'));
        $this->assertSame([$this->p['offline']], SequenceStats::requeueCandidates($this->seq, 'problem'));
        $this->assertSame([], SequenceStats::requeueCandidates($this->seq, 'qualquer'));
    }

    public function testConfiguracaoPrevisaoEAvisos(): void
    {
        $s = SequenceStats::forSequence($this->seq);
        $this->assertSame(50, $s['config']['daily_limit']);
        $this->assertSame('seg a sex, 09:00 às 18:00', SequenceStats::windowLabel($s['config']));
        $this->assertNotNull($s['forecast'], 'há leads na fila e janela definida');
        $this->assertSame(1, $s['forecast']['days']);
        $hints = implode(' ', SequenceStats::hints($s));
        $this->assertStringContainsString('Ritmo atual', $hints);
        $this->assertStringContainsString('ganharam telefone depois', $hints);
        if ($this->hasInstanceCol) {
            $this->assertSame("Conta SS {$this->u}", $s['config']['instance']);
            $this->assertStringContainsString('desconectada', $hints, 'conexão fechada aparece como aviso');
        } else {
            $this->assertNull($s['config']['instance'], 'sem a coluna da migration 138 não há conexão própria');
        }
        $this->assertStringContainsString('1 já recebeu o WhatsApp · 1 na fila para enviar · 1 tentando de novo · 1 ganharam telefone depois', SequenceStats::headline($s));
    }

    public function testRefazerParaQuemGanhouTelefoneDepois(): void
    {
        $engine = new SequenceEngine();
        $r = $engine->requeueWhatsapp(SequenceStats::requeueCandidates($this->seq, 'phone_late'), 'phone', 'teste');
        $this->assertSame(['requeued' => 1, 'skipped' => 0], $r);

        $row = $this->db->fetch("SELECT status, current_node, stop_reason FROM sequence_participants WHERE id = ?", [$this->p['late']]);
        $this->assertSame(['active', 'w', null], [$row['status'], $row['current_node'], $row['stop_reason']], 'volta para o bloco de WhatsApp que foi pulado');
        $this->assertNotEmpty($this->db->fetch("SELECT id FROM sequence_executions WHERE participant_id = ? AND result = 'requeued'", [$this->p['late']]));
        $this->assertNotEmpty($this->db->fetch("SELECT id FROM lead_timeline WHERE contact_id = ? AND event_type = 'sequence_step'", [$this->c['late']]));

        // O pulo antigo não conta mais: entra na fila normal
        $this->assertSame('queued', $this->bucketOf('late'));
        $s = SequenceStats::forSequence($this->seq);
        $this->assertSame(2, $s['buckets']['queued']);
        $this->assertSame(0, $s['buckets']['phone_late']);
        $this->assertSame(10, array_sum($s['buckets']));
        // Repetir não refaz de novo
        $this->assertSame([], SequenceStats::requeueCandidates($this->seq, 'phone_late'));
    }

    public function testRefazerFalhaDeConexaoDepoisDeReconectar(): void
    {
        $engine = new SequenceEngine();
        $r = $engine->requeueWhatsapp(SequenceStats::requeueCandidates($this->seq, 'problem'), 'retry');
        $this->assertSame(1, $r['requeued']);
        $this->assertSame('queued', $this->bucketOf('offline'));
        $this->assertSame('problem', $this->bucketOf('nowa'), 'número sem WhatsApp continua sendo problema do lead');
        $row = $this->db->fetch("SELECT status, current_node FROM sequence_participants WHERE id = ?", [$this->p['offline']]);
        $this->assertSame(['active', 'w'], [$row['status'], $row['current_node']]);
    }

    public function testQuemJaSaiuDaSequenciaNaoEhReaberto(): void
    {
        $engine = new SequenceEngine();
        $r = $engine->requeueWhatsapp([$this->p['closed'], $this->p['manual'], $this->p['notfound']], 'phone');
        $this->assertSame(['requeued' => 0, 'skipped' => 3], $r);
        $this->assertSame('finished', $this->db->fetch("SELECT status FROM sequence_participants WHERE id = ?", [$this->p['closed']])['status']);
    }

    public function testSequenciaInativaNaoRefaz(): void
    {
        $this->db->update('email_sequences', ['is_active' => 0], 'id = ?', [$this->seq]);
        $r = (new SequenceEngine())->requeueWhatsapp([$this->p['late']], 'phone');
        $this->assertSame(['requeued' => 0, 'skipped' => 1], $r);
    }

    public function testTelefoneQueChegaDepoisRefazAutomaticamente(): void
    {
        $engine = new SequenceEngine();
        // Sem telefone no contato: nada acontece
        $this->assertSame(0, $engine->requeueAfterPhone($this->c['nophone']));
        // Contato com o WhatsApp pulado e telefone novo: volta para a fila
        $this->assertSame(1, $engine->requeueAfterPhone($this->c['late']));
        $this->assertSame('queued', $this->bucketOf('late'));
        // De novo: já foi refeito
        $this->assertSame(0, $engine->requeueAfterPhone($this->c['late']));
        // Quem já terminou não é reaberto automaticamente
        $this->assertSame(0, $engine->requeueAfterPhone($this->c['closed']));
        $this->assertSame('finished', $this->db->fetch("SELECT status FROM sequence_participants WHERE id = ?", [$this->p['closed']])['status']);
    }

    public function testQuemJaRecebeuNaoEhRefeito(): void
    {
        $this->exec('sent', 'skipped', self::NOTREQ, date('Y-m-d H:i:s'));
        $this->assertSame(0, (new SequenceEngine())->requeueAfterPhone($this->c['sent']));
        $this->assertSame('sent', $this->bucketOf('sent'));
    }

    public function testSequenciaInexistenteVoltaZerada(): void
    {
        $s = SequenceStats::forSequence(999999999);
        $this->assertSame(0, $s['total']);
        $this->assertSame(0, array_sum($s['buckets']));
        $this->assertSame([], $s['config']);
        $this->assertSame([], SequenceStats::participants(999999999));
    }
}
