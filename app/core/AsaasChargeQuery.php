<?php

/**
 * Consulta de cobranças do Asaas, somente leitura, usada pelo MCP.
 *
 * Só chama os métodos GET de AsaasApi (listPayments, listCustomers e getCustomer).
 * A chave fica dentro de AsaasApi: não entra no resultado, e o texto de erro do
 * Asaas não é repassado nem registrado, só a explicação do código HTTP.
 *
 * Ou a conta vem completa, ou vem com erro: nunca uma lista cortada com cara de total.
 */
class AsaasChargeQuery
{
    private const PAGE = 100; // máximo do Asaas
    private const MAX_PAGES = 50;

    /** @var callable fn(array $account): AsaasApi */
    private $apiFactory;

    public function __construct(?callable $apiFactory = null)
    {
        $this->apiFactory = $apiFactory ?? fn(array $account) => AsaasApi::fromAccount($account);
    }

    /** Vencidas: as que o próprio Asaas marca como vencidas (status OVERDUE). */
    public function overdue(array $accounts, string $client = ''): array
    {
        return $this->fetch($accounts, ['status' => 'OVERDUE'], $client);
    }

    /** Todas as cobranças com vencimento no período (datas AAAA-MM-DD, inclusive). */
    public function dueBetween(array $accounts, string $from, string $to, string $client = ''): array
    {
        return $this->fetch($accounts, ['dueDate[ge]' => $from, 'dueDate[le]' => $to], $client);
    }

    /**
     * @return array por conta: ['name', 'sandbox', 'error' => ?string, 'rows' => [
     *   ['client', 'value', 'due', 'billing', 'status', 'description'], ...]]
     */
    private function fetch(array $accounts, array $filter, string $client): array
    {
        $out = [];
        foreach (self::uniqueAccounts($accounts) as $acc) {
            $item = ['name' => (string) $acc['name'], 'sandbox' => (int) ($acc['sandbox'] ?? 1) === 1, 'error' => null, 'rows' => []];
            try {
                if (!AsaasRules::isConfigured($acc['asaas_token'] ?? null)) throw new \RuntimeException('sem chave de API configurada');
                $item['rows'] = $this->rows(($this->apiFactory)($acc), $filter, $client);
            } catch (\RuntimeException $e) {
                $item['error'] = $e->getMessage();
            }
            $out[] = $item;
        }
        return $out;
    }

    private function rows($api, array $filter, string $client): array
    {
        $payments = [];
        $this->pages(fn(array $p) => $api->listPayments($p), $filter, function (array $list) use (&$payments) {
            foreach ($list as $p) if (empty($p['deleted'])) $payments[(string) $p['id']] = $p;
            return true;
        });
        $customers = $this->customers($api, array_values(array_unique(array_filter(array_map(fn($p) => (string) ($p['customer'] ?? ''), $payments)))));

        $rows = [];
        foreach ($payments as $p) {
            $id = (string) ($p['customer'] ?? '');
            $c = $customers[$id] ?? null;
            if ($client !== '' && !AsaasChargeRules::matchesClient($c ?? [], $client)) continue;
            $rows[] = [
                'client' => AsaasChargeRules::line($c['name'] ?? '', 120) ?: 'cliente ' . ($id ?: 'não informado'),
                'value' => round((float) ($p['value'] ?? 0), 2),
                'due' => (string) ($p['dueDate'] ?? ''),
                'billing' => (string) ($p['billingType'] ?? ''),
                'status' => (string) ($p['status'] ?? ''),
                'description' => AsaasChargeRules::line($p['description'] ?? '', 200),
            ];
        }
        usort($rows, fn($a, $b) => [$a['due'], $a['client']] <=> [$b['due'], $b['client']]);
        return $rows;
    }

    /** Clientes pelo id. A cobrança só traz o id; o nome vem da lista de clientes. */
    private function customers($api, array $ids): array
    {
        if (!$ids) return [];
        $missing = array_flip($ids);
        $found = [];
        $this->pages(fn(array $p) => $api->listCustomers($p), [], function (array $list) use (&$missing, &$found) {
            foreach ($list as $c) {
                if (!isset($missing[$c['id']])) continue;
                $found[$c['id']] = $c;
                unset($missing[$c['id']]);
            }
            return (bool) $missing; // achou todos: para de paginar
        });
        // Cliente removido não aparece na lista, mas ainda pode ter cobrança.
        foreach (array_keys($missing) as $id) {
            $r = $api->getCustomer((string) $id);
            if (!empty($r['success']) && is_array($r['data'] ?? null)) $found[$id] = $r['data'];
            elseif ((int) ($r['http'] ?? 0) !== 404) throw new \RuntimeException(AsaasChargeRules::failure($r));
        }
        return $found;
    }

    /** Percorre todas as páginas. $each devolve false para parar antes do fim. */
    private function pages(callable $call, array $filter, callable $each): void
    {
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $r = $call($filter + ['limit' => self::PAGE, 'offset' => $page * self::PAGE]);
            if (empty($r['success']) || !is_array($r['data']['data'] ?? null)) throw new \RuntimeException(AsaasChargeRules::failure($r));
            if (!$each($r['data']['data']) || empty($r['data']['hasMore'])) return;
        }
        throw new \RuntimeException('registros demais para uma consulta (mais de ' . self::MAX_PAGES * self::PAGE . ')');
    }

    /** Duas contas com a mesma chave são a mesma conta do Asaas: consulta uma vez, para não somar em dobro. */
    private static function uniqueAccounts(array $accounts): array
    {
        $out = [];
        foreach ($accounts as $i => $acc) {
            $token = trim((string) ($acc['asaas_token'] ?? ''));
            $key = $token === '' ? "sem-{$i}" : hash('sha256', $token);
            if (isset($out[$key])) $out[$key]['name'] .= ' / ' . $acc['name'];
            else $out[$key] = $acc;
        }
        return array_values($out);
    }
}
