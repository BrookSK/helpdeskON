## Why

A pessoa conectou o MCP do helpdesk ao app do Claude e quer atender o WhatsApp por ele: ver o que chegou sem resposta, ler a conversa com o contexto do cliente e responder, aprovando cada envio.

## What Changes

- Novas ferramentas de consulta: `listar_conversas` (aguardando resposta, não lidas ou todas, com busca) e `ler_conversa` (histórico, com empresa, card do CRM e cards abertos do Planejamento quando houver).
- Nova ferramenta de alteração `enviar_whatsapp`: manda texto pela Evolution, só com "Permitir alterações" ligado no token e só para contato individual (não para grupo).
- As conversas seguem a visibilidade do chat: as atribuídas à pessoa, as em que ela enviou mensagem, as dos leads que ela inscreveu em sequência, e os grupos. O super administrador pode pedir as de todos.
- Ler pelo MCP não marca a conversa como lida.
- O envio sai de `WhatsappController::send` para `WhatsappTextSender`, usado pela tela e pelo MCP, com o mesmo resultado (instância, atribuição do contato sem dono, registro da mensagem enviada ou com falha).

## Capabilities

### New Capabilities

### Modified Capabilities
- `helpdesk-mcp`: conversas de WhatsApp na consulta e envio de WhatsApp nas alterações.

## Impact

- `app/core/HelpdeskMcpTools.php`, nova `app/core/WhatsappTextSender.php`, `app/controllers/WhatsappController.php` (`send` e `getUserInstance` passam a usá-la).
- Minha Conta e skill `consultar-helpdesk` citam o WhatsApp.
- Sem migration.
