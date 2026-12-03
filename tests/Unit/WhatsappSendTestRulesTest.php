<?php

use PHPUnit\Framework\TestCase;

/**
 * Teste de envio do WhatsApp: validação do formulário, rodízio entre conexões,
 * horário do próximo disparo e texto da mensagem.
 */
class WhatsappSendTestRulesTest extends TestCase
{
    private function form(array $over = []): array
    {
        return $over + [
            'name' => 'Meu teste',
            'phone' => '+55 (51) 99999-1234',
            'message' => 'Oi {numero}',
            'instance_ids' => ['2', '5'],
            'mode' => 'alternate',
            'interval_minutes' => '15',
        ];
    }

    public function testTelefoneFicaSoComDigitos(): void
    {
        $this->assertSame('5551999991234', WhatsappSendTestRules::normalizePhone('+55 (51) 99999-1234'));
        $this->assertSame('', WhatsappSendTestRules::normalizePhone(null));
    }

    public function testTelefoneExigeDe10a15Digitos(): void
    {
        $this->assertTrue(WhatsappSendTestRules::isValidPhone('5551999991234'));
        $this->assertTrue(WhatsappSendTestRules::isValidPhone('1234567890'), '10 digitos vale');
        $this->assertFalse(WhatsappSendTestRules::isValidPhone('555 1234'), 'curto demais');
        $this->assertFalse(WhatsappSendTestRules::isValidPhone('1234567890123456'), '16 digitos');
        $this->assertFalse(WhatsappSendTestRules::isValidPhone(''));
    }

    public function testListaDeConexoesAceitaTextoOuArrayESemRepetir(): void
    {
        $this->assertSame([3, 1, 2], WhatsappSendTestRules::parseInstanceIds('3, 1,2,3'));
        $this->assertSame([4, 7], WhatsappSendTestRules::parseInstanceIds(['4', '7', '4', 'x', '', '0', '-2']));
        $this->assertSame([], WhatsappSendTestRules::parseInstanceIds(null));
        $this->assertSame([], WhatsappSendTestRules::parseInstanceIds(''));
    }

    public function testFormularioValidoNormalizaOsCampos(): void
    {
        $r = WhatsappSendTestRules::validate($this->form(), [2, 5, 9]);
        $this->assertTrue($r['ok'], (string)$r['error']);
        $this->assertSame('Meu teste', $r['data']['name']);
        $this->assertSame('5551999991234', $r['data']['phone']);
        $this->assertSame('2,5', $r['data']['instance_ids']);
        $this->assertSame('alternate', $r['data']['mode']);
        $this->assertSame(15, $r['data']['interval_minutes']);
    }

    public function testCamposEmBrancoUsamPadroes(): void
    {
        $r = WhatsappSendTestRules::validate($this->form(['name' => ' ', 'message' => '', 'interval_minutes' => '']), [2, 5]);
        $this->assertTrue($r['ok']);
        $this->assertSame('Teste de envio', $r['data']['name']);
        $this->assertSame(WhatsappSendTestRules::defaultMessage(), $r['data']['message']);
        $this->assertSame(15, $r['data']['interval_minutes']);
    }

    public function testRejeitaTelefoneInvalido(): void
    {
        $r = WhatsappSendTestRules::validate($this->form(['phone' => '555 1234']), [2, 5]);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('DDI e DDD', $r['error']);
    }

    public function testExigePeloMenosUmaConexaoEQueTodasExistam(): void
    {
        $r = WhatsappSendTestRules::validate($this->form(['instance_ids' => []]), [2, 5]);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('pelo menos uma conexão', $r['error']);

        $r = WhatsappSendTestRules::validate($this->form(['instance_ids' => ['2', '77']]), [2, 5]);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('não existe mais', $r['error']);
    }

    public function testIntervaloDeveFicarEntre1e1440(): void
    {
        foreach (['0', '1441', '-5', '1.5', 'abc'] as $bad) {
            $r = WhatsappSendTestRules::validate($this->form(['interval_minutes' => $bad]), [2, 5]);
            $this->assertFalse($r['ok'], "intervalo {$bad} deveria ser recusado");
        }
        foreach (['1', '10', '1440'] as $good) {
            $r = WhatsappSendTestRules::validate($this->form(['interval_minutes' => $good]), [2, 5]);
            $this->assertTrue($r['ok'], "intervalo {$good} deveria valer");
            $this->assertSame((int)$good, $r['data']['interval_minutes']);
        }
    }

    public function testModoInvalidoEMensagemLongaSaoRecusados(): void
    {
        $this->assertFalse(WhatsappSendTestRules::validate($this->form(['mode' => 'todos']), [2, 5])['ok']);
        $this->assertFalse(WhatsappSendTestRules::validate($this->form(['message' => str_repeat('a', 1001)]), [2, 5])['ok']);
        $this->assertTrue(WhatsappSendTestRules::validate($this->form(['message' => str_repeat('a', 1000), 'mode' => 'all']), [2, 5])['ok']);
        $this->assertFalse(WhatsappSendTestRules::validate($this->form(['name' => str_repeat('n', 121)]), [2, 5])['ok']);
    }

    public function testRodizioAlternaNaOrdemEVoltaAoComeco(): void
    {
        $ids = [2, 5, 9];
        $this->assertSame([2], WhatsappSendTestRules::pickInstances($ids, 'alternate', null), 'primeiro envio: a primeira');
        $this->assertSame([5], WhatsappSendTestRules::pickInstances($ids, 'alternate', 2));
        $this->assertSame([9], WhatsappSendTestRules::pickInstances($ids, 'alternate', 5));
        $this->assertSame([2], WhatsappSendTestRules::pickInstances($ids, 'alternate', 9), 'volta ao começo');
        $this->assertSame([2], WhatsappSendTestRules::pickInstances($ids, 'alternate', 77), 'última removida da lista: recomeça');
    }

    public function testComUmaSoConexaoSempreSaiPorElaEModoTodasUsaTodas(): void
    {
        $this->assertSame([4], WhatsappSendTestRules::pickInstances([4], 'alternate', 4));
        $this->assertSame([4], WhatsappSendTestRules::pickInstances([4], 'alternate', null));
        $this->assertSame([2, 5, 9], WhatsappSendTestRules::pickInstances([2, 5, 9], 'all', 5));
        $this->assertSame([], WhatsappSendTestRules::pickInstances([], 'alternate', null));
    }

    public function testProximoDisparoEhAgoraMaisIntervalo(): void
    {
        $now = new DateTimeImmutable('2026-12-02 16:30:10');
        $this->assertSame('2026-12-02 16:45:10', WhatsappSendTestRules::nextRunAt($now, 15));
        $this->assertSame('2026-12-02 16:40:10', WhatsappSendTestRules::nextRunAt($now, 10));
        $this->assertSame('2026-12-03 16:30:10', WhatsappSendTestRules::nextRunAt($now, 1440));
        $this->assertSame('2026-12-02 16:31:10', WhatsappSendTestRules::nextRunAt($now, 0), 'mínimo 1 minuto');
    }

    public function testVencimento(): void
    {
        $now = new DateTimeImmutable('2026-12-02 16:30:00');
        $this->assertTrue(WhatsappSendTestRules::isDue(null, $now));
        $this->assertTrue(WhatsappSendTestRules::isDue('2026-12-02 16:30:00', $now), 'na hora exata vence');
        $this->assertTrue(WhatsappSendTestRules::isDue('2026-12-02 10:00:00', $now));
        $this->assertFalse(WhatsappSendTestRules::isDue('2026-12-02 16:30:01', $now));
    }

    public function testMensagemTrocaAsVariaveis(): void
    {
        $out = WhatsappSendTestRules::renderMessage('Teste {numero} em {data_hora} por {conexao}. {fica}', [
            'data_hora' => '02/12/2026 16:30:00', 'conexao' => 'Comercial', 'numero' => 3,
        ]);
        $this->assertSame('Teste 3 em 02/12/2026 16:30:00 por Comercial. {fica}', $out);
    }

    public function testRotuloDoIntervalo(): void
    {
        $this->assertSame('a cada 15 min', WhatsappSendTestRules::intervalLabel(15));
        $this->assertSame('a cada 1 h', WhatsappSendTestRules::intervalLabel(60));
        $this->assertSame('a cada 1 h 30 min', WhatsappSendTestRules::intervalLabel(90));
        $this->assertSame('a cada 24 h', WhatsappSendTestRules::intervalLabel(1440));
    }
}
