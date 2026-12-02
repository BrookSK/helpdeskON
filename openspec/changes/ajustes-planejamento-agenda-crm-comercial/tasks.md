## 1. Migration e regras puras

- [x] 1.1 Criar `177_google_user_calendar_and_recurrence.sql` (idempotente)
- [x] 1.2 `RecurrenceRules`, `PlanningMeetingRules`, `PlanningTriageRules`, `CommercialDashboardRules`, `LeadContactSync::normalize`, `GoogleUserCalendar` (partes sem rede)

## 2. Planejamento e Agenda

- [x] 2.1 Reescrever a grade de horas das visões Dia/Semana
- [x] 2.2 Reuniões da Agenda no calendário e em "Suas próximas reuniões"
- [x] 2.3 Corrigir a navegação de mês a partir do dia 31
- [x] 2.4 "Repetir" ao criar card (Planejamento) e reunião (Agenda)

## 3. Google Agenda por usuário

- [x] 3.1 `GoogleController` (conectar, voltar, desconectar) e `GoogleUserCalendar`
- [x] 3.2 Botão só com Client ID/Secret configurados; orientação na tela de Configurações
- [x] 3.3 Eventos do Google no calendário do Planejamento

## 4. Cards de clientes

- [x] 4.1 Aviso para desenvolvedores e analistas e canais externos
- [x] 4.2 Destaque no Dashboard e no Planejamento

## 5. Dashboard Comercial, CRM e Prospecção

- [x] 5.1 E-mails por responsável e comparativo só da equipe comercial
- [x] 5.2 Editar nome/telefone/e-mail no card do CRM com sincronização
- [x] 5.3 Filtro de campanhas ativas/inativas/todas

## 6. Testes

- [x] 6.1 Unitários das regras novas
- [x] 6.2 Integração (banco de teste)
- [x] 6.3 E2E (Playwright)
