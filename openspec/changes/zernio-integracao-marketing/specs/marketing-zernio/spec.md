## ADDED Requirements

### Requirement: Múltiplas contas Zernio
O sistema SHALL permitir cadastrar várias contas Zernio, cada uma com sua API key armazenada criptografada, e importar as contas sociais de cada uma.

#### Scenario: Adicionar conta com chave válida
- **WHEN** o super admin informa nome e API key válidos
- **THEN** a conta é salva com a chave criptografada e suas contas sociais são importadas

#### Scenario: Chave inválida
- **WHEN** a Zernio recusa a chave
- **THEN** a conta não é salva e o erro é exibido

### Requirement: Aprovação por conta social
O sistema SHALL permitir definir, por conta social, se as publicações exigem aprovação.

#### Scenario: Conta que exige aprovação
- **WHEN** um usuário envia uma publicação de conta com aprovação
- **THEN** o item vai para "aguardando aprovação" e os admins são notificados

#### Scenario: Conta dispensada de aprovação
- **WHEN** um usuário envia uma publicação de conta sem aprovação
- **THEN** o item é aprovado automaticamente (tipo "dispensada") e agendado na Zernio

### Requirement: Formulário simplificado
O formulário de publicação SHALL pedir título, data/horário, conta, tipo (post, carrossel, vídeo), legenda e anexos, definindo o responsável pelo usuário logado.

#### Scenario: Mídia incompatível com o tipo
- **WHEN** o usuário envia um carrossel com menos de 2 mídias, ou um vídeo com imagem
- **THEN** o envio é recusado com mensagem do que falta

### Requirement: Agendamento na Zernio
Ao ser aprovado, um item com conta Zernio SHALL ser enviado à Zernio (mídia + post agendado) e passar a "agendado".

#### Scenario: Falha na Zernio
- **WHEN** a Zernio recusa o post
- **THEN** o item vai para "falhou" com o motivo e pode ser reenviado

#### Scenario: Publicação concluída
- **WHEN** a consulta de status retorna "published"
- **THEN** o item vira "publicado" com o link do post

#### Scenario: Devolver item agendado
- **WHEN** um admin pede ajuste, rejeita, devolve à aprovação ou exclui um item agendado
- **THEN** o post é cancelado na Zernio antes da mudança; se o cancelamento falhar a ação é recusada

### Requirement: Ações em massa
O super admin SHALL poder aprovar em massa itens aguardando aprovação e arquivar em massa itens ainda não aprovados.

#### Scenario: Aprovar em massa
- **WHEN** o admin aprova vários itens selecionados
- **THEN** cada item aguardando é aprovado com tipo "massa" e agendado; os demais são ignorados

#### Scenario: Arquivar item já aprovado
- **WHEN** a seleção inclui item aprovado, agendado ou publicado
- **THEN** o item é ignorado

### Requirement: Painel e relatório
O Marketing SHALL ter um painel kanban por situação e um relatório de aprovações com exportação CSV.

#### Scenario: Relatório por período e conta
- **WHEN** o admin filtra por período e conta
- **THEN** vê aprovados (manual/massa), dispensados, rejeitados, precisam de ajuste e pendentes, com quem aprovou

### Requirement: Métricas das contas Zernio
Métricas Sociais SHALL exibir seguidores e métricas dos últimos 30 dias, comparadas ao período anterior, das contas Zernio.

#### Scenario: Atualizar métricas
- **WHEN** o usuário clica em atualizar ou o cron roda
- **THEN** as métricas de cada conta ativa são gravadas com a data da atualização
