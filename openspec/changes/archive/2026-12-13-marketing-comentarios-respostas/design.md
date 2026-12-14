## Context

Endpoints da Zernio (documentação v1, `https://zernio.com/api/v1`):
- `GET /inbox/comments?profileId=` lista posts com comentários.
- `GET /inbox/comments/{postId}?accountId=` traz os comentários com respostas, `from`, `canReply` e `canHide`.
- `POST /inbox/comments/{postId}` com `accountId`, `message` e `commentId` opcional: responde.
- `POST /inbox/comments/{postId}/{commentId}/hide`: oculta.
- `POST /inbox/comments/{postId}/{commentId}/private-reply`: DM ao autor (Instagram/Facebook, uma por comentário, em até 7 dias).
- `GET /analytics` traz posts com métricas.
- Webhooks: `comment.received`, assinatura HMAC-SHA256 em `X-Zernio-Signature`, resposta em até 5 s, até 7 tentativas.

Listas podem atrasar até 10 minutos. Respostas a comentários não são cobradas. DMs: 10 mil por mês grátis.

## Decisions

- **Regras no nosso sistema, não nas automações da Zernio.** A Zernio tem "comments-to-DM", mas regras próprias deixam tudo na mesma tela, com histórico e permissões nossas, e funcionam igual em todas as redes.
- **Cache local dos comentários (`social_comments`).** Unicidade por (conta, id do comentário na rede) garante "uma resposta automática por comentário" entre webhook e cron, e guarda quem respondeu.
- **Webhook responde rápido e processa depois.** Grava o evento e devolve 200; as regras rodam logo em seguida ou no cron, para não passar dos 5 s.
- **Regra pura (`SocialCommentRules`).** Normaliza texto (minúsculas, sem acento), casa palavra inteira ou frase, ignora comentário da própria conta e escolhe a primeira regra ativa pela ordem.

## Risks / Trade-offs

- Os nomes exatos dos campos do comentário (autor, texto, data) não estão confirmados na documentação: conferir com uma chamada real antes de codar.
- Resposta automática exagerada pode parecer robótica ou cair em limite da rede. Mitigação: uma por comentário e limite por hora por conta.
