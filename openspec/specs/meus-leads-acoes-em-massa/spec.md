# meus-leads-acoes-em-massa Specification

## Purpose

TBD - created by archiving change correcoes-sequencia-agenda-inbox-leads. Update Purpose after archive.

## Requirements

### Requirement: Ação em massa vale para os leads marcados
Uma ação em massa sobre leads marcados SHALL valer para todos os marcados que o usuário pode ver, estejam eles ativos, descadastrados ou arquivados. O sistema MUST NOT aplicar a ação a leads fora do alcance do usuário, excluídos ou a grupos.

#### Scenario: Leads que pediram para sair
- **WHEN** o usuário filtra por "Pediu para sair / sem interesse", marca três leads descadastrados e escolhe mover de etapa
- **THEN** os três leads são movidos

#### Scenario: Lead de outra pessoa
- **WHEN** um usuário comercial envia o id de um lead que não é dele
- **THEN** o lead não é alterado
