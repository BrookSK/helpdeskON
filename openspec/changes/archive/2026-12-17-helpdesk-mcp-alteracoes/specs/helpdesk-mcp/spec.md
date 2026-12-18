## MODIFIED Requirements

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

## ADDED Requirements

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
