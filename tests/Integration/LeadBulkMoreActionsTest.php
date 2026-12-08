<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use LeadBulkActions;
use WhatsappContact;
use Database;

/**
 * Integração (helpdesk_on_test): ações em massa novas de Meus Leads (temperatura,
 * trocar de sequência, excluir) e a temperatura "frio" para quem nunca interagiu.
 */
final class LeadBulkMoreActionsTest extends TestCase
{
    private Database $db;
    private string $u;
    private int $userId;
    private int $instanceId;
    private int $boardId;
    private int $colId;
    private array $contactIds = [];
    private array $seqIds = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') {
            $this->markTestSkipped('Banco de teste (helpdesk_on_test) não configurado.');
        }
        $this->db = Database::getInstance();
        $this->u = uniqid();
        $this->userId = (int) $this->db->insert('users', [
            'name' => "Bulk {$this->u}", 'email' => "bulk_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'super_admin', 'is_active' => 1,
        ]);
        $this->instanceId = (int) $this->db->insert('whatsapp_instances', [
            'instance_name' => "bulk_{$this->u}", 'api_url' => 'http://localhost', 'api_key' => 'k',
        ]);
        $this->boardId = (int) $this->db->insert('crm_boards', ['name' => "Bulk {$this->u}", 'created_by' => $this->userId]);
        $this->colId = (int) $this->db->insert('crm_columns', ['board_id' => $this->boardId, 'name' => 'Novo', 'position' => 0]);
    }

    protected function tearDown(): void
    {
        foreach ($this->contactIds as $cid) {
            foreach (['sequence_executions' => "participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)",
                      'sequence_participants' => 'contact_id = ?', 'lead_timeline' => 'contact_id = ?', 'lead_score' => 'contact_id = ?',
                      'contact_deletions' => 'contact_id = ?', 'crm_cards' => 'contact_id = ?',
                      'commercial_briefings' => 'contact_id = ?', 'whatsapp_contact_labels' => 'contact_id = ?', 'whatsapp_contacts' => 'id = ?'] as $t => $w) {
                try { $this->db->delete($t, $w, [$cid]); } catch (\Throwable $e) {}
            }
        }
        foreach ($this->seqIds as $sid) {
            try { $this->db->delete('sequence_participants', 'sequence_id = ?', [$sid]); } catch (\Throwable $e) {}
            try { $this->db->delete('email_sequences', 'id = ?', [$sid]); } catch (\Throwable $e) {}
        }
        try { $this->db->delete('crm_cards', 'column_id = ?', [$this->colId]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_columns', 'id = ?', [$this->colId]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_boards', 'id = ?', [$this->boardId]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_labels', 'name = ?', ["bulk {$this->u}"]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_instances', 'id = ?', [$this->instanceId]); } catch (\Throwable $e) {}
        try { $this->db->delete('users', 'id = ?', [$this->userId]); } catch (\Throwable $e) {}
    }

    private function lead(array $over = []): int
    {
        $n = count($this->contactIds);
        $id = (int) $this->db->insert('whatsapp_contacts', $over + [
            'instance_id' => $this->instanceId, 'remote_jid' => "bulk{$this->u}{$n}@s.whatsapp.net",
            'contact_name' => "Lead Bulk {$this->u} {$n}", 'is_group' => 0, 'assigned_to' => $this->userId,
        ]);
        $this->contactIds[] = $id;
        return $id;
    }

    private function seq(): int
    {
        $id = (int) $this->db->insert('email_sequences', [
            'name' => "Bulk {$this->u} " . count($this->seqIds), 'channel_type' => 'email', 'is_active' => 1, 'created_by' => $this->userId,
            'graph' => json_encode(['start' => 's1', 'nodes' => [
                ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'x', 'body' => 'y'], 'next' => 'f1'], ['id' => 'f1', 'type' => 'end'],
            ]]),
        ]);
        $this->seqIds[] = $id;
        return $id;
    }

    private function idsWithTemperature(string $temp): array
    {
        $rows = (new WhatsappContact())->getManagedLeads(['search' => "Lead Bulk {$this->u}", 'temperature' => $temp,
            'archived' => 0, 'unsubscribed' => 0, 'limit' => 50, 'offset' => 0]);
        $ids = array_map('intval', array_column($rows, 'id'));
        sort($ids);
        return $ids;
    }

    public function testLeadSemInteracaoEhFrioNoFiltro(): void
    {
        $nunca = $this->lead();                                   // sem briefing e sem pontos
        $quente = $this->lead();
        $this->db->insert('lead_score', ['contact_id' => $quente, 'score' => 6, 'classification' => 'quente']); // sem briefing
        $mao = $this->lead();
        $this->db->insert('commercial_briefings', ['contact_id' => $mao, 'lead_temperature' => 'morno', 'created_by' => $this->userId]);

        $this->assertSame([$nunca], $this->idsWithTemperature('frio'), 'quem nunca interagiu entra no "Frio"');
        $this->assertSame([$quente], $this->idsWithTemperature('quente'), 'pontos sem briefing também contam');
        $this->assertSame([$mao], $this->idsWithTemperature('morno'), 'temperatura à mão vale');
    }

    public function testMudarTemperaturaEmMassaEVoltarParaAutomatica(): void
    {
        $a = $this->lead();
        $b = $this->lead();
        $this->db->insert('lead_score', ['contact_id' => $b, 'score' => 2, 'classification' => 'morno']);
        $bulk = new LeadBulkActions();

        $r = $bulk->setTemperature([$a, $b], 'quente', $this->userId);
        $this->assertSame(['changed' => 2, 'unchanged' => 0], $r);
        $this->assertSame([$a, $b], $this->idsWithTemperature('quente'));

        $r = $bulk->setTemperature([$a, $b], 'quente', $this->userId);
        $this->assertSame(['changed' => 0, 'unchanged' => 2], $r, 'já estavam assim');

        // Automática: volta para a dos pontos (a: 0 = frio; b: 2 = morno)
        $bulk->setTemperature([$a, $b], 'auto', $this->userId);
        $this->assertSame([$a], $this->idsWithTemperature('frio'));
        $this->assertSame([$b], $this->idsWithTemperature('morno'));
    }

    public function testTrocarSequenciaEmMassaComMotivoDeQuemNaoPode(): void
    {
        $seq = $this->seq();
        $comEmail = $this->lead(['lead_email' => "bulk1_{$this->u}@example.test"]);
        $semEmail = $this->lead();
        $r = (new LeadBulkActions())->moveSequence([$comEmail, $semEmail], $seq, $this->userId);

        $this->assertSame(1, $r['moved']);
        $this->assertSame(1, $r['failed']);
        $this->assertSame(['Lead sem e-mail cadastrado.' => 1], $r['errors']);
        $p = $this->db->fetch("SELECT status FROM sequence_participants WHERE sequence_id = ? AND contact_id = ?", [$seq, $comEmail]);
        $this->assertSame('active', $p['status']);
    }

    /** Exclusão em massa agora é LÓGICA (pedido: soft delete com histórico) — ver ContactSoftDeleteTest. */
    public function testExcluirEmMassaEhLogicaEGuardaOsDados(): void
    {
        $seq = $this->seq();
        $lead = $this->lead(['lead_email' => "bulk2_{$this->u}@example.test"]);
        $fica = $this->lead();
        $labelId = (int) $this->db->insert('whatsapp_labels', ['name' => "bulk {$this->u}", 'color' => '#25d366']);
        $this->db->insert('whatsapp_contact_labels', ['contact_id' => $lead, 'label_id' => $labelId]);
        $this->db->insert('commercial_briefings', ['contact_id' => $lead, 'lead_temperature' => 'quente', 'created_by' => $this->userId]);
        $cardId = (int) $this->db->insert('crm_cards', ['column_id' => $this->colId, 'title' => 'Card bulk', 'contact_id' => $lead, 'position' => 0]);
        $pid = (int) $this->db->insert('sequence_participants', ['sequence_id' => $seq, 'contact_id' => $lead, 'status' => 'active',
            'next_run_at' => date('Y-m-d H:i:s'), 'added_by' => $this->userId]);

        $r = (new LeadBulkActions())->deleteContacts([$lead, 999999999], ['id' => $this->userId, 'name' => "Bulk {$this->u}"]);

        $this->assertSame(['deleted' => 1, 'skipped' => 1], $r, 'id que não existe é ignorado');
        $row = $this->db->fetch("SELECT deleted_at, deleted_by FROM whatsapp_contacts WHERE id = ?", [$lead]);
        $this->assertNotNull($row['deleted_at'], 'continua no banco, marcado como excluído');
        $this->assertSame($this->userId, (int) $row['deleted_by']);
        $this->assertNull($this->db->fetch("SELECT deleted_at FROM whatsapp_contacts WHERE id = ?", [$fica])['deleted_at'], 'só os escolhidos');
        // Dados guardados
        $this->assertNotFalse($this->db->fetch("SELECT 1 AS x FROM whatsapp_contact_labels WHERE contact_id = ?", [$lead]));
        $this->assertNotFalse($this->db->fetch("SELECT 1 AS x FROM commercial_briefings WHERE contact_id = ?", [$lead]));
        $this->assertSame($lead, (int) $this->db->fetch("SELECT contact_id FROM crm_cards WHERE id = ?", [$cardId])['contact_id']);
        $this->assertSame('finished', $this->db->fetch("SELECT status FROM sequence_participants WHERE id = ?", [$pid])['status']);
        $this->db->delete('contact_deletions', 'contact_id = ?', [$lead]);
        $this->db->delete('whatsapp_contact_labels', 'label_id = ?', [$labelId]);
        $this->db->delete('whatsapp_labels', 'id = ?', [$labelId]);
    }
}
