<?php

use PHPUnit\Framework\TestCase;

/**
 * Número que vai para o WhatsApp: código do país (55) e o 9 dos celulares.
 */
class WhatsappNumberRulesTest extends TestCase
{
    public function testNumeroDePlanilhaSemCodigoDoPaisGanha55(): void
    {
        // Os números reais do problema (planilha importada)
        $this->assertSame('5511917552726', WhatsappNumberRules::normalize('11917552726'));
        $this->assertSame('5521996919160', WhatsappNumberRules::normalize('21996919160'));
        $this->assertSame('556799995426', WhatsappNumberRules::normalize('6799995426'));
        // Do jeito que a pessoa digita
        $this->assertSame('5511917552726', WhatsappNumberRules::normalize('(11) 91755-2726'));
        $this->assertSame('5511917552726', WhatsappNumberRules::normalize('011 91755-2726'), 'zero de discagem sai');
        $this->assertSame('5511917552726', WhatsappNumberRules::normalize('+55 (11) 91755-2726'));
    }

    public function testQuemJaTemCodigoDoPaisNaoMuda(): void
    {
        $this->assertSame('5511917552726', WhatsappNumberRules::normalize('5511917552726'));
        $this->assertSame('551132221111', WhatsappNumberRules::normalize('551132221111'));
        $this->assertTrue(WhatsappNumberRules::hasCountryCode('5511917552726'));
        $this->assertTrue(WhatsappNumberRules::hasCountryCode('551132221111'));
        $this->assertFalse(WhatsappNumberRules::hasCountryCode('11917552726'));
        $this->assertFalse(WhatsappNumberRules::hasCountryCode('55999998888'), '11 dígitos: o 55 é DDD');
    }

    public function testDdd55NaoEhConfundidoComOPais(): void
    {
        // Santa Maria (RS): DDD 55, celular com 11 dígitos
        $this->assertSame('5555999998888', WhatsappNumberRules::normalize('55999998888'));
    }

    public function testVazioEExterior(): void
    {
        $this->assertSame('', WhatsappNumberRules::normalize(null));
        $this->assertSame('', WhatsappNumberRules::normalize('  -  '));
        $this->assertSame('351912345678', WhatsappNumberRules::normalize('+351 912 345 678'), 'Portugal fica como está');
    }

    public function testCelularComESemO9(): void
    {
        // Celular antigo (o 9 foi posto na frente de um número que começava em 6-9): tenta sem o 9 também
        $this->assertSame(['5511987654321', '551187654321'], WhatsappNumberRules::candidates('5511987654321'));
        // Celular novo (depois do 9 vem 1-5): nunca existiu sem o 9, uma forma só
        $this->assertSame(['5511917552726'], WhatsappNumberRules::candidates('5511917552726'));
        // Sem o 9 (planilha antiga): também tenta com o 9
        $this->assertSame(['556799995426', '5567999995426'], WhatsappNumberRules::candidates('556799995426'));
        // Fixo: uma forma só
        $this->assertSame(['551132221111'], WhatsappNumberRules::candidates('551132221111'));
        $this->assertSame(['351912345678'], WhatsappNumberRules::candidates('351912345678'));
        $this->assertSame([], WhatsappNumberRules::candidates(''));
    }

    public function testConsultaSemCodigoDoPais(): void
    {
        $this->assertTrue(WhatsappNumberRules::lacksCountryCode('11917552726'));
        $this->assertTrue(WhatsappNumberRules::lacksCountryCode('6799995426'));
        $this->assertFalse(WhatsappNumberRules::lacksCountryCode('5511917552726'));
        $this->assertFalse(WhatsappNumberRules::lacksCountryCode('556799995426'));
    }
}
