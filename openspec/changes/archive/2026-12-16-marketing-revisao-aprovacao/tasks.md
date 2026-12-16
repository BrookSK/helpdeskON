## 1. Resposta rápida

- [x] 1.1 `respondAndContinue` no `Controller` base e `defer` no `MarketingController`
- [x] 1.2 Aprovação atômica, envio à Zernio depois da resposta e cancelamento se o item mudou
- [x] 1.3 Reenvio de itens aprovados que não chegaram à Zernio

## 2. Avisos

- [x] 2.1 Regras puras (`MarketingApprovalRules`) e serviço `MarketingApprovalNotifier`
- [x] 2.2 WhatsApp aos administradores no envio, agrupado na tela de criação
- [x] 2.3 Lembrete periódico
- [x] 2.4 Tela "Avisos de aprovação" com teste de envio
- [x] 2.5 Login volta ao endereço pedido

## 3. Tela de revisão

- [x] 3.1 `marketing-preview.js` compartilhado
- [x] 3.2 `marketing/review/{id}` com edição, anexos, histórico e decisão
- [x] 3.3 Calendário, listas, painel e relatório abrem a revisão

## 4. Testes

- [x] 4.1 Unitários e de integração
- [x] 4.2 E2E da revisão e da criação
