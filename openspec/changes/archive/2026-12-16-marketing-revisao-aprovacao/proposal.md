## Why

Ao clicar num post do calendário ou da fila de aprovações, abre um pop-up sem pré-visualização: quem aprova não vê como o post vai ficar. Depois de aprovar, o pop-up demora para fechar, porque a resposta espera o envio da mídia à Zernio e o WhatsApp ao responsável. E os administradores não recebem WhatsApp quando um post é enviado para aprovação: `MarketingController::submit` só grava a notificação interna.

## What Changes

- Nova tela de revisão (`marketing/review/{id}`), no mesmo formato da "Nova publicação": dados editáveis à esquerda, pré-visualização da rede à direita e as ações (aprovar, solicitar ajustes, rejeitar, salvar, enviar) conforme a permissão. O calendário, as listas, o painel e o relatório abrem essa tela.
- Vindo da fila de aprovações, a decisão leva ao próximo post pendente.
- Aprovar, rejeitar, solicitar ajustes, enviar e criar respondem na hora; o envio à Zernio e os WhatsApp saem depois da resposta.
- WhatsApp aos administradores quando um post é enviado para aprovação, com link para a tela de revisão. Várias publicações enviadas juntas geram uma mensagem só.
- Lembrete diário aos administradores dos posts de hoje e de amanhã que ainda não foram aprovados.
- Tela "Avisos de aprovação" (admin): quem recebe, quem está sem telefone, ligar ou desligar o lembrete e testar o envio.
- O login volta para o endereço que a pessoa tentou abrir (o link do WhatsApp).

## Capabilities

### New Capabilities
- `marketing-aprovacao`: revisão e decisão de posts, avisos aos administradores e lembretes.

### Modified Capabilities
- `marketing-compositor`: itens existentes passam a abrir na tela de revisão, e não no pop-up.

## Impact

- `MarketingController`, `ZernioPublisher`, `CronController`, `LoginController`, `Controller`, views e JS de marketing.
- Sem migration: os lembretes ficam no histórico do item e as preferências em `settings`.
