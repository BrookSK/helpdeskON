# convite-reuniao Specification

## Purpose
Convite da reunião enviado por WhatsApp e e-mail aos convidados externos e aos participantes internos.

## Requirements

### Requirement: Convite leva o link de entrada da reunião
Quando a opção de reunião é "Sala de vídeo do sistema", o sistema SHALL garantir que a reunião tenha a sala criada e o link de entrada gravado antes de enviar qualquer convite, mesmo que o formulário tenha sido salvo sem o link. O convite por WhatsApp e por e-mail aos convidados externos e aos participantes internos MUST incluir esse link. O sistema MUST NOT sobrescrever um link de reunião já existente nem criar uma segunda sala para a mesma reunião. O formulário MUST NOT permitir salvar enquanto o link ainda está sendo gerado.

#### Scenario: Sala privada salva sem criar a sala no formulário
- **WHEN** um convite externo é salvo com a opção "Sala de vídeo do sistema" e sem link de reunião
- **THEN** o servidor cria a sala com a privacidade e os administradores escolhidos, grava o link na reunião e os convites saem com o link

#### Scenario: Link já gerado no formulário
- **WHEN** a reunião é salva com o link da sala já gerado
- **THEN** o convite leva esse link e nenhuma sala nova é criada

#### Scenario: Reenvio de reunião com sala vinculada e sem link
- **WHEN** os convites de uma reunião que tem sala do sistema vinculada mas está sem link gravado são reenviados
- **THEN** o link da sala vinculada é recuperado e vai nos convites

#### Scenario: Salvar durante a geração do link
- **WHEN** o usuário clica em salvar enquanto o link da reunião ainda está sendo gerado
- **THEN** o formulário pede para aguardar e não salva

#### Scenario: Opção "Nenhuma"
- **WHEN** a reunião é salva com a opção "Nenhuma"
- **THEN** nenhuma sala é criada e o convite sai sem link de reunião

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
