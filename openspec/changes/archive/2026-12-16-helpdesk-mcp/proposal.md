## Why

Para desenvolver uma demanda, o Claude Code precisa do card, dos comentários e do que foi combinado em reunião. Hoje isso é copiado à mão. O Fathom já está conectado; falta o que fica só no helpdesk: cards, gravações e transcrições.

## What Changes

- Endpoint MCP somente leitura em `/mcp`, com ferramentas para cards, reuniões, transcrições, busca por menções e histórico por cliente.
- Token pessoal, criado e revogado em "Minha Conta". Cada token vê só o que o usuário vê no helpdesk.
- Registro de cada consulta (quem, ferramenta, parâmetros, quantos resultados), visível em "Minha Conta".
- Skill `consultar-helpdesk` no repositório: orienta o Claude Code a consultar o card e as reuniões antes de programar.

## Capabilities

### New Capabilities
- `helpdesk-mcp`: acesso de leitura do Claude Code aos cards e às reuniões do helpdesk.

### Modified Capabilities

## Impact

- Novos: `McpController`, `McpServer`, `HelpdeskMcpTools`, `McpToken`, migration 186 (`mcp_tokens`, `mcp_access_log`), cartão em Minha Conta.
- Depende de publicar o sistema, aplicar a migration 186 e criar o token.
- Escrita (comentar, mudar status) fica fora desta entrega.
