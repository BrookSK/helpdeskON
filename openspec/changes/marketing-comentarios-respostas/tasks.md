## 0. Antes de começar

- [ ] 0.1 Com uma API key real: conferir os campos de comentário, de post do analytics e o formato da v2

## 1. Banco

- [ ] 1.1 Migration: `social_comments`, `social_comment_rules`, `social_comment_rule_runs`, segredo do webhook na conexão

## 2. Backend

- [ ] 2.1 `ZernioApi`: comentários, responder, ocultar, resposta privada, analytics por post, cadastro de webhook
- [ ] 2.2 `CommentRuleMatcher` (pura)
- [ ] 2.3 Serviço de comentários: sincronizar, responder, aplicar regras com trava de uma resposta por comentário
- [ ] 2.4 Webhook `comment.received` com verificação de assinatura
- [ ] 2.5 Cron de reserva

## 3. Tela

- [ ] 3.1 Acompanhamento: lista de posts com métricas e filtro por conta
- [ ] 3.2 Post aberto: comentários, responder, ocultar, DM
- [ ] 3.3 Regras de resposta automática e registro das respostas

## 4. Testes

- [ ] 4.1 Unit: `CommentRuleMatcher`, assinatura do webhook
- [ ] 4.2 Integração: webhook + cron não respondem duas vezes; regra com DM; HTTP simulado
- [ ] 4.3 E2E: responder comentário e criar regra
