<?php

use PHPUnit\Framework\TestCase;

/**
 * Meus Leads: leitura/validação dos filtros, paginação e das ações em massa.
 */
class LeadListRulesTest extends TestCase
{
    public function testSemParametrosNaoFiltraNada(): void
    {
        $f = LeadListRules::parse([]);
        $this->assertSame('', $f['search']);
        foreach (['temperature', 'source', 'channel', 'sequence', 'seq_status', 'wa', 'column', 'label', 'owner'] as $k) {
            $this->assertSame('', $f[$k], $k);
        }
        $this->assertSame(1, $f['page']);
        $this->assertFalse(LeadListRules::hasAny($f));
    }

    public function testLeOsFiltrosValidosEIgnoraOsInvalidos(): void
    {
        $f = LeadListRules::parse([
            'q' => '  Maria ', 'temperature' => 'quente', 'source' => 'apollo', 'channel' => 'email_only',
            'sequence' => '12', 'seq_status' => 'active', 'wa' => 'not_sent', 'column' => '7', 'label' => 'none', 'owner' => 'none', 'page' => '3',
        ]);
        $this->assertSame('Maria', $f['search']);
        $this->assertSame('quente', $f['temperature']);
        $this->assertSame('email_only', $f['channel']);
        $this->assertSame('12', $f['sequence']);
        $this->assertSame('active', $f['seq_status']);
        $this->assertSame('not_sent', $f['wa']);
        $this->assertSame('7', $f['column']);
        $this->assertSame('none', $f['label']);
        $this->assertSame('none', $f['owner']);
        $this->assertSame(3, $f['page']);
        $this->assertTrue(LeadListRules::hasAny($f));

        $bad = LeadListRules::parse([
            'temperature' => 'fervendo', 'source' => 'x; DROP TABLE', 'channel' => 'telepatia', 'sequence' => '1 OR 1=1',
            'seq_status' => 'quase', 'wa' => '??', 'column' => '-3', 'label' => 'abc', 'owner' => '0', 'page' => '-9',
        ]);
        foreach (['temperature', 'source', 'channel', 'sequence', 'seq_status', 'wa', 'column', 'label', 'owner'] as $k) {
            $this->assertSame('', $bad[$k], "$k inválido deve virar sem filtro");
        }
        $this->assertSame(1, $bad['page']);
    }

    public function testSequenciaAceitaPalavrasEspeciais(): void
    {
        $this->assertSame('any', LeadListRules::parse(['sequence' => 'any'])['sequence']);
        $this->assertSame('none', LeadListRules::parse(['sequence' => 'none'])['sequence']);
        $this->assertSame('', LeadListRules::parse(['column' => 'any'])['column'], 'coluna não tem "any"');
    }

    public function testAbaDaLista(): void
    {
        $this->assertSame('active', LeadListRules::view([]));
        $this->assertSame('active', LeadListRules::view(['archived' => '0', 'unsubscribed' => '']));
        $this->assertSame('unsubscribed', LeadListRules::view(['unsubscribed' => '1']));
        $this->assertSame('archived', LeadListRules::view(['archived' => '1']));
        $this->assertSame('archived', LeadListRules::view(['archived' => '1', 'unsubscribed' => '1']), 'arquivados vence');
        $this->assertArrayNotHasKey('unsubscribed', LeadListRules::toQuery(LeadListRules::parse(['unsubscribed' => '1'])), 'a aba não é filtro');
    }

    public function testFiltroPorMotivoDeSaidaDaSequencia(): void
    {
        $this->assertSame('', LeadListRules::parse([])['stop']);
        $this->assertSame('bounce', LeadListRules::parse(['stop' => 'bounce'])['stop']);
        $this->assertSame('unsubscribed', LeadListRules::parse(['stop' => 'unsubscribed'])['stop']);
        $this->assertSame('', LeadListRules::parse(['stop' => "bounce' OR 1=1"])['stop'], 'motivo desconhecido vira sem filtro');
        $f = LeadListRules::parse(['sequence' => '9', 'stop' => 'bounce']);
        $this->assertTrue(LeadListRules::hasAny($f));
        $this->assertSame(['sequence' => '9', 'stop' => 'bounce'], LeadListRules::toQuery($f), 'paginar/ação em massa mantém o motivo');
        // Os motivos com link no "Acompanhar estado" existem no filtro
        foreach (['bounce', 'unsubscribed', 'completed', 'replied', 'email_failed'] as $k) {
            $this->assertArrayHasKey($k, LeadListRules::STOP_REASONS);
        }
    }

    public function testBuscaAceitaQouSearch(): void
    {
        $this->assertSame('ana', LeadListRules::parse(['q' => 'ana'])['search']);
        $this->assertSame('bia', LeadListRules::parse(['search' => 'bia'])['search']);
    }

    public function testConsultaDeUrlSoTemOQueFoiPreenchido(): void
    {
        $f = LeadListRules::parse(['q' => 'x', 'channel' => 'phone', 'sequence' => '5', 'page' => '2']);
        $this->assertSame(['q' => 'x', 'channel' => 'phone', 'sequence' => '5'], LeadListRules::toQuery($f));
        $this->assertSame(['q' => 'x', 'channel' => 'phone', 'sequence' => '5', 'page' => 2], LeadListRules::toQuery($f, true));
        $this->assertSame([], LeadListRules::toQuery(LeadListRules::parse([])));
    }

    public function testPaginacao(): void
    {
        $p = LeadListRules::paginate(0, 1, 200);
        $this->assertSame(['pages' => 1, 'page' => 1, 'offset' => 0, 'limit' => 200, 'from' => 0, 'to' => 0], $p);
        $p = LeadListRules::paginate(116, 1, 200);
        $this->assertSame(1, $p['pages']);
        $this->assertSame([1, 116], [$p['from'], $p['to']]);
        $p = LeadListRules::paginate(450, 3, 200);
        $this->assertSame(3, $p['pages']);
        $this->assertSame(400, $p['offset']);
        $this->assertSame([401, 450], [$p['from'], $p['to']]);
        $p = LeadListRules::paginate(450, 99, 200);
        $this->assertSame(3, $p['page'], 'página além do fim volta para a última');
        $p = LeadListRules::paginate(450, 0, 200);
        $this->assertSame(1, $p['page']);
    }

    public function testCanaisCobremAsCombinacoesPedidas(): void
    {
        foreach (['phone', 'no_phone', 'both', 'email_only', 'phone_only', 'none'] as $k) {
            $this->assertArrayHasKey($k, LeadListRules::CHANNELS);
        }
    }

    public function testAcaoEmMassaValidacao(): void
    {
        $this->assertFalse(LeadListRules::validateBulk('apagar_tudo', [])['ok']);
        $this->assertFalse(LeadListRules::validateBulk('move_stage', [])['ok']);
        $this->assertFalse(LeadListRules::validateBulk('move_stage', ['column_id' => 'x'])['ok']);
        $this->assertTrue(LeadListRules::validateBulk('move_stage', ['column_id' => '4'])['ok']);

        $this->assertFalse(LeadListRules::validateBulk('add_label', [])['ok']);
        $this->assertTrue(LeadListRules::validateBulk('add_label', ['label_id' => '2'])['ok']);
        $this->assertTrue(LeadListRules::validateBulk('add_label', ['label_name' => 'prospecção whatsapp'])['ok'], 'etiqueta nova pelo nome');
        $this->assertFalse(LeadListRules::validateBulk('add_label', ['label_name' => str_repeat('a', 81)])['ok']);
        $this->assertFalse(LeadListRules::validateBulk('remove_label', ['label_name' => 'nova'])['ok'], 'remover exige etiqueta existente');
        $this->assertTrue(LeadListRules::validateBulk('remove_label', ['label_id' => '9'])['ok']);
    }

    public function testNovasAcoesEmMassaTemperaturaSequenciaExcluir(): void
    {
        // Temperatura
        $this->assertFalse(LeadListRules::validateBulk('set_temperature', [])['ok']);
        $this->assertFalse(LeadListRules::validateBulk('set_temperature', ['temperature' => 'fervendo'])['ok']);
        foreach (['frio', 'morno', 'quente', 'auto'] as $t) {
            $this->assertTrue(LeadListRules::validateBulk('set_temperature', ['temperature' => $t])['ok'], $t);
        }
        // Trocar sequência
        $this->assertFalse(LeadListRules::validateBulk('move_sequence', [])['ok']);
        $this->assertFalse(LeadListRules::validateBulk('move_sequence', ['sequence_id' => '0'])['ok']);
        $this->assertTrue(LeadListRules::validateBulk('move_sequence', ['sequence_id' => '12'])['ok']);
        // Excluir: só com a palavra de confirmação
        $this->assertFalse(LeadListRules::validateBulk('delete', [])['ok']);
        $this->assertFalse(LeadListRules::validateBulk('delete', ['confirm' => 'excluir'])['ok'], 'tem que ser exatamente EXCLUIR');
        $this->assertTrue(LeadListRules::validateBulk('delete', ['confirm' => ' EXCLUIR '])['ok']);
    }

    public function testAlvoDaAcaoEmMassa(): void
    {
        $this->assertSame(['mode' => 'ids', 'ids' => [3, 5]], LeadListRules::bulkTarget(['ids' => ['3', '5', '3', 'x', '-1', '0']]));
        $this->assertSame(['mode' => 'ids', 'ids' => [7, 8]], LeadListRules::bulkTarget(['ids' => '7, 8']));
        $this->assertSame(['mode' => 'ids', 'ids' => []], LeadListRules::bulkTarget([]));
        $this->assertSame(['mode' => 'filter', 'ids' => []], LeadListRules::bulkTarget(['all_filtered' => '1', 'ids' => ['1']]));
        $many = array_map('strval', range(1, LeadListRules::BULK_MAX + 50));
        $this->assertCount(LeadListRules::BULK_MAX, LeadListRules::bulkTarget(['ids' => $many])['ids'], 'tem teto');
    }
}
