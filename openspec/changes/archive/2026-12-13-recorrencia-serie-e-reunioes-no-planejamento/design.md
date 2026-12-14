## Context

A recorrência gera todas as ocorrências na criação (até 60), ligadas por `recurrence_group` em `planning_cards` e `agenda_meetings`. Isso evita cron e permite editar uma ocorrência sem mexer nas outras, mas enche o Kanban.

## Goals / Non-Goals

**Goals:** um card por série no Kanban, histórico da série, exclusão por escopo, reuniões editáveis no Planejamento.

**Non-Goals:** editar a série inteira de uma vez; mudar o modelo de geração (continua gerando todas na criação); recorte no calendário.

## Decisions

- **Manter as ocorrências geradas e só recortar a exibição.** Alternativa: um card único que "rola" a data ao ser concluído. Descartada: mudaria calendário, cronograma em PDF, relatórios e as séries já existentes. Recortando a exibição, as séries já criadas passam a aparecer certas sem migração, e cada mês mantém seu próprio status (o histórico é o próprio conjunto de ocorrências).
- **Ordem da série = id.** As ocorrências são criadas em ordem de data, então o menor id não finalizado é o atual. Evita depender de qual campo de data o card usa (início, prazo ou término).
- **Planejamento: recorte em SQL** dentro de `kanbanFilterWhere`, para contadores, primeiro lote e "Carregar mais" usarem a mesma regra. Subconsultas por `recurrence_group` (já indexado). Só liga com a flag `collapse_recurrence`, ligada pelos filtros do Kanban; cronograma, calendário e atrasados não mudam.
- **Agenda: recorte em PHP** (`RecurrenceSeriesRules::collapse`), porque o Kanban da Agenda já carrega a lista inteira em PHP. Na Agenda a atual é a próxima a partir de hoje: reuniões passadas não marcadas como realizadas não devem esconder as próximas.
- **Ritmo derivado das datas.** A configuração da repetição não é guardada; o texto ("todo mês") sai do intervalo entre as duas primeiras ocorrências.
- **Escopo de exclusão por id**: "esta e as próximas" = mesma série com id ≥ o atual.
- **Formulário de reunião reaproveitado** (`agenda/_modal.php`), como já faz o CRM. `window.onMeetingSaved` recarrega o calendário em vez da página.
- **Pergunta do escopo** em um JS pequeno e compartilhado (`recurrence-scope.js`), que monta o diálogo sob demanda, para Planejamento, Agenda e CRM.

## Risks / Trade-offs

- Se alguém alterar datas a ponto de inverter a ordem da série, o "atual" segue o id, não a data. Raro; aceitável.
- Reuniões passadas não finalizadas de uma série somem do Kanban da Agenda (continuam no calendário e na lista do card do CRM).
