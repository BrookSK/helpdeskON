<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use CrmBoard;
use Database;
use LeadBulkActions;
use WhatsappContact;

/**
 * Meus Leads: filtros (contato, sequência, WhatsApp, etapa do CRM, etiqueta, responsável),
 * escopo do comercial, paginação e ações em massa (mover de etapa, etiquetas),
 * contra o banco de teste.
 */
final class LeadsManagementTest extends TestCase
{
    private Database $db;
    private WhatsappContact $contacts;
    private string $u;
    private int $me;
    private int $other;
    private int $inst;
    private int $board;
    /** @var array<string,int> */
    private array $col = [];
    private int $seq1;
    private int $seq2;
    private int $label;
    /** @var array<string,int> nome curto => id do contato */
    private array $c = [];
    /** @var int[] */
    private array $extraLabels = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        $this->db = Database::getInstance();
        $this->contacts = new WhatsappContact();
        $this->u = 'lm' . substr(uniqid(), -8);

        $mkUser = fn($n) => (int)$this->db->insert('users', [
            'name' => "{$n} {$this->u}", 'email' => strtolower($n) . "_{$this->u}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'comercial', 'is_active' => 1,
        ]);
        $this->me = $mkUser('Eu');
        $this->other = $mkUser('Outro');
        $this->inst = (int)$this->db->insert('whatsapp_instances', [
            'instance_name' => "lm_{$this->u}", 'api_url' => 'http://localhost', 'api_key' => 'k', 'connection_status' => 'open',
        ]);

        $this->board = (int)$this->db->insert('crm_boards', ['name' => "Quadro {$this->u}", 'created_by' => $this->me]);
        foreach (['Novo' => 0, 'Contatado' => 1, 'Fechado' => 2, 'Perdido' => 3] as $name => $pos) {
            $this->col[$name] = (int)$this->db->insert('crm_columns', ['board_id' => $this->board, 'name' => $name, 'position' => $pos]);
        }
        $mkSeq = fn($n) => (int)$this->db->insert('email_sequences', [
            'name' => "Seq {$n} {$this->u}", 'channel_type' => 'whatsapp', 'graph' => json_encode(['start' => 'e', 'nodes' => [['id' => 'e', 'type' => 'end']]]),
            'is_active' => 1, 'created_by' => $this->me,
        ]);
        $this->seq1 = $mkSeq('um');
        $this->seq2 = $mkSeq('dois');
        $this->label = (int)$this->db->insert('whatsapp_labels', ['name' => "Etq {$this->u}", 'color' => '#25d366', 'created_by' => $this->me]);

        // A: telefone+e-mail, seq1 ativa, WhatsApp enviado, card em "Novo"
        $this->c['A'] = $this->contact('A', ['phone' => '5511900000001', 'lead_email' => "a_{$this->u}@example.test", 'assigned_to' => $this->me]);
        $this->enroll('A', $this->seq1, 'active', $this->me);
        $this->message('A', 1);
        $this->card('A', 'Novo');
        // B: só telefone, seq1 finalizada, respondeu
        $this->c['B'] = $this->contact('B', ['phone' => '5511900000002', 'assigned_to' => $this->me]);
        $this->enroll('B', $this->seq1, 'finished', $this->me);
        $this->message('B', 1);
        $this->message('B', 0);
        // C: só e-mail, seq2 ativa, com etiqueta
        $this->c['C'] = $this->contact('C', ['lead_email' => "c_{$this->u}@example.test", 'assigned_to' => $this->me]);
        $this->enroll('C', $this->seq2, 'active', $this->me);
        $this->db->insert('whatsapp_contact_labels', ['contact_id' => $this->c['C'], 'label_id' => $this->label]);
        // D: sem telefone e sem e-mail
        $this->c['D'] = $this->contact('D', ['assigned_to' => $this->me]);
        // E: arquivado no CRM
        $this->c['E'] = $this->contact('E', ['phone' => '5511900000005', 'lead_email' => "e_{$this->u}@example.test", 'assigned_to' => $this->me, 'crm_archived' => 1]);
        // F: de outra pessoa, mas inscrito por mim em seq2
        $this->c['F'] = $this->contact('F', ['phone' => '5511900000006', 'assigned_to' => $this->other]);
        $this->enroll('F', $this->seq2, 'active', $this->me);
        // G: de outra pessoa, sem relação comigo
        $this->c['G'] = $this->contact('G', ['phone' => '5511900000007', 'assigned_to' => $this->other]);
        // H: sem dono
        $this->c['H'] = $this->contact('H', ['phone' => '5511900000008']);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) return;
        $ids = array_values($this->c);
        foreach ($ids as $id) {
            foreach (['lead_timeline', 'whatsapp_messages', 'whatsapp_contact_labels', 'sequence_participants', 'crm_cards'] as $t) {
                try { $this->db->query("DELETE FROM {$t} WHERE contact_id = ?", [$id]); } catch (\Throwable $e) {}
            }
            try { $this->db->delete('whatsapp_contacts', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        foreach ($this->extraLabels as $id) {
            try { $this->db->delete('whatsapp_contact_labels', 'label_id = ?', [$id]); } catch (\Throwable $e) {}
            try { $this->db->delete('whatsapp_labels', 'id = ?', [$id]); } catch (\Throwable $e) {}
        }
        try { $this->db->delete('whatsapp_contact_labels', 'label_id = ?', [$this->label]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_labels', 'id = ?', [$this->label]); } catch (\Throwable $e) {}
        foreach ([$this->seq1, $this->seq2] as $s) { try { $this->db->delete('email_sequences', 'id = ?', [$s]); } catch (\Throwable $e) {} }
        try { $this->db->query("DELETE FROM crm_cards WHERE column_id IN (SELECT id FROM crm_columns WHERE board_id = ?)", [$this->board]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_columns', 'board_id = ?', [$this->board]); } catch (\Throwable $e) {}
        try { $this->db->delete('crm_boards', 'id = ?', [$this->board]); } catch (\Throwable $e) {}
        try { $this->db->delete('whatsapp_instances', 'id = ?', [$this->inst]); } catch (\Throwable $e) {}
        foreach ([$this->me, $this->other] as $uid) { try { $this->db->delete('users', 'id = ?', [$uid]); } catch (\Throwable $e) {} }
    }

    private function contact(string $short, array $data): int
    {
        return (int)$this->db->insert('whatsapp_contacts', $data + [
            'instance_id' => $this->inst, 'remote_jid' => "{$short}{$this->u}@s.whatsapp.net",
            'contact_name' => "{$short} {$this->u}", 'is_group' => 0,
        ]);
    }

    private function enroll(string $short, int $seq, string $status, int $addedBy): void
    {
        $this->db->insert('sequence_participants', [
            'sequence_id' => $seq, 'contact_id' => $this->c[$short], 'status' => $status,
            'next_run_at' => date('Y-m-d H:i:s'), 'added_by' => $addedBy,
        ]);
    }

    private function message(string $short, int $fromMe): void
    {
        $this->db->insert('whatsapp_messages', [
            'instance_id' => $this->inst, 'contact_id' => $this->c[$short], 'remote_jid' => "{$short}{$this->u}@s.whatsapp.net",
            'message_id' => uniqid('m_'), 'from_me' => $fromMe, 'message_type' => 'text', 'message_text' => 'oi',
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }

    private function card(string $short, string $column): int
    {
        return (int)$this->db->insert('crm_cards', [
            'column_id' => $this->col[$column], 'title' => $short, 'contact_id' => $this->c[$short], 'position' => 0,
        ]);
    }

    /** Letras (A..H) dos leads que o filtro devolve, só dos leads deste teste. */
    private function letters(array $filters): array
    {
        $rows = $this->contacts->getManagedLeads($filters + ['search' => $this->u]);
        $flip = array_flip($this->c);
        $out = array_map(fn($r) => $flip[(int)$r['id']] ?? '?', $rows);
        sort($out);
        return $out;
    }

    // ---------------------------------------------------------------- filtros

    public function testListaPadraoEscondeArquivados(): void
    {
        $this->assertSame(['A', 'B', 'C', 'D', 'F', 'G', 'H'], $this->letters([]));
        $this->assertSame(['E'], $this->letters(['archived' => 1]));
    }

    public function testDescadastradosSaemDosAtivosEFicamNaAbaPropria(): void
    {
        // I: descadastrado (ex.: clicou em "descadastrar" no e-mail), do comercial, com card no CRM
        $this->c['I'] = $this->contact('I', ['phone' => '5511900000009', 'lead_email' => "i_{$this->u}@example.test", 'assigned_to' => $this->me, 'unsubscribed' => 1]);
        $this->card('I', 'Novo');
        // J: descadastrado e arquivado (estado deixado pela migration 162)
        $this->c['J'] = $this->contact('J', ['phone' => '5511900000010', 'assigned_to' => $this->me, 'unsubscribed' => 1, 'crm_archived' => 1]);

        $this->assertSame(['A', 'B', 'C', 'D', 'F', 'G', 'H'], $this->letters([]), 'aba Ativos não traz descadastrados');
        $this->assertSame(7, $this->contacts->countManagedLeads(['search' => $this->u]), 'contagem de ativos ignora descadastrados');
        $this->assertSame(['I'], $this->letters(['unsubscribed' => 1]), 'aba Descadastrados: só os não arquivados');
        $this->assertSame(1, $this->contacts->countManagedLeads(['search' => $this->u, 'unsubscribed' => 1]));
        $this->assertSame(['E', 'J'], $this->letters(['archived' => 1]), 'Arquivados traz arquivados descadastrados ou não');
        $this->assertSame(['E', 'J'], $this->letters(['archived' => 1, 'unsubscribed' => 1]), 'arquivados vence');

        // Busca pelo e-mail na aba Ativos não acha; na aba Descadastrados acha
        $this->assertSame([], $this->contacts->getManagedLeads(['search' => "i_{$this->u}@example"]));
        $this->assertSame([$this->c['I']], array_map(fn($r) => (int)$r['id'], $this->contacts->getManagedLeads(['search' => "i_{$this->u}@example", 'unsubscribed' => 1])));

        // Escopo do comercial e filtros continuam valendo dentro da aba
        $this->assertSame(['I'], $this->letters(['unsubscribed' => 1, 'scope_user' => $this->me]));
        $this->assertSame([], $this->letters(['unsubscribed' => 1, 'scope_user' => $this->other]));
        $this->assertSame(['I'], $this->letters(['unsubscribed' => 1, 'column' => (string)$this->col['Novo']]));
        $this->assertSame(['A'], $this->letters(['column' => (string)$this->col['Novo']]), 'filtro de etapa nos ativos não traz o descadastrado');

        // Ação em massa sobre marcados respeita a aba: I marcado na aba Ativos é ignorado
        $this->assertSame([], $this->contacts->getManagedLeadIds(['ids' => [$this->c['I']]]));
        $this->assertSame([$this->c['I']], $this->contacts->getManagedLeadIds(['ids' => [$this->c['I']], 'unsubscribed' => 1]));

        // Reativar (unsubscribed=0) devolve à aba Ativos
        $this->db->update('whatsapp_contacts', ['unsubscribed' => 0], 'id = ?', [$this->c['I']]);
        $this->assertSame(['A', 'B', 'C', 'D', 'F', 'G', 'H', 'I'], $this->letters([]));
        $this->assertSame([], $this->letters(['unsubscribed' => 1]));
    }

    public function testEscopoDoComercialInclueOsQueEleInscreveu(): void
    {
        $this->assertSame(['A', 'B', 'C', 'D', 'F'], $this->letters(['scope_user' => $this->me]), 'F é de outra pessoa mas foi inscrito por mim');
        $this->assertSame(['A', 'B', 'C', 'D'], $this->letters(['assigned_to' => $this->me]), 'assigned_to continua estrito');
    }

    public function testFiltroDeContato(): void
    {
        $this->assertSame(['A', 'B', 'F', 'G', 'H'], $this->letters(['channel' => 'phone']));
        $this->assertSame(['C', 'D'], $this->letters(['channel' => 'no_phone']));
        $this->assertSame(['A'], $this->letters(['channel' => 'both']));
        $this->assertSame(['B', 'F', 'G', 'H'], $this->letters(['channel' => 'phone_only']));
        $this->assertSame(['C'], $this->letters(['channel' => 'email_only']));
        $this->assertSame(['D'], $this->letters(['channel' => 'none']));
    }

    public function testFiltroDeSequenciaESituacao(): void
    {
        $this->assertSame(['A', 'B'], $this->letters(['sequence' => (string)$this->seq1]));
        $this->assertSame(['A'], $this->letters(['sequence' => (string)$this->seq1, 'seq_status' => 'active']));
        $this->assertSame(['C', 'F'], $this->letters(['sequence' => (string)$this->seq2]));
        $this->assertSame(['A', 'B', 'C', 'F'], $this->letters(['sequence' => 'any']));
        $this->assertSame(['D', 'G', 'H'], $this->letters(['sequence' => 'none']));
        $this->assertSame(['B'], $this->letters(['seq_status' => 'finished']), 'situação sozinha vale em qualquer sequência');
        $this->assertSame(['A', 'C', 'F'], $this->letters(['seq_status' => 'active']));
    }

    public function testFiltroDeWhatsAppEnviado(): void
    {
        $this->assertSame(['A', 'B'], $this->letters(['wa' => 'sent']));
        $this->assertSame(['C', 'D', 'F', 'G', 'H'], $this->letters(['wa' => 'not_sent']));
        $this->assertSame(['B'], $this->letters(['wa' => 'replied']));
    }

    public function testFiltroDeEtapaEtiquetaEResponsavel(): void
    {
        $this->assertSame(['A'], $this->letters(['column' => (string)$this->col['Novo']]));
        $this->assertSame(['B', 'C', 'D', 'F', 'G', 'H'], $this->letters(['column' => 'none']));
        $this->assertSame(['C'], $this->letters(['label' => (string)$this->label]));
        $this->assertSame(['A', 'B', 'D', 'F', 'G', 'H'], $this->letters(['label' => 'none']));
        $this->assertSame(['H'], $this->letters(['owner' => 'none']));
        $this->assertSame(['F', 'G'], $this->letters(['owner' => (string)$this->other]));
    }

    public function testFiltrosCombinados(): void
    {
        // Tem telefone, está em alguma sequência e ainda não recebeu WhatsApp
        $this->assertSame(['F'], $this->letters(['channel' => 'phone', 'sequence' => 'any', 'wa' => 'not_sent']));
        // Nada bate
        $this->assertSame([], $this->letters(['channel' => 'email_only', 'wa' => 'sent']));
    }

    public function testBuscaTambemAchaPorEmail(): void
    {
        $rows = $this->contacts->getManagedLeads(['search' => "c_{$this->u}@example"]);
        $this->assertSame([$this->c['C']], array_map(fn($r) => (int)$r['id'], $rows));
    }

    public function testContagemPaginacaoEIdsBatemComALista(): void
    {
        $f = ['search' => $this->u];
        $this->assertSame(7, $this->contacts->countManagedLeads($f));
        $this->assertCount(7, $this->contacts->getManagedLeadIds($f));
        $this->assertCount(3, $this->contacts->getManagedLeadIds($f, 3), 'teto');
        $page1 = $this->contacts->getManagedLeads($f + ['limit' => 3, 'offset' => 0]);
        $page2 = $this->contacts->getManagedLeads($f + ['limit' => 3, 'offset' => 3]);
        $page3 = $this->contacts->getManagedLeads($f + ['limit' => 3, 'offset' => 6]);
        $all = array_merge($page1, $page2, $page3);
        $this->assertCount(7, $all);
        $this->assertCount(7, array_unique(array_column($all, 'id')), 'sem repetir entre páginas');
        $this->assertSame(4, $this->contacts->countManagedLeads(['search' => $this->u, 'channel' => 'phone_only']), 'contagem respeita o filtro');
    }

    public function testMarcadosForaDoEscopoSaoIgnorados(): void
    {
        $ids = $this->contacts->getManagedLeadIds(['scope_user' => $this->me, 'ids' => [$this->c['A'], $this->c['G'], $this->c['H']]], 100);
        $this->assertSame([$this->c['A']], $ids, 'G e H não são do usuário');
    }

    public function testExtrasDaLista(): void
    {
        $rows = $this->contacts->getManagedLeads(['search' => $this->u]);
        $this->contacts->attachLeadExtras($rows);
        $by = [];
        foreach ($rows as $r) $by[(int)$r['id']] = $r;

        $a = $by[$this->c['A']];
        $this->assertSame(1, $a['wa_sent']);
        $this->assertSame(0, $a['wa_replied']);
        $this->assertSame([['id' => $this->seq1, 'name' => "Seq um {$this->u}", 'status' => 'active']], $a['sequences']);
        $this->assertSame('Novo', $a['crm_column_name']);

        $b = $by[$this->c['B']];
        $this->assertSame(1, $b['wa_replied']);
        $this->assertSame('finished', $b['sequences'][0]['status']);

        $c = $by[$this->c['C']];
        $this->assertSame("Etq {$this->u}", $c['labels'][0]['name']);
        $this->assertSame(0, $c['wa_sent']);
        $this->assertSame([], $by[$this->c['D']]['sequences']);
    }

    private function exec(string $short, int $seq, string $result, ?string $detail): void
    {
        $p = $this->db->fetch("SELECT id FROM sequence_participants WHERE contact_id = ? AND sequence_id = ?", [$this->c[$short], $seq]);
        $attempt = (int)($this->db->fetch("SELECT COALESCE(MAX(attempt), 0) + 1 AS a FROM sequence_executions WHERE participant_id = ? AND node_id = 'w'", [$p['id']])['a']);
        $this->db->insert('sequence_executions', [
            'participant_id' => (int)$p['id'], 'node_id' => 'w', 'node_type' => 'whatsapp', 'attempt' => $attempt, 'result' => $result, 'detail' => $detail,
        ]);
    }

    public function testFiltroDeWhatsAppQueFalhouOuFoiPuladoPorFaltaDeTelefone(): void
    {
        $this->exec('B', $this->seq1, 'failed', 'Número sem WhatsApp: 5511900000002 não possui conta no WhatsApp.');
        $this->exec('C', $this->seq2, 'skipped', 'Lead sem telefone: bloco de WhatsApp pulado.');
        $this->exec('F', $this->seq2, 'skipped', 'Lead sem e-mail: bloco de e-mail pulado.'); // outro tipo de pulo: não conta
        $this->assertSame(['B'], $this->letters(['wa' => 'failed']));
        $this->assertSame(['C'], $this->letters(['wa' => 'skipped']));

        // Depois de "refazer" (marca requeued), o que passou não conta mais
        $this->exec('C', $this->seq2, 'requeued', 'refeito');
        $this->assertSame([], $this->letters(['wa' => 'skipped']));
        // Quem acabou recebendo o WhatsApp sai do filtro de falha
        $this->exec('B', $this->seq1, 'done', null);
        $this->assertSame([], $this->letters(['wa' => 'failed']));
    }

    public function testFiltroPorSequenciaNoChat(): void
    {
        // O chat só lista quem já tem mensagem: dos 2 da sequência 1, só os com mensagem aparecem.
        $rows = $this->contacts->getAll($this->inst, ['sequence_id' => $this->seq1]);
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $this->assertEqualsCanonicalizing([$this->c['A'], $this->c['B']], $ids);
        $rows2 = $this->contacts->getAll($this->inst, ['sequence_id' => $this->seq2]);
        $this->assertSame([], $rows2, 'C e F estão na sequência 2 mas ainda não têm mensagem: não são conversa');
    }

    // ---------------------------------------------------------------- ações em massa

    private function bulk(): LeadBulkActions
    {
        return new LeadBulkActions(new CrmBoard(), $this->contacts);
    }

    private function cardOf(string $short): ?array
    {
        $r = $this->db->fetch("SELECT * FROM crm_cards WHERE contact_id = ? ORDER BY id DESC LIMIT 1", [$this->c[$short]]);
        return $r ?: null;
    }

    public function testMoverDeEtapaMoveCriaECardEHistorico(): void
    {
        $r = $this->bulk()->moveToColumn([$this->c['A'], $this->c['B'], $this->c['D']], $this->col['Contatado'], $this->me);
        $this->assertTrue($r['ok'], (string)$r['error']);
        $this->assertSame(1, $r['moved']);
        $this->assertSame(2, $r['created']);
        $this->assertSame('Contatado', $r['column']);

        foreach (['A', 'B', 'D'] as $s) $this->assertSame($this->col['Contatado'], (int)$this->cardOf($s)['column_id'], $s);
        $b = $this->cardOf('B');
        $this->assertSame("B {$this->u}", $b['title'], 'card novo usa o nome do lead');
        $this->assertSame($this->me, (int)$b['assigned_to'], 'herda o responsável do lead');
        $this->assertSame('5511900000002', $b['phone']);

        $positions = array_map(fn($s) => (int)$this->cardOf($s)['position'], ['A', 'B', 'D']);
        $this->assertCount(3, array_unique($positions), 'ficam em posições diferentes, no fim da coluna');

        $this->assertNotEmpty($this->db->fetch("SELECT id FROM lead_timeline WHERE contact_id = ? AND event_type = 'board_move'", [$this->c['A']]));
        // Aparece no filtro de etapa
        $this->assertSame(['A', 'B', 'D'], $this->letters(['column' => (string)$this->col['Contatado']]));

        // Repetir não muda nada
        $again = $this->bulk()->moveToColumn([$this->c['A'], $this->c['B'], $this->c['D']], $this->col['Contatado'], $this->me);
        $this->assertSame(['moved' => 0, 'created' => 0, 'unchanged' => 3], ['moved' => $again['moved'], 'created' => $again['created'], 'unchanged' => $again['unchanged']]);
    }

    public function testEtapaDeFechamentoNaoAceitaEmMassa(): void
    {
        $r = $this->bulk()->moveToColumn([$this->c['A']], $this->col['Fechado'], $this->me);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('quem fechou', $r['error']);
        $this->assertSame($this->col['Novo'], (int)$this->cardOf('A')['column_id'], 'nada mudou');
        $this->assertNull($this->cardOf('D'));
    }

    public function testEtapaInexistenteDaErro(): void
    {
        $r = $this->bulk()->moveToColumn([$this->c['A']], 999999999, $this->me);
        $this->assertFalse($r['ok']);
        $this->assertSame('Etapa não encontrada.', $r['error']);
    }

    public function testMoverParaPerdidoMarcaPerdidoEVoltarReabre(): void
    {
        $this->assertTrue($this->bulk()->moveToColumn([$this->c['A']], $this->col['Perdido'], $this->me)['ok']);
        $this->assertSame('lost', $this->cardOf('A')['lead_outcome']);
        $this->assertTrue($this->bulk()->moveToColumn([$this->c['A']], $this->col['Contatado'], $this->me)['ok']);
        $this->assertSame('open', $this->cardOf('A')['lead_outcome'], 'voltou ao funil: reabre');
    }

    public function testAdicionarERemoverEtiqueta(): void
    {
        $ids = [$this->c['A'], $this->c['B'], $this->c['C']];
        $r = $this->bulk()->addLabel($ids, $this->label, $this->me);
        $this->assertSame(['changed' => 2, 'unchanged' => 1], $r, 'C já tinha');
        $this->assertSame(['A', 'B', 'C'], $this->letters(['label' => (string)$this->label]));
        $this->assertNotEmpty($this->db->fetch("SELECT id FROM lead_timeline WHERE contact_id = ? AND event_type = 'tag'", [$this->c['A']]));

        $this->assertSame(['changed' => 0, 'unchanged' => 3], $this->bulk()->addLabel($ids, $this->label, $this->me), 'repetir não duplica');

        $r = $this->bulk()->removeLabel([$this->c['A'], $this->c['D']], $this->label, $this->me);
        $this->assertSame(['changed' => 1, 'unchanged' => 1], $r);
        $this->assertSame(['B', 'C'], $this->letters(['label' => (string)$this->label]));
    }

    public function testEtiquetaNovaPeloNomeEhCriadaUmaVezSo(): void
    {
        $bulk = $this->bulk();
        $name = "prospecção whatsapp {$this->u}";
        $id1 = $bulk->resolveLabel(0, $name, '#ff0000', $this->me);
        $this->assertGreaterThan(0, $id1);
        $this->extraLabels[] = $id1;
        $id2 = $bulk->resolveLabel(0, mb_strtoupper($name), '#00ff00', $this->me);
        $this->assertSame($id1, $id2, 'mesmo nome (sem diferenciar maiúsculas) reaproveita a etiqueta');
        $this->assertSame($this->label, $bulk->resolveLabel($this->label, '', '', $this->me));
        $this->assertNull($bulk->resolveLabel(999999999, '', '', $this->me));
        $this->assertNull($bulk->resolveLabel(0, '   ', '', $this->me));

        $bulk->addLabel([$this->c['A'], $this->c['H']], $id1, $this->me);
        $this->assertSame(['A', 'H'], $this->letters(['label' => (string)$id1]));
        $color = $this->db->fetch("SELECT color FROM whatsapp_labels WHERE id = ?", [$id1])['color'];
        $this->assertSame('#ff0000', $color);
    }

    public function testCorDeEtiquetaInvalidaViraPadrao(): void
    {
        $id = $this->bulk()->resolveLabel(0, "cor ruim {$this->u}", 'vermelho', $this->me);
        $this->extraLabels[] = $id;
        $this->assertSame('#25d366', $this->db->fetch("SELECT color FROM whatsapp_labels WHERE id = ?", [$id])['color']);
    }
}
