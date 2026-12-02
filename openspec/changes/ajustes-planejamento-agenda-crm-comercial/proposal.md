## Why

A equipe pediu um pacote de ajustes que mexe em quatro áreas:

- **Planejamento e Agenda:** a visão Dia do calendário só mostrava cards no começo da hora e escondia o que não tinha horário; as reuniões da Agenda não apareciam no Planejamento; não havia reunião nem card recorrente; não havia Google Agenda por pessoa.
- **Cards criados por clientes:** nascem sem responsável e sem data e só são vistos quando alguém filtra "sem responsável" no Planejamento, às vezes dias depois.
- **Dashboard Comercial:** os números de e-mail não batiam com o Dashboard CRM (a captação automática era creditada ao dono da conta de envio) e a tabela mostrava administradores e equipe técnica.
- **CRM (pedidos da Evelyn):** o card não deixava corrigir nome, telefone e e-mail de forma que valesse também em "Meus Leads" e nas sequências; faltava filtro de campanhas ativas/inativas em Prospecção Automática.

## What Changes

- Planejamento, visão Dia/Semana: grade de horas com cada item na posição do horário, faixa "dia todo", sobreposição lado a lado, linha da hora atual, rolagem para o horário útil, clique no número do dia ou no cabeçalho abre o dia, clique num horário vazio cria um card com prazo naquele horário. Correção de navegação de mês a partir do dia 31.
- Reuniões da Agenda aparecem no Planejamento (calendário Mês/Semana/Dia e faixa "Suas próximas reuniões") para responsável e participantes.
- Google Agenda por usuário: botão "Conectar Google Agenda" (só aparece com Client ID/Secret configurados); eventos da pessoa entram no calendário do Planejamento, somente leitura.
- Cards criados por cliente: aviso no sistema para desenvolvedores e analistas (além de atendentes e administradores), WhatsApp/e-mail para quem tem canal, e destaque no Dashboard e no Planejamento até haver responsável e data.
- Recorrência: "Repetir" ao criar card do Planejamento e reunião da Agenda (diário, semanal, quinzenal, mensal, personalizado; termina por quantidade ou data).
- Dashboard Comercial: e-mails por responsável (dono do lead), mesma fonte do Dashboard CRM; comparativo mostra só a equipe comercial por padrão; atalhos de período.
- CRM: nome, telefone e e-mail editáveis no card, gravados no contato e propagados para Meus Leads, sequências e registro do Apollo; trocar o e-mail de quem parou por e-mail devolvido libera o bloqueio e reativa a sequência.
- Prospecção Automática (Apollo): filtro de campanhas Todas / Ativas / Inativas.

## Capabilities

### New Capabilities
- `planejamento-calendario`: visões Mês/Semana/Dia do Planejamento, com reuniões da Agenda e eventos do Google.
- `planejamento-triagem-cliente`: aviso e destaque de cards criados por clientes.
- `recorrencia`: criação de cards e reuniões repetidos.
- `google-agenda-usuario`: conexão de cada usuário com o próprio Google Agenda.
- `dashboard-comercial`: números por responsável e quem aparece no comparativo.
- `crm-contato-sincronizado`: edição única de nome, telefone e e-mail do lead.
- `prospeccao-filtro-campanhas`: filtro de campanhas por situação.

### Modified Capabilities
Nenhuma (as capacidades acima ainda não têm spec).

## Impact

- Migration nova `177_google_user_calendar_and_recurrence.sql` (tabela `user_google_accounts`, coluna `recurrence_group` em `planning_cards` e `agenda_meetings`).
- Código: `PlanningController`, `AgendaController`, `CrmController`, `DashboardController`, `TicketsController` (ordem card → aviso), `GoogleController` (novo), regras novas em `app/core`, views do Planejamento, Agenda, CRM, Dashboard e Configurações.
- Fora do escopo: editar/excluir a série inteira de uma vez; convite por e-mail/WhatsApp para cada repetição de reunião (sai só para a primeira); escrever no Google Agenda do usuário; reunião no Kanban do Planejamento como coluna.
