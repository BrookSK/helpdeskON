## ADDED Requirements

### Requirement: Conversas de WhatsApp pelo MCP
O servidor SHALL permitir listar conversas de WhatsApp (aguardando resposta, não lidas ou todas, com busca por nome ou telefone) e ler o histórico de uma conversa com empresa, card do CRM e cards abertos do cliente quando houver. A visibilidade SHALL ser a mesma do chat. Ler pelo MCP SHALL NOT marcar a conversa como lida.

#### Scenario: Conversas aguardando resposta
- **WHEN** o Claude lista as conversas sem informar a situação
- **THEN** recebe as conversas visíveis à pessoa cuja última mensagem é do contato

#### Scenario: Conversa de outra pessoa
- **WHEN** um atendente tenta ler a conversa atribuída a outro atendente, na qual nunca enviou mensagem
- **THEN** recebe "não encontrada"

#### Scenario: Ler sem marcar como lida
- **WHEN** o Claude lê uma conversa com mensagens não lidas
- **THEN** a conversa continua com as mesmas não lidas no chat

### Requirement: Envio de WhatsApp pelo MCP
Com a permissão de alteração ligada, quem usa o chat SHALL poder enviar texto a um contato individual visível, pelo mesmo caminho de envio da tela, registrado como enviado pelo dono do token. O envio SHALL NOT ser feito para grupos. A ferramenta SHALL ser anunciada como não somente leitura.

#### Scenario: Responder um contato
- **WHEN** o Claude envia "Oi, já verifiquei" para a conversa 10
- **THEN** a mensagem sai pela instância da conversa e aparece no chat como enviada pela pessoa

#### Scenario: Sem a permissão
- **WHEN** o token está só de consulta
- **THEN** `enviar_whatsapp` não aparece e, se chamada, nada é enviado

#### Scenario: Grupo
- **WHEN** o Claude tenta enviar para um grupo
- **THEN** recebe a explicação de que grupos não recebem envio pelo MCP
