# crm-card-lead Specification

## Purpose

TBD - created by archiving change crm-card-email-lead. Update Purpose after archive.

## Requirements

### Requirement: Card criado com e-mail
O formulário "Novo Card" SHALL ter um campo de e-mail opcional. Quando preenchido, o card SHALL nascer vinculado a um lead com esse e-mail. O sistema MUST recusar e-mail inválido sem criar o card.

#### Scenario: Só nome e e-mail
- **WHEN** o usuário cria um card com nome e e-mail, sem telefone
- **THEN** o card e o lead são criados, e o e-mail aparece no card

#### Scenario: Sem e-mail
- **WHEN** o usuário cria um card sem e-mail
- **THEN** o card é criado como antes, sem lead vinculado

#### Scenario: E-mail inválido
- **WHEN** o e-mail digitado não é um endereço válido
- **THEN** o sistema avisa e nada é criado

### Requirement: E-mail em card sem lead
O card sem lead vinculado SHALL mostrar o campo de e-mail. Preencher e salvar SHALL vincular o card ao lead desse e-mail, criando-o se não existir.

#### Scenario: Card que já existia
- **WHEN** o usuário abre um card sem lead, preenche o e-mail e salva
- **THEN** o card fica vinculado ao lead e o e-mail aparece ao reabrir

### Requirement: Lead não se repete no quadro
O sistema MUST NOT criar um segundo card, no mesmo quadro, para um lead que já tem card nele, nem descartar em silêncio o e-mail digitado.

#### Scenario: Lead já está no quadro
- **WHEN** o e-mail é de um lead que já tem card no quadro
- **THEN** o sistema informa o nome e a coluna do card existente, e nada é criado

#### Scenario: Telefone de outro lead
- **WHEN** o telefone informado é de um lead com e-mail diferente
- **THEN** o sistema informa o lead e o e-mail dele, e nada é criado

#### Scenario: Lead excluído
- **WHEN** o e-mail é de um lead excluído que tinha card no quadro
- **THEN** o lead volta e o card dele é reaproveitado na coluna escolhida
