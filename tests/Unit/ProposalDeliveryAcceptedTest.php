<?php

use PHPUnit\Framework\TestCase;

class ProposalDeliveryAcceptedTest extends TestCase
{
    public function testWhatsappAgradeceEInformaContratoEm24h(): void
    {
        $msg = ProposalDelivery::clientAcceptedWhatsapp('Frederico', 'Proposta X', 'ON Solutions');
        $this->assertStringContainsString('Olá, Frederico!', $msg);
        $this->assertStringContainsString('Recebemos a confirmação', $msg);
        $this->assertStringContainsString('48 horas', $msg);
    }

    public function testEmailAgradeceEInformaContratoEm24h(): void
    {
        $body = ProposalDelivery::clientAcceptedEmailBody('Fred <b>', 'Proposta X');
        $this->assertStringContainsString('48 horas', $body);
        $this->assertStringNotContainsString('<b>', $body); // escapado
        $this->assertStringContainsString('Proposta X', ProposalDelivery::clientAcceptedEmailSubject('Proposta X'));
    }
}
