<?php

use PHPUnit\Framework\TestCase;

/**
 * Desenho da sequência: o que faz o lead terminar antes do esperado (saída Sim/Não sem
 * ligação, blocos soltos, e-mails sem "Aguardar" entre eles, sem passagem para outra
 * sequência) e onde os leads terminaram.
 */
class SequenceGraphRulesTest extends TestCase
{
    private function send(string $id, string $subject, ?string $next): array
    {
        return ['id' => $id, 'type' => 'send', 'data' => ['subject' => $subject], 'next' => $next];
    }
    private function wait(string $id, ?string $next): array
    {
        return ['id' => $id, 'type' => 'wait', 'data' => ['amount' => 3, 'unit' => 'days'], 'next' => $next];
    }

    /** 3 e-mails, depois "Se respondeu?" com o Não solto; e-mails 4 a 7 e o Conectar sem ligação. */
    private function fluxoQueparaNoTerceiro(): array
    {
        return ['start' => 'e1', 'nodes' => [
            $this->send('e1', 'Oi', 'w1'), $this->wait('w1', 'e2'),
            $this->send('e2', 'Segue', 'w2'), $this->wait('w2', 'e3'),
            $this->send('e3', 'Última chance', 'c1'),
            ['id' => 'c1', 'type' => 'condition', 'data' => ['kind' => 'replied'], 'nextYes' => 'end1'],
            ['id' => 'end1', 'type' => 'end'],
            $this->send('e4', 'Quarto', 'e5'), $this->send('e5', 'Quinto', null),
            ['id' => 'k1', 'type' => 'connect', 'data' => ['sequence_id' => 9, 'stop_current' => 1]],
        ]];
    }

    public function testSaidaNaoSemLigacaoBlocosSoltosESemPassagem(): void
    {
        $issues = SequenceGraphRules::issues($this->fluxoQueparaNoTerceiro());
        $codes = array_column($issues, 'code');
        $this->assertContains('open_branch', $codes);
        $this->assertContains('unreachable', $codes);
        $this->assertContains('no_handoff', $codes, 'o Conectar existe mas está solto');

        $open = array_values(array_filter($issues, fn($i) => $i['code'] === 'open_branch'));
        $this->assertCount(1, $open, 'só o "Não" está solto');
        $this->assertStringContainsString('"Não"', $open[0]['text']);
        $this->assertStringContainsString('Condição — Se respondeu?', $open[0]['text']);

        $loose = array_values(array_filter($issues, fn($i) => $i['code'] === 'unreachable'))[0]['text'];
        $this->assertStringContainsString('3 bloco(s)', $loose);
        $this->assertStringContainsString('Quarto', $loose);
    }

    public function testEmailsSemAguardarEntreElesSaemJuntos(): void
    {
        $g = ['start' => 'e1', 'nodes' => [
            $this->send('e1', 'Parte 1', 'e2'), $this->send('e2', 'Parte 2', 'w1'), $this->wait('w1', 'k1'),
            ['id' => 'k1', 'type' => 'connect', 'data' => ['sequence_id' => 9, 'stop_current' => 1]],
        ]];
        $issues = SequenceGraphRules::issues($g);
        $this->assertSame(['merged_emails'], array_column($issues, 'code'));
        $this->assertStringContainsString('E-mail 1 — Parte 1', $issues[0]['text']);
    }

    public function testFluxoCompletoSemProblemas(): void
    {
        $g = ['start' => 'e1', 'nodes' => [
            $this->send('e1', 'A', 'w1'), $this->wait('w1', 'c1'),
            ['id' => 'c1', 'type' => 'condition', 'data' => ['kind' => 'replied'], 'nextYes' => 'end1', 'nextNo' => 'e2'],
            $this->send('e2', 'B', 'k1'),
            ['id' => 'k1', 'type' => 'connect', 'data' => ['sequence_id' => 9, 'stop_current' => 1]],
            ['id' => 'end1', 'type' => 'end'],
        ]];
        $this->assertSame([], SequenceGraphRules::issues($g));
        $this->assertSame([], SequenceGraphRules::issues([]), 'sem desenho: nada a apontar');
    }

    public function testIaNoModoDecisaoTambemSeDivide(): void
    {
        $this->assertTrue(SequenceGraphRules::isBranch(['type' => 'ai', 'data' => ['mode' => 'decision']]));
        $this->assertFalse(SequenceGraphRules::isBranch(['type' => 'ai', 'data' => ['mode' => 'simple']]));
        $this->assertTrue(SequenceGraphRules::isBranch(['type' => 'condition']));
    }

    public function testOndeTerminaram(): void
    {
        $g = $this->fluxoQueparaNoTerceiro();
        $rows = array_merge(
            array_fill(0, 5, ['emails' => 3, 'last_node' => 'c1']),
            [['emails' => 3, 'last_node' => 'end1'], ['emails' => 1, 'last_node' => 'sumiu']]
        );
        $e = SequenceGraphRules::endings($rows, $g);
        $this->assertSame(5, $e[0]['count']);
        $this->assertSame(3, $e[0]['emails']);
        $this->assertSame('Condição — Se respondeu?', $e[0]['last']);
        $this->assertStringContainsString('"Não"', $e[0]['why']);

        $byNode = array_column($e, null, 'node_id');
        $this->assertNull($byNode['end1']['why'], 'chegou ao Encerrar: fim normal');
        $this->assertSame('Bloco que não existe mais no fluxo', $byNode['sumiu']['last']);
        $this->assertSame([], SequenceGraphRules::endings([], $g));
    }

    public function testEmailsAgrupadosValemPeloPrimeiroBloco(): void
    {
        $g = ['start' => 'e1', 'nodes' => [$this->send('e1', 'Parte 1', 'e2'), $this->send('e2', 'Parte 2', null)]];
        $e = SequenceGraphRules::endings([['emails' => 1, 'last_node' => 'e1,e2']], $g);
        $this->assertSame('e1', $e[0]['node_id']);
        $this->assertSame('E-mail 1 — Parte 1', $e[0]['last']);
    }

    // ---- Bloco removido do fluxo: pausa, não conclui (regressão Fluxo 1 LRV) ----

    public function testSemProximoBlocoEFimNatural(): void
    {
        $nodes = ['a' => ['id' => 'a'], 'b' => ['id' => 'b']];
        $this->assertSame(SequenceGraphRules::END, SequenceGraphRules::nextDecision(null, $nodes));
        $this->assertSame(SequenceGraphRules::END, SequenceGraphRules::nextDecision('', $nodes));
    }

    public function testProximoBlocoExistenteSegue(): void
    {
        $nodes = ['a' => ['id' => 'a'], 'b' => ['id' => 'b']];
        $this->assertSame(SequenceGraphRules::GO, SequenceGraphRules::nextDecision('b', $nodes));
    }

    public function testProximoBlocoRemovidoNaoEConclusao(): void
    {
        $nodes = ['a' => ['id' => 'a'], 'b' => ['id' => 'b']];
        $this->assertSame(SequenceGraphRules::MISSING, SequenceGraphRules::nextDecision('nAntigo', $nodes));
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
