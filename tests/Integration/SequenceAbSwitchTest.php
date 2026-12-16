<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use SequenceEngine;

/**
 * Integração (helpdesk_on_test): com o Teste A/B desligado, o texto B guardado no bloco não
 * pode ser enviado (leads recebiam uma mensagem que não aparecia na tela).
 * O WhatsApp é um servidor HTTP falso local: guarda o texto recebido.
 */
final class SequenceAbSwitchTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $inst;
    private int $seq;
    private int $contact;
    private int $part;
    private $proc;
    private string $dir;
    private array $tpl = [];
    private bool $addedColumn = false;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->u = uniqid();
        \SchemaInfo::reset();
        if (!\SchemaInfo::hasColumn('email_sequences', 'whatsapp_instance_id')) { // migration 138
            $this->db->query("ALTER TABLE email_sequences ADD COLUMN whatsapp_instance_id INT NULL");
            $this->addedColumn = true;
            \SchemaInfo::reset();
        }
        $this->dir = sys_get_temp_dir() . '/evo_' . $this->u;
        mkdir($this->dir);
        file_put_contents($this->dir . '/r.php', '<?php $b = json_decode(file_get_contents("php://input"), true); $u = $_SERVER["REQUEST_URI"];
header("Content-Type: application/json");
if (strpos($u, "connectionState")) { echo json_encode(["instance" => ["state" => "open"]]); return; }
if (strpos($u, "whatsappNumbers")) { echo json_encode(array_map(fn($n) => ["exists" => true, "jid" => $n . "@s.whatsapp.net", "number" => $n], $b["numbers"])); return; }
if (strpos($u, "sendText")) { file_put_contents(__DIR__ . "/sent.txt", $b["text"] ?? ($b["textMessage"]["text"] ?? "")); echo json_encode(["key" => ["id" => uniqid("t"), "remoteJid" => "5511911112222@s.whatsapp.net"]]); return; }
echo "{}";');
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
        fclose($s);
        $this->proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $this->dir . '/r.php'], [['pipe', 'r'], ['file', $this->dir . '/o', 'w'], ['file', $this->dir . '/e', 'w']], $pipes);
        for ($i = 0; $i < 50 && !($c = @fsockopen('127.0.0.1', $port)); $i++) usleep(100000);
        if (!empty($c)) fclose($c);

        $this->inst = (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "ab_{$this->u}", 'api_url' => "http://127.0.0.1:{$port}", 'api_key' => 'k', 'connection_status' => 'open',
        ]);
        $this->seq = (int) $this->db->insert('email_sequences', [
            'name' => "Seq AB {$this->u}", 'channel_type' => 'whatsapp', 'graph' => '{}', 'is_active' => 1, 'whatsapp_instance_id' => $this->inst,
        ]);
        $this->contact = (int) $this->db->insert('whatsapp_contacts', [
            'instance_id' => $this->inst, 'remote_jid' => "lead_{$this->u}", 'contact_name' => 'Antônio Teste', 'phone' => '11911112222', 'is_group' => 0,
        ]);
        // O lead já tinha sido sorteado como B quando o teste estava ligado.
        $this->part = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $this->seq, 'contact_id' => $this->contact, 'status' => 'active', 'ab_variant' => 'B',
        ]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        if ($this->proc) { proc_terminate($this->proc); proc_close($this->proc); }
        array_map('unlink', glob($this->dir . '/*'));
        @rmdir($this->dir);
        foreach (['prospecting_message_log', 'prospecting_lead_outcome', 'lead_timeline', 'lead_score', 'whatsapp_messages', 'sequence_participants'] as $t) {
            try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$this->contact]); } catch (\Throwable $e) {}
        }
        $this->db->delete('whatsapp_contacts', 'id = ?', [$this->contact]);
        $this->db->delete('email_sequences', 'id = ?', [$this->seq]);
        $this->db->delete('whatsapp_instances', 'id = ?', [$this->inst]);
        foreach ($this->tpl as $t) $this->db->delete('message_templates', 'id = ?', [$t]);
        if ($this->addedColumn) {
            $this->db->query("ALTER TABLE email_sequences DROP COLUMN whatsapp_instance_id");
            \SchemaInfo::reset();
        }
    }

    private function enviar(array $data): string
    {
        $p = $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$this->part]);
        $r = (new \ReflectionMethod(SequenceEngine::class, 'doWhatsapp'))->invoke(new SequenceEngine(), $p, ['id' => 'w1', 'data' => $data]);
        $this->assertTrue($r, is_string($r) ? $r : 'envio');
        return (string) file_get_contents($this->dir . '/sent.txt');
    }

    private const A = 'Olá {{primeiro_nome}}! Tudo bem? Sou a Evelyn.';
    private const B = 'Escrevo porque a empresa tem o perfil dos nossos clientes.';

    public function testDesligadoEnviaAMensagemDaTelaMesmoComTextoBGuardado(): void
    {
        foreach ([0, '0', '', null, false] as $off) {
            $this->assertSame('Olá Antônio! Tudo bem? Sou a Evelyn.', $this->enviar(['body' => self::A, 'body_b' => self::B, 'ab_enabled' => $off]));
        }
        $this->assertSame('Olá Antônio! Tudo bem? Sou a Evelyn.', $this->enviar(['body' => self::A, 'body_b' => self::B]), 'bloco sem o campo');
    }

    public function testLigadoContinuaEnviandoAVarianteDoLead(): void
    {
        $this->assertSame(self::B, $this->enviar(['body' => self::A, 'body_b' => self::B, 'ab_enabled' => 1]));
        $this->db->update('sequence_participants', ['ab_variant' => 'A'], 'id = ?', [$this->part]);
        $this->assertStringStartsWith('Olá Antônio', $this->enviar(['body' => self::A, 'body_b' => self::B, 'ab_enabled' => 1]));
    }

    public function testTextoDoBlocoVenceOTemplateAntigo(): void
    {
        $this->tpl[] = $t = (int) $this->db->insert('message_templates', ['name' => "T {$this->u}", 'channel' => 'whatsapp', 'body' => 'Texto do template']);
        $this->assertSame('Texto editado', $this->enviar(['body' => 'Texto editado', 'template_id' => $t]));
        $this->assertSame('Texto do template', $this->enviar(['body' => '', 'template_id' => $t]), 'sem texto no bloco usa o template');
    }

    /** Mesma regra no bloco "Enviar e-mail" (confere o que foi para o envio). */
    public function testEmailDesligadoUsaAssuntoETextoPrincipais(): void
    {
        $user = (int) ($this->db->fetch("SELECT id FROM users ORDER BY id LIMIT 1")['id'] ?? 0);
        $acc = (int) $this->db->insert('email_accounts', ['email' => "ab_{$this->u}@example.test", 'display_name' => 'Evelyn', 'smtp_host' => 'x', 'smtp_port' => 1,
            'smtp_encryption' => 'tls', 'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1, 'created_by' => $user ?: null]);
        try {
            $this->db->update('email_sequences', ['email_account_id' => $acc], 'id = ?', [$this->seq]);
            $this->db->update('whatsapp_contacts', ['lead_email' => "lead_{$this->u}@example.test"], 'id = ?', [$this->contact]);
            $engine = new SequenceEngine();
            $p = $this->db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$this->part]);
            $seq = $this->db->fetch("SELECT * FROM email_sequences WHERE id = ?", [$this->seq]);
            $m = new \ReflectionMethod(SequenceEngine::class, 'doSend');
            $args = [];
            foreach ($m->getParameters() as $par) {
                $args[] = ['participant' => $p, 'node' => ['id' => 's1', 'data' => ['subject' => 'Assunto A', 'body' => 'Texto A', 'subject_b' => 'Assunto B', 'body_b' => 'Texto B', 'ab_enabled' => 0]], 'seq' => $seq][$par->getName()]
                    ?? ($par->isDefaultValueAvailable() ? $par->getDefaultValue() : null);
            }
            $this->assertTrue($m->invoke($engine, ...$args));
            $buf = json_encode((array) (new \ReflectionProperty(SequenceEngine::class, 'emailBuffer'))->getValue($engine));
            $this->assertStringContainsString('Assunto A', $buf);
            $this->assertStringNotContainsString('Assunto B', $buf);
            $this->assertStringNotContainsString('Texto B', $buf);
            $this->assertStringContainsString('"variant":null', $buf);
        } finally {
            $this->db->update('email_sequences', ['email_account_id' => null], 'id = ?', [$this->seq]);
            $this->db->delete('email_accounts', 'id = ?', [$acc]);
        }
    }
}
