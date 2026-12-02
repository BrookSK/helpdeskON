## Context

Planejamento, Agenda, CRM e Dashboard Comercial já existem e têm clientes ativos. O pacote muda comportamento em várias telas, então a regra de cada mudança fica em classes puras em `app/core` (testáveis sem banco) e as telas só chamam essas regras.

## Goals / Non-Goals

**Goals:**
- Cada pedido funciona sem alterar o que já funciona (nenhuma migration existente foi editada; colunas novas são opcionais no código via `SchemaInfo`).
- Uma única fonte para cada regra: contato do lead, e-mail por responsável, quem é avisado.

**Non-Goals:**
- Série recorrente com edição em bloco.
- Sincronizar reuniões do sistema para o Google do usuário.

## Decisions

- **Google por usuário usa OAuth de servidor web com escopo `calendar.readonly`**, reaproveitando `google_client_id`/`google_client_secret` de Configurações. Alternativa descartada: um refresh token global (já existe para criar eventos com Meet), que não identifica a pessoa. O refresh token e o access token ficam criptografados (`CredentialCrypto`). O botão só renderiza com Client ID e Secret preenchidos.
- **Eventos do Google são lidos na hora**, a cada carga do calendário (timeout de 8 s, falha vira aviso discreto). Alternativa descartada: espelhar em tabela local, que exigiria cron e resolução de conflitos.
- **Recorrência gera as ocorrências na criação**, cada uma como registro independente ligado por `recurrence_group`. Alternativa descartada: regra de recorrência com expansão em consulta, que obrigaria mexer em todas as telas que leem cards e reuniões.
- **Convites de reunião recorrente saem só para a primeira ocorrência.** Mandar um convite por ocorrência multiplicaria mensagens ao cliente. As demais ficam na agenda da equipe com os lembretes padrão.
- **E-mails do Dashboard Comercial vêm de `email_messages`**, creditados nesta ordem: quem enviou (e-mail manual), dono do lead, quem inscreveu na sequência, dono da conta de envio. O espelho em `email_prospections` só entra para envios antigos sem registro rastreado.
- **Quem aparece no comparativo:** papéis `comercial` e `marketing`. Administradores entram pelo filtro "Usuário" ou pela caixa "Incluir administradores". Premissa: a Evelyn tem papel comercial ou marketing.
- **Contato do lead:** `whatsapp_contacts` é a fonte; `LeadContactSync` grava e copia nome/telefone para os cards, e-mail/telefone/nome para `apollo_leads`. Sequências e "Meus Leads" leem do contato. Trocar o e-mail limpa `email_bounced` e reativa só participantes parados por `bounce`.
- **Aviso de card de cliente:** além do aviso "Nova demanda" que já existia (atendentes e administradores), desenvolvedores e analistas recebem aviso no sistema e todos recebem WhatsApp/e-mail se tiverem canal. Desenvolvedores e analistas veem o destaque de todas as empresas.

## Risks / Trade-offs

- [O Client ID existente pode ser de outro tipo de credencial] → a tela de Configurações mostra a URI de redirecionamento que precisa ser cadastrada; sem ela o Google recusa a conexão.
- [Mais WhatsApp/e-mail por card de cliente] → só dispara quando o criador é cliente e há canal cadastrado.
- [Recorrência longa cria muitos registros] → teto de 60 ocorrências e cerca de 2 anos.
- [Administrador que é a pessoa comercial some do comparativo por padrão] → marcar "Incluir administradores" ou escolher a pessoa no filtro.
