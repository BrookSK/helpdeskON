<?php
use PHPUnit\Framework\TestCase;

class CrmDuplicateRulesTest extends TestCase
{
    public function testTelefoneComESemDdiENonoDigitoSaoIguais(): void
    {
        $k = CrmDuplicateRules::phoneKey('+55 (11) 98765-4321');
        $this->assertSame($k, CrmDuplicateRules::phoneKey('1187654321'));
        $this->assertSame($k, CrmDuplicateRules::phoneKey('5511987654321'));
    }

    public function testTelefoneCurtoOuVazioNaoCompara(): void
    {
        $this->assertNull(CrmDuplicateRules::phoneKey('87654321'));
        $this->assertNull(CrmDuplicateRules::phoneKey(null));
        $this->assertNull(CrmDuplicateRules::phoneKey(''));
    }

    public function testEmailNormalizadoEPlaceholderIgnorado(): void
    {
        $this->assertSame('ana@x.com', CrmDuplicateRules::emailKey('  Ana@X.com '));
        $this->assertNull(CrmDuplicateRules::emailKey('email_not_unlocked@domain.com'));
        $this->assertNull(CrmDuplicateRules::emailKey('sem-arroba'));
    }

    public function testAgrupaPorTelefoneOuEmailDeFormaTransitiva(): void
    {
        $groups = CrmDuplicateRules::groupDuplicates([
            ['id' => 1, 'phone' => '5511987654321', 'lead_email' => null],
            ['id' => 2, 'phone' => '11987654321', 'lead_email' => 'a@x.com'],
            ['id' => 3, 'phone' => null, 'lead_email' => 'A@x.com'],
            ['id' => 4, 'phone' => '5521911112222', 'lead_email' => 'b@x.com'],
            ['id' => 5, 'phone' => null, 'lead_email' => null],
        ]);
        $this->assertSame([[1, 2, 3]], $groups);
    }

    public function testSemDuplicadosRetornaVazio(): void
    {
        $this->assertSame([], CrmDuplicateRules::groupDuplicates([
            ['id' => 1, 'phone' => '5511987654321'],
            ['id' => 2, 'phone' => '5511912345678'],
        ]));
    }
}
