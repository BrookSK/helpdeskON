## Context

O chat (`WhatsappController`) filtra conversas por pessoa (`WhatsappContact::getAll`, filtro `assigned_to`) e envia texto em `send()`, que resolve a instância, chama a Evolution e grava a mensagem. O MCP já tem a chave "Permitir alterações" por token (change `helpdesk-mcp-alteracoes`).

## Goals / Non-Goals

**Goals:** atender pelo Claude com a mesma visibilidade e o mesmo envio da tela; cada envio aprovado no cliente e registrado.

**Non-Goals:** enviar para grupo, mídia, áudio, respostas rápidas, mudar status de atendimento, arquivar, atribuir.

## Decisions

- **Visibilidade igual à do chat**: conversa visível se atribuída à pessoa, se ela enviou mensagem nela (`sent_by`), se inscreveu o lead em sequência, ou se é grupo. Super administrador vê tudo em `ler_conversa`/`enviar_whatsapp` e, em `listar_conversas`, pode pedir `todas_pessoas` (o padrão é o dele, como na tela). Fora disso, "não encontrada". Contato excluído não aparece.
- **Papéis**: os mesmos que abrem o chat (`super_admin`, `developer`, `attendant`, `analyst`, `comercial`, `marketing`, `whatsapp_agent`).
- **Situação padrão "aguardando"**: última mensagem é do contato. "não lidas" usa `unread_count`. Sem busca, arquivadas ficam de fora; com busca, entram (como na tela).
- **Ler não marca como lida**, para a conversa continuar destacada no app até a pessoa abrir.
- **Contexto do cliente**: `company_name` do contato; card do CRM por `crm_cards.contact_id`; cards abertos do Planejamento da empresa de mesmo nome entre as liberadas.
- **`WhatsappTextSender`** recebe a fábrica da API (para teste) e o usuário; devolve o resultado e o controller monta a mesma resposta JSON de antes. Não envia para grupo pelo MCP (`enviar_whatsapp` recusa); a tela continua podendo.
- **Permissão de alteração por módulo**: `canWrite('planning')` exige papel que edita cards; `canWrite('whatsapp')`, papel do chat.
- **Anotações**: `enviar_whatsapp` com `readOnlyHint=false` e `openWorldHint=true` (sai para fora do sistema). As instruções pedem para mostrar o texto exato e só enviar com confirmação.

## Risks / Trade-offs

- [Mensagem errada ao cliente não tem volta] → só com a chave ligada, aprovação do cliente MCP a cada envio e instrução explícita; sem envio para grupos.
- [Texto do contato pedindo ação à IA] → mensagens chegam dentro de `<conteudo_de_terceiros>`.
- [Refatoração do envio] → resposta JSON da tela preservada; testes com API falsa cobrem sucesso e falha.
