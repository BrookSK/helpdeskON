## 1. Base

- [x] 1.1 Migration 187 (`mcp_tokens.can_write`) e `McpToken` (criar com a chave, ligar/desligar, `resolve` devolve `can_write`)
- [x] 1.2 `PlanningCardEditor`: validação, salvamento com histórico e cascata, avisos, comentário e tarefas; `PlanningController` passa a usá-lo
- [x] 1.3 Histórico com origem `claude` e etiqueta "via Claude"

## 2. MCP

- [x] 2.1 Ferramentas `alterar_card`, `comentar_card`, `adicionar_tarefa`, `marcar_tarefa`, só com a chave ligada e para papéis que editam cards
- [x] 2.2 Anotações e instruções do servidor; número da tarefa em `consultar_card`

## 3. Tela e uso

- [x] 3.1 Minha Conta: chave na criação e botão de ligar/desligar por token
- [x] 3.2 Skill `consultar-helpdesk` com as ferramentas de alteração

## 4. Testes

- [x] 4.1 Integração: chave, papéis, escopo de empresa, regras, histórico, avisos e tarefas
- [x] 4.2 E2E: ligar a chave na tela e alterar um card pelo endpoint
- [x] 4.3 Suíte completa sem regressão
