## Context

Sem acesso ao banco nem aos logs de produção. As causas dos itens de A/B e ação em massa foram confirmadas no código; as demais são as falhas encontradas no caminho do código, e por isso também passam a deixar rastro.

## Decisions

- **A/B**: só `ab_enabled` liga o teste. É o que a tela mostra e todas as migrations e o otimizador gravam o campo ao criar a variante B. O texto B continua guardado para quando o teste for religado.
- **Texto do bloco x template**: o texto do próprio bloco vence; `template_id` (blocos antigos) só é usado quando o bloco não tem texto.
- **UTF-8**: conversão concentrada em `MailTextRules` (charset declarado, depois Windows-1252, por fim substituição dos bytes inválidos). `Controller::json` usa `JSON_INVALID_UTF8_SUBSTITUTE` como segunda barreira.
- **Cursor do IMAP**: gravado a cada lote de 20. Antes só era gravado no fim, e uma execução interrompida relia as mesmas mensagens para sempre. Caixa recriada é detectada por `UIDNEXT <= cursor`; `UIDNEXT` nunca diminui na mesma caixa, então apagar mensagens não causa releitura.
- **`SchemaInfo`**: usa `SHOW COLUMNS`, que só exige acesso à própria tabela.
- **WhatsApp do convite**: a conferência de número da sequência vai para `WhatsappTargetResolver`, usada também pelo `WhatsappNotifier`.
- **Resultado do convite**: `create` e `resendNotifications` devolvem a situação por cliente e canal. Falha de envio não impede salvar a reunião.

## Risks / Trade-offs

- `Mailer` passa a codificar assunto e corpo em base64 (necessário para linhas longas e acentos). O conteúdo exibido é o mesmo.
- O aviso "enviado" significa aceito pelo servidor de e-mail/WhatsApp; devolução posterior só aparece na caixa do remetente.
