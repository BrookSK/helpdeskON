## Why

A equipe comercial relatou cinco falhas em uso real: a sequência de WhatsApp enviava um texto diferente do configurado, uma resposta de lead não abria na Caixa de entrada, a edição em massa não funcionava com leads descadastrados, os e-mails devolvidos de uma das caixas não eram tratados e o cliente escolhido no CRM não recebia o convite da reunião.

## What Changes

- Teste A/B desligado no bloco passa a valer: a variante B guardada não é mais sorteada. O texto mostrado no bloco é o texto enviado.
- A leitura de e-mails sempre devolve texto UTF-8 válido, e o erro real aparece na tela quando a leitura falha.
- As ações em massa sobre leads marcados valem para qualquer aba (ativos, descadastrados, arquivados), sempre dentro do que o usuário pode ver.
- A leitura automática das caixas avança em lotes, recomeça quando a caixa foi recriada no servidor e não depende de `information_schema`.
- O convite da reunião comercial usa o e-mail e o telefone do cadastro do CRM, confere o número no WhatsApp (com o 55 e com/sem o 9) e informa quem recebeu e quem não recebeu, com o motivo.

## Capabilities

### New Capabilities
- `sequencia-teste-ab`: qual texto o bloco de envio da sequência manda.
- `caixa-de-entrada-email`: abertura de e-mails recebidos.
- `meus-leads-acoes-em-massa`: alvo das ações em massa.

### Modified Capabilities
- `devolucao-email`: leitura automática das caixas.
- `convite-reuniao`: convite ao cliente do CRM e resultado do envio.

## Impact

`SequenceEngine`, `ImapReader`, `ProspectionController`, `Controller::json`, `CrmController::bulkLeads`, `WhatsappContact`, `CronController::detectReplies`, `SchemaInfo`, `AgendaController`, `AgendaMeeting`, modal da agenda, `WhatsappNotifier`, `Mailer`. Sem migration.
