## Why

No Planejamento e na Agenda, a recorrência ("Repetir") está ruim de usar:

1. **O Kanban mostra todas as repetições.** Ao criar "Pagar boleto todo dia 3", o sistema gera até 60 cards de uma vez (um por mês) e todos aparecem na coluna "Aberto". O mesmo acontece com reuniões semanais na Agenda. O usuário quer ver um card só, marcado como recorrente; ao finalizar o do mês, ele fica registrado como feito e o card continua ali para o próximo.
2. **Excluir só apaga a ocorrência aberta.** Não há como excluir a série inteira (ou daqui para frente). Hoje é preciso apagar um por um.
3. **Reuniões no Planejamento são só leitura.** O calendário e a faixa "Suas próximas reuniões" mostram as reuniões da Agenda, mas não dá para editar nem excluir por ali; é preciso ir à Agenda.

## What Changes

- **Kanban mostra uma ocorrência por série.** Em cada série recorrente, o Kanban mostra só a ocorrência atual:
  - Planejamento: a primeira ainda não finalizada (finalizada = concluída, negada ou arquivada). Ocorrências já em andamento (outros status que não "Aberto") também aparecem. Se todas estiverem finalizadas, aparece a última.
  - Agenda: a próxima reunião não finalizada (finalizada = realizada, convertida ou cancelada) a partir de hoje; se não houver, a última não finalizada; se todas estiverem finalizadas, a última.
  - Contadores e "Carregar mais" seguem o mesmo recorte. O calendário continua mostrando todas as ocorrências.
- **Selo "Recorrente"** no card do Kanban, com o ritmo (todo mês, toda semana...) e quantas já foram feitas.
- **Histórico da série no card:** o card do Planejamento mostra a recorrência com todas as ocorrências, a data e o status de cada uma, e abre qualquer uma.
- **Finalizar avança a série:** ao mover a ocorrência atual para uma coluna de finalizada, a próxima ocorrência aparece no lugar, sem recarregar a página.
- **Excluir com escopo:** em card ou reunião recorrente, Excluir pergunta: só esta, esta e as próximas, ou a série inteira. Na Agenda, a remoção do evento do Google vale para todas as reuniões excluídas.
- **Editar e excluir reuniões pelo Planejamento:** o detalhe da reunião no calendário e a faixa "Suas próximas reuniões" abrem o mesmo formulário da Agenda (editar, excluir, reenviar notificações). Vale para quem tem acesso à Agenda.

Sem migração: usa a coluna `recurrence_group` que já existe.

## Capabilities

### New Capabilities
- `recorrencia-serie`: como as séries recorrentes aparecem no Kanban, avançam e são excluídas.
- `reunioes-no-planejamento`: editar e excluir reuniões da Agenda a partir do Planejamento.

### Modified Capabilities

## Impact

- `app/core/RecurrenceSeriesRules.php` (novo): ocorrência atual, escopo de exclusão, texto do ritmo.
- `app/models/PlanningCard.php`: recorte da série no Kanban, dados do selo, série do card.
- `app/models/AgendaMeeting.php`: recorte da série no Kanban da Agenda.
- `app/controllers/PlanningController.php`: `get` devolve a série; `delete` aceita escopo; `updateStatus` devolve a próxima ocorrência; dados do formulário de reunião.
- `app/controllers/AgendaController.php`: `delete` aceita escopo.
- `app/views/planning/index.php`, `_mobile_script.php`, `_upcoming_meetings.php`, `app/views/agenda/_card.php`, `app/views/agenda/_modal.php`.
- `public/assets/js/recurrence-scope.js` (novo): pergunta do escopo de exclusão.
