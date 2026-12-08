<?php

use PHPUnit\Framework\TestCase;

/** Exclusão lógica de leads/contatos: quem pode, de onde volta e o nome no histórico. */
class ContactDeletionRulesTest extends TestCase
{
    public function testQuemPodeExcluir(): void
    {
        $this->assertTrue(ContactDeletionRules::canDelete('super_admin', 0), 'o administrador sempre pode');
        foreach (['comercial', 'attendant', 'whatsapp_agent', 'marketing', 'analyst', 'developer'] as $role) {
            $this->assertFalse(ContactDeletionRules::canDelete($role, 0), "$role sem a permissão");
            $this->assertTrue(ContactDeletionRules::canDelete($role, 1), "$role com a permissão");
            $this->assertTrue(ContactDeletionRules::canDelete($role, '1'));
        }
        $this->assertFalse(ContactDeletionRules::canDelete('client', 1), 'cliente nunca, nem com a marca');
        $this->assertFalse(ContactDeletionRules::canDelete(null, 1));
        $this->assertFalse(ContactDeletionRules::canDelete('', 1));
    }

    public function testPermissaoSoAparecePraEquipeInterna(): void
    {
        $this->assertTrue(ContactDeletionRules::permissionApplies('comercial'));
        $this->assertTrue(ContactDeletionRules::permissionApplies('attendant'));
        $this->assertFalse(ContactDeletionRules::permissionApplies('super_admin'), 'já pode');
        $this->assertFalse(ContactDeletionRules::permissionApplies('client'));
        $this->assertFalse(ContactDeletionRules::permissionApplies(null));
    }

    public function testComoVoltouASerUsado(): void
    {
        $this->assertSame('import', ContactDeletionRules::restoredVia('import'));
        $this->assertSame('apollo', ContactDeletionRules::restoredVia('apollo'));
        $this->assertSame('manual', ContactDeletionRules::restoredVia('manual_email'));
        $this->assertSame('capture', ContactDeletionRules::restoredVia('freelas99'));
        $this->assertSame('capture', ContactDeletionRules::restoredVia(null));
        foreach (['import', 'apollo', 'manual', 'capture'] as $k) $this->assertArrayHasKey($k, ContactDeletionRules::RESTORED_VIA);
    }

    public function testNomeNoHistorico(): void
    {
        $this->assertSame('Ana', ContactDeletionRules::displayName(['contact_name' => 'Ana', 'phone' => '11']));
        $this->assertSame('Ana W', ContactDeletionRules::displayName(['contact_name' => ' ', 'push_name' => 'Ana W']));
        $this->assertSame('a@x.test', ContactDeletionRules::displayName(['lead_email' => 'a@x.test']));
        $this->assertSame('Contato #7', ContactDeletionRules::displayName(['id' => 7]));
    }
}
