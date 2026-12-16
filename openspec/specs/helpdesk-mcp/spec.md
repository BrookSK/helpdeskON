# helpdesk-mcp Specification

## Purpose

TBD - created by archiving change helpdesk-mcp. Update Purpose after archive.

## Requirements

### Requirement: Endpoint MCP somente leitura
O sistema SHALL oferecer em `/mcp` um servidor MCP por HTTP que lista e executa ferramentas de consulta. Nenhuma ferramenta SHALL alterar dados do helpdesk.

#### Scenario: Claude Code conecta
- **WHEN** o Claude Code envia `initialize` e `tools/list` com um token válido
- **THEN** recebe a identificação do servidor e as ferramentas que o usuário pode usar

#### Scenario: Descoberta de login
- **WHEN** o cliente recebe 401 e procura endereços de descoberta ou registro que não existem
- **THEN** recebe 404 em JSON, e não a tela de login

#### Scenario: Ferramenta desconhecida
- **WHEN** chega um `tools/call` com um nome que não existe
- **THEN** o servidor responde erro de parâmetros, sem executar nada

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
