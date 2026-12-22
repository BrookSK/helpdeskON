## ADDED Requirements

### Requirement: Área de aulas
O sistema SHALL oferecer a área "Aulas" apenas ao super administrador, para guardar vídeos e materiais grandes enviados em partes ou registrados por link externo.

#### Scenario: Outro papel
- **WHEN** quem não é super administrador abre `/lessons`
- **THEN** é redirecionado ao painel

#### Scenario: Envio em partes
- **WHEN** o super administrador envia um arquivo permitido em partes e finaliza
- **THEN** o arquivo é juntado em `storage/lessons` e a aula aparece na lista com o tamanho

#### Scenario: Tipo não permitido
- **WHEN** o nome do arquivo tem extensão fora da lista
- **THEN** a finalização é recusada e nada é gravado

#### Scenario: Abrir com Range
- **WHEN** o navegador pede um trecho do vídeo
- **THEN** o servidor responde 206 com o trecho

#### Scenario: Link inválido
- **WHEN** o link não é http(s)
- **THEN** a aula não é criada
