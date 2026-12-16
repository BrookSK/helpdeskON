# marketing-aprovacao Specification

## Purpose

TBD - created by archiving change marketing-revisao-aprovacao. Update Purpose after archive.

## Requirements

### Requirement: Tela de revisão com pré-visualização
Cada post SHALL ter uma tela de revisão com os dados, os anexos, o histórico e a pré-visualização no estilo da rede, igual à da criação. A pré-visualização SHALL acompanhar as edições. Só quem gerencia o item SHALL poder editar; só o administrador SHALL ver e usar aprovar, solicitar ajustes, rejeitar e devolver para aprovação. Posts aprovados, agendados ou publicados SHALL ficar em leitura.

#### Scenario: Administrador revisa um post aguardando aprovação
- **WHEN** o administrador abre um post aguardando aprovação
- **THEN** vê a pré-visualização e os botões Aprovar, Solicitar ajustes e Rejeitar

#### Scenario: Marketing abre um post de outra pessoa
- **WHEN** alguém do marketing abre um post do qual não é responsável
- **THEN** vê a pré-visualização em leitura, sem botões de edição nem de decisão

#### Scenario: Próximo da fila
- **WHEN** o administrador decide um post aberto pela fila de aprovações e há outro aguardando
- **THEN** a tela abre o próximo post da fila

### Requirement: Decisão sem espera
Aprovar, aprovar em massa, rejeitar, solicitar ajustes, devolver, enviar e criar SHALL responder assim que o novo estado estiver gravado. O envio à Zernio da aprovação e os WhatsApp SHALL acontecer depois da resposta. Em contas sem aprovação, o envio SHALL continuar mostrando na hora o resultado da Zernio. Se a Zernio recusar, o item SHALL ficar como falha com o motivo e quem aprovou SHALL receber uma notificação interna. Um item já aprovado, agendado, publicado ou arquivado SHALL NOT ser aprovado de novo. Se o item deixar de estar aprovado enquanto é enviado, o post criado na Zernio SHALL ser cancelado.

#### Scenario: Aprovar com o WhatsApp lento
- **WHEN** o administrador aprova e o WhatsApp demora a responder
- **THEN** a tela segue na hora e a mensagem sai em segundo plano

#### Scenario: Dois cliques em aprovar
- **WHEN** chegam dois pedidos de aprovação do mesmo item
- **THEN** só o primeiro aprova e publica; o segundo recebe um aviso

#### Scenario: Ajustes pedidos durante o envio
- **WHEN** o administrador solicita ajustes enquanto o post ainda está sendo enviado à Zernio
- **THEN** o post criado na Zernio é cancelado e o item continua em produção

#### Scenario: Envio interrompido
- **WHEN** um item aprovado há mais de 30 minutos, com data futura, não chegou à Zernio
- **THEN** a rotina periódica envia de novo

### Requirement: Aviso aos administradores no envio para aprovação
Quando um post passa a aguardar aprovação, os administradores ativos escolhidos (por padrão, todos) e o aprovador designado SHALL receber WhatsApp com título, conta, data e link da revisão. Quem enviou SHALL NOT receber. Publicações enviadas juntas na tela de criação SHALL gerar uma única mensagem por administrador.

#### Scenario: Marketing envia um post
- **WHEN** o marketing envia um post para aprovação
- **THEN** cada administrador ativo com telefone recebe um WhatsApp com o link do post

#### Scenario: Três formatos de uma vez
- **WHEN** o marketing envia três formatos na mesma tela de criação
- **THEN** cada administrador recebe uma mensagem com os três posts

### Requirement: Lembrete de posts não aprovados
O sistema SHALL lembrar os administradores, por WhatsApp e notificação interna, dos posts que aguardam aprovação com publicação hoje (ainda não vencida) ou amanhã. O lembrete SHALL sair entre 8h e 20h, no máximo uma vez por dia por post, agrupado numa mensagem por administrador, com o link de cada post. Posts enviados para aprovação há menos de 3 horas SHALL NOT entrar.

#### Scenario: Post de amanhã sem aprovação
- **WHEN** são 9h e há um post para amanhã aguardando aprovação desde ontem
- **THEN** os administradores recebem um lembrete com o link, e nenhuma outra execução do dia repete

#### Scenario: Post aprovado
- **WHEN** o post de amanhã já foi aprovado
- **THEN** ele não entra no lembrete

### Requirement: Configuração dos avisos de aprovação
O administrador SHALL ver, no Marketing, quem recebe os avisos de aprovação, quem está sem telefone cadastrado, e SHALL poder escolher quem recebe, ligar ou desligar o lembrete e enviar um teste para si. O teste SHALL mostrar o motivo quando o envio falha.

#### Scenario: Administrador sem telefone
- **WHEN** o administrador abre a configuração e não tem telefone cadastrado
- **THEN** a tela mostra que ele não recebe WhatsApp e onde cadastrar o número

### Requirement: Link abre depois do login
Quem abre um endereço interno sem estar logado SHALL ser levado a ele depois do login. Só endereços do próprio sistema SHALL ser aceitos.

#### Scenario: Link do WhatsApp sem sessão
- **WHEN** o administrador abre o link da revisão sem sessão e faz login
- **THEN** chega na tela de revisão do post
