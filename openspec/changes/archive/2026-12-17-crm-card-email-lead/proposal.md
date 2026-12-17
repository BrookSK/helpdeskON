## Why

A equipe comercial não conseguiu cadastrar no CRM um lead do qual só tem o e-mail: o formulário "Novo Card" não tem o campo, e o card criado à mão também não mostra o e-mail, porque nasce sem lead vinculado.

## What Changes

- "Novo Card" ganha o campo E-mail (opcional). Com e-mail, o card nasce ligado a um lead, que aparece em Meus Leads e pode entrar em sequências.
- O card sem lead vinculado passa a mostrar o campo E-mail. Preencher e salvar cria (ou encontra) o lead e o vincula.
- Lead que já tem card no quadro não é duplicado: o sistema avisa qual é o card.

## Capabilities

### New Capabilities
- `crm-card-lead`: e-mail no card do CRM e vínculo do card com o lead.

### Modified Capabilities

## Impact

`CrmController::createCard/updateCard`, novo `CrmCardLeadLink`, `LeadResolver`, `crm/board.php`. Sem migration.
