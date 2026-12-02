<?php

use PHPUnit\Framework\TestCase;

/**
 * Edição de nome/telefone/e-mail do lead (card do CRM, Meus Leads, sequências):
 * normalização e detecção do que mudou.
 */
class LeadContactSyncTest extends TestCase
{
    private function atual(): array
    {
        return ['contact_name' => 'Fulano de Tal', 'phone' => '5511999990000', 'lead_email' => 'fulano@antigo.com'];
    }

    public function testSemMudancaNaoGeraAlteracao(): void
    {
        $r = LeadContactSync::normalize($this->atual(), [
            'contact_name' => 'Fulano de Tal', 'phone' => '+55 (11) 99999-0000', 'lead_email' => 'fulano@antigo.com',
        ]);
        $this->assertNull($r['error']);
        $this->assertSame([], $r['changes']);
    }

    public function testTrocaDeEmailEDetectada(): void
    {
        $r = LeadContactSync::normalize($this->atual(), ['lead_email' => ' fulano@novo.com ']);
        $this->assertSame(['lead_email' => 'fulano@novo.com'], $r['changes']);
    }

    public function testEmailInvalidoNaoApagaOAntigo(): void
    {
        $r = LeadContactSync::normalize($this->atual(), ['lead_email' => 'fulano@@novo']);
        $this->assertNotNull($r['error']);
        $this->assertSame([], $r['changes']);
    }

    public function testEmailVazioLimpaOCampo(): void
    {
        $r = LeadContactSync::normalize($this->atual(), ['lead_email' => '  ']);
        $this->assertNull($r['error']);
        $this->assertSame(['lead_email' => null], $r['changes']);
    }

    public function testTelefoneFicaSoComDigitos(): void
    {
        $r = LeadContactSync::normalize($this->atual(), ['phone' => '(11) 98888-7777']);
        $this->assertSame(['phone' => '11988887777'], $r['changes']);
    }

    public function testTelefoneMuitoCurtoOuLongoEInvalido(): void
    {
        $this->assertNotNull(LeadContactSync::normalize($this->atual(), ['phone' => '123'])['error']);
        $this->assertNotNull(LeadContactSync::normalize($this->atual(), ['phone' => str_repeat('9', 21)])['error']);
        $this->assertNull(LeadContactSync::normalize($this->atual(), ['phone' => ''])['error'], 'vazio limpa o telefone');
    }

    public function testNomeEspacosSaoLimpos(): void
    {
        $r = LeadContactSync::normalize($this->atual(), ['contact_name' => "  Beltrano   de\tSouza "]);
        $this->assertSame(['contact_name' => 'Beltrano de Souza'], $r['changes']);
    }

    public function testSoAvaliaOsCamposEnviados(): void
    {
        $r = LeadContactSync::normalize($this->atual(), ['contact_name' => 'Novo Nome']);
        $this->assertSame(['contact_name' => 'Novo Nome'], $r['changes'], 'telefone e e-mail ficam como estão');
    }

    public function testEmailBounceSoLimpaQuandoOEnderecoMuda(): void
    {
        $this->assertTrue(EmailBounceRules::shouldClearBounce('a@x.com', 'b@x.com'));
        $this->assertFalse(EmailBounceRules::shouldClearBounce('a@x.com', 'A@x.com'));
        $this->assertFalse(EmailBounceRules::shouldClearBounce('a@x.com', ''));
    }
}
