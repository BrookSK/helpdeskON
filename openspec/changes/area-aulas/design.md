## Decisions

- **Módulo à parte**, sem mexer em `shared_documents`: Documentos é público por empresa; Aulas é privado e grande.
- **Partes de 5 MB** por POST: cabe no `upload_max_filesize` de 10 MB. O navegador gera o id do envio; as partes ficam em `storage/lessons/tmp/<usuário>_<id>/` e são juntadas em `finish`. Cada parte tenta até 3 vezes.
- **Só super administrador** (`requireSuperAdmin`), sem novo módulo em `Permissions`, para o developer não herdar acesso.
- **Streaming com Range** pelo controller; nome em disco aleatório, tipo vindo de lista fixa (sem executáveis, sem php).
- **Link externo** só http(s).
- Partes de envios abandonados ficam em `tmp` até alguém limpar (fora deste escopo).
