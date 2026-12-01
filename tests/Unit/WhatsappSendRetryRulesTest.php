<?php
use PHPUnit\Framework\TestCase;

class WhatsappSendRetryRulesTest extends TestCase
{
    public function testInstanciaDesconectadaETemporaria(): void
    {
        $this->assertTrue(WhatsappSendRetryRules::isTransient('A instância de WhatsApp da sequência não está conectada. Conecte-a em WhatsApp.'));
        $this->assertTrue(WhatsappSendRetryRules::isTransient('Falha ao enviar via Evolution: erro (HTTP 502)'));
    }

    public function testNumeroSemWhatsappNaoRepete(): void
    {
        $this->assertFalse(WhatsappSendRetryRules::isTransient('Número sem WhatsApp: 5511999 não possui conta no WhatsApp.'));
        $this->assertFalse(WhatsappSendRetryRules::isTransient('Mensagem vazia'));
        $this->assertFalse(WhatsappSendRetryRules::isTransient('Falha ao enviar via Evolution: Bad Request (HTTP 400)'));
    }

    public function testLimiteDeTentativas(): void
    {
        $err = 'Instância não está conectada';
        $this->assertTrue(WhatsappSendRetryRules::shouldRetry($err, 0));
        $this->assertTrue(WhatsappSendRetryRules::shouldRetry($err, WhatsappSendRetryRules::MAX_ATTEMPTS - 2));
        $this->assertFalse(WhatsappSendRetryRules::shouldRetry($err, WhatsappSendRetryRules::MAX_ATTEMPTS - 1));
    }
}
