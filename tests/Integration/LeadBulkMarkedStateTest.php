<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use WhatsappContact;

/**
 * Integração (helpdesk_on_test): alvo da ação em massa sobre leads marcados. Com o filtro
 * "Saiu da sequência por" a lista mostra descadastrados, e a ação dizia "Nenhum lead selecionado".
 */
final class LeadBulkMarkedStateTest extends TestCase
{
    private Database $db;
    private array $ids = [];
    private array $users = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $u = uniqid();
        foreach (['me', 'outro'] as $k) {
            $this->users[$k] = (int) $this->db->insert('users', ['name' => $k, 'email' => "{$k}_{$u}@example.test", 'password' => 'x', 'role' => 'comercial']);
        }
        $mk = fn($k, $d) => $this->ids[$k] = (int) $this->db->insert('whatsapp_contacts', $d + [
            'remote_jid' => "mk_{$k}_{$u}", 'contact_name' => $k, 'is_group' => 0, 'assigned_to' => $this->users['me']]);
        $mk('ativo', []);
        $mk('descadastrado', ['unsubscribed' => 1]);
        $mk('arquivado', ['crm_archived' => 1]);
        $mk('grupo', ['is_group' => 1]);
        $mk('alheio', ['unsubscribed' => 1, 'assigned_to' => $this->users['outro']]);
    }

    protected function tearDown(): void
    {
        foreach ($this->ids as $id) $this->db->delete('whatsapp_contacts', 'id = ?', [$id]);
        foreach ($this->users as $id) $this->db->delete('users', 'id = ?', [$id]);
    }

    public function testMarcadosValemEmQualquerAbaDentroDoEscopo(): void
    {
        $got = (new WhatsappContact())->getManagedLeadIds(['ids' => array_values($this->ids), 'any_state' => 1, 'scope_user' => $this->users['me']], 100);
        sort($got);
        $this->assertSame([$this->ids['ativo'], $this->ids['descadastrado'], $this->ids['arquivado']], $got);
    }

    public function testAbaAtivosContinuaSemDescadastradosNemArquivados(): void
    {
        $this->assertSame([$this->ids['ativo']], (new WhatsappContact())->getManagedLeadIds(['ids' => array_values($this->ids)], 100));
    }
}
