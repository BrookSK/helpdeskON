<?php
namespace Tests\Integration;

use Database;
use HelpdeskMcpTools;
use McpServer;
use McpToken;
use PHPUnit\Framework\TestCase;

/**
 * Alterações pelo MCP (change helpdesk-mcp-alteracoes) contra helpdesk_on_test:
 * a chave do token, quem recebe as ferramentas, o escopo de empresa e as regras
 * da tela (responsáveis, histórico, demanda, comentários e tarefas).
 */
final class HelpdeskMcpWriteTest extends TestCase
{
    private static bool $createdTables = false;
    private static bool $addedColumn = false;
    private Database $db;
    private array $rows = [];
    private string $u;
    private int $admin;
    private int $att;
    private int $sales;
    private int $coA;
    private int $coB;
    private int $ticket;
    private int $cardA;
    private int $cardB;

    public static function setUpBeforeClass(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') return;
        $db = Database::getInstance();
        if (!(new McpToken())->available()) {
            foreach (explode(';', preg_replace('/^--.*$/m', '', file_get_contents(BASE_PATH . '/migrations/186_helpdesk_mcp.sql'))) as $sql) {
                if (stripos(trim($sql), 'CREATE') === 0) $db->query($sql);
            }
            self::$createdTables = true;
        }
        if (!(new McpToken())->writeAvailable()) {
            foreach (explode(';', preg_replace('/^--.*$/m', '', file_get_contents(BASE_PATH . '/migrations/187_mcp_token_write.sql'))) as $sql) {
                if (stripos(trim($sql), 'ALTER') === 0) $db->query($sql);
            }
            self::$addedColumn = true;
        }
    }

    public static function tearDownAfterClass(): void
    {
        $db = Database::getInstance();
        if (self::$createdTables) $db->query('DROP TABLE mcp_tokens, mcp_access_log');
        elseif (self::$addedColumn) $db->query('ALTER TABLE mcp_tokens DROP COLUMN can_write');
        self::$createdTables = self::$addedColumn = false;
    }

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->u = 'mcpw' . bin2hex(random_bytes(4));
        $user = fn($role) => $this->add('users', ['name' => "{$role} {$this->u}", 'email' => "{$this->u}_{$role}@example.test", 'password' => 'x', 'role' => $role, 'is_active' => 1]);
        $this->admin = $user('super_admin');
        $this->att = $user('attendant');
        $this->sales = $user('comercial');
        $client = $user('client');
        $this->coA = $this->add('companies', ['name' => "Alfa {$this->u}"]);
        $this->coB = $this->add('companies', ['name' => "Beta {$this->u}"]);
        $this->add('user_company_access', ['user_id' => $this->att, 'company_id' => $this->coA]);
        $this->ticket = $this->add('tickets', ['client_id' => $client, 'title' => "Demanda {$this->u}", 'description' => 'x', 'status' => 'open']);
        $card = fn($co, $t, $extra = []) => $this->add('planning_cards', $extra + ['title' => "Card {$t} {$this->u}", 'company_id' => $co, 'created_by' => $this->admin, 'status' => 'open', 'priority' => 'medium']);
        $this->cardA = $card($this->coA, 'um', ['ticket_id' => $this->ticket]);
        $this->cardB = $card($this->coB, 'dois');
    }

    protected function tearDown(): void
    {
        foreach ([$this->cardA, $this->cardB] as $id) {
            foreach (['planning_tasks', 'planning_comments', 'planning_card_history'] as $t) $this->db->delete($t, 'card_id = ?', [$id]);
        }
        $this->db->query('DELETE FROM notifications WHERE message LIKE ?', ["%{$this->u}%"]);
        foreach (array_reverse($this->rows) as [$t, $id]) $this->db->delete($t, 'id = ?', [$id]);
        foreach ([$this->admin, $this->att, $this->sales] as $id) {
            $this->db->delete('mcp_tokens', 'user_id = ?', [$id]);
            $this->db->delete('mcp_access_log', 'user_id = ?', [$id]);
        }
    }

    private function add(string $t, array $d): int
    {
        $id = (int) $this->db->insert($t, $d);
        $this->rows[] = [$t, $id];
        return $id;
    }

    private function tools(int $id, string $role, bool $write = true): HelpdeskMcpTools
    {
        return new HelpdeskMcpTools(['token_id' => 0, 'id' => $id, 'name' => "x {$this->u}", 'role' => $role, 'can_write' => $write], [new McpToken(), 'log']);
    }

    private function card(int $id): array
    {
        return $this->db->fetch('SELECT * FROM planning_cards WHERE id = ?', [$id]);
    }

    private const WRITE_TOOLS = ['alterar_card', 'comentar_card', 'adicionar_tarefa', 'marcar_tarefa'];

    // ---- chave do token

    public function testTokenNasceSoConsultaELigaEDesligaSoPeloDono(): void
    {
        $m = new McpToken();
        $plain = $m->issue($this->att, 'pc');
        $this->assertFalse($m->resolve($plain)['can_write']);
        $id = (int) $this->db->fetch('SELECT id FROM mcp_tokens WHERE user_id = ?', [$this->att])['id'];
        $this->assertFalse($m->setWrite($id, $this->admin, true), 'só o dono muda');
        $this->assertFalse($m->resolve($plain)['can_write']);
        $this->assertTrue($m->setWrite($id, $this->att, true));
        $this->assertTrue($m->resolve($plain)['can_write'], 'liga sem trocar o token');
        $this->assertSame(1, (int) $m->listFor($this->att)[0]['can_write']);
        $m->setWrite($id, $this->att, false);
        $this->assertFalse($m->resolve($plain)['can_write']);
        $this->assertTrue($m->resolve($m->issue($this->att, 'ja ligado', null, true))['can_write']);
    }

    public function testSemAChaveSoConsultaEAAlteracaoExplicaComoLigar(): void
    {
        $t = $this->tools($this->att, 'attendant', false);
        $defs = $t->definitions();
        $this->assertSame([], array_intersect(self::WRITE_TOOLS, array_column($defs, 'name')));
        foreach ($defs as $d) $this->assertTrue($d['annotations']['readOnlyHint']);
        $this->assertStringContainsString('somente leitura', $t->instructions());

        $r = $t->call('alterar_card', ['id' => $this->cardA, 'status' => 'completed']);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('Permitir alterações', $r['text']);
        $this->assertSame('open', $this->card($this->cardA)['status']);
    }

    public function testComAChaveRecebeAsFerramentasMarcadasParaAprovacao(): void
    {
        $t = $this->tools($this->att, 'attendant');
        $defs = array_column($t->definitions(), null, 'name');
        foreach (self::WRITE_TOOLS as $name) {
            $this->assertArrayHasKey($name, $defs);
            $this->assertFalse($defs[$name]['annotations']['readOnlyHint'], $name);
        }
        $this->assertTrue($defs['alterar_card']['annotations']['destructiveHint']);
        $this->assertFalse($defs['comentar_card']['annotations']['destructiveHint']);
        $this->assertTrue($defs['consultar_card']['annotations']['readOnlyHint']);
        $init = (new McpServer($t))->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => []]);
        $this->assertStringContainsString('Só altere quando a pessoa pedir', $init['result']['instructions']);
    }

    public function testPapelSemPlanejamentoNaoRecebeMesmoComAChave(): void
    {
        $t = $this->tools($this->att, 'marketing');
        $this->assertFalse($t->canWrite());
        $this->assertSame([], array_intersect(self::WRITE_TOOLS, array_column($t->definitions(), 'name')));
        $this->assertSame(-32602, (new McpServer($t))->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'alterar_card', 'arguments' => ['id' => $this->cardA]]])['error']['code']);
    }

    // ---- alterar_card

    public function testAlterarCardGravaComHistoricoViaClaudeEAcompanhaADemanda(): void
    {
        $r = $this->tools($this->att, 'attendant')->call('alterar_card', [
            'id' => $this->cardA, 'status' => 'in_progress', 'prioridade' => 'high',
            'responsavel' => "attendant {$this->u}", 'inicio' => '2026-12-10', 'fim' => '2026-12-18 17:30', 'prazo' => '2026-12-20 18:00',
        ]);
        $this->assertTrue($r['ok'], $r['text']);
        $this->assertStringContainsString('Status: Aberto → Em andamento', $r['text']);
        $this->assertStringContainsString("Responsável: ninguém → attendant {$this->u}", $r['text']);

        $c = $this->card($this->cardA);
        $this->assertSame(['in_progress', 'high', $this->att], [$c['status'], $c['priority'], (int) $c['assigned_to']]);
        $this->assertSame(['2026-12-10 00:00:00', '2026-12-18 17:30:00', '2026-12-20 18:00:00'], [$c['start_date'], $c['end_date'], $c['due_date']]);
        $this->assertSame('in_progress', $this->db->fetch('SELECT status FROM tickets WHERE id = ?', [$this->ticket])['status']);

        $hist = $this->db->fetchAll('SELECT field, source, user_id FROM planning_card_history WHERE card_id = ?', [$this->cardA]);
        $this->assertCount(6, $hist);
        $this->assertSame(['claude'], array_values(array_unique(array_column($hist, 'source'))));
        $this->assertSame([$this->att], array_values(array_unique(array_map('intval', array_column($hist, 'user_id')))));

        // Só a data mantém a hora que o campo já tinha.
        $this->tools($this->att, 'attendant')->call('alterar_card', ['id' => $this->cardA, 'prazo' => '2026-12-22']);
        $this->assertSame('2026-12-22 18:00:00', $this->card($this->cardA)['due_date']);

        $log = (new McpToken())->recentFor($this->att);
        $this->assertSame('alterar_card', $log[0]['tool']);
        $this->assertSame('ok', $log[0]['status']);
    }

    public function testAlterarCardDeEmpresaNaoLiberadaRespondeNaoEncontrado(): void
    {
        $r = $this->tools($this->att, 'attendant')->call('alterar_card', ['id' => $this->cardB, 'status' => 'completed']);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('não encontrado', $r['text']);
        $this->assertSame('open', $this->card($this->cardB)['status']);
    }

    public function testAlterarCardRecusaComAsRegrasDaTela(): void
    {
        $t = $this->tools($this->att, 'attendant');
        $fail = function (array $args, string $expect) use ($t) {
            $r = $t->call('alterar_card', ['id' => $this->cardA] + $args);
            $this->assertFalse($r['ok'], json_encode($args));
            $this->assertStringContainsString($expect, $r['text']);
        };
        $fail(['tecnico' => "comercial {$this->u}"], 'não pode ser vinculado como Técnico');
        $fail(['responsavel' => "client {$this->u}"], 'Ninguém ativo');
        $fail(['responsavel' => $this->u], 'Mais de uma pessoa');
        $fail(['prazo' => '20/12/2026'], 'AAAA-MM-DD');
        $fail(['prazo' => '2026-02-30'], 'AAAA-MM-DD');
        $fail(['inicio' => '2026-12-20 10:00', 'fim' => '2026-12-19 10:00'], 'depois do fim');
        $fail(['status' => 'apagado'], 'Status inválido');
        $fail(['titulo' => '  '], 'título');
        $fail([], 'pelo menos um campo');
        $c = $this->card($this->cardA);
        $this->assertSame(['open', null, null], [$c['status'], $c['technical_responsible_id'], $c['due_date']]);
        $this->assertSame(0, (int) $this->db->fetch('SELECT COUNT(*) n FROM planning_card_history WHERE card_id = ?', [$this->cardA])['n']);

        $this->assertStringContainsString('Nada mudou', $t->call('alterar_card', ['id' => $this->cardA, 'status' => 'open'])['text']);
        $this->assertTrue($t->call('alterar_card', ['id' => $this->cardA, 'tecnico' => (string) $this->att])['ok']);
        $this->assertSame($this->att, (int) $this->card($this->cardA)['technical_responsible_id']);
    }

    // ---- comentários e tarefas

    public function testComentarioAvisaOCriadorDoCard(): void
    {
        $r = $this->tools($this->att, 'attendant')->call('comentar_card', ['id' => $this->cardA, 'texto' => "Feito no ambiente de teste {$this->u}"]);
        $this->assertTrue($r['ok'], $r['text']);
        $row = $this->db->fetch('SELECT user_id, message FROM planning_comments WHERE card_id = ?', [$this->cardA]);
        $this->assertSame([$this->att, "Feito no ambiente de teste {$this->u}"], [(int) $row['user_id'], $row['message']]);
        $this->assertNotNull($this->db->fetch("SELECT 1 FROM notifications WHERE user_id = ? AND title = 'Novo comentário no card' AND message LIKE ?", [$this->admin, "%{$this->u}%"]));
        $this->assertFalse($this->tools($this->att, 'attendant')->call('comentar_card', ['id' => $this->cardB, 'texto' => 'x'])['ok']);
    }

    public function testTarefaCriadaAparecePeloNumeroEMarcarNaoDesmarca(): void
    {
        $t = $this->tools($this->att, 'attendant');
        $r = $t->call('adicionar_tarefa', ['id' => $this->cardA, 'titulo' => 'Validar boleto', 'descricao' => 'com o cliente']);
        $this->assertTrue($r['ok'], $r['text']);
        $task = $this->db->fetch('SELECT * FROM planning_tasks WHERE card_id = ?', [$this->cardA]);
        $this->assertSame(['Validar boleto', 'com o cliente', $this->att], [$task['title'], $task['description'], (int) $task['created_by']]);
        $this->assertStringContainsString("[ ] (tarefa {$task['id']}) Validar boleto", $t->call('consultar_card', ['id' => $this->cardA])['text']);

        $this->assertStringContainsString('marcada como concluída', $t->call('marcar_tarefa', ['tarefa' => $task['id']])['text']);
        $this->assertStringContainsString('já estava concluída', $t->call('marcar_tarefa', ['tarefa' => $task['id'], 'concluida' => true])['text']);
        $done = $this->db->fetch('SELECT is_completed, completed_by FROM planning_tasks WHERE id = ?', [$task['id']]);
        $this->assertSame([1, $this->att], [(int) $done['is_completed'], (int) $done['completed_by']]);
        $t->call('marcar_tarefa', ['tarefa' => $task['id'], 'concluida' => false]);
        $this->assertSame(0, (int) $this->db->fetch('SELECT is_completed FROM planning_tasks WHERE id = ?', [$task['id']])['is_completed']);

        $other = $this->add('planning_tasks', ['card_id' => $this->cardB, 'title' => 'outra', 'created_by' => $this->admin]);
        $r = $t->call('marcar_tarefa', ['tarefa' => $other]);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('não encontrada', $r['text']);
    }
}
