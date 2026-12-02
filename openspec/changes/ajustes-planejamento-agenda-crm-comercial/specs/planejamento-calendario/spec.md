## ADDED Requirements

### Requirement: Visão Dia e Semana posicionam cada item pelo horário
O calendário do Planejamento SHALL desenhar, nas visões Dia e Semana, cada item com horário na posição do seu horário, com altura proporcional à duração. Itens sobrepostos MUST ficar lado a lado. Cards com data sem horário (00:00), barras de vários dias e prazos sem horário MUST ficar numa faixa "dia todo" no topo. Na data de hoje a grade SHALL mostrar a linha da hora atual e abrir rolada para perto dela (ou 08:00 em outros dias).

#### Scenario: Card com início e fim no mesmo dia
- **WHEN** um card tem início 09:00 e fim 11:00 no mesmo dia
- **THEN** a visão Dia mostra um bloco de 09:00 a 11:00 naquele dia

#### Scenario: Prazo com horário
- **WHEN** um card tem prazo às 18:00
- **THEN** a visão Dia mostra um marcador "Prazo" às 18:00

#### Scenario: Card sem horário
- **WHEN** um card tem data 00:00
- **THEN** ele aparece na faixa "dia todo" e não some da visão

#### Scenario: Itens que se sobrepõem
- **WHEN** duas reuniões se sobrepõem no mesmo horário
- **THEN** elas aparecem lado a lado, cada uma legível

#### Scenario: Clique em horário vazio
- **WHEN** o usuário clica num horário vazio da grade
- **THEN** o formulário de novo card abre com o prazo naquele dia e horário (arredondado para 30 minutos)

### Requirement: Reuniões da Agenda aparecem no Planejamento
O Planejamento SHALL mostrar as reuniões da Agenda, não canceladas, em que o usuário é responsável ou participante, no calendário (Mês, Semana e Dia, no horário da reunião, com 60 minutos de duração) e na faixa "Suas próximas reuniões" (hoje e próximos 7 dias). O super_admin com o filtro "Responsável" SHALL ver as reuniões das pessoas escolhidas; os demais papéis MUST ver só as próprias.

#### Scenario: Reunião com participante
- **WHEN** o usuário A cria uma reunião de amanhã às 14:00 com o participante B
- **THEN** A e B veem a reunião amanhã às 14:00 no calendário Dia e em "Suas próximas reuniões"

#### Scenario: Reunião cancelada ou de outras pessoas
- **WHEN** uma reunião está cancelada ou o usuário não é responsável nem participante
- **THEN** ela não aparece para esse usuário

### Requirement: Navegação por dia
Clicar no número do dia no calendário mensal ou no cabeçalho de um dia na visão Semana SHALL abrir a visão Dia daquela data. Avançar ou voltar um mês a partir do dia 31 MUST cair no último dia do mês de destino, sem pular um mês.

#### Scenario: Navegar a partir do dia 31
- **WHEN** o calendário mensal está em 31/01 e o usuário avança um mês
- **THEN** o calendário mostra fevereiro
