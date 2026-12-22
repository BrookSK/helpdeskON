## ADDED Requirements

### Requirement: Posts de marketing pelo MCP
O servidor SHALL permitir listar posts do marketing por status, período de publicação e palavras. Com a permissão de alteração ligada, o super administrador e o marketing SHALL poder reagendar posts e o super administrador SHALL poder aprovar posts aguardando aprovação, com as mesmas regras e o mesmo histórico da tela. Quem é do marketing SHALL ver e reagendar só os próprios posts.

#### Scenario: Reagendar post em produção
- **WHEN** o responsável pede a nova data de um post que ainda não foi aprovado
- **THEN** a data muda e o histórico do post registra a alteração via Claude

#### Scenario: Post já agendado
- **WHEN** o Claude tenta reagendar um post agendado ou publicado
- **THEN** recebe a recusa e nada muda

#### Scenario: Aprovar sem ser administrador
- **WHEN** quem não é super administrador chama `aprovar_post_marketing`
- **THEN** recebe a recusa e o post continua aguardando

#### Scenario: Aprovar post aguardando
- **WHEN** o super administrador aprova um post aguardando aprovação com conta da Zernio
- **THEN** o post fica aprovado, é agendado na rede e o responsável é avisado no helpdesk

### Requirement: Avisos de off pelo MCP
O servidor SHALL permitir listar os avisos de off pendentes (os da pessoa; o super administrador vê todos) e, com a permissão de alteração ligada, criar e remover avisos com as regras da tela. Só o super administrador SHALL criar aviso para outra pessoa, e a criação SHALL NOT enviar aviso a ninguém.

#### Scenario: Criar aviso de off
- **WHEN** o Claude cria um aviso de 22/12 das 06:30 às 11:00
- **THEN** o aviso aparece no Planejamento para o dono do token

#### Scenario: Aviso de outra pessoa
- **WHEN** um atendente tenta criar ou remover o aviso de outra pessoa
- **THEN** recebe a recusa ou "não encontrado" e nada muda
