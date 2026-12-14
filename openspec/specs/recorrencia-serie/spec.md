# recorrencia-serie Specification

## Purpose

TBD - created by archiving change recorrencia-serie-e-reunioes-no-planejamento. Update Purpose after archive.

## Requirements

### Requirement: Kanban mostra uma ocorrência por série
No Kanban do Planejamento, cada série recorrente SHALL aparecer pela ocorrência atual: a primeira (na ordem da série) que não está finalizada. Finalizada SHALL significar concluída, negada ou arquivada. Ocorrências com status diferente de "Aberto" e não finalizadas SHALL aparecer também. Se todas estiverem finalizadas, SHALL aparecer só a última. As demais ocorrências SHALL ficar fora das colunas, dos contadores e do "Carregar mais". O calendário SHALL continuar mostrando todas as ocorrências.

#### Scenario: Boleto mensal
- **WHEN** existe a série "Pagar boleto" de 12 meses, todas em "Aberto"
- **THEN** o Kanban mostra um único card "Pagar boleto", o do primeiro mês

#### Scenario: Mês finalizado
- **WHEN** a ocorrência de janeiro é concluída
- **THEN** o Kanban mostra a ocorrência de fevereiro e não mostra a de janeiro

#### Scenario: Série toda finalizada
- **WHEN** todas as ocorrências estão concluídas
- **THEN** o Kanban mostra só a última, na coluna de concluídas

### Requirement: Kanban da Agenda mostra a próxima reunião da série
No Kanban da Agenda, cada série recorrente SHALL aparecer por uma reunião só: a primeira não finalizada a partir de hoje; se não houver, a última não finalizada; se todas estiverem finalizadas, a última. Finalizada SHALL significar realizada, convertida ou cancelada.

#### Scenario: Reunião semanal
- **WHEN** existe uma série semanal de reuniões agendadas, duas no passado e dez no futuro
- **THEN** o Kanban da Agenda mostra só a primeira reunião a partir de hoje

### Requirement: Selo e histórico da série
O card recorrente do Kanban SHALL mostrar o selo "Recorrente" com o ritmo da série (todo dia, toda semana, a cada 2 semanas, todo mês, a cada N dias/semanas/meses) e quantas ocorrências já foram finalizadas do total. Ao abrir o card do Planejamento, SHALL aparecer a lista das ocorrências da série com data e status, e cada uma SHALL poder ser aberta.

#### Scenario: Ver o que já foi pago
- **WHEN** o usuário abre o card "Pagar boleto" de março
- **THEN** vê janeiro e fevereiro como concluídos, março como atual e os meses seguintes como previstos

### Requirement: Finalizar avança a série
Ao mover a ocorrência atual de uma série para uma coluna de finalizada, o sistema SHALL devolver a próxima ocorrência não finalizada, e a tela SHALL mostrá-la no Kanban sem recarregar a página.

#### Scenario: Arrastar para concluído
- **WHEN** o usuário arrasta "Pagar boleto" de janeiro para "Concluído"
- **THEN** o card de janeiro sai do Kanban e o de fevereiro aparece na coluna dele

### Requirement: Excluir ocorrência, próximas ou série
Ao excluir um card ou uma reunião que faz parte de uma série, o sistema SHALL perguntar o escopo: só esta, esta e as próximas, ou a série inteira. "Esta e as próximas" SHALL excluir a ocorrência e as que vêm depois dela na série. Fora de série, a exclusão SHALL continuar como antes. Ao excluir reuniões, a opção de remover o evento do Google SHALL valer para cada reunião excluída.

#### Scenario: Excluir a série inteira
- **WHEN** o usuário exclui "Pagar boleto" de março escolhendo "Toda a série"
- **THEN** todas as ocorrências da série são excluídas, inclusive as já concluídas

#### Scenario: Excluir daqui para frente
- **WHEN** o usuário exclui a reunião semanal de 10/03 escolhendo "Esta e as próximas"
- **THEN** as reuniões de 10/03 em diante são excluídas e as anteriores continuam
