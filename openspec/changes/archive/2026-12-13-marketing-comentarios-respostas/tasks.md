## 0. Antes de começar

- [x] 0.1 Conferir na documentação da Zernio os campos de comentário, resposta, ocultar, resposta privada e webhook (sem chave real no ambiente local)

## 1. Banco

- [x] 1.1 Migration 185: `social_comments`, `social_comment_rules`, `social_comment_rule_runs`, webhook na conexão

## 2. Backend

- [x] 2.1 `ZernioApi`: comentários, responder, ocultar/mostrar, resposta privada, cadastro de webhook
- [x] 2.2 `SocialCommentRules` (pura) e verificação da assinatura do webhook
- [x] 2.3 `SocialCommentService`: guardar comentários, responder, ocultar, DM, aplicar regras com trava de uma resposta por comentário
- [x] 2.4 Webhook `zernio/webhook` (`comment.received`) e ativação pela tela
- [x] 2.5 Cron de reserva `cron/socialComments`

## 3. Tela

- [x] 3.1 "Comentários e DMs" no menu para quem tem Marketing: posts por conta, comentários em conversa
- [x] 3.2 Responder, ocultar/mostrar e DM
- [x] 3.3 Regras de resposta automática e registro das respostas

## 4. Testes

- [x] 4.1 Unit: `SocialCommentRules`, assinatura do webhook
- [x] 4.2 Integração: webhook + cron não respondem duas vezes; regra com DM; comentário antigo não responde; HTTP simulado
- [x] 4.3 E2E: abrir post, responder comentário, mandar DM e criar regra (HTTP simulado)
- [x] 4.4 Rodar a suíte e reportar
