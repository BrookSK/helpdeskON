## Why

O MCP do helpdesk só consulta. A pessoa quer deixar o Claude (pelo Claude Code ou por outro cliente, como o WhatsApp) mexer nos cards — status, datas, responsáveis, comentários e tarefas — aprovando cada ação no próprio cliente, e poder ligar ou desligar essa permissão sem depender de outro token.

## What Changes

- Cada token do MCP ganha a chave "Permitir alterações", desligada por padrão. Ela é escolhida ao criar o token e pode ser ligada ou desligada depois em Minha Conta.
- Com a chave ligada, o MCP oferece ferramentas de alteração: `alterar_card` (título, status, prioridade, responsável, técnico, início, fim e prazo), `comentar_card`, `adicionar_tarefa` e `marcar_tarefa`. Não cria nem exclui cards.
- Só recebe essas ferramentas quem pode editar cards no Planejamento e só nos cards das empresas liberadas.
- A alteração segue as mesmas regras da tela de edição do card: validação dos responsáveis, recálculo dos dependentes, histórico, avisos ao responsável e aos administradores e sincronização com a demanda. A lógica sai do controller para uma classe usada pelos dois.
- O histórico do card mostra "via Claude" nas alterações feitas pelo MCP.
- As ferramentas de alteração vão marcadas como não somente leitura, para o cliente pedir aprovação de cada chamada.
- `consultar_card` passa a mostrar o número de cada tarefa, para que dê para marcá-la.
- Migration 187: coluna `can_write` em `mcp_tokens`. Sem ela, todos os tokens continuam só consultando.

## Capabilities

### New Capabilities

### Modified Capabilities
- `helpdesk-mcp`: o endpoint deixa de ser só leitura quando o token permite; novo requisito de alterações com aprovação e histórico.

## Impact

- `app/models/McpToken.php`, `app/core/HelpdeskMcpTools.php`, `app/core/McpServer.php`, `app/controllers/AccountController.php`, `app/views/account/_mcp.php`.
- Nova `app/core/PlanningCardEditor.php`; `PlanningController::update`, `comment`, `createTask` e `toggleTask` passam a usá-la, sem mudar o comportamento.
- `PlanningCard::logHistory` aceita a origem `claude`; `app/views/planning/index.php` mostra a etiqueta.
- `migrations/187_mcp_token_write.sql` (rodar no phpMyAdmin).
- Skill `consultar-helpdesk` explica as ferramentas de alteração.
