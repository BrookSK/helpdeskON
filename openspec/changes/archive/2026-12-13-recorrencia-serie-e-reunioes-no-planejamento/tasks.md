## 1. Regras

- [x] 1.1 `RecurrenceSeriesRules`: ocorrência atual (card e reunião), `collapse`, escopo de exclusão, ritmo pelo intervalo das datas, resumo (feitas/total)

## 2. Planejamento

- [x] 2.1 `PlanningCard`: recorte da série no Kanban (`collapse_recurrence`), `rec_total`/`rec_done` no Kanban, `getSeries`, `deleteSeries`
- [x] 2.2 `PlanningController`: filtros ligam o recorte; `get` devolve a série; `delete` com escopo; `updateStatus` devolve a próxima ocorrência
- [x] 2.3 Tela: selo no card (desktop, "Carregar mais", celular), série no detalhe do card, próxima ocorrência ao finalizar, pergunta do escopo ao excluir

## 3. Agenda

- [x] 3.1 `AgendaMeeting::getGroupedByStatus` com recorte da série; selo no card da Agenda
- [x] 3.2 `AgendaController::delete` com escopo (e Google por reunião); `_modal.php` pergunta o escopo

## 4. Reuniões no Planejamento

- [x] 4.1 `PlanningController::index` passa os dados do formulário; `planning/index.php` inclui `agenda/_modal.php`
- [x] 4.2 Editar/Excluir no detalhe da reunião do calendário; clique em "Suas próximas reuniões"; recarregar o calendário ao salvar

## 5. Testes

- [x] 5.1 Unit: `RecurrenceSeriesRulesTest`
- [x] 5.2 Integração: recorte no Kanban do Planejamento e da Agenda, exclusão por escopo, próxima ocorrência
- [x] 5.3 E2E: série no Kanban, excluir série, editar reunião pelo Planejamento
- [x] 5.4 Rodar a suíte e reportar
