## ADDED Requirements

### Requirement: Nome, telefone e e-mail editáveis no card do CRM
O card do CRM ligado a um contato SHALL permitir editar nome, telefone e e-mail. A gravação MUST ocorrer no contato do lead e MUST valer em todas as telas que o usam: o card, "Meus Leads", as sequências de e-mail e o registro do Apollo. O sistema MUST enviar só o que o usuário alterou e MUST recusar e-mail ou telefone inválido sem salvar nada pela metade. A edição por "Meus Leads" MUST seguir a mesma regra.

#### Scenario: Corrigir o e-mail pelo card
- **WHEN** o usuário troca o e-mail no card
- **THEN** "Meus Leads" e as sequências passam a usar o novo e-mail

#### Scenario: Corrigir o nome ou o telefone
- **WHEN** o usuário troca o nome ou o telefone no card ou em "Meus Leads"
- **THEN** o card do CRM mostra o novo valor

#### Scenario: E-mail inválido
- **WHEN** o usuário informa um e-mail inválido
- **THEN** o sistema mostra o erro e mantém o e-mail anterior

### Requirement: Trocar o e-mail corrige o e-mail devolvido
Ao trocar o e-mail de um lead, o sistema SHALL liberar o bloqueio de "e-mail devolvido" e SHALL reativar, de onde pararam, os participantes de sequências ativas que tinham parado por e-mail devolvido. Participantes parados por outro motivo MUST NOT ser reativados.

#### Scenario: Lead que voltou como inexistente
- **WHEN** o e-mail de um lead parado por e-mail devolvido é corrigido
- **THEN** a sequência volta a rodar a partir do passo pendente, com o novo endereço
