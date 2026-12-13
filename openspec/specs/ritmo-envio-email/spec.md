# ritmo-envio-email Specification

## Purpose

TBD - created by archiving change ritmo-email-e-devolucao-sequencias. Update Purpose after archive.

## Requirements

### Requirement: Lote e intervalo de e-mails configuráveis por sequência
Cada sequência SHALL ter "no máximo N e-mails a cada M minutos" (tamanho do lote e intervalo). O padrão SHALL ser 8 e-mails a cada 10 minutos, inclusive para as sequências que já existem. N ou M igual a 0 SHALL desligar o ritmo. Valores fora dos limites (N de 0 a 500, M de 0 a 240) SHALL ser ajustados ao limite.

#### Scenario: Configurar o ritmo no editor
- **WHEN** o usuário edita uma sequência, informa 8 e-mails a cada 15 minutos e salva
- **THEN** a sequência passa a usar 8 a cada 15 minutos e o editor mostra esses valores ao reabrir

#### Scenario: Sequência que já existia
- **WHEN** a migration é aplicada
- **THEN** todas as sequências passam a ter 8 e-mails a cada 10 minutos

### Requirement: Envio respeita o lote por conta de e-mail
Antes de enviar o e-mail de um bloco "Enviar e-mail", o motor SHALL contar os e-mails de sequência já enviados pela mesma conta de e-mail nos últimos M minutos, de qualquer sequência. Se a contagem alcançar N, o lead MUST NOT receber o e-mail agora. Ele SHALL ser reagendado para quando o envio mais antigo do lote completar M minutos, e o histórico do lead SHALL registrar o motivo e o horário previsto. A regra SHALL valer no cron e no "Executar agora". O modo teste SHALL ignorar a regra.

#### Scenario: Nove leads devidos ao abrir a janela
- **WHEN** a janela abre com 9 leads prontos para o e-mail, na mesma conta, com ritmo 8 a cada 10 minutos
- **THEN** 8 recebem o e-mail na hora e o 9º é reagendado para 10 minutos depois do primeiro envio

#### Scenario: Ritmo desligado
- **WHEN** a sequência tem ritmo 0
- **THEN** os e-mails saem como antes, limitados só pela janela e pelo limite diário

#### Scenario: Envio manual pela Caixa de entrada
- **WHEN** um usuário responde um lead pela Caixa de entrada com a mesma conta
- **THEN** esse e-mail não conta no lote, porque só e-mails de sequência contam

### Requirement: Previsão de envios do dia considera o ritmo
A previsão "e-mails programados até o fim do dia" da Caixa de entrada SHALL limitar o que sai hoje também pelo ritmo de envio no tempo que resta da janela. O motivo SHALL ser informado.

#### Scenario: Muitos leads para pouco tempo de janela
- **WHEN** faltam 30 minutos para a janela fechar, há 100 leads pendentes e o ritmo é 8 a cada 10 minutos
- **THEN** a previsão mostra 32 para hoje e o resto para depois, com o motivo "ritmo de envio"
