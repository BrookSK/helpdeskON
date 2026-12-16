## Context

O Claude Code fala MCP por HTTP: um POST com JSON-RPC por mensagem, resposta em JSON. Isso cabe no MVC atual, sem processo próprio.

## Decisions

- **JSON-RPC direto em PHP**, sem biblioteca: `initialize`, `ping`, `tools/list` e `tools/call`. GET e DELETE respondem 405 (sem fluxo de eventos nem sessão). Sem estado no servidor.
- **Token por usuário, não a `api_keys`**, que é por empresa e fica legível no banco. O token tem 256 bits, o banco guarda só o SHA-256 e ele aparece uma vez.
- **Header `X-Helpdesk-Token`**, porque o Apache com PHP-FPM costuma descartar `Authorization`. `Authorization: Bearer` também é aceito quando chega.
- **Permissão conferida a cada chamada** com as regras existentes: `Permissions::canAccess`, `PlanningCard::getUserAllowedCompanies` e `VideoRoom::canUserSeeRecording`. Usuário desativado perde o acesso na hora. Cliente não cria token.
- **Conteúdo de terceiros**: descrição, comentários e transcrições vão dentro de marcadores, e as instruções do servidor dizem para tratá-los como dados.
- **Transcrições em partes** de 20 mil caracteres, para não encher o contexto.

## Risks / Trade-offs

- Token copiado para outro computador dá acesso até ser revogado → revogação na tela, validade opcional e último uso visível.
- `buscar_regras_negocio` do plano original não virou ferramenta: identificar regra exige interpretar o texto, o que o Claude faz com `buscar_mencoes` e as minutas.
