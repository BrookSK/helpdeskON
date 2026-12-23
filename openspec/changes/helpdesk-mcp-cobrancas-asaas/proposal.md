## Why

Para saber quem está devendo, hoje é preciso abrir o Asaas. A integração do helpdesk já lê as cobranças, mas o MCP não as mostra.

## What Changes

- `listar_cobrancas_vencidas`: cobranças vencidas, com cliente, valor, vencimento, forma de pagamento, dias em atraso e descrição, e o total.
- `listar_cobrancas_periodo`: cobranças por vencimento, com os mesmos campos e o status, e filtro por cliente.
- Somente leitura: não há ferramenta para criar, editar, excluir ou receber cobrança.
- Só para quem abre o Controle Financeiro (super administrador).

## Capabilities

### New Capabilities

### Modified Capabilities
- `helpdesk-mcp`: consulta de cobranças do Asaas.

## Impact

- `app/core/AsaasChargeQuery.php` e `app/core/AsaasChargeRules.php` (novos), `app/core/AsaasApi.php` (duas leituras de clientes), `app/core/HelpdeskMcpTools.php`.
- Sem migration e sem configuração nova: usa as contas ativas de Financeiro > Contas.
