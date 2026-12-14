## Why

Depois de publicar, o time não acompanha os posts pelo sistema: comentários e mensagens são respondidos dentro de cada rede. A ideia é ter uma pessoa dedicada a isso, num lugar só, com respostas automáticas para comentários previsíveis (ex.: quem comenta "olá" recebe uma resposta pronta e uma mensagem direta).

A Zernio oferece isso por API: lista de comentários por post, resposta, ocultar, resposta privada por DM (Instagram/Facebook), métricas por post e webhook `comment.received`.

## What Changes

- **Tela "Comentários e DMs"** (menu Marketing): posts com comentários por conta (mídia, legenda, link, curtidas, comentários) e, ao abrir um post, os comentários em conversa.
- **Responder pelo sistema:** responder um comentário, ocultar e mandar mensagem direta ao autor (resposta privada, Instagram e Facebook, uma por comentário, até 7 dias depois). Nas redes sem DM por API (LinkedIn, YouTube) a opção não aparece.
- **Respostas automáticas:** regras para todas as contas ou uma conta: "se o comentário contém [palavras], responder [texto] e/ou mandar DM [texto]". Uma resposta por comentário, registro de tudo o que foi respondido e por qual regra, e liga/desliga por regra.
- **Comentários chegando:** webhook `comment.received` (assinatura HMAC) aplica as regras na hora; o cron consulta os comentários recentes como reserva.
- Acesso: quem tem o módulo Marketing (e o administrador). Sem permissão nova.

Fora do escopo: caixa de mensagens diretas completa (conversas iniciadas pelo seguidor), automações em várias etapas (workflows da Zernio), anúncios.

## Capabilities

### New Capabilities
- `marketing-comentarios`: acompanhamento de posts e comentários, com resposta, ocultar e DM.
- `marketing-respostas-automaticas`: regras de resposta automática a comentários por palavra-chave.

### Modified Capabilities

## Impact

- Migration: `social_comments` (cache local dos comentários e quem respondeu), `social_comment_rules`, `social_comment_rule_runs`, `zernio_connections.webhook_secret`.
- `ZernioApi` (inbox de comentários, resposta, ocultar, resposta privada, analytics por post, webhooks), controller e tela de Acompanhamento, endpoint público do webhook, cron.
- Campos conferidos na documentação da Zernio (API v1 de inbox, suportada até março de 2027). Sem chave real no ambiente local: os testes usam HTTP simulado com os campos documentados.
