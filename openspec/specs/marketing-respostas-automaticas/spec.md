# marketing-respostas-automaticas Specification

## Purpose

TBD - created by archiving change marketing-comentarios-respostas. Update Purpose after archive.

## Requirements

### Requirement: Regras de resposta automática
O usuário SHALL poder criar regras para todas as contas ou para uma conta: palavras-chave (contém a palavra ou o comentário é exatamente a palavra), resposta pública e/ou mensagem direta, e liga/desliga. A regra SHALL valer só para comentários feitos depois que ela foi criada (não responde comentários antigos). A comparação SHALL ignorar maiúsculas e acentos. A resposta SHALL aceitar o nome do autor (`{nome}`).

#### Scenario: Comentou "olá"
- **WHEN** existe a regra "olá → responder 'Oi, {nome}! Te mandei uma mensagem.' e DM 'Segue o link…'" e alguém comenta "Olá!" num post do Instagram
- **THEN** o comentário recebe a resposta pública com o nome do autor e o autor recebe a DM

### Requirement: Uma resposta automática por comentário
Cada comentário SHALL receber no máximo uma resposta automática, mesmo que o comentário chegue pelo webhook e pela consulta do cron, ou que várias regras combinem (vale a primeira, pela ordem). Comentários da própria conta MUST NOT disparar regras. Toda resposta automática SHALL ficar registrada com a regra, o comentário e o resultado.

#### Scenario: Comentário recebido duas vezes
- **WHEN** o mesmo comentário chega pelo webhook e depois pela consulta do cron
- **THEN** só uma resposta é enviada

### Requirement: Comentários chegam pelo webhook
O sistema SHALL receber o evento `comment.received` da Zernio, conferir a assinatura `X-Zernio-Signature` (HMAC-SHA256 do corpo com o segredo da conexão), responder em até 5 segundos e aplicar as regras. Evento com assinatura inválida MUST ser recusado. O cron SHALL consultar os comentários recentes como reserva.

#### Scenario: Assinatura inválida
- **WHEN** chega um evento com assinatura que não confere
- **THEN** o sistema responde 401 e não processa o evento

#### Scenario: Comentário antigo
- **WHEN** uma regra "olá" é criada hoje e a consulta encontra um "olá" de ontem
- **THEN** o comentário antigo não recebe resposta automática
