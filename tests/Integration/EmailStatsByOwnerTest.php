<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use EmailProspection;

/**
 * Dashboard Comercial: e-mails por RESPONSÁVEL (dono do lead), na mesma fonte do
 * Dashboard CRM (email_messages). A conta de envio NÃO decide quem recebe o crédito.
 * Usa dias de 2032 para não misturar com outros dados.
 */
final class EmailStatsByOwnerTest extends TestCase
{
    private Database $db;
    private EmailProspection $model;
    private string $u;
    private int $evelyn;      // comercial: dona dos leads da captação
    private int $admin;       // dono da conta de envio (quem aparecia no ranking por engano)
    private int $bruno;       // comercial: envia e-mails manuais
    private int $carlos;      // comercial: inscreveu o lead na sequência
    private int $accountId;
    /** @var int[] */
    private array $contacts = [];
    /** @var int[] */
    private array $seqs = [];
    /** @var int[] */
    private array $parts = [];

    private const DAY = '2032-05-10';

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->model = new EmailProspection();
        $this->u = uniqid();

        $this->evelyn = $this->user('Evelyn', 'comercial');
        $this->admin  = $this->user('Admin', 'super_admin');
        $this->bruno  = $this->user('Bruno', 'comercial');
        $this->carlos = $this->user('Carlos', 'comercial');

        $this->accountId = (int) $this->db->insert('email_accounts', [
            'email' => "own_{$this->u}@example.test", 'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1,
        ]);
        $this->db->insert('email_account_users', ['email_account_id' => $this->accountId, 'user_id' => $this->admin]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        foreach ($this->contacts as $c) {
            foreach (['email_messages', 'email_prospections'] as $t) {
                try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$c]); } catch (\Throwable $e) {}
            }
        }
        foreach ($this->parts as $p) $this->db->delete('sequence_participants', 'id = ?', [$p]);
        foreach ($this->contacts as $c) $this->db->delete('whatsapp_contacts', 'id = ?', [$c]);
        foreach ($this->seqs as $s) $this->db->delete('email_sequences', 'id = ?', [$s]);
        $this->db->delete('email_account_users', 'email_account_id = ?', [$this->accountId]);
        $this->db->delete('email_accounts', 'id = ?', [$this->accountId]);
        foreach ([$this->evelyn, $this->admin, $this->bruno, $this->carlos] as $id) {
            try { $this->db->delete('users', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
    }

    private function user(string $name, string $role): int
    {
        return (int) $this->db->insert('users', [
            'name' => "{$name} {$this->u}", 'email' => strtolower($name) . "_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => $role,
        ]);
    }

    private function lead(?int $owner): int
    {
        $id = (int) $this->db->insert('whatsapp_contacts', [
            'remote_jid' => 'lead_' . uniqid() . '@s.whatsapp.net', 'contact_name' => 'Lead ' . uniqid(),
            'lead_email' => 'lead_' . uniqid() . '@example.test', 'assigned_to' => $owner,
        ]);
        $this->contacts[] = $id;
        return $id;
    }

    private function participant(int $contactId, ?int $addedBy): int
    {
        if (!$this->seqs) {
            $this->seqs[] = (int) $this->db->insert('email_sequences', ['name' => "Seq {$this->u}", 'graph' => '{}', 'is_active' => 1]);
        }
        $id = (int) $this->db->insert('sequence_participants', [
            'sequence_id' => $this->seqs[0], 'contact_id' => $contactId, 'status' => 'active', 'added_by' => $addedBy,
        ]);
        $this->parts[] = $id;
        return $id;
    }

    private function mail(int $contactId, ?int $partId, array $extra = []): int
    {
        return (int) $this->db->insert('email_messages', array_merge([
            'contact_id' => $contactId, 'email_account_id' => $this->accountId, 'direction' => 'outbound',
            'origin' => $partId ? 'sequence' : 'manual', 'sequence_participant_id' => $partId,
            'subject' => 'Assunto ' . uniqid(), 'track_token' => bin2hex(random_bytes(12)),
            'status' => 'sent', 'sent_at' => self::DAY . ' 10:00:00',
        ], $extra));
    }

    public function testCapacaoAutomaticaContaParaODonoDoLeadENaoParaADonaDaConta(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $lead = $this->lead($this->evelyn);
            $this->mail($lead, $this->participant($lead, null));
        }

        $stats = $this->model->getStatsByOwner(self::DAY, self::DAY);
        $this->assertSame(3, $stats[$this->evelyn]['sent']);
        $this->assertSame(3, $stats[$this->evelyn]['unique_contacts']);
        $this->assertArrayNotHasKey($this->admin, $stats, 'dono da conta de envio não ganha o crédito');
    }

    public function testEmailManualContaParaQuemEnviou(): void
    {
        $lead = $this->lead($this->evelyn);
        $this->mail($lead, null, ['sent_by' => $this->bruno]);

        $stats = $this->model->getStatsByOwner(self::DAY, self::DAY);
        $this->assertSame(1, $stats[$this->bruno]['sent']);
        $this->assertArrayNotHasKey($this->evelyn, $stats);
    }

    public function testLeadSemDonoUsaQuemInscreveuNaSequenciaEDepoisODonoDaConta(): void
    {
        $semDono = $this->lead(null);
        $this->mail($semDono, $this->participant($semDono, $this->carlos));

        $semNada = $this->lead(null);
        $this->mail($semNada, $this->participant($semNada, null));

        $stats = $this->model->getStatsByOwner(self::DAY, self::DAY);
        $this->assertSame(1, $stats[$this->carlos]['sent']);
        $this->assertSame(1, $stats[$this->admin]['sent'], 'último recurso: dono da conta de envio');
    }

    public function testFalhasEntramNoTotalMasNaoNosEnviados(): void
    {
        $lead = $this->lead($this->evelyn);
        $part = $this->participant($lead, null);
        $this->mail($lead, $part);
        $this->mail($lead, $part, ['status' => 'failed', 'sent_at' => null, 'created_at' => self::DAY . ' 11:00:00']);

        $s = $this->model->getStatsByOwner(self::DAY, self::DAY)[$this->evelyn];
        $this->assertSame([1, 1, 2], [$s['sent'], $s['failed'], $s['total']]);
    }

    public function testRespeitaOPeriodoEOFiltroDePessoa(): void
    {
        $lead = $this->lead($this->evelyn);
        $part = $this->participant($lead, null);
        $this->mail($lead, $part);
        $this->mail($lead, $part, ['sent_at' => '2032-05-12 10:00:00']);
        $outro = $this->lead($this->bruno);
        $this->mail($outro, $this->participant($outro, null));

        $so10 = $this->model->getStatsByOwner('2032-05-10', '2032-05-10');
        $this->assertSame(1, $so10[$this->evelyn]['sent']);

        $todos = $this->model->getStatsByOwner('2032-05-10', '2032-05-12');
        $this->assertSame(2, $todos[$this->evelyn]['sent']);

        $soBruno = $this->model->getStatsByOwner('2032-05-10', '2032-05-12', $this->bruno);
        $this->assertSame([$this->bruno], array_keys($soBruno));
    }

    public function testHistoricoAntigoSemRegistroRastreadoFicaAParteParaQuemEnviou(): void
    {
        // Expectativa mudou: antes somava em 'sent'; agora fica em 'untracked',
        // igual ao Dashboard CRM ("Enviados" + "N sem rastreio"), para os
        // números das duas telas baterem.
        $lead = $this->lead($this->evelyn);
        $this->db->insert('email_prospections', [
            'user_id' => $this->bruno, 'email_account_id' => $this->accountId, 'contact_id' => $lead,
            'recipient_email' => 'x@example.test', 'subject' => 'Resposta antiga', 'body' => 'x',
            'status' => 'sent', 'sent_at' => self::DAY . ' 16:00:00',
        ]);

        $stats = $this->model->getStatsByOwner(self::DAY, self::DAY);
        $this->assertSame(1, $stats[$this->bruno]['untracked']);
        $this->assertSame(0, $stats[$this->bruno]['sent']);
    }

    public function testSeparaSequenciaEManualEContaRespondidos(): void
    {
        $lead = $this->lead($this->evelyn);
        $part = $this->participant($lead, null);
        $this->mail($lead, $part, ['replied_at' => self::DAY . ' 12:00:00']);
        $this->mail($lead, $part);
        $this->mail($lead, null, ['sent_by' => $this->evelyn]);

        $s = $this->model->getStatsByOwner(self::DAY, self::DAY)[$this->evelyn];
        $this->assertSame([3, 2, 1, 1], [$s['sent'], $s['sent_sequence'], $s['sent_manual'], $s['replied']]);
    }

    public function testEmailSemNinguemParaOCreditoFicaEmSemResponsavel(): void
    {
        // Conta sem dono, lead sem dono, sem quem inscreveu: antes sumia do total.
        $orphanAccount = (int) $this->db->insert('email_accounts', [
            'email' => "orf_{$this->u}@example.test", 'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 0,
        ]);
        try {
            $lead = $this->lead(null);
            $this->mail($lead, $this->participant($lead, null), ['email_account_id' => $orphanAccount]);

            $stats = $this->model->getStatsByOwner(self::DAY, self::DAY);
            $this->assertSame(1, $stats[0]['sent'] ?? null, 'fica no user_id 0 (linha "Outros")');

            $soEvelyn = $this->model->getStatsByOwner(self::DAY, self::DAY, $this->evelyn);
            $this->assertArrayNotHasKey(0, $soEvelyn, 'com filtro de pessoa não aparece');
        } finally {
            foreach ($this->contacts as $c) {
                try { $this->db->query("DELETE FROM email_messages WHERE contact_id = ?", [$c]); } catch (\Throwable $e) {}
            }
            $this->db->delete('email_accounts', 'id = ?', [$orphanAccount]);
        }
    }

    public function testMesmoTotalDoRelatorioDoDashboardCrm(): void
    {
        $a = $this->lead($this->evelyn);
        $this->mail($a, $this->participant($a, null));
        $b = $this->lead($this->bruno);
        $this->mail($b, null, ['sent_by' => $this->bruno]);
        $c = $this->lead(null);
        $this->mail($c, $this->participant($c, $this->carlos));

        $byOwner = $this->model->getStatsByOwner(self::DAY, self::DAY);
        $crm = (new \EmailReport())->build(self::DAY, self::DAY);
        $this->assertSame($crm['totals']['sent'], array_sum(array_column($byOwner, 'sent')));
        $this->assertSame($crm['totals']['untracked'], array_sum(array_column($byOwner, 'untracked')));
    }

    public function testEspelhoDeEnvioRastreadoNaoContaDuasVezes(): void
    {
        // O envio rastreado grava email_messages e espelha em email_prospections (mesmo assunto/horário).
        $lead = $this->lead($this->evelyn);
        $part = $this->participant($lead, null);
        $this->mail($lead, $part, ['subject' => 'Mesmo assunto']);
        $this->db->insert('email_prospections', [
            'user_id' => $this->admin, 'email_account_id' => $this->accountId, 'contact_id' => $lead,
            'recipient_email' => 'x@example.test', 'subject' => 'Mesmo assunto', 'body' => 'x',
            'status' => 'sent', 'sent_at' => self::DAY . ' 10:00:30',
        ]);

        $stats = $this->model->getStatsByOwner(self::DAY, self::DAY);
        $this->assertSame(1, $stats[$this->evelyn]['sent']);
        $this->assertArrayNotHasKey($this->admin, $stats);
    }
}
