## Why

As aulas gravadas (cerca de 3 GB, hoje no Drive) precisam de um lugar no helpdesk. A área de Documentos não serve: limite de 10 MB por arquivo, pasta pública e lista fechada de tipos.

## What Changes

- Nova área "Aulas" no menu, só para super administrador.
- Envio de arquivo grande em partes de 5 MB (retomável por parte), gravado em `storage/lessons`, fora do público.
- Abertura e download pelo próprio helpdesk, com suporte a Range (pular no vídeo).
- Aula também pode ser só um link externo (Drive, YouTube).
- Migration 190 (`lessons`).

## Capabilities

### New Capabilities
- `lessons`: área de aulas.

### Modified Capabilities

## Impact

- `LessonsController`, `Lesson`, `LessonRules`, `app/views/lessons`, menu lateral, migration 190, `.gitignore`.
- O servidor precisa de espaço em disco para os arquivos. O `.htaccess` da raiz já bloqueia `storage/`.
