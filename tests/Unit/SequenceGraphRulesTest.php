<?php
use PHPUnit\Framework\TestCase;

class SequenceGraphRulesTest extends TestCase
{
    private array $nodes = ['a' => ['id' => 'a'], 'b' => ['id' => 'b']];

    public function testSemProximoBlocoEFimNatural(): void
    {
        $this->assertSame(SequenceGraphRules::END, SequenceGraphRules::nextDecision(null, $this->nodes));
        $this->assertSame(SequenceGraphRules::END, SequenceGraphRules::nextDecision('', $this->nodes));
    }

    public function testProximoBlocoExistenteSegue(): void
    {
        $this->assertSame(SequenceGraphRules::GO, SequenceGraphRules::nextDecision('b', $this->nodes));
    }

    /** Regressão Fluxo 1 LRV: bloco removido NÃO pode virar "concluída". */
    public function testProximoBlocoRemovidoNaoEConclusao(): void
    {
        $this->assertSame(SequenceGraphRules::MISSING, SequenceGraphRules::nextDecision('nAntigo', $this->nodes));
        $this->assertSame(SequenceGraphRules::MISSING, SequenceGraphRules::nextDecision('x', []));
    }

    public function testOrfaosContaSoBlocosQueSumiram(): void
    {
        $graph = ['nodes' => [['id' => 'a'], ['id' => 'b']]];
        $positions = ['a', 'velho1', 'velho1', 'b', null, '', 'velho2'];
        $this->assertSame(['velho1' => 2, 'velho2' => 1], SequenceGraphRules::orphanedPositions($positions, $graph));
    }

    public function testSemOrfaosQuandoGrafoMantemOsBlocos(): void
    {
        $graph = ['nodes' => [['id' => 'a'], ['id' => 'b']]];
        $this->assertSame([], SequenceGraphRules::orphanedPositions(['a', 'b', null], $graph));
    }

    public function testGrafoVazioDeixaTodosOrfaos(): void
    {
        $this->assertSame(['a' => 1], SequenceGraphRules::orphanedPositions(['a'], null));
    }

    public function testRotuloDoMotivo(): void
    {
        $this->assertStringContainsString('removido', SequenceBuckets::stopReasonLabel('paused', 'missing_node'));
    }
}
