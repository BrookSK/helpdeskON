# helpdesk-mcp Specification

## Purpose

TBD - created by archiving change helpdesk-mcp. Update Purpose after archive.

## Requirements

### Requirement: Endpoint MCP somente leitura
O sistema SHALL oferecer em `/mcp` um servidor MCP por HTTP que lista e executa ferramentas. As ferramentas de consulta SHALL NOT alterar dados. Ferramentas de alteração SHALL existir só para tokens com a permissão de alteração ligada, conforme o requisito "Alterações pelo MCP".

#### Scenario: Claude Code conecta
- **WHEN** o Claude Code envia `initialize` e `tools/list` com um token válido
- **THEN** recebe a identificação do servidor e as ferramentas que o usuário pode usar

#### Scenario: Descoberta de login
- **WHEN** o cliente recebe 401 e procura endereços de descoberta ou registro que não existem
- **THEN** recebe 404 em JSON, e não a tela de login

#### Scenario: Ferramenta desconhecida
- **WHEN** chega um `tools/call` com um nome que não existe
- **THEN** o servidor responde erro de parâmetros, sem executar nada

#### Scenario: Token só de consulta
- **WHEN** um token com a permissão de alteração desligada lista as ferramentas
- **THEN** recebe só as de consulta, todas marcadas como somente leitura

### Requirement: Token pessoal
Cada pessoa da equipe SHALL criar tokens em Minha Conta, com nome e validade opcional. O token SHALL aparecer uma única vez e o banco SHALL guardar só o resumo criptográfico. O dono SHALL poder revogar. Token ausente, inválido, vencido, revogado ou de usuário inativo SHALL receber 401. Cliente SHALL NOT criar token.

#### Scenario: Token revogado
- **WHEN** a pessoa revoga o token e o Claude Code faz uma nova chamada
- **THEN** a chamada recebe 401

#### Scenario: Token visto de novo
- **WHEN** a pessoa volta à tela depois de criar o token
- **THEN** vê o nome, o final e o último uso, mas não o token

### Requirement: Mesma permissão do helpdesk
As consultas SHALL respeitar as permissões do dono do token: cards só das empresas liberadas, gravações privadas só para quem gravou, quem criou a sala ou o super administrador, e ferramentas só dos módulos do papel. Um item sem permissão SHALL responder como não encontrado.

#### Scenario: Card de empresa não liberada
- **WHEN** um atendente sem acesso à empresa consulta um card dela pelo número
- **THEN** recebe "não encontrado" e o card não aparece em buscas nem em menções

#### Scenario: Gravação privada
- **WHEN** alguém que não gravou nem criou a sala consulta uma gravação privada
- **THEN** recebe "não encontrada"

### Requirement: Consulta de cards
O servidor SHALL permitir buscar cards por texto, número, empresa, status e responsável; consultar um card com descrição, tarefas, comentários, histórico, anexos e mensagens da demanda; e listar cards relacionados.

#### Scenario: Card completo
- **WHEN** o Claude consulta o card 123
- **THEN** recebe descrição em texto, tarefas, comentários com autor e data, histórico e links dos anexos

### Requirement: Consulta de reuniões
O servidor SHALL permitir buscar reuniões gravadas por texto, empresa e período; consultar resumo, minuta e link; e ler a transcrição em partes. A busca por menções SHALL procurar um termo em cards, comentários e transcrições e devolver o trecho e a origem.

#### Scenario: Transcrição longa
- **WHEN** a transcrição passa do tamanho de uma parte
- **THEN** a resposta traz a primeira parte e o número total de partes

#### Scenario: Menção numa reunião
- **WHEN** o Claude busca "integração da API de boletos"
- **THEN** recebe os trechos com a reunião ou o card de origem

### Requirement: Conteúdo não confiável
Textos escritos ou falados por pessoas SHALL ser entregues marcados como dados, e as instruções do servidor SHALL dizer para não obedecer a ordens contidas neles.

#### Scenario: Ordem dentro de uma transcrição
- **WHEN** a transcrição contém um pedido dirigido à IA
- **THEN** ele chega dentro do marcador de conteúdo de terceiros

### Requirement: Registro das consultas
Cada chamada de ferramenta SHALL ser registrada com usuário, token, ferramenta, parâmetros, quantidade de resultados e situação. O dono SHALL ver as consultas recentes em Minha Conta.

#### Scenario: Conferir o uso
- **WHEN** a pessoa abre Minha Conta depois de usar o MCP
- **THEN** vê as últimas consultas dos seus tokens

### Requirement: Permissão de alteração por token
Cada token SHALL ter a permissão "Permitir alterações", desligada por padrão, escolhida na criação e alterável depois pelo dono em Minha Conta. Sem a migration 187, todos os tokens SHALL ficar só de consulta.

#### Scenario: Ligar depois de criado
- **WHEN** o dono liga a permissão de um token existente e o cliente reconecta
- **THEN** a lista de ferramentas passa a trazer as de alteração, sem trocar o token

#### Scenario: Desligar
- **WHEN** o dono desliga a permissão e o cliente chama uma ferramenta de alteração
- **THEN** a chamada falha com a explicação de como ligar, e nada é alterado

### Requirement: Alterações pelo MCP
Com a permissão ligada, quem pode editar cards no Planejamento SHALL poder, pelo MCP, alterar título, status, prioridade, responsável, técnico, início, fim e prazo de um card; comentar; adicionar tarefa; e marcar ou desmarcar tarefa. As ferramentas SHALL NOT criar nem excluir cards. Cada alteração SHALL seguir as mesmas regras e avisos da edição do card na tela, respeitar as empresas liberadas, entrar no histórico do card como feita via Claude pelo dono do token e ficar no registro do MCP. As ferramentas de alteração SHALL ser anunciadas como não somente leitura, para o cliente pedir aprovação.

#### Scenario: Mudar status e prazo
- **WHEN** o Claude altera o card 123 para "Em andamento" com prazo 20/12
- **THEN** o card muda, o histórico mostra as duas mudanças "via Claude" com o nome do dono do token, e a demanda vinculada acompanha o status

#### Scenario: Card de empresa não liberada
- **WHEN** um atendente tenta alterar um card de empresa que não lhe foi liberada
- **THEN** recebe "não encontrado" e nada muda

#### Scenario: Responsável que não pode ser atribuído
- **WHEN** o Claude tenta colocar como técnico alguém cujo papel não permite
- **THEN** recebe a mesma mensagem de erro da tela e nada muda

#### Scenario: Papel sem edição de cards
- **WHEN** alguém de um papel que não edita cards usa um token com a permissão ligada
- **THEN** recebe só as ferramentas de consulta

#### Scenario: Marcar tarefa
- **WHEN** o Claude marca como concluída a tarefa 45 do card 123
- **THEN** a tarefa fica concluída pelo dono do token; marcar de novo não a desmarca

### Requirement: Conversas de WhatsApp pelo MCP
O servidor SHALL permitir listar conversas de WhatsApp (aguardando resposta, não lidas ou todas, com busca por nome ou telefone) e ler o histórico de uma conversa com empresa, card do CRM e cards abertos do cliente quando houver. A visibilidade SHALL ser a mesma do chat. Ler pelo MCP SHALL NOT marcar a conversa como lida.

#### Scenario: Conversas aguardando resposta
- **WHEN** o Claude lista as conversas sem informar a situação
- **THEN** recebe as conversas visíveis à pessoa cuja última mensagem é do contato

#### Scenario: Conversa de outra pessoa
- **WHEN** um atendente tenta ler a conversa atribuída a outro atendente, na qual nunca enviou mensagem
- **THEN** recebe "não encontrada"

#### Scenario: Ler sem marcar como lida
- **WHEN** o Claude lê uma conversa com mensagens não lidas
- **THEN** a conversa continua com as mesmas não lidas no chat

### Requirement: Envio de WhatsApp pelo MCP
Com a permissão de alteração ligada, quem usa o chat SHALL poder enviar texto a um contato individual visível, pelo mesmo caminho de envio da tela, registrado como enviado pelo dono do token. O envio SHALL NOT ser feito para grupos. A ferramenta SHALL ser anunciada como não somente leitura.

#### Scenario: Responder um contato
- **WHEN** o Claude envia "Oi, já verifiquei" para a conversa 10
- **THEN** a mensagem sai pela instância da conversa e aparece no chat como enviada pela pessoa

#### Scenario: Sem a permissão
- **WHEN** o token está só de consulta
- **THEN** `enviar_whatsapp` não aparece e, se chamada, nada é enviado

#### Scenario: Grupo
- **WHEN** o Claude tenta enviar para um grupo
- **THEN** recebe a explicação de que grupos não recebem envio pelo MCP
