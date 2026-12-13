## Context

O cron chama `SequenceEngine::processDue` (até 200 participantes por passada). Cada participante roda os blocos instantâneos e o e-mail montado sai no `flushEmail` ao fim da vez dele, gravado em `email_messages` (`origin='sequence'`, `email_account_id`, `sent_at`). O WhatsApp já tem um intervalo entre envios por conta (`WhatsappPacingRules`, migration 175). Esta mudança segue o mesmo desenho para o e-mail.

Devoluções: o cron lê a caixa (`CronController::detectReplies`), reconhece a notificação (`EmailBounceRules::isBounce`), acha o nosso envio e chama `EmailMessageService::processBounce`. Quando a devolução é definitiva, `registerBounce` marca `email_bounced = 1` e chama `stopForContact($id, 'bounce')`.

## Decisions

- **Janela deslizante por conta, sem estado novo.** Pode enviar se a conta mandou menos de N e-mails de sequência nos últimos M minutos. Se já mandou N, o próximo libera em `sent_at` do N-ésimo mais recente + M. Na prática saem 8, a conta espera 10 minutos e saem mais 8, que é o que foi pedido. Conta pela conta (não pela sequência) porque o risco de spam é da conta. Cada sequência aplica o próprio N/M ao total da conta, igual ao WhatsApp. Não grava "próximo horário": a contagem vem de `email_messages`, então reprocessar não encurta a espera.
- **O portão fica no bloco "Enviar e-mail", antes do limite diário contar o envio.** Como o `flushEmail` grava cada participante antes do próximo, a contagem no banco já inclui os envios desta mesma passada. Blocos de e-mail seguidos do mesmo lead viram um único e-mail e veem a mesma contagem, então não são separados.
- **Padrão 8/10 para todas as sequências.** Foi o pedido da comercial. O WhatsApp também ganhou padrão para as existentes. Com 8/10 a conta manda até 48 e-mails por hora (480 numa janela de 10h), acima do limite diário usual (100).
- **Definitivo = 5.x.x, exceto 5.2.2.** Antes só 5.1.x/5.4.x eram definitivos. A regra anterior mantinha o lead em 5.7.x porque o endereço pode estar certo, mas continuar mandando para quem recusa é o que leva a conta para spam. 5.2.2 (caixa cheia) costuma ser passageiro. Sem código e sem frase clara continua temporário, para não tirar leads por notificações que não entendemos.
- **Recusa também marca `email_bounced`.** Assim o bloqueio de novos e-mails, o filtro de elegibilidade e a sequência de destino funcionam igual para os dois casos. Trocar o e-mail do lead libera o bloqueio, como já acontece hoje.
- **Destino por sequência (`bounce_target_sequence_id`).** Fica na sequência de onde o lead sai, porque cada fluxo pode ter um "plano B" diferente. A troca usa `enroll` sem forçar reinício: quem já passou pelo destino não volta ao começo. O destino só pode ser misto ou WhatsApp, porque `enroll` recusa lead com e-mail devolvido em sequência só de e-mail.
- **Revalidação do passo por canal.** `step()` encerrava qualquer sequência de lead com `email_bounced`. Agora encerra só as de canal `email`. Nas outras, `contactHasChannel('email')` passa a considerar `email_bounced`, e o bloco de e-mail é pulado.
- **Data IMAP.** `ImapDateRules::toSql($header, $udate)` tira comentários entre parênteses e, se não ler, usa `udate` (data de chegada do servidor IMAP).

## Risks / Trade-offs

- Se a própria conta entrar em lista de bloqueio, vários leads seguidos voltam com 5.7.x e todos saem para a sequência de destino. Continuar mandando nesse caso pioraria a reputação. O bloqueio do lead se desfaz ao corrigir o e-mail dele.
- O ritmo reduz o volume por hora das sequências. Com limite diário alto e janela curta, parte dos envios passa para o dia seguinte. A previsão da Caixa de entrada passa a mostrar isso.
- O ritmo conta só e-mails de sequência. Respostas manuais pela Caixa de entrada não entram no lote.
