<?php

use PHPUnit\Framework\TestCase;

/**
 * Relatório de e-mails do Dashboard CRM: período, etapa de cada e-mail na
 * sequência (E-mail 1, follow-ups), totais por dia, "qual e-mail" agrupado pelo
 * bloco (não pelo assunto com o nome do lead), campanhas e destaques.
 */
class EmailReportRulesTest extends TestCase
{
    private const NOW = 1795700000; // 2026-11-27 (qualquer dia fixo)

    public function testPeriodos(): void
    {
        $today = date('Y-m-d', self::NOW);
        $p = EmailReportRules::period([], self::NOW);
        $this->assertSame('30d', $p['key'], 'padrão: últimos 30 dias');
        $this->assertSame($today, $p['end']);
        $this->assertCount(30, EmailReportRules::days($p['start'], $p['end']));

        $this->assertSame([$today, $today], array_values(array_intersect_key(EmailReportRules::period(['period' => 'today'], self::NOW), ['start' => 0, 'end' => 0])));
        $y = EmailReportRules::period(['period' => 'yesterday'], self::NOW);
        $this->assertSame(date('Y-m-d', strtotime('-1 day', self::NOW)), $y['start']);
        $this->assertSame($y['start'], $y['end']);
        $this->assertSame(date('Y-m-01', self::NOW), EmailReportRules::period(['period' => 'month'], self::NOW)['start']);
        $this->assertSame('30d', EmailReportRules::period(['period' => 'xpto'], self::NOW)['key']);

        $c = EmailReportRules::period(['period' => 'custom', 'start' => '2026-09-20', 'end' => '2026-09-10'], self::NOW);
        $this->assertSame(['2026-09-10', '2026-09-20'], [$c['start'], $c['end']], 'datas invertidas são trocadas');
        $bad = EmailReportRules::period(['period' => 'custom', 'start' => '2026-02-30', 'end' => 'x'], self::NOW);
        $this->assertSame($today, $bad['end'], 'data inválida usa o padrão');
        $long = EmailReportRules::period(['period' => 'custom', 'start' => '2020-01-01', 'end' => '2026-09-10'], self::NOW);
        $this->assertCount(EmailReportRules::MAX_DAYS, EmailReportRules::days($long['start'], $long['end']), 'no máximo 366 dias');
        $this->assertSame(['2026-09-12', '2026-09-11', '2026-09-10'], EmailReportRules::days('2026-09-10', '2026-09-12'), 'mais recente primeiro');
    }

    public function testEtapaDeCadaEmailNaSequencia(): void
    {
        // e1 → espera → condição: respondeu? sim: fim / não: e2 → espera → e3
        // e2 também é alcançado por outro caminho mais longo (não muda a etapa)
        $graph = ['start' => 'e1', 'nodes' => [
            ['id' => 'e1', 'type' => 'send', 'next' => 'w1'],
            ['id' => 'w1', 'type' => 'wait', 'next' => 'c1'],
            ['id' => 'c1', 'type' => 'condition', 'nextYes' => 'end', 'nextNo' => 'e2'],
            ['id' => 'e2', 'type' => 'send', 'next' => 'w2'],
            ['id' => 'w2', 'type' => 'wait', 'next' => 'e3'],
            ['id' => 'e3', 'type' => 'send', 'next' => 'e2b'],
            ['id' => 'e2b', 'type' => 'whatsapp', 'next' => 'end'],
            ['id' => 'solto', 'type' => 'send'],
            ['id' => 'end', 'type' => 'end'],
        ]];
        $this->assertSame(['e1' => 1, 'e2' => 2, 'e3' => 3], EmailReportRules::stepMap($graph), 'bloco fora do caminho não tem etapa');
        $this->assertSame([], EmailReportRules::stepMap([]));
        $this->assertSame(['s' => 1], EmailReportRules::stepMap(['nodes' => [['id' => 'w', 'type' => 'wait', 'next' => 's'], ['id' => 's', 'type' => 'send']]]), 'sem start: primeiro bloco');
        $this->assertSame('e1', EmailReportRules::firstNode('e1,e2'), 'e-mails agrupados: primeiro bloco');
        $this->assertNull(EmailReportRules::firstNode(''));
        $this->assertSame('E-mail 1 (primeiro contato)', EmailReportRules::stepLabel(1));
        $this->assertSame('E-mail 7 (6º follow-up)', EmailReportRules::stepLabel(7));
    }

    private function e(array $o): array
    {
        return array_merge(['day' => '2026-09-16', 'origin' => 'sequence', 'sequence_id' => 4, 'sequence_name' => 'Fluxo 2',
            'node_id' => 'e1', 'ab_variant' => null, 'subject' => 'Oi Ana', 'contact_id' => 1,
            'opened' => false, 'clicked' => false, 'replied' => false, 'bounced' => false], $o);
    }

    private function ctx(array $o = []): array
    {
        return array_merge([
            'days' => ['2026-09-17', '2026-09-16'],
            'steps' => [4 => ['e1' => 1, 'e2' => 2]],
            'node_subjects' => [4 => ['e1' => 'Oi {{primeiro_nome}}', 'e2' => 'Retomando, {{primeiro_nome}}']],
            'node_types' => [4 => ['e1' => 'send', 'e2' => 'send', 'r1' => 'reply']],
            'campaign_of' => [1 => 7, 2 => 7, 3 => 8],
            'campaign_names' => [7 => 'Engenharia 11-50', 8 => 'Indústria 51-200'],
            'campaign_leads' => [7 => 2, 8 => 1, 9 => 4],
            'leads_new' => ['2026-09-16' => 3],
            'seq_started' => ['2026-09-16' => 2, '2026-09-17' => 1],
            'failed' => ['2026-09-17' => 1],
            'untracked' => 2,
        ], $o);
    }

    public function testTotaisDiaADiaEEtapas(): void
    {
        $emails = [
            $this->e(['contact_id' => 1, 'subject' => 'Oi Ana', 'opened' => true, 'replied' => true]),
            $this->e(['contact_id' => 2, 'subject' => 'Oi Bruno', 'opened' => true, 'clicked' => true]),
            $this->e(['contact_id' => 3, 'subject' => 'Oi Caio', 'bounced' => true]),
            $this->e(['day' => '2026-09-17', 'contact_id' => 1, 'node_id' => 'e2', 'subject' => 'Retomando, Ana', 'opened' => true]),
            $this->e(['day' => '2026-09-17', 'contact_id' => 2, 'node_id' => 'r1', 'subject' => 'Combinado, Bruno', 'opened' => true, 'replied' => true]),
            $this->e(['day' => '2026-09-17', 'contact_id' => 2, 'node_id' => 'velho', 'subject' => 'Bloco apagado']),
            $this->e(['day' => '2026-09-17', 'origin' => 'manual', 'sequence_id' => null, 'node_id' => null, 'contact_id' => 99, 'subject' => 'Proposta']),
            $this->e(['day' => '2026-08-01', 'contact_id' => 1]), // fora dos dias da tela: só nos totais
        ];
        $r = EmailReportRules::build($emails, $this->ctx());
        $t = $r['totals'];
        $this->assertSame(8, $t['sent']);
        $this->assertSame(4, $t['first']);
        $this->assertSame(2, $t['followups'], 'e2 + bloco apagado');
        $this->assertSame(1, $t['auto'], 'resposta automática ao lead à parte');
        $this->assertSame(1, $t['manual']);
        $this->assertSame([4, 1, 2, 1], [$t['opened'], $t['clicked'], $t['replied'], $t['bounced']]);
        $this->assertSame(50.0, $t['open_rate']);
        $this->assertSame(1, $t['failed']);
        $this->assertSame(2, $t['invalid'], 'devolvido + recusado no envio');
        $this->assertSame([3, 3, 2], [$t['leads_new'], $t['seq_started'], $t['untracked']]);

        $this->assertSame(['2026-09-17', '2026-09-16'], array_column($r['daily'], 'day'));
        [$d17, $d16] = $r['daily'];
        $this->assertSame([3, 3, 0], [$d16['sent'], $d16['first'], $d16['followups']]);
        $this->assertSame([2, 1, 1], [$d16['opened'], $d16['replied'], $d16['bounced']]);
        $this->assertSame(66.7, $d16['open_rate']);
        $this->assertSame([3, 2], [$d16['leads_new'], $d16['seq_started']]);
        $this->assertSame([4, 0, 2, 1, 1, 1], [$d17['sent'], $d17['first'], $d17['followups'], $d17['auto'], $d17['manual'], $d17['failed']]);

        $steps = array_column($r['steps'], null, 'step');
        $this->assertSame(['1', '2', '0', 'auto', 'manual'], array_map('strval', array_column($r['steps'], 'step')), 'ordem: E-mail 1, 2…, apagado, automáticas, manuais');
        $this->assertSame(4, $steps[1]['sent']);
        $this->assertSame(1, $steps[2]['sent']);
        $this->assertSame('E-mail 2 (1º follow-up)', $steps[2]['label']);
        $this->assertSame('Etapa removida da sequência', $steps[0]['label']);
    }

    public function testQualEmailAgrupaPeloBlocoENaoPeloAssuntoPreenchido(): void
    {
        $emails = [];
        foreach (['Ana', 'Bruno', 'Caio', 'Duda', 'Eva', 'Fabi'] as $i => $n) {
            $emails[] = $this->e(['contact_id' => $i + 1, 'subject' => "Oi {$n}", 'opened' => $i < 3, 'replied' => $i === 0]);
        }
        foreach (['Ana', 'Bruno', 'Caio', 'Duda', 'Eva'] as $i => $n) {
            $emails[] = $this->e(['contact_id' => $i + 1, 'node_id' => 'e2', 'subject' => "Retomando, {$n}", 'opened' => $i < 4, 'replied' => $i < 2]);
        }
        // B do mesmo bloco fica separado
        $emails[] = $this->e(['contact_id' => 9, 'ab_variant' => 'B', 'subject' => 'Oi Zé', 'opened' => true, 'replied' => true]);
        // Resposta automática: muito aberta, mas não disputa destaque
        for ($i = 0; $i < 6; $i++) $emails[] = $this->e(['contact_id' => 20 + $i, 'node_id' => 'r1', 'subject' => 'Combinado', 'opened' => true, 'replied' => true]);

        $r = EmailReportRules::build($emails, $this->ctx());
        $byKey = array_column($r['emails'], null, 'key');
        $this->assertSame(6, $byKey['s4|e1|']['sent'], 'seis assuntos diferentes = um e-mail');
        $this->assertSame('Oi {{primeiro_nome}}', $byKey['s4|e1|']['subject'], 'mostra o assunto do bloco');
        $this->assertSame(1, $byKey['s4|e1|B']['sent']);
        $this->assertSame('auto', $byKey['s4|r1|']['kind']);
        // Destaques: e2 tem 80% de abertura e 40% de resposta (5 envios); B tem 100% mas só 1 envio
        $this->assertSame('s4|e2|', $r['leaders']['most_opened']['key']);
        $this->assertSame('s4|e2|', $r['leaders']['most_replied']['key']);
    }

    public function testDestaqueSemAmostraUsaONumeroAbsoluto(): void
    {
        $rows = [
            ['key' => 'a', 'sent' => 2, 'opened' => 2, 'open_rate' => 100.0],
            ['key' => 'b', 'sent' => 3, 'opened' => 1, 'open_rate' => 33.3],
        ];
        $this->assertSame('a', EmailReportRules::leader($rows, 'open_rate', 'opened')['key']);
        $rows[] = ['key' => 'c', 'sent' => 10, 'opened' => 3, 'open_rate' => 30.0];
        $this->assertSame('c', EmailReportRules::leader($rows, 'open_rate', 'opened')['key'], 'com amostra mínima ganha de quem não tem');
        $this->assertNull(EmailReportRules::leader([['key' => 'z', 'sent' => 50, 'opened' => 0, 'open_rate' => 0.0]], 'open_rate', 'opened'), 'zero não é destaque');
    }

    public function testCampanhas(): void
    {
        $emails = [];
        // Campanha 7: leads 1 e 2, 6 e-mails, 2 respostas do lead 1
        foreach ([1, 1, 1, 2, 2, 2] as $i => $c) $emails[] = $this->e(['contact_id' => $c, 'replied' => $c === 1 && $i < 2, 'opened' => true]);
        // Campanha 8: lead 3, 5 e-mails, 1 resposta
        for ($i = 0; $i < 5; $i++) $emails[] = $this->e(['contact_id' => 3, 'replied' => $i === 0]);
        // Sem campanha
        $emails[] = $this->e(['contact_id' => 50, 'origin' => 'manual', 'sequence_id' => null]);

        $r = EmailReportRules::build($emails, $this->ctx());
        $byId = [];
        foreach ($r['campaigns'] as $c) $byId[(int) $c['campaign_id']] = $c;
        $this->assertSame(['Engenharia 11-50', 6, 2, 2, 1, 1], [$byId[7]['name'], $byId[7]['sent'], $byId[7]['replied'], $byId[7]['leads_emailed'], $byId[7]['leads_replied'], 0 + ($byId[7]['leads_captured'] === 2)]);
        $this->assertSame(33.3, $byId[7]['reply_rate']);
        $this->assertSame(20.0, $byId[8]['reply_rate']);
        $this->assertSame(0, $byId[9]['sent'], 'campanha que só captou leads também aparece');
        $this->assertSame(4, $byId[9]['leads_captured']);
        $this->assertSame('Campanha #9', $byId[9]['name']);
        $this->assertSame(7, $r['campaigns'][0]['campaign_id'], 'melhor taxa de resposta primeiro');
        $this->assertNull(end($r['campaigns'])['campaign_id'], '"Sem campanha" por último');
        $this->assertSame(7, $r['leaders']['best_campaign']['campaign_id']);
    }

    public function testVazio(): void
    {
        $r = EmailReportRules::build([], $this->ctx(['failed' => [], 'leads_new' => [], 'seq_started' => [], 'untracked' => 0, 'campaign_leads' => []]));
        $this->assertSame(0, $r['totals']['sent']);
        $this->assertSame(0.0, $r['totals']['open_rate']);
        $this->assertCount(2, $r['daily'], 'dias sem envio aparecem zerados');
        $this->assertSame([], $r['emails']);
        $this->assertNull($r['leaders']['most_opened']);
        $this->assertNull($r['leaders']['best_campaign']);
    }
}
