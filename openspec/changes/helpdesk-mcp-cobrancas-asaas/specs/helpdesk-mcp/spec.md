## ADDED Requirements

### Requirement: Cobranças do Asaas pelo MCP
O servidor SHALL permitir ao super administrador listar as cobranças vencidas e as cobranças com vencimento em um período, lidas na hora das contas Asaas ativas do helpdesk, com cliente, valor, vencimento, forma de pagamento, dias em atraso, descrição e total. A consulta por período SHALL trazer o status e aceitar filtro por cliente. O servidor SHALL NOT oferecer ferramenta que crie, edite, exclua ou receba cobrança. A chave da API SHALL NOT aparecer em resposta, erro ou registro.

#### Scenario: Cobranças vencidas
- **WHEN** o super administrador pede as cobranças vencidas
- **THEN** recebe todas as que o Asaas marca como vencidas, com o total geral e o de cada conta

#### Scenario: Período com cliente
- **WHEN** o super administrador pede um período e um cliente
- **THEN** recebe só as cobranças desse cliente com vencimento no período, com o status de cada uma

#### Scenario: Papel sem acesso ao Controle Financeiro
- **WHEN** qualquer outro papel, inclusive desenvolvedor, lista ou chama as ferramentas de cobrança
- **THEN** elas não aparecem e a chamada responde ferramenta desconhecida

#### Scenario: Conta com falha
- **WHEN** o Asaas recusa ou interrompe a consulta de uma das contas
- **THEN** a conta aparece como não consultada e o total é marcado como parcial
