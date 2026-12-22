## Context

O MCP concentra as ferramentas em `HelpdeskMcpTools`, com a chave de alteração por token. A aprovação de post está em `MarketingController` (privada, ligada à sessão e a trabalho adiado), e os avisos de off em `PlanningController::unavailabilities`.

## Decisions

- **Aprovar replica o núcleo do controller** (`approveOnce`, histórico, `ZernioPublisher::schedule`, aviso no helpdesk) sem mexer no controller, para não arriscar o fluxo da tela. Diferenças: roda na hora (sem trabalho adiado) e não avisa o responsável por WhatsApp.
- **Reagendar** repete a regra da tela: o responsável só enquanto não aprovado; o administrador também em "aprovado". Post agendado, publicado ou arquivado não é reagendado pelo MCP, porque a data já foi para a Zernio.
- **Permissão de alteração de marketing**: só `super_admin` e `marketing` (`canWrite('marketing')`). Quem é do marketing vê e reagenda só os próprios.
- **Avisos de off** usam `UnavailabilityRules::parse`, `resolveOwner` e `canManage`, as mesmas da tela. Só o super administrador cria para outra pessoa. A ferramenta não avisa ninguém.
- **Instruções**: aprovar agenda na rede social, então pedem confirmação antes.
