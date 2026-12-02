## ADDED Requirements

### Requirement: Repetir ao criar card ou reunião
Os formulários de novo card do Planejamento e de nova reunião da Agenda SHALL oferecer "Repetir" com as opções: não repete, todo dia, toda semana, quinzenal (a cada 2 semanas), todo mês e personalizado (a cada N dias, semanas ou meses). A repetição MUST terminar após uma quantidade de ocorrências (2 a 60, contando a primeira) ou em uma data. A série não pode passar de cerca de 2 anos. O sistema SHALL criar cada ocorrência como registro independente, ligadas por um identificador de série.

#### Scenario: Reunião quinzenal
- **WHEN** o usuário cria uma reunião em 01/12 às 14:00 repetindo quinzenalmente 4 vezes
- **THEN** existem reuniões em 01/12, 15/12, 29/12 e 12/01, todas às 14:00, com os mesmos participantes e clientes

#### Scenario: Card recorrente
- **WHEN** o usuário cria um card com início, fim e prazo repetindo a cada semana 3 vezes
- **THEN** as 3 ocorrências têm as datas deslocadas em 7 dias, mantendo os horários, e a segunda e a terceira começam como "Aberto" e sem predecessor

#### Scenario: Mensal no dia 31
- **WHEN** a repetição mensal começa no dia 31
- **THEN** os meses mais curtos usam o último dia do mês

#### Scenario: Repetir sem data
- **WHEN** o usuário escolhe repetir um card sem início, fim nem prazo, ou uma reunião sem horário
- **THEN** o sistema recusa e pede a data

### Requirement: Convites só da primeira reunião
Ao criar uma série de reuniões, o sistema SHALL enviar os convites (e-mail, WhatsApp e Google Meet) somente para a primeira ocorrência. As demais MUST ser criadas com os mesmos participantes, clientes e link, sem novos convites.

#### Scenario: Série com cliente
- **WHEN** uma série comercial de 4 reuniões é criada
- **THEN** o cliente recebe um convite, não quatro
