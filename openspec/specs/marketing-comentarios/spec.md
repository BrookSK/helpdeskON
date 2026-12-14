# marketing-comentarios Specification

## Purpose

TBD - created by archiving change marketing-comentarios-respostas. Update Purpose after archive.

## Requirements

### Requirement: Posts com comentários
O sistema SHALL ter a tela "Comentários e DMs", acessível a quem tem o módulo Marketing, com os posts com comentários de cada conta Zernio: mídia, legenda, data, link para a rede, curtidas e quantidade de comentários. Os posts SHALL poder ser filtrados por conta.

#### Scenario: Ver posts de uma conta
- **WHEN** o usuário filtra pela conta do Instagram
- **THEN** vê os posts publicados dessa conta, do mais recente ao mais antigo, com curtidas e comentários

### Requirement: Comentários do post
Ao abrir um post, a tela SHALL mostrar os comentários com autor, texto, data e as respostas em conversa, marcando os que já foram respondidos pelo sistema e por quem.

#### Scenario: Abrir um post com comentários
- **WHEN** o usuário abre um post com 12 comentários
- **THEN** vê os 12 comentários com as respostas abaixo de cada um

### Requirement: Responder, ocultar e mandar DM
O usuário SHALL poder responder um comentário publicamente e ocultá-lo quando a rede permitir. No Instagram e no Facebook SHALL poder mandar uma mensagem direta ao autor do comentário (uma por comentário, em até 7 dias). Nas redes sem essa opção, ela MUST NOT aparecer.

#### Scenario: Resposta privada no Instagram
- **WHEN** o usuário manda DM ao autor de um comentário de 2 dias atrás no Instagram
- **THEN** a mensagem é enviada e o comentário fica marcado como "DM enviada"

#### Scenario: Comentário do YouTube
- **WHEN** o usuário abre um comentário do YouTube
- **THEN** vê a opção de responder, mas não a de mandar DM
