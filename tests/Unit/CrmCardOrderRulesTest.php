<?php

use PHPUnit\Framework\TestCase;

/**
 * Ordem dos cards do quadro: o card fica onde o gestor soltou e os outros não mudam de ordem.
 */
class CrmCardOrderRulesTest extends TestCase
{
    public function testEntraAntesDoCardDeBaixo(): void
    {
        $this->assertSame(1, CrmCardOrderRules::dropIndex([10, 20, 30], 20, 10));
        $this->assertSame(0, CrmCardOrderRules::dropIndex([10, 20, 30], 10, null), 'topo');
    }

    public function testSemCardDeBaixoEntraDepoisDoDeCima(): void
    {
        $this->assertSame(3, CrmCardOrderRules::dropIndex([10, 20, 30], null, 30), 'fim da lista carregada');
        // Coluna com mais cards do que a tela: soltou depois do último carregado (20) → logo depois dele
        $this->assertSame(2, CrmCardOrderRules::dropIndex([10, 20, 30, 40, 50], null, 20));
    }

    public function testVizinhoQueSaiuDaColunaUsaOOutroOuOIndice(): void
    {
        // O card de baixo foi movido por outra pessoa: usa o de cima
        $this->assertSame(2, CrmCardOrderRules::dropIndex([10, 20, 30], 99, 20));
        // Nenhum vizinho existe mais: índice informado, limitado ao tamanho
        $this->assertSame(1, CrmCardOrderRules::dropIndex([10, 20, 30], 98, 99, 1));
        $this->assertSame(3, CrmCardOrderRules::dropIndex([10, 20, 30], null, null, 50));
        $this->assertSame(0, CrmCardOrderRules::dropIndex([10, 20, 30], null, null, -4));
    }

    public function testColunaVaziaESemNada(): void
    {
        $this->assertSame(0, CrmCardOrderRules::dropIndex([], null, null));
        $this->assertSame(3, CrmCardOrderRules::dropIndex([10, 20, 30], null, null), 'sem vizinho e sem índice: fim');
        $this->assertSame(0, CrmCardOrderRules::dropIndex([10, 20, 30], null, null, 0), 'movimento automático: topo');
    }

    public function testInsercaoMantemAOrdemDosOutros(): void
    {
        $this->assertSame([10, 5, 20, 30], CrmCardOrderRules::insertAt([10, 20, 30], 5, 1));
        $this->assertSame([5, 10, 20, 30], CrmCardOrderRules::insertAt([10, 20, 30], 5, -1));
        $this->assertSame([10, 20, 30, 5], CrmCardOrderRules::insertAt([10, 20, 30], 5, 99));
        // Mesmo card já na lista (reordenar na mesma coluna): não duplica
        $this->assertSame([20, 10, 30], CrmCardOrderRules::insertAt([10, 20, 30], 10, 1));
    }

    public function testSoGravaQuemMudouEAcabaComEmpates(): void
    {
        // Empates (todos 0, como cards antigos) viram 0..n-1 na ordem atual
        $this->assertSame([20 => 1, 30 => 2], CrmCardOrderRules::changes([10, 20, 30], [10 => 0, 20 => 0, 30 => 0]));
        // Já em ordem: nada a gravar
        $this->assertSame([], CrmCardOrderRules::changes([10, 20, 30], [10 => 0, 20 => 1, 30 => 2]));
        // Card que veio de outra coluna sempre grava
        $this->assertSame([5 => 1, 20 => 2, 30 => 3], CrmCardOrderRules::changes([10, 5, 20, 30], [10 => 0, 20 => 1, 30 => 2]));
    }

    public function testVizinhoDoPost(): void
    {
        $this->assertSame(7, CrmCardOrderRules::neighbor('7'));
        foreach (['', null, '0', '-3', 'x', '1 OR 1=1'] as $bad) $this->assertNull(CrmCardOrderRules::neighbor($bad));
    }
}
