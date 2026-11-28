<?php

use PHPUnit\Framework\TestCase;

/**
 * Atividades do dia (comercial): tipos, título da atividade criada quando o
 * lead responde, quando criar (sem repetir), responsável, em que grupo a
 * atividade aparece no dia e validação do formulário.
 */
class SalesActivityRulesTest extends TestCase
{
    public function testTipos(): void
    {
        $this->assertSame('reply', SalesActivityRules::normalizeType('REPLY'));
        $this->assertSame('task', SalesActivityRules::normalizeType('qualquer'), 'tipo desconhecido vira tarefa');
        $this->assertSame('task', SalesActivityRules::normalizeType(null));
        $this->assertSame('Ligar', SalesActivityRules::typeLabel('call'));
        foreach (array_keys(SalesActivityRules::TYPES) as $t) {
            $this->assertArrayHasKey($t, SalesActivityRules::ICONS, "ícone para $t");
        }
    }

    public function testTituloEObservacaoDaResposta(): void
    {
        $this->assertSame('Responder Ana Souza (WhatsApp)', SalesActivityRules::replyTitle('Ana Souza', 'whatsapp'));
        $this->assertSame('Responder Ana Souza (e-mail)', SalesActivityRules::replyTitle(' Ana Souza ', 'email'));
        $this->assertSame('Responder o cliente', SalesActivityRules::replyTitle('', null), 'sem nome e sem canal');

        $notes = SalesActivityRules::replyNotes("Oi,\n  tenho interesse!", 'Prospecção Site');
        $this->assertStringContainsString('O lead escreveu: "Oi, tenho interesse!"', $notes);
        $this->assertStringContainsString('Sequência: Prospecção Site', $notes);
        $long = SalesActivityRules::replyNotes(str_repeat('a', 400), null);
        $this->assertStringContainsString('…', $long, 'texto longo é cortado');
        $this->assertLessThan(330, mb_strlen($long));
        $this->assertSame('', SalesActivityRules::replyNotes(null, null));
    }

    public function testQuandoCriarAAtividadeDeResposta(): void
    {
        $this->assertTrue(SalesActivityRules::shouldCreateReply(true, false));
        $this->assertFalse(SalesActivityRules::shouldCreateReply(false, false), 'opção desligada na sequência');
        $this->assertFalse(SalesActivityRules::shouldCreateReply(true, true), 'já tem uma aberta: várias mensagens seguidas geram uma só');
        $this->assertFalse(SalesActivityRules::shouldCreateReply(true, false, true), 'a mesma resposta já gerou atividade (concluída)');
    }

    public function testResponsavel(): void
    {
        $this->assertSame(7, SalesActivityRules::replyOwner(7, 3, 1), 'dono do lead primeiro');
        $this->assertSame(3, SalesActivityRules::replyOwner(null, '3', 1), 'senão quem colocou na sequência');
        $this->assertSame(1, SalesActivityRules::replyOwner(0, null, 1), 'senão quem criou a sequência');
        $this->assertNull(SalesActivityRules::replyOwner(null, null, null));
    }

    public function testGrupoNoDia(): void
    {
        $now = strtotime('2026-11-25 14:00:00');
        $day = '2026-11-25';
        $this->assertSame('overdue', SalesActivityRules::bucket('2026-11-24 09:00:00', 'open', $day, $now));
        $this->assertSame('late_today', SalesActivityRules::bucket('2026-11-25 09:00:00', 'open', $day, $now), 'hoje, horário passou');
        $this->assertSame('today', SalesActivityRules::bucket('2026-11-25 16:00:00', 'open', $day, $now));
        $this->assertSame('today', SalesActivityRules::bucket('2026-11-25 13:59:30', 'open', $day, $now), 'tolerância de 1 min');
        $this->assertSame('upcoming', SalesActivityRules::bucket('2026-11-26 09:00:00', 'open', $day, $now));
        $this->assertSame('done', SalesActivityRules::bucket('2026-11-24 09:00:00', 'done', $day, $now));
        // Vendo outro dia: o que é daquele dia é "do dia", mesmo com horário passado
        $this->assertSame('today', SalesActivityRules::bucket('2026-11-20 09:00:00', 'open', '2026-11-20', $now));
    }

    public function testValidacaoDoFormulario(): void
    {
        $now = strtotime('2026-11-25 14:00:00');
        $ok = SalesActivityRules::validateInput(['title' => ' Ligar para a Ana ', 'activity_type' => 'call', 'date' => '2026-11-26', 'time' => '10:30', 'contact_id' => '12', 'notes' => ' '], $now);
        $this->assertSame([], $ok['errors']);
        $this->assertSame('Ligar para a Ana', $ok['data']['title']);
        $this->assertSame('call', $ok['data']['activity_type']);
        $this->assertSame('2026-11-26 10:30:00', $ok['data']['due_at']);
        $this->assertSame(12, $ok['data']['contact_id']);
        $this->assertNull($ok['data']['notes']);

        $def = SalesActivityRules::validateInput(['title' => 'X'], $now);
        $this->assertSame('2026-11-25 09:00:00', $def['data']['due_at'], 'sem dia/hora: hoje às 09:00');
        $this->assertNull($def['data']['contact_id']);
        $this->assertSame('task', $def['data']['activity_type']);

        $bad = SalesActivityRules::validateInput(['title' => '', 'date' => '2026-02-30', 'time' => '25:00'], $now);
        $this->assertCount(3, $bad['errors']);
    }

    public function testQuemPodeMexer(): void
    {
        $a = ['assigned_to' => 5, 'created_by' => 9];
        $this->assertTrue(SalesActivityRules::canManage($a, 5, 'comercial'), 'responsável');
        $this->assertTrue(SalesActivityRules::canManage($a, 9, 'comercial'), 'quem criou');
        $this->assertTrue(SalesActivityRules::canManage($a, 1, 'super_admin'));
        $this->assertFalse(SalesActivityRules::canManage($a, 6, 'comercial'), 'outra pessoa');
        $this->assertFalse(SalesActivityRules::canManage(['assigned_to' => null, 'created_by' => null], 0, 'comercial'));
    }
}
