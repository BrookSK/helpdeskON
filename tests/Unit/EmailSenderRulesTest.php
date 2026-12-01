<?php
use PHPUnit\Framework\TestCase;

class EmailSenderRulesTest extends TestCase
{
    private function accounts(): array
    {
        return [['id' => 1, 'email' => 'a@lrvweb.com.br'], ['id' => 2, 'email' => 'b@onsolutionsbrasil.com.br'], ['id' => 3, 'email' => 'c@onsolutionsbrasil.com.br']];
    }

    public function testRespeitaContaDaSequencia(): void
    {
        $this->assertSame(1, EmailSenderRules::pickAccountId(1, 3, $this->accounts(), 'onsolutionsbrasil.com.br'));
    }

    public function testSemContaUsaComercialPadrao(): void
    {
        $this->assertSame(3, EmailSenderRules::pickAccountId(null, 3, $this->accounts(), 'onsolutionsbrasil.com.br'));
    }

    public function testSemNadaPreferePrimeiraDoDominioDaMarca(): void
    {
        $this->assertSame(2, EmailSenderRules::pickAccountId(null, null, $this->accounts(), 'onsolutionsbrasil.com.br'));
    }

    public function testContaInativaCaiNoPadraoENuncaNaPrimeiraPorId(): void
    {
        $this->assertSame(2, EmailSenderRules::pickAccountId(99, null, $this->accounts(), 'onsolutionsbrasil.com.br'));
    }

    public function testUltimoRecursoEPrimeiraAtiva(): void
    {
        $this->assertSame(1, EmailSenderRules::pickAccountId(null, null, [['id' => 1, 'email' => 'a@x.com']], 'onsolutionsbrasil.com.br'));
        $this->assertNull(EmailSenderRules::pickAccountId(null, null, [], 'x.com'));
    }

    public function testEstritoNaoTrocaRemetenteQuandoContaDaSequenciaInativa(): void
    {
        $this->assertNull(EmailSenderRules::pickAccountIdStrict(99, 3, $this->accounts(), 'onsolutionsbrasil.com.br'));
        $this->assertSame(1, EmailSenderRules::pickAccountIdStrict(1, 3, $this->accounts(), 'onsolutionsbrasil.com.br'));
        $this->assertSame(3, EmailSenderRules::pickAccountIdStrict(null, 3, $this->accounts(), 'onsolutionsbrasil.com.br'));
    }

    public function testDomainOf(): void
    {
        $this->assertSame('x.com', EmailSenderRules::domainOf(' A@X.com '));
        $this->assertSame('', EmailSenderRules::domainOf('sem-arroba'));
    }
}
