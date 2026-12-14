# reunioes-no-planejamento Specification

## Purpose

TBD - created by archiving change recorrencia-serie-e-reunioes-no-planejamento. Update Purpose after archive.

## Requirements

### Requirement: Editar e excluir reunião pelo Planejamento
Para quem tem acesso à Agenda, o detalhe de uma reunião no calendário do Planejamento SHALL ter os botões Editar e Excluir, e cada item de "Suas próximas reuniões" SHALL abrir a reunião para edição. A edição SHALL usar o mesmo formulário da Agenda, com as mesmas validações e notificações. Depois de salvar ou excluir, o Planejamento SHALL atualizar as reuniões exibidas. Quem não tem acesso à Agenda SHALL continuar vendo só o detalhe.

#### Scenario: Remarcar pela tela de Planejamento
- **WHEN** o usuário abre uma reunião no calendário do Planejamento, clica em Editar e muda o horário
- **THEN** a reunião é salva como na Agenda e o calendário mostra o novo horário

#### Scenario: Excluir pelo Planejamento
- **WHEN** o usuário clica em Excluir no detalhe da reunião e confirma
- **THEN** a reunião é excluída e some do calendário

#### Scenario: Sem acesso à Agenda
- **WHEN** um usuário sem acesso à Agenda abre o detalhe de uma reunião
- **THEN** não aparecem os botões Editar e Excluir
