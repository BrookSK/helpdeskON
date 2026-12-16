## ADDED Requirements

### Requirement: Cliente do CRM recebe o convite
Quando o cliente da reunião comercial é um lead do CRM, o convite SHALL usar o e-mail e o telefone do cadastro do lead se a reunião não tiver esses dados. O formulário SHALL mostrar o e-mail e o telefone do lead escolhido e avisar quando faltar algum. O e-mail digitado no formulário SHALL valer para o cliente principal.

#### Scenario: Lead com e-mail e telefone no cadastro
- **WHEN** o usuário agenda uma reunião escolhendo um lead do CRM que tem e-mail e telefone
- **THEN** o convite é enviado para o e-mail e para o WhatsApp do lead

#### Scenario: Lead sem e-mail
- **WHEN** o lead escolhido não tem e-mail no cadastro
- **THEN** o formulário avisa que falta o e-mail antes de salvar

### Requirement: Número do convite conferido no WhatsApp
Antes de enviar o convite por WhatsApp, o sistema SHALL conferir o número com o código do país e, para celular brasileiro, com e sem o nono dígito, e SHALL enviar para o número que o WhatsApp confirmar. Se a conferência não responder, o envio SHALL ser tentado mesmo assim.

#### Scenario: Número cadastrado sem o nono dígito
- **WHEN** o telefone do lead está sem o nono dígito e a conta do WhatsApp está no número com ele
- **THEN** o convite vai para a conta encontrada

### Requirement: Resultado do convite é informado
Ao agendar ou reenviar o convite de uma reunião comercial, o sistema SHALL informar, por cliente, se o e-mail e o WhatsApp foram enviados e, quando não foram, o motivo. A falha no envio MUST NOT impedir que a reunião seja salva, e SHALL ficar registrada no log.

#### Scenario: Cliente sem e-mail
- **WHEN** a reunião é agendada com um cliente sem e-mail
- **THEN** a reunião é salva e a tela informa que o e-mail não foi enviado porque o cliente não tem e-mail cadastrado
