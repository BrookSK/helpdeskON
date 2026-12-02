<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use WhatsappRecipientRules;

final class WhatsappRecipientRulesTest extends TestCase
{
    public function testPhoneKeyIgnoraFormatacaoDdiENonoDigito(): void
    {
        $esperado = '1797035214';
        foreach (['+55 17 99703-5214', '17997035214', '5517997035214', '(17) 99703-5214', '1797035214', '017997035214'] as $p) {
            $this->assertSame($esperado, WhatsappRecipientRules::phoneKey($p), $p);
        }
        $this->assertSame('', WhatsappRecipientRules::phoneKey(null));
        $this->assertSame('', WhatsappRecipientRules::phoneKey('sem numero'));
    }

    public function testNumeroDeUsuarioInativoFicaBloqueado(): void
    {
        $users = [
            ['phone' => '+55 17 99703-5214', 'is_active' => 0],
            ['phone' => '11988887777', 'is_active' => 1],
        ];
        $this->assertTrue(WhatsappRecipientRules::isBlocked('5517997035214', $users));
        $this->assertTrue(WhatsappRecipientRules::isBlocked('(17) 99703-5214', $users));
    }

    public function testUsuarioAtivoOuDesconhecidoNaoEBloqueado(): void
    {
        $users = [
            ['phone' => '+55 17 99703-5214', 'is_active' => 0],
            ['phone' => '11988887777', 'is_active' => 1],
        ];
        $this->assertFalse(WhatsappRecipientRules::isBlocked('11988887777', $users));
        $this->assertFalse(WhatsappRecipientRules::isBlocked('21955554444', $users)); // cliente/lead fora de users
        $this->assertFalse(WhatsappRecipientRules::isBlocked('', $users));
        $this->assertFalse(WhatsappRecipientRules::isBlocked('17997035214', []));
    }

    public function testNumeroCompartilhadoComUsuarioAtivoContinuaLiberado(): void
    {
        $users = [
            ['phone' => '17997035214', 'is_active' => 0],
            ['phone' => '+55 17 99703-5214', 'is_active' => 1],
        ];
        $this->assertFalse(WhatsappRecipientRules::isBlocked('17997035214', $users));
    }
}
