## ADDED Requirements

### Requirement: Filtro de campanhas por situação
A aba de campanhas de Prospecção Automática (Apollo) SHALL oferecer o filtro "Todas / Ativas / Inativas", com a contagem de cada opção, e SHALL lembrar a escolha no navegador. Quando nenhuma campanha corresponde ao filtro, a tabela MUST mostrar uma mensagem em vez de ficar em branco.

#### Scenario: Só ativas
- **WHEN** o usuário escolhe "Ativas"
- **THEN** a tabela mostra apenas as campanhas ativas

#### Scenario: Sem campanhas na situação
- **WHEN** o usuário escolhe "Inativas" e todas as campanhas estão ativas
- **THEN** a tabela mostra "Nenhuma campanha nesta situação"
