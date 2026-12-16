## MODIFIED Requirements

### Requirement: Tela de nova publicação
O Marketing SHALL ter uma tela própria para criar publicações, aberta pelo botão "Nova publicação" e pelo "+" do calendário (com a data já preenchida). A tela SHALL reunir título, data e horário, contas, formatos, mídia, legenda e pré-visualização. Itens existentes SHALL abrir na tela de revisão. O pop-up SHALL continuar para criar demandas internas e para o agendamento pelo Buffer.

#### Scenario: Criar a partir do calendário
- **WHEN** o usuário clica no "+" do dia 15 no calendário
- **THEN** abre a tela de nova publicação com a data 15 preenchida

#### Scenario: Abrir um item existente
- **WHEN** o usuário clica num post do calendário, do painel ou de uma lista
- **THEN** abre a tela de revisão daquele post
