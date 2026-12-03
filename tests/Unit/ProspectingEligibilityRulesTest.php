<?php
use PHPUnit\Framework\TestCase;

class ProspectingEligibilityRulesTest extends TestCase
{
    private function facts(array $over = []): array
    {
        return array_merge([
            'in_target_sequence' => false,
            'has_conversation' => false,
            'prospected_elsewhere' => false,
            'pre_existing' => false,
        ], $over);
    }

    public function testLeadNovoPodeSerInscrito(): void
    {
        $this->assertNull(ProspectingEligibilityRules::blockReason($this->facts(), true));
        $this->assertNull(ProspectingEligibilityRules::blockReason($this->facts(), false));
    }

    public function testQuemJaPassouPelaSequenciaNuncaReinicia(): void
    {
        $f = $this->facts(['in_target_sequence' => true]);
        $this->assertNotNull(ProspectingEligibilityRules::blockReason($f, false));
        // Nem com seleção explícita do operador.
        $this->assertNotNull(ProspectingEligibilityRules::blockReason($f, false, true));
    }

    public function testLeadEmConversaEBloqueadoMesmoSemDedupGlobal(): void
    {
        $f = $this->facts(['has_conversation' => true]);
        $this->assertNotNull(ProspectingEligibilityRules::blockReason($f, false));
        $this->assertNotNull(ProspectingEligibilityRules::blockReason($f, true));
    }

    public function testCasoRelatadoLeadEmConversaRemovidoCaptadoPorOutraCampanha(): void
    {
        // Já conversava, já passou por outra sequência e já existia no CRM.
        $f = $this->facts(['has_conversation' => true, 'prospected_elsewhere' => true, 'pre_existing' => true]);
        $this->assertNotNull(ProspectingEligibilityRules::blockReason($f, true));
    }

    public function testDedupGlobalBloqueiaProspectadoEmOutraCampanha(): void
    {
        $f = $this->facts(['prospected_elsewhere' => true]);
        $this->assertNotNull(ProspectingEligibilityRules::blockReason($f, true));
        $this->assertNull(ProspectingEligibilityRules::blockReason($f, false));
    }

    public function testDedupGlobalBloqueiaLeadPreExistente(): void
    {
        $f = $this->facts(['pre_existing' => true]);
        $this->assertNotNull(ProspectingEligibilityRules::blockReason($f, true));
        $this->assertNull(ProspectingEligibilityRules::blockReason($f, false));
    }

    public function testSelecaoExplicitaIgnoraConversaEDedup(): void
    {
        $f = $this->facts(['has_conversation' => true, 'prospected_elsewhere' => true, 'pre_existing' => true]);
        $this->assertNull(ProspectingEligibilityRules::blockReason($f, true, true));
    }
}
