## Why

A comercial pediu duas coisas para não queimar a conta de e-mail com spam:

1. **Ritmo de envio.** Quando a janela da sequência abre, o cron manda e-mail para todos os leads devidos de uma vez (até 200 por passada, limitado só pelo limite diário). Ela quer no máximo 8 e-mails de uma vez e um intervalo de 5 a 15 minutos antes dos próximos 8, configurável.
2. **E-mail devolvido não tira o lead da sequência.** Muitos "Undelivered Mail Returned to Sender" chegam na Caixa de entrada e o lead continua recebendo os próximos e-mails. Hoje ela abre o card de cada um, tira da sequência e passa para a sequência de contato por LinkedIn, à mão.

Causas encontradas no código:

- `EmailBounceRules::classify` só tira o lead quando o endereço não existe (5.1.x, 5.4.x). Recusa permanente do servidor do lead (5.7.x: bloqueio, política, spam) e outros códigos 5.x.x só ficam registrados e o lead continua. É o caso de "o destinatário bloqueou nosso e-mail".
- Não há como dizer para onde o lead vai depois da devolução. `stopForContact` só encerra.
- O motor encerra **qualquer** sequência de um lead com `email_bounced = 1`, logo no primeiro passo. Mesmo que o lead fosse passado para uma sequência de LinkedIn, ela pararia na hora.
- As notificações do Postfix (e de alguns provedores) trazem a data com um comentário que o `strtotime` não lê (ex.: `+0000 (GMT+00:00)`). A data vira 0 e aparece "31/12 21:00" na Caixa de entrada.

## What Changes

- **Ritmo de envio de e-mail por sequência:** "no máximo N e-mails a cada M minutos" por conta de e-mail. Padrão 8 a cada 10 min; 0 desliga. Vale no cron e no "Executar agora". O lead que excede espera, reagendado para quando o lote libera, com o motivo no histórico.
- **Devolução permanente tira o lead:** todo código 5.x.x passa a ser definitivo, exceto 5.2.2 (caixa cheia), que continua temporário. Isso inclui 5.7.x (recusa/bloqueio). O motivo distingue "endereço não existe" de "servidor do lead recusou". Falhas temporárias (4.x.x, atraso, caixa cheia) e sem motivo claro continuam só registradas.
- **Sequência de destino após devolução:** cada sequência ganha "Quando o e-mail voltar, passar o lead para a sequência…" (opcional). Na devolução definitiva o lead sai das sequências e entra na de destino (ex.: contato por LinkedIn).
- **Lead com e-mail devolvido continua em sequência mista/WhatsApp:** o motor só encerra pela devolução as sequências de canal "e-mail". Nas mistas e de WhatsApp os blocos de e-mail são pulados (o lead fica "sem e-mail").
- **Data da notificação:** leitura de data tolerante a comentários; sem data legível, usa a data de chegada do servidor IMAP.

## Capabilities

### New Capabilities
- `ritmo-envio-email`: limite de e-mails por lote e intervalo entre lotes nas sequências.
- `devolucao-email`: o que acontece com o lead quando o e-mail volta.

### Modified Capabilities

## Impact

- Migration `184_sequence_email_pacing_and_bounce_target.sql` (colunas em `email_sequences`).
- `app/core/EmailPacingRules.php` (novo), `app/core/ImapDateRules.php` (novo).
- `app/core/SequenceEngine.php` (bloco "Enviar e-mail", revalidação do passo, devolução com destino, previsão "programados hoje").
- `app/core/EmailBounceRules.php`, `app/core/EmailMessageService.php` (`registerBounce`).
- `app/core/EmailScheduleRules.php`, `app/core/ImapReader.php`.
- `app/controllers/SequencesController.php`, `app/views/sequences/edit.php`, `app/views/sequences/_editor_script.php`.
- Rótulo do motivo `bounce` em `SequenceBuckets` / `LeadListRules`.
- Muda o volume por hora das sequências existentes: com o padrão 8/10 min, uma conta manda até ~48 e-mails por hora.
