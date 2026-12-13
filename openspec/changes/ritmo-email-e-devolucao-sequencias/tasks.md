## 1. Banco

- [x] 1.1 Migration 184: `email_batch_size` (padrão 8), `email_batch_interval_minutes` (padrão 10) e `bounce_target_sequence_id` em `email_sequences`

## 2. Ritmo de envio de e-mail

- [x] 2.1 `EmailPacingRules` (pura): normalizar, ligado/desligado, próximo horário liberado, texto do histórico e capacidade no tempo restante
- [x] 2.2 `SequenceEngine`: portão no bloco "Enviar e-mail" por conta (`emailPacingWaitUntil`)
- [x] 2.3 Previsão "programados hoje" limitada pelo ritmo (`EmailScheduleRules`, `scheduledEmailsToday`)
- [x] 2.4 Editor: campos "no máximo N e-mails a cada M minutos" com explicação; salvar no `SequencesController`

## 3. Devolução de e-mail

- [x] 3.1 `EmailBounceRules::classify`: 5.x.x definitivo (exceto 5.2.2) e motivo "Servidor do lead recusou o e-mail"
- [x] 3.2 `SequenceEngine::stopForBounce`: encerra e inscreve na sequência de destino, com histórico
- [x] 3.3 `EmailMessageService::registerBounce` usa `stopForBounce`
- [x] 3.4 `step()` só encerra por devolução as sequências de canal e-mail; `contactHasChannel('email')` considera `email_bounced`
- [x] 3.5 Editor: "Quando o e-mail voltar, passar o lead para…" (só mistas/WhatsApp, sem a própria); validar no salvar
- [x] 3.6 Rótulo do motivo `bounce`: "E-mail voltou (inválido ou recusado)"

## 4. Data das mensagens IMAP

- [x] 4.1 `ImapDateRules` e uso em `ImapReader::fetchMessages` / `fetchRepliesSince`

## 5. Testes

- [x] 5.1 Unit: `EmailPacingRulesTest`, `ImapDateRulesTest`, `EmailBounceRulesTest` (5.7.1 vira definitivo, 5.2.2 continua temporário), `EmailScheduleRulesTest` (ritmo)
- [x] 5.2 Integração: `EmailPacingTest` (lote por conta, desligado, manual não conta)
- [x] 5.3 Integração: `EmailBounceProcessTest` (recusa 5.7.1 tira e passa para o destino; destino roda com e-mail devolvido)
- [x] 5.4 Rodar a suíte completa e reportar
