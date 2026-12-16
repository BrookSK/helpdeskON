## Context

`approve` chamava, antes de responder, `ZernioPublisher::schedule` (upload de até 120 s por arquivo) e `WhatsappNotifier::sendToPhone` (até 30 s por chamada), com a sessão travada.

## Decisions

- **Adiar dentro do controller.** `MarketingController::defer(callable)` guarda o trabalho lento; o `json()` do controller responde, libera a sessão e executa o que foi guardado. `respondAndContinue` sai do `PlanningController` para o `Controller` base. Alternativa: fila em tabela com cron — mais peças e mais demora para publicar.
- **Trabalho perdido.** Se o processo morrer no meio, o item fica `aprovado` sem `zernio_post_id`. A rotina periódica reenvia depois de 30 minutos.
- **Aprovação atômica.** `UPDATE ... WHERE status NOT IN (aprovado, agendado, publicado, arquivado)`; se não alterou linha, responde 409.
- **Pré-visualização compartilhada.** Os desenhos das redes saem do `marketing-compose.js` para `marketing-preview.js`, usado pelas duas telas. Na revisão a mídia já está recortada e aparece como será enviada.
- **Lembrete sem migration.** O envio é registrado no histórico do item com a ação `reminded`, que também serve de trava diária. Roda em `cron/marketingApprovals` e de carona em `cron/runSequences` e `cron/cardDueReminders`, para não exigir cron novo no servidor; uma trava evita execuções simultâneas.
- **Destinatários.** `settings.marketing_approval_recipients` com ids; vazio ou só com ids inválidos = todos os administradores ativos.

## Risks / Trade-offs

- A falha da Zernio não aparece mais na resposta da aprovação → o item vai para "Falhas" e quem aprovou é notificado.
