## Why

O Claude já consulta e altera cards, mas não faz pelo MCP o que a tela do helpdesk faz em Marketing e nos avisos de off. Para não depender do navegador, essas ações passam a existir como ferramentas.

## What Changes

- Marketing: `listar_posts_marketing` (consulta), `reagendar_post_marketing` e `aprovar_post_marketing` (alteração, só com "Permitir alterações" no token).
- Planejamento: `listar_avisos_off` (consulta), `criar_aviso_off` e `remover_aviso_off` (alteração).
- Alteração de marketing só para super administrador e marketing; aprovar só para super administrador.
- As ferramentas seguem as regras que a tela já usa (`MarketingRules`, `MarketingItem::approveOnce`, `ZernioPublisher`, `UnavailabilityRules`).

## Capabilities

### New Capabilities

### Modified Capabilities
- `helpdesk-mcp`: posts de marketing e avisos de off no MCP.

## Impact

- `app/core/HelpdeskMcpTools.php`.
- Sem migration.
