<?php

use PHPUnit\Framework\TestCase;

/**
 * Recorte por pessoa dos dashboards: números dos leads em que ela é a responsável.
 */
class OwnerScopeTest extends TestCase
{
    public function testSemPessoaNaoMudaAConsulta(): void
    {
        $p = ['x'];
        $this->assertSame('', OwnerScope::contactIn('m.contact_id', null, $p));
        $this->assertSame('', OwnerScope::ownerIs('assigned_to', null, $p));
        $this->assertSame(['x'], $p, 'nenhum parâmetro a mais');
    }

    public function testComPessoaFiltraPelosLeadsDela(): void
    {
        $p = ['2031-01-01'];
        $sql = OwnerScope::contactIn('m.contact_id', 5, $p);
        $this->assertStringContainsString('m.contact_id IN (SELECT', $sql);
        $this->assertStringContainsString('assigned_to = ?', $sql);
        $this->assertSame(['2031-01-01', 5], $p, 'parâmetro vai no fim, na ordem do SQL');

        $p2 = [];
        $this->assertSame(' AND c.assigned_to = ?', OwnerScope::ownerIs('c.assigned_to', 8, $p2));
        $this->assertSame([8], $p2);
    }
}
