<?php

use PHPUnit\Framework\TestCase;

class AdminReopenRulesTest extends TestCase
{
    public function testAdminPodeReabrirPropostaEnviadaAceitaOuRecusada(): void
    {
        foreach (['sent', 'awaiting', 'accepted', 'rejected'] as $s) {
            $this->assertTrue(ProposalRules::canAdminReopen($s), $s);
        }
        foreach (['draft', 'ready', 'cancelled'] as $s) {
            $this->assertFalse(ProposalRules::canAdminReopen($s), $s);
        }
    }

    public function testAdminPodeReabrirContratoEnviadoAprovadoOuEmAssinatura(): void
    {
        foreach (['client_review', 'approved', 'awaiting_signature'] as $s) {
            $this->assertTrue(ContractRules::canAdminReopen($s), $s);
        }
        foreach (['draft', 'signed', 'cancelled'] as $s) {
            $this->assertFalse(ContractRules::canAdminReopen($s), $s);
        }
    }

    public function testConfirmacaoDeAprovacaoDoContratoAoCliente(): void
    {
        $this->assertStringContainsString('aprovação', ContractDelivery::clientApprovedWhatsapp('Ana', 'Contrato X', 'ON'));
        $this->assertStringNotContainsString('<b>', ContractDelivery::clientApprovedEmailBody('<b>Ana', 'X'));
    }
}
