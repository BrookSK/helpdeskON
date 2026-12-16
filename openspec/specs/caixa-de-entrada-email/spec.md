# caixa-de-entrada-email Specification

## Purpose

TBD - created by archiving change correcoes-sequencia-agenda-inbox-leads. Update Purpose after archive.

## Requirements

### Requirement: E-mail recebido abre com qualquer codificação
A Caixa de entrada SHALL abrir o e-mail mesmo quando a codificação declarada está ausente, é desconhecida ou não corresponde ao conteúdo. Os bytes que não puderem ser convertidos SHALL ser substituídos sem impedir a leitura do restante.

#### Scenario: Resposta em Windows-1252 declarada como UTF-8
- **WHEN** o usuário abre um e-mail declarado como UTF-8 com acentos em Windows-1252
- **THEN** o e-mail abre com os acentos corretos

#### Scenario: Codificação desconhecida
- **WHEN** o e-mail declara uma codificação que o servidor não conhece
- **THEN** o e-mail abre e nenhum erro é mostrado

### Requirement: Falha de leitura mostra o motivo
Quando o e-mail não puder ser lido, a tela SHALL mostrar o motivo devolvido pelo servidor e o sistema SHALL registrar a falha no log.

#### Scenario: Mensagem já não está na caixa
- **WHEN** o usuário abre um e-mail que foi movido ou apagado em outro programa
- **THEN** a tela informa que o e-mail não foi encontrado
