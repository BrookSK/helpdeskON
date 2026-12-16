# sequencia-teste-ab Specification

## Purpose

TBD - created by archiving change correcoes-sequencia-agenda-inbox-leads. Update Purpose after archive.

## Requirements

### Requirement: Teste A/B só vale quando está ligado no bloco
Os blocos "Enviar e-mail" e "Enviar WhatsApp" SHALL sortear a variante B somente quando o teste A/B está ligado no bloco. Com o teste desligado o sistema MUST enviar a mensagem principal, mesmo que exista texto B guardado e mesmo que o lead já tenha a variante B de um envio anterior, e MUST NOT registrar o envio como variante A ou B.

#### Scenario: Teste desligado com texto B guardado
- **WHEN** o bloco tem texto B guardado, o teste A/B está desligado e o lead já tinha recebido a variante B
- **THEN** o lead recebe a mensagem principal

#### Scenario: Teste ligado
- **WHEN** o teste A/B está ligado e o lead está na variante B
- **THEN** o lead recebe a mensagem B

### Requirement: O texto do bloco é o texto enviado
Quando o bloco tem texto próprio, o sistema SHALL enviar esse texto. O template vinculado a um bloco antigo SHALL ser usado só quando o bloco não tem texto.

#### Scenario: Bloco antigo com template vinculado e texto editado
- **WHEN** o bloco tem um template vinculado e um texto diferente escrito no próprio bloco
- **THEN** o lead recebe o texto do bloco
