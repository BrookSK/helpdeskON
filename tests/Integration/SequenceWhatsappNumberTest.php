<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use LeadResolver;
use SequenceEngine;

/** Dublê da Evolution: só a consulta "tem WhatsApp?" (não envia nada). */
final class FakeWhatsappApi
{
    /** @var string[][] números consultados em cada chamada */
    public array $asked = [];
    /** @var string[] números que "existem" no WhatsApp => JID devolvido */
    public array $existing = [];

    public function checkIsWhatsapp($numbers): array
    {
        $this->asked[] = $numbers;
        return array_map(fn($n) => isset($this->existing[$n])
            ? ['exists' => true, 'jid' => $this->existing[$n], 'number' => $n]
            : ['exists' => false, 'jid' => $n . '@s.whatsapp.net', 'number' => $n], $numbers);
    }
    public function extractPhone($jid) { return preg_replace('/@.*$/', '', $jid); }
    public function normalizeJid($jid) { return strpos($jid, '@') !== false ? $jid : $jid . '@s.whatsapp.net'; }
}

/**
 * Integração (helpdesk_on_test): leads de planilha com número sem o código do país.
 * O sistema perguntava ao WhatsApp por "11917552726" e recebia "não existe" para um
 * número válido; depois o lead seguia a sequência sem a mensagem 1.
 */
final class SequenceWhatsappNumberTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $inst;
    private int $seq;
    /** @var int[] */
    private array $contacts = [];

    /** WhatsApp 1 → mover → espera 2 dias → WhatsApp 2 → fim (o fluxo da tela). */
    private const GRAPH = ['start' => 'wa1', 'nodes' => [
        ['id' => 'wa1', 'type' => 'whatsapp', 'data' => ['body' => 'Oi 1'], 'next' => 'mv'],
        ['id' => 'mv', 'type' => 'tag', 'data' => ['label' => 'x'], 'next' => 'w1'],
        ['id' => 'w1', 'type' => 'wait', 'data' => ['amount' => 2, 'unit' => 'days'], 'next' => 'wa2'],
        ['id' => 'wa2', 'type' => 'whatsapp', 'data' => ['body' => 'Oi 2'], 'next' => 'e1'],
        ['id' => 'e1', 'type' => 'end'],
    ]];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->u = uniqid();
        $this->inst = (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "wanum_{$this->u}", 'api_url' => 'http://127.0.0.1:1', 'api_key' => 'k', 'connection_status' => 'open',
        ]);
        $this->seq = (int) $this->db->insert('email_sequences', [
            'name' => "Seq WA número {$this->u}", 'channel_type' => 'whatsapp', 'graph' => json_encode(self::GRAPH), 'is_active' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        $this->db->query("DELETE FROM sequence_executions WHERE participant_id IN (SELECT id FROM sequence_participants WHERE sequence_id = ?)", [$this->seq]);
        $this->db->query("DELETE FROM sequence_participants WHERE sequence_id = ?", [$this->seq]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seq]);
        foreach ($this->contacts as $c) {
            foreach (['lead_timeline', 'commercial_briefings', 'lead_score'] as $t) {
                try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$c]); } catch (\Throwable $e) {}
            }
            $this->db->delete('whatsapp_contacts', 'id = ?', [$c]);
        }
        $this->db->delete('whatsapp_instances', 'id = ?', [$this->inst]);
    }

    /** Número BR de celular "novo" único para o teste, sem o 55 (como vem da planilha). */
    private function phone(): string
    {
        return '11' . '91' . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
    }

    private function contact(string $phone, ?string $jid = null): int
    {
        $id = (int) $this->db->insert('whatsapp_contacts', [
            'instance_id' => $this->inst, 'remote_jid' => $jid ?? ($phone . '@s.whatsapp.net'),
            'contact_name' => "Planilha {$this->u}", 'phone' => $phone, 'is_group' => 0,
        ]);
        $this->contacts[] = $id;
        return $id;
    }

    private function target(FakeWhatsappApi $api, string $jid, ?string $phone): array
    {
        $m = new \ReflectionMethod(SequenceEngine::class, 'resolveWhatsappTarget');
        $m->setAccessible(true);
        return $m->invoke(new SequenceEngine(), $api, $jid, $phone);
    }

    public function testConsultaComOCodigoDoPaisEAchaONumero(): void
    {
        $api = new FakeWhatsappApi();
        $api->existing['5511917552726'] = '5511917552726@s.whatsapp.net';
        // Exatamente como o lead de planilha ficava gravado
        $t = $this->target($api, '11917552726@s.whatsapp.net', '11917552726');
        $this->assertSame(['5511917552726'], $api->asked[0], 'pergunta pelo número com 55, nunca sem');
        $this->assertTrue($t['exists']);
        $this->assertSame('5511917552726@s.whatsapp.net', $t['jid']);
    }

    public function testCelularSemO9AchaAContaPeloNumeroQueOWhatsAppDevolve(): void
    {
        $api = new FakeWhatsappApi();
        $api->existing['5567999995426'] = '556799995426@s.whatsapp.net'; // conta antiga, JID de 8 dígitos
        $t = $this->target($api, '6799995426@s.whatsapp.net', '6799995426');
        $this->assertSame(['556799995426', '5567999995426'], $api->asked[0]);
        $this->assertTrue($t['exists']);
        $this->assertSame('556799995426@s.whatsapp.net', $t['jid'], 'usa o JID real que o WhatsApp devolveu');
    }

    public function testSoDizQueNaoTemWhatsAppDepoisDeConferirTodasAsFormas(): void
    {
        $api = new FakeWhatsappApi();
        $t = $this->target($api, '5511987654321@s.whatsapp.net', '11987654321');
        $this->assertFalse($t['exists']);
        $this->assertSame(['5511987654321', '551187654321'], $t['checked'], 'a mensagem de erro mostra o que foi consultado');
    }

    public function testTelefoneCorrigidoVemAntesDoJidAntigo(): void
    {
        $api = new FakeWhatsappApi();
        $api->existing['5521996919160'] = '5521996919160@s.whatsapp.net';
        $t = $this->target($api, '5511900000000@s.whatsapp.net', '21996919160');
        $this->assertSame('5521996919160', $api->asked[0][0], 'o telefone (o que o operador corrige) é a 1ª forma');
        $this->assertSame('5521996919160@s.whatsapp.net', $t['jid']);
    }

    public function testConversaRealSemTelefoneUsaOJidComoAntes(): void
    {
        $api = new FakeWhatsappApi();
        $t = $this->target($api, '123456789012345@lid', null);
        $this->assertSame('123456789012345@lid', $t['jid']);
    }

    public function testImportacaoGravaOJidComO55(): void
    {
        $phone = $this->phone();
        $id = (new LeadResolver())->resolve(['name' => "Planilha {$this->u}", 'phone' => $phone, 'source' => 'import']);
        $this->assertNotNull($id);
        $this->contacts[] = (int) $id;
        $c = $this->db->fetch("SELECT remote_jid FROM whatsapp_contacts WHERE id = ?", [$id]);
        $this->assertSame('55' . $phone . '@s.whatsapp.net', $c['remote_jid']);
    }

    /** Participante no estado da tela: WhatsApp 1 falhou, seguiu e está esperando o WhatsApp 2. */
    private function failedParticipant(int $contactId, string $detail): int
    {
        $pid = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $this->seq, 'contact_id' => $contactId, 'status' => 'active',
            'current_node' => 'wa2', 'next_run_at' => date('Y-m-d H:i:s', strtotime('+2 days')),
        ]);
        $rows = [['wa1', 'whatsapp', 'failed', $detail], ['mv', 'tag', 'done', null], ['w1', 'wait', 'waiting', null]];
        foreach ($rows as [$node, $type, $res, $det]) {
            $this->db->insert('sequence_executions', ['participant_id' => $pid, 'node_id' => $node, 'node_type' => $type,
                'attempt' => 1, 'result' => $res, 'detail' => $det]);
        }
        return $pid;
    }

    public function testCorrigirOTelefoneRefazAPartirDaMensagemQueFalhou(): void
    {
        $phone = $this->phone();
        $cid = $this->contact($phone);
        $pid = $this->failedParticipant($cid, "Número sem WhatsApp: 55{$phone} não possui conta no WhatsApp.");

        $this->assertSame(1, (new SequenceEngine())->requeueAfterPhone($cid));
        $p = $this->db->fetch("SELECT current_node, next_run_at FROM sequence_participants WHERE id = ?", [$pid]);
        $this->assertSame('wa1', $p['current_node'], 'volta para a mensagem 1, não segue para a 2');
        $this->assertLessThanOrEqual(time() + 5, strtotime($p['next_run_at']));
        $this->assertNotEmpty($this->db->fetch("SELECT id FROM sequence_executions WHERE participant_id = ? AND result = 'requeued'", [$pid]));
        $this->assertSame(0, (new SequenceEngine())->requeueAfterPhone($cid), 'não refaz duas vezes');
    }

    public function testTentarDeNovoVoltaParaOPrimeiroWhatsappQueFalhou(): void
    {
        $cid = $this->contact($this->phone());
        $pid = $this->failedParticipant($cid, 'Número sem WhatsApp: 11917552726 não possui conta no WhatsApp.');
        $this->db->insert('sequence_executions', ['participant_id' => $pid, 'node_id' => 'wa2', 'node_type' => 'whatsapp',
            'attempt' => 1, 'result' => 'failed', 'detail' => 'Número sem WhatsApp: 11917552726 não possui conta no WhatsApp.']);

        $r = (new SequenceEngine())->requeueWhatsapp([$pid], 'retry');
        $this->assertSame(1, $r['requeued']);
        $this->assertSame('wa1', $this->db->fetch("SELECT current_node FROM sequence_participants WHERE id = ?", [$pid])['current_node'],
            'a mensagem 1 sai antes da 2');
    }

    public function testMigration182RefazSoQuemFoiConsultadoSemO55(): void
    {
        $semDdi = $this->failedParticipant($this->contact($this->phone()), 'Número sem WhatsApp: 11917552726 não possui conta no WhatsApp.');
        $comDdi = $this->failedParticipant($this->contact($this->phone()), 'Número sem WhatsApp: 5511917552726 não possui conta no WhatsApp.');

        $sql = file_get_contents(BASE_PATH . '/migrations/182_requeue_whatsapp_sem_ddi.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $this->db->query($stmt);

        $node = fn($pid) => $this->db->fetch("SELECT current_node FROM sequence_participants WHERE id = ?", [$pid])['current_node'];
        $this->assertSame('wa1', $node($semDdi), 'consultado sem 55: volta para a mensagem 1');
        $this->assertSame('wa2', $node($comDdi), 'consultado com 55 e não existe: não mexe');

        // Rodar de novo não refaz de novo
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $this->db->query($stmt);
        $n = $this->db->fetch("SELECT COUNT(*) n FROM sequence_executions WHERE participant_id = ? AND result = 'requeued'", [$semDdi]);
        $this->assertSame(1, (int) $n['n']);
    }
}
