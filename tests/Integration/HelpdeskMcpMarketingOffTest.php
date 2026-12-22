<?php
namespace Tests\Integration;

use Database;
use HelpdeskMcpTools;
use MarketingItem;
use PHPUnit\Framework\TestCase;

/**
 * Posts de marketing e avisos de off pelo MCP (change helpdesk-mcp-marketing-off)
 * contra helpdesk_on_test. Os posts de teste não têm conta da Zernio: nada sai para fora.
 */
final class HelpdeskMcpMarketingOffTest extends TestCase
{
    private Database $db;
    private MarketingItem $items;
    private string $u;
    private int $admin;
    private int $mkt;
    private int $mkt2;
    private int $att;
    private array $itemIds = [];
    private array $users = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->items = new MarketingItem();
        $this->u = 'mcpmo' . bin2hex(random_bytes(4));
        $user = function (string $role, string $tag): int {
            $id = (int) $this->db->insert('users', ['name' => "{$tag} {$this->u}", 'email' => "{$this->u}_{$tag}@example.test", 'password' => 'x', 'role' => $role, 'is_active' => 1]);
            return $this->users[] = $id;
        };
        $this->admin = $user('super_admin', 'admin');
        $this->mkt = $user('marketing', 'mkt');
        $this->mkt2 = $user('marketing', 'mkt2');
        $this->att = $user('attendant', 'att');
    }

    protected function tearDown(): void
    {
        foreach ($this->itemIds as $id) {
            $this->db->delete('marketing_item_history', 'item_id = ?', [$id]);
            $this->db->delete('marketing_items', 'id = ?', [$id]);
        }
        foreach ($this->users as $id) {
            $this->db->delete('user_unavailabilities', 'user_id = ?', [$id]);
            $this->db->delete('notifications', 'user_id = ?', [$id]);
            $this->db->delete('users', 'id = ?', [$id]);
        }
    }

    private function tools(int $id, string $role, bool $write = true): HelpdeskMcpTools
    {
        return new HelpdeskMcpTools(['token_id' => 0, 'id' => $id, 'name' => "x {$this->u}", 'role' => $role, 'can_write' => $write]);
    }

    private function post(int $owner, string $status, ?string $when = '2099-02-10 10:30:00', string $title = 'Post'): int
    {
        $id = (int) $this->items->create([
            'title' => "{$title} {$this->u}", 'created_by' => $owner, 'assigned_to' => $owner, 'status' => $status,
            'post_type' => 'image', 'scheduled_at' => $when,
        ]);
        return $this->itemIds[] = $id;
    }

    private function row(int $id): array
    {
        return $this->db->fetch('SELECT * FROM marketing_items WHERE id = ?', [$id]);
    }

    // ---- quem recebe as ferramentas

    public function testSemAChaveSoConsultaECadaPapelRecebeAsSuas(): void
    {
        $names = fn($t) => array_column($t->definitions(), 'name');
        $writeTools = ['reagendar_post_marketing', 'aprovar_post_marketing', 'criar_aviso_off', 'remover_aviso_off'];

        $semChave = $names($this->tools($this->admin, 'super_admin', false));
        $this->assertSame([], array_intersect($writeTools, $semChave));
        $this->assertContains('listar_posts_marketing', $semChave);
        $this->assertContains('listar_avisos_off', $semChave);

        $mkt = $names($this->tools($this->mkt, 'marketing'));
        $this->assertContains('reagendar_post_marketing', $mkt);
        $this->assertNotContains('criar_aviso_off', $mkt, 'marketing não usa o Planejamento');

        $att = $names($this->tools($this->att, 'attendant'));
        $this->assertContains('criar_aviso_off', $att);
        $this->assertNotContains('reagendar_post_marketing', $att);
    }

    // ---- marketing

    public function testListaPostsPorPapelStatusEPeriodo(): void
    {
        $meu = $this->post($this->mkt, 'em_producao', '2099-02-10 10:30:00', 'Meu');
        $outro = $this->post($this->mkt2, 'aguardando_aprovacao', '2099-03-01 09:00:00', 'Alheio');
        $arq = $this->post($this->mkt, 'arquivado', '2099-02-11 10:00:00', 'Velho');

        $r = $this->tools($this->mkt, 'marketing', false)->call('listar_posts_marketing', ['texto' => $this->u]);
        $this->assertTrue($r['ok']);
        $this->assertStringContainsString("#{$meu} ", $r['text']);
        $this->assertStringNotContainsString("#{$outro} ", $r['text'], 'marketing vê só os próprios');
        $this->assertStringNotContainsString("#{$arq} ", $r['text'], 'arquivado fica de fora sem status');

        $r = $this->tools($this->admin, 'super_admin', false)->call('listar_posts_marketing', ['texto' => $this->u, 'status' => 'aguardando_aprovacao']);
        $this->assertStringContainsString("#{$outro} ", $r['text']);
        $this->assertStringNotContainsString("#{$meu} ", $r['text']);

        $r = $this->tools($this->admin, 'super_admin', false)->call('listar_posts_marketing', ['texto' => $this->u, 'de' => '2099-02-01', 'ate' => '2099-02-28']);
        $this->assertStringContainsString("#{$meu} ", $r['text']);
        $this->assertStringNotContainsString("#{$outro} ", $r['text']);
        $this->assertStringContainsString('<conteudo_de_terceiros>', $r['text']);

        $this->assertFalse($this->tools($this->admin, 'super_admin', false)->call('listar_posts_marketing', ['status' => 'inventado'])['ok']);
    }

    public function testReagendaMantendoAHoraERegistraNoHistorico(): void
    {
        $id = $this->post($this->mkt, 'em_producao');
        $r = $this->tools($this->mkt, 'marketing')->call('reagendar_post_marketing', ['id' => $id, 'data' => '2099-03-05']);
        $this->assertTrue($r['ok'], $r['text']);
        $this->assertSame('2099-03-05 10:30:00', $this->row($id)['scheduled_at']);
        $hist = $this->db->fetch("SELECT * FROM marketing_item_history WHERE item_id = ? AND action = 'updated' ORDER BY id DESC LIMIT 1", [$id]);
        $this->assertSame($this->mkt, (int) $hist['user_id']);
        $this->assertStringContainsString('via Claude', $hist['notes']);

        $again = $this->tools($this->mkt, 'marketing')->call('reagendar_post_marketing', ['id' => $id, 'data' => '2099-03-05 10:30']);
        $this->assertStringContainsString('Nada mudou', $again['text']);
        $this->assertFalse($this->tools($this->mkt, 'marketing')->call('reagendar_post_marketing', ['id' => $id, 'data' => '05/03/2099'])['ok']);
    }

    public function testReagendarRespeitaDonoEStatus(): void
    {
        $alheio = $this->post($this->mkt2, 'em_producao');
        $r = $this->tools($this->mkt, 'marketing')->call('reagendar_post_marketing', ['id' => $alheio, 'data' => '2099-04-01']);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('não encontrado', $r['text']);
        $this->assertSame('2099-02-10 10:30:00', $this->row($alheio)['scheduled_at']);

        $aprovado = $this->post($this->mkt, 'aprovado');
        $this->assertFalse($this->tools($this->mkt, 'marketing')->call('reagendar_post_marketing', ['id' => $aprovado, 'data' => '2099-04-01'])['ok'], 'responsável não mexe no aprovado');
        $this->assertTrue($this->tools($this->admin, 'super_admin')->call('reagendar_post_marketing', ['id' => $aprovado, 'data' => '2099-04-01'])['ok'], 'administrador mexe no aprovado');

        foreach (['agendado', 'publicado'] as $status) {
            $id = $this->post($this->mkt, $status);
            $this->assertFalse($this->tools($this->admin, 'super_admin')->call('reagendar_post_marketing', ['id' => $id, 'data' => '2099-04-01'])['ok'], "{$status}: a data já foi para a rede");
            $this->assertSame('2099-02-10 10:30:00', $this->row($id)['scheduled_at']);
        }

        $semChave = $this->tools($this->mkt, 'marketing', false)->call('reagendar_post_marketing', ['id' => $this->post($this->mkt, 'em_producao'), 'data' => '2099-04-01']);
        $this->assertFalse($semChave['ok']);
        $this->assertStringContainsString('Permitir alterações', $semChave['text']);
    }

    public function testAprovarSoAdministradorESoAguardandoAprovacao(): void
    {
        $id = $this->post($this->mkt, 'aguardando_aprovacao');

        $r = $this->tools($this->mkt, 'marketing')->call('aprovar_post_marketing', ['id' => $id]);
        $this->assertFalse($r['ok']);
        $this->assertSame('aguardando_aprovacao', $this->row($id)['status']);

        $r = $this->tools($this->admin, 'super_admin')->call('aprovar_post_marketing', ['id' => $id]);
        $this->assertTrue($r['ok'], $r['text']);
        $row = $this->row($id);
        $this->assertSame(['aprovado', $this->admin], [$row['status'], (int) $row['approved_by']]);
        $this->assertNotNull($row['approved_at']);
        $hist = $this->db->fetch("SELECT * FROM marketing_item_history WHERE item_id = ? AND action = 'approved'", [$id]);
        $this->assertSame($this->admin, (int) $hist['user_id']);
        $this->assertSame(1, (int) $this->db->fetch("SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND title = 'Conteúdo aprovado'", [$this->mkt])['n']);

        $dup = $this->tools($this->admin, 'super_admin')->call('aprovar_post_marketing', ['id' => $id]);
        $this->assertFalse($dup['ok'], 'não aprova duas vezes');

        $producao = $this->post($this->mkt, 'em_producao');
        $this->assertFalse($this->tools($this->admin, 'super_admin')->call('aprovar_post_marketing', ['id' => $producao])['ok']);
        $this->assertSame('em_producao', $this->row($producao)['status']);
    }

    // ---- avisos de off

    private function off(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM user_unavailabilities WHERE id = ?', [$id]) ?: null;
    }

    public function testCriaListaERemoveAvisoDeOffDoProprioDono(): void
    {
        $t = $this->tools($this->att, 'attendant');
        $r = $t->call('criar_aviso_off', ['data_inicio' => '2099-12-22', 'hora_inicio' => '06:30', 'hora_fim' => '11:00', 'motivo' => "Notebook {$this->u}"]);
        $this->assertTrue($r['ok'], $r['text']);
        $row = $this->db->fetch('SELECT * FROM user_unavailabilities WHERE user_id = ?', [$this->att]);
        $this->assertSame(['2099-12-22 06:30:00', '2099-12-22 11:00:00', 0, $this->att, $this->att], [$row['start_at'], $row['end_at'], (int) $row['all_day'], (int) $row['user_id'], (int) $row['created_by']]);

        $dia = $t->call('criar_aviso_off', ['data_inicio' => '2099-12-24', 'data_fim' => '2099-12-26', 'dia_inteiro' => true]);
        $this->assertTrue($dia['ok'], $dia['text']);

        $lista = $this->tools($this->att, 'attendant', false)->call('listar_avisos_off', []);
        $this->assertStringContainsString("Aviso {$row['id']}:", $lista['text']);
        $this->assertStringContainsString("Notebook {$this->u}", $lista['text']);

        $this->assertTrue($t->call('remover_aviso_off', ['id' => $row['id']])['ok']);
        $this->assertNull($this->off((int) $row['id']));
    }

    public function testAvisoDeOffRecusaDadosInvalidosEPessoaDeOutro(): void
    {
        $t = $this->tools($this->att, 'attendant');
        $this->assertFalse($t->call('criar_aviso_off', ['data_inicio' => '2099-12-22', 'hora_inicio' => '11:00', 'hora_fim' => '06:30'])['ok'], 'fim antes do início');
        $this->assertFalse($t->call('criar_aviso_off', ['data_inicio' => '22/12/2099', 'dia_inteiro' => true])['ok']);
        $this->assertFalse($t->call('criar_aviso_off', ['data_inicio' => '2099-12-22', 'hora_inicio' => '06:30', 'hora_fim' => '11:00', 'pessoa' => (string) $this->mkt])['ok'], 'só administrador cria para outra pessoa');
        $this->assertSame(0, (int) $this->db->fetch('SELECT COUNT(*) AS n FROM user_unavailabilities WHERE user_id IN (?, ?)', [$this->att, $this->mkt])['n']);
    }

    public function testAdministradorCriaParaOutroEOutroNaoRemoveDeTerceiro(): void
    {
        $r = $this->tools($this->admin, 'super_admin')->call('criar_aviso_off', ['data_inicio' => '2099-12-30', 'dia_inteiro' => true, 'pessoa' => (string) $this->att]);
        $this->assertTrue($r['ok'], $r['text']);
        $row = $this->db->fetch('SELECT * FROM user_unavailabilities WHERE user_id = ?', [$this->att]);
        $this->assertSame($this->admin, (int) $row['created_by']);
        $this->assertStringContainsString('Ninguém foi avisado', $r['text']);

        $semAcesso = $this->tools($this->att2(), 'attendant')->call('remover_aviso_off', ['id' => $row['id']]);
        $this->assertFalse($semAcesso['ok']);
        $this->assertNotNull($this->off((int) $row['id']), 'aviso de outra pessoa continua');
        $this->assertTrue($this->tools($this->admin, 'super_admin')->call('remover_aviso_off', ['id' => $row['id']])['ok']);
    }

    private function att2(): int
    {
        $id = (int) $this->db->insert('users', ['name' => "att2 {$this->u}", 'email' => "{$this->u}_att2@example.test", 'password' => 'x', 'role' => 'attendant', 'is_active' => 1]);
        return $this->users[] = $id;
    }
}
