<?php
use PHPUnit\Framework\TestCase;

class BrandTest extends TestCase
{
    public function testPadraoEhOn(): void
    {
        $b = new Brand([]);
        $this->assertSame('ON Solutions Brasil', $b->name());
        $this->assertSame('onsolutionsbrasil.com.br', $b->domain());
        $this->assertSame(Brand::SIGNATURE_BRAND, $b->signatureMode());
        $this->assertSame(['ON', 'SOLUTIONS BRASIL'], $b->wordmark());
        $this->assertNull($b->commercialAccountId());
    }

    public function testConfiguracaoSobrescreveEVazioVoltaAoPadrao(): void
    {
        $b = new Brand(['brand_name' => 'Outra', 'brand_site' => 'https://www.outra.com.br/', 'brand_domain' => '  ']);
        $this->assertSame('Outra', $b->name());
        $this->assertSame('www.outra.com.br', $b->site());
        $this->assertSame('onsolutionsbrasil.com.br', $b->domain());
    }

    public function testNaoUsaAppName(): void
    {
        $this->assertSame('ON Solutions Brasil', (new Brand(['app_name' => 'LRV Web']))->name());
    }

    public function testNormalizeInputValidaEResetaInvalidos(): void
    {
        $r = Brand::normalizeInput(['brand_domain' => 'x', 'brand_contact_email' => 'ruim', 'commercial_email_account_id' => '9'], [1, 2]);
        $this->assertSame('', $r['values']['brand_domain']);
        $this->assertSame('', $r['values']['commercial_email_account_id']);
        $this->assertCount(3, $r['errors']);
        $ok = Brand::normalizeInput(['brand_domain' => 'Fulano@Empresa.com.br', 'commercial_email_account_id' => '2'], [1, 2]);
        $this->assertSame('empresa.com.br', $ok['values']['brand_domain']);
        $this->assertSame('2', $ok['values']['commercial_email_account_id']);
    }

    public function testIsBrandEmail(): void
    {
        $b = new Brand([]);
        $this->assertTrue($b->isBrandEmail('a@OnSolutionsBrasil.com.br'));
        $this->assertFalse($b->isBrandEmail('a@lrvweb.com.br'));
    }
}
