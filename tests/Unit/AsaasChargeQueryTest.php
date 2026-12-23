<?php
namespace Tests\Unit;

use AsaasChargeQuery;
use AsaasChargeRules;
use PHPUnit\Framework\TestCase;

/** Consulta de cobranças do Asaas (change helpdesk-mcp-cobrancas-asaas), sem rede. */
final class AsaasChargeQueryTest extends TestCase
{
    private function account(string $token = 'chave-secreta', array $over = []): array
    {
        return $over + ['id' => 1, 'name' => 'Parcelas', 'asaas_token' => $token, 'sandbox' => 0, 'active' => 1];
    }

    private function pay(int $n, array $over = []): array
    {
        return $over + ['id' => "pay_{$n}", 'customer' => 'cus_1', 'value' => 10.1, 'dueDate' => '2026-12-01', 'billingType' => 'PIX', 'status' => 'OVERDUE', 'description' => "Parcela {$n}"];
    }

    private function run1(ReadOnlyAsaas $api, string $client = ''): array
    {
        return (new AsaasChargeQuery(fn() => $api))->overdue([$this->account()], $client)[0];
    }

    public function testPercorreTodasAsPaginasEFiltraNoAsaas(): void
    {
        $api = new ReadOnlyAsaas(array_map(fn($n) => $this->pay($n), range(1, 250)), [['id' => 'cus_1', 'name' => 'Ana']]);
        $r = $this->run1($api);
        $this->assertNull($r['error']);
        $this->assertCount(250, $r['rows']);
        $this->assertEqualsWithDelta(2525.0, array_sum(array_column($r['rows'], 'value')), 0.001);
        $this->assertSame([0, 100, 200], array_column($api->paymentCalls, 'offset'));
        $this->assertSame('OVERDUE', $api->paymentCalls[0]['status']);

        (new AsaasChargeQuery(fn() => $api))->dueBetween([$this->account()], '2026-12-01', '2026-12-31');
        $last = end($api->paymentCalls);
        $this->assertSame(['2026-12-01', '2026-12-31'], [$last['dueDate[ge]'], $last['dueDate[le]']]);
        $this->assertArrayNotHasKey('status', $last);
    }

    public function testIgnoraRemovidaEBuscaClienteForaDaLista(): void
    {
        $api = new ReadOnlyAsaas([$this->pay(1), $this->pay(2, ['deleted' => true]), $this->pay(3, ['customer' => 'cus_9'])], [['id' => 'cus_1', 'name' => 'Ana']]);
        $api->single['cus_9'] = ['id' => 'cus_9', 'name' => 'Removido Ltda'];
        $this->assertSame(['Ana', 'Removido Ltda'], array_column($this->run1($api)['rows'], 'client'));
    }

    public function testFalhaNoMeioNaoDevolveListaCortadaNemTextoDoAsaas(): void
    {
        $api = new ReadOnlyAsaas(array_map(fn($n) => $this->pay($n), range(1, 150)), [['id' => 'cus_1', 'name' => 'Ana']]);
        $api->failAtOffset = 100;
        $r = $this->run1($api);
        $this->assertSame([], $r['rows']);
        $this->assertSame('o Asaas recusou a chave de API', $r['error']);
        $this->assertStringNotContainsString('chave-secreta', json_encode($r));
    }

    public function testContaRepetidaNaoSomaEmDobroEContaSemChaveAvisa(): void
    {
        $api = new ReadOnlyAsaas([$this->pay(1)], [['id' => 'cus_1', 'name' => 'Ana']]);
        $r = (new AsaasChargeQuery(fn() => $api))->overdue([$this->account(), $this->account('chave-secreta', ['name' => 'Entradas']), $this->account('', ['name' => 'Vazia'])]);
        $this->assertCount(2, $r);
        $this->assertSame('Parcelas / Entradas', $r[0]['name']);
        $this->assertCount(1, $r[0]['rows']);
        $this->assertSame('sem chave de API configurada', $r[1]['error']);
    }

    public function testFiltroDeCliente(): void
    {
        $c = ['name' => 'Clínica São José Ltda', 'cpfCnpj' => '12345678000190'];
        $this->assertTrue(AsaasChargeRules::matchesClient($c, 'sao jose'));
        $this->assertTrue(AsaasChargeRules::matchesClient($c, 'CLÍNICA'));
        $this->assertTrue(AsaasChargeRules::matchesClient($c, '12.345.678/0001-90'));
        $this->assertFalse(AsaasChargeRules::matchesClient($c, 'clinica maria'));
        $this->assertFalse(AsaasChargeRules::matchesClient($c, '12.345.678/0001-91'));
        $this->assertFalse(AsaasChargeRules::matchesClient([], 'ana'));
    }

    public function testDiasEmAtrasoERotulos(): void
    {
        $this->assertSame(1, AsaasChargeRules::daysLate('2026-12-22', '2026-12-23'));
        $this->assertSame(31, AsaasChargeRules::daysLate('2026-11-22', '2026-12-23'));
        $this->assertSame(0, AsaasChargeRules::daysLate('2026-12-23', '2026-12-23'));
        $this->assertSame(['pendente', 'confirmada', 'recebida', 'vencida'], array_map([AsaasChargeRules::class, 'statusLabel'], ['PENDING', 'CONFIRMED', 'RECEIVED', 'OVERDUE']));
        $this->assertSame('R$ 1.234,50', AsaasChargeRules::money(1234.5));
    }
}

/** Asaas falso só com as leituras: qualquer outro método quebra o teste. */
final class ReadOnlyAsaas
{
    public array $paymentCalls = [];
    public array $single = [];
    public ?int $failAtOffset = null;

    public function __construct(private array $payments, private array $customers) {}

    public function listPayments(array $p): array
    {
        $this->paymentCalls[] = $p;
        if ($this->failAtOffset === $p['offset']) return ['success' => false, 'http' => 401, 'data' => null, 'error' => 'A chave chave-secreta é inválida'];
        return $this->page($this->payments, $p);
    }

    public function listCustomers(array $p): array { return $this->page($this->customers, $p); }

    public function getCustomer(string $id): array
    {
        return isset($this->single[$id]) ? ['success' => true, 'http' => 200, 'data' => $this->single[$id]] : ['success' => false, 'http' => 404, 'data' => null];
    }

    public function __call($name, $args) { throw new \LogicException("A consulta chamou {$name}, que não é leitura."); }

    private function page(array $all, array $p): array
    {
        return ['success' => true, 'http' => 200, 'data' => ['data' => array_slice($all, $p['offset'], $p['limit']), 'hasMore' => count($all) > $p['offset'] + $p['limit']]];
    }
}
