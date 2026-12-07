<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use CrmBoard;
use CrmCardMover;
use Database;

/**
 * Integração (helpdesk_on_test): ordem dos cards do quadro. O card fica onde o gestor
 * soltou, os outros mantêm a ordem, nada se reposiciona sozinho ao recarregar, e a
 * coluna carrega em páginas (50 por vez) na mesma ordem.
 */
final class CrmCardOrderTest extends TestCase
{
    private Database $db;
    private CrmBoard $board;
    private string $u;
    private int $userId;
    private int $boardId;
    /** @var array<string,int> */
    private array $col = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->board = new CrmBoard();
        $this->u = uniqid();
        $this->userId = (int) $this->db->insert('users', [
            'name' => "Ordem {$this->u}", 'email' => "ordem_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'comercial', 'is_active' => 1,
        ]);
        $this->boardId = (int) $this->db->insert('crm_boards', ['name' => "Ordem {$this->u}", 'created_by' => $this->userId]);
        foreach (['A' => 0, 'B' => 1] as $n => $pos) {
            $this->col[$n] = (int) $this->db->insert('crm_columns', ['board_id' => $this->boardId, 'name' => "Coluna {$n}", 'position' => $pos]);
        }
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        $this->db->query("DELETE FROM crm_card_activities WHERE card_id IN (SELECT id FROM crm_cards WHERE column_id IN (SELECT id FROM crm_columns WHERE board_id = ?))", [$this->boardId]);
        $this->db->query("DELETE FROM crm_cards WHERE column_id IN (SELECT id FROM crm_columns WHERE board_id = ?)", [$this->boardId]);
        $this->db->delete('crm_columns', 'board_id = ?', [$this->boardId]);
        $this->db->delete('crm_boards', 'id = ?', [$this->boardId]);
        $this->db->delete('users', 'id = ?', [$this->userId]);
    }

    /** @return int[] ids criados, na ordem dada */
    private function cards(string $col, array $titles, ?array $positions = null): array
    {
        $ids = [];
        foreach (array_values($titles) as $i => $t) {
            $ids[] = (int) $this->db->insert('crm_cards', [
                'column_id' => $this->col[$col], 'title' => $t, 'position' => $positions[$i] ?? $i,
            ]);
        }
        return $ids;
    }

    /** Títulos na ordem que o quadro mostra. */
    private function order(string $col): array
    {
        return array_column($this->board->getCards($this->col[$col]), 'title');
    }

    public function testSoltarEntreCardsDeOutraColuna(): void
    {
        [$a1, $a2] = $this->cards('A', ['a1', 'a2']);
        [$b1, $b2, $b3] = $this->cards('B', ['b1', 'b2', 'b3']);
        // a1 solto entre b1 e b2 (abaixo dele está b2, acima b1)
        $this->board->moveCard($a1, $this->col['B'], 0, $b2, $b1);
        $this->assertSame(['b1', 'a1', 'b2', 'b3'], $this->order('B'));
        $this->assertSame(['a2'], $this->order('A'));
        $pos = array_column($this->board->getCards($this->col['B']), 'position');
        $this->assertSame([0, 1, 2, 3], array_map('intval', $pos), 'posições sem empate');
    }

    public function testReordenarNaMesmaColunaSoMexeNoCardMovido(): void
    {
        [$c1, $c2, $c3, $c4] = $this->cards('A', ['c1', 'c2', 'c3', 'c4']);
        // c1 para o fim (acima dele fica c4)
        $this->board->moveCard($c1, $this->col['A'], 0, null, $c4);
        $this->assertSame(['c2', 'c3', 'c4', 'c1'], $this->order('A'));
        // c4 para o topo (abaixo dele fica c2)
        $this->board->moveCard($c4, $this->col['A'], 0, $c2, null);
        $this->assertSame(['c4', 'c2', 'c3', 'c1'], $this->order('A'));
        // Ler de novo (recarregar a tela) não muda nada
        $this->assertSame(['c4', 'c2', 'c3', 'c1'], $this->order('A'));
    }

    public function testCardsAntigosComPosicaoEmpatadaGanhamOrdemFixa(): void
    {
        // Como no banco real: vários cards com position 0. A ordem exibida é (position, id).
        [$d1, $d2, $d3] = $this->cards('A', ['d1', 'd2', 'd3'], [0, 0, 0]);
        $this->assertSame(['d1', 'd2', 'd3'], $this->order('A'), 'empate desempata pelo id, sempre igual');
        [$x] = $this->cards('B', ['x']);
        $this->board->moveCard($x, $this->col['A'], 0, $d2, $d1);
        $this->assertSame(['d1', 'x', 'd2', 'd3'], $this->order('A'));
        $pos = array_map('intval', array_column($this->board->getCards($this->col['A']), 'position'));
        $this->assertSame([0, 1, 2, 3], $pos);
    }

    public function testVizinhoQueSaiuDaColunaUsaOOutro(): void
    {
        [$e1, $e2, $e3] = $this->cards('A', ['e1', 'e2', 'e3']);
        [$y] = $this->cards('B', ['y']);
        // A tela estava desatualizada: o "card de baixo" (y) já não está na coluna A
        $this->board->moveCard($e3, $this->col['A'], 2, $y, $e1);
        $this->assertSame(['e1', 'e3', 'e2'], $this->order('A'), 'entra logo depois do card de cima');
    }

    public function testMovimentoAutomaticoVaiProTopoSemEmbaralhar(): void
    {
        $ids = $this->cards('A', ['f1', 'f2', 'f3']);
        [$z] = $this->cards('B', ['z']);
        $this->board->moveCard($z, $this->col['A'], 0); // como os gatilhos automáticos (posição 0)
        $this->assertSame(['z', 'f1', 'f2', 'f3'], $this->order('A'));
    }

    public function testArrastarPeloMoverGuardaAPosicao(): void
    {
        [$g1, $g2] = $this->cards('A', ['g1', 'g2']);
        [$h1, $h2] = $this->cards('B', ['h1', 'h2']);
        $r = (new CrmCardMover($this->board))->move($g2, $this->col['B'], 1, null, $this->userId, $h2, $h1);
        $this->assertTrue($r['ok']);
        $this->assertSame(['h1', 'g2', 'h2'], $this->order('B'));
    }

    public function testPaginasDaColunaNaOrdemEContagem(): void
    {
        $titles = array_map(fn($i) => sprintf('p%03d', $i), range(1, 120));
        $this->cards('A', $titles);
        $p1 = array_column($this->board->getCards($this->col['A'], CrmBoard::CARDS_PAGE_SIZE, 0), 'title');
        $p2 = array_column($this->board->getCards($this->col['A'], CrmBoard::CARDS_PAGE_SIZE, 50), 'title');
        $p3 = array_column($this->board->getCards($this->col['A'], CrmBoard::CARDS_PAGE_SIZE, 100), 'title');
        $this->assertCount(50, $p1);
        $this->assertCount(20, $p3);
        $this->assertSame($titles, array_merge($p1, $p2, $p3), 'as páginas juntas dão a coluna inteira, na ordem');
        $this->assertSame(120, $this->board->countCards($this->col['A']));
    }

    public function testBuscaDoQuadroAchaForaDaPrimeiraPagina(): void
    {
        $titles = array_map(fn($i) => "q{$i} {$this->u}", range(1, 80));
        $this->cards('A', $titles);
        $f = ['q' => "q77 {$this->u}"];
        $this->assertSame(["q77 {$this->u}"], array_column($this->board->getCards($this->col['A'], 50, 0, $f), 'title'));
        $this->assertSame(1, $this->board->countCards($this->col['A'], $f));
        $this->assertSame(0, $this->board->countCards($this->col['A'], ['q' => 'nada-disso-' . $this->u]));
    }

    public function testFiltroPorEtiquetaDoCard(): void
    {
        $label = (int) $this->db->insert('whatsapp_labels', ['name' => "Etq ordem {$this->u}", 'color' => '#000', 'created_by' => $this->userId]);
        try {
            [$l1, $l2] = $this->cards('A', ['l1', 'l2']);
            $this->db->update('crm_cards', ['label_id' => $label], 'id = ?', [$l2]);
            $this->assertSame(['l2'], array_column($this->board->getCards($this->col['A'], 50, 0, ['label' => $label]), 'title'));
        } finally {
            $this->db->query("UPDATE crm_cards SET label_id = NULL WHERE label_id = ?", [$label]);
            $this->db->delete('whatsapp_labels', 'id = ?', [$label]);
        }
    }
}
