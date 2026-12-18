## 1. Envio compartilhado

- [x] 1.1 `WhatsappTextSender` (instância, atribuição, Evolution, registro); `WhatsappController::send` e `getUserInstance` passam a usá-lo

## 2. MCP

- [x] 2.1 `listar_conversas` e `ler_conversa` com a visibilidade do chat e o contexto do cliente
- [x] 2.2 `enviar_whatsapp` com a chave do token, sem grupos; permissão de alteração por módulo; instruções

## 3. Uso

- [x] 3.1 Texto de Minha Conta e skill `consultar-helpdesk`

## 4. Testes

- [x] 4.1 Integração: visibilidade, situação, leitura sem marcar, envio com API falsa (sucesso, falha, grupo, sem chave)
- [x] 4.2 E2E: listar e ler pelo endpoint; envio recusado sem a chave
- [x] 4.3 Suíte completa sem regressão
