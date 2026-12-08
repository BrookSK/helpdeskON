<?php

use PHPUnit\Framework\TestCase;

/** Seleção em massa: ids válidos e a mensagem do resultado. */
class BulkSelectionRulesTest extends TestCase
{
    public function testIdsValidosSemRepeticao(): void
    {
        $this->assertSame([3, 5], BulkSelectionRules::ids(['3', '5', '3', 'x', '-1', '0', '1 OR 1=1']));
        $this->assertSame([7, 8], BulkSelectionRules::ids('7, 8,7'));
        $this->assertSame([], BulkSelectionRules::ids(null));
        $this->assertCount(2, BulkSelectionRules::ids(['1', '2', '3'], 2), 'respeita o teto');
        $this->assertCount(BulkSelectionRules::MAX, BulkSelectionRules::ids(range(1, BulkSelectionRules::MAX + 50)));
    }

    public function testResumo(): void
    {
        $this->assertSame('3 item(ns) excluído(s).', BulkSelectionRules::summary(3, 0, 'item(ns) excluído(s)'));
        $this->assertSame('2 item(ns) excluído(s). 1 sem permissão (só o responsável ou o administrador).',
            BulkSelectionRules::summary(2, 1, 'item(ns) excluído(s)'));
    }
}
