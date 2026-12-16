# devolucao-email Specification

## Purpose

TBD - created by archiving change ritmo-email-e-devolucao-sequencias. Update Purpose after archive.

## Requirements

### Requirement: Devolução permanente tira o lead das sequências
Uma notificação de falha de entrega com código de status permanente (5.x.x) SHALL ser tratada como definitiva, exceto 5.2.2 (caixa cheia). Isso inclui a recusa do servidor do lead por política, bloqueio ou spam (5.7.x). Na devolução definitiva o sistema SHALL marcar o e-mail do lead como devolvido, encerrar as sequências ativas do lead com o motivo `bounce` e bloquear novos e-mails para ele. O motivo registrado SHALL distinguir "endereço não existe" de "servidor do lead recusou o e-mail".

#### Scenario: Servidor do lead recusou o e-mail
- **WHEN** chega "Undelivered Mail Returned to Sender" com `Status: 5.7.1` para um e-mail de sequência
- **THEN** o lead sai das sequências, novos e-mails para ele ficam bloqueados e o histórico mostra "Servidor do lead recusou o e-mail (5.7.1)"

#### Scenario: Endereço não existe
- **WHEN** chega uma devolução com `Status: 5.1.1`
- **THEN** o lead sai das sequências com o motivo "Endereço de e-mail não existe (5.1.1)"

### Requirement: Falha temporária não tira o lead
Falha temporária (4.x.x, atraso, caixa cheia 5.2.2) e falha sem motivo claro SHALL ser só registradas no histórico, e o lead continua na sequência.

#### Scenario: Caixa cheia
- **WHEN** chega uma devolução com `Status: 5.2.2`
- **THEN** a devolução é registrada e o lead continua na sequência

### Requirement: Sequência de destino após a devolução
Cada sequência SHALL poder indicar uma sequência de destino para quando o e-mail do lead voltar. O destino SHALL ser uma sequência mista ou de WhatsApp, diferente da própria. Na devolução definitiva, para cada sequência encerrada que tenha destino, o lead SHALL ser inscrito na sequência de destino. Se a inscrição falhar (ex.: lead já passou por ela, destino inativo), o histórico do lead SHALL registrar o motivo.

#### Scenario: Passar para a sequência de LinkedIn
- **WHEN** o e-mail de um lead da sequência "Fluxo 1" volta com 5.7.1 e o "Fluxo 1" tem como destino "Contato por LinkedIn"
- **THEN** o lead sai do "Fluxo 1", entra em "Contato por LinkedIn" e o histórico registra as duas coisas

#### Scenario: Sem destino configurado
- **WHEN** o e-mail de um lead volta e a sequência dele não tem destino
- **THEN** o lead só sai da sequência, como antes

#### Scenario: Destino já percorrido pelo lead
- **WHEN** o lead já passou pela sequência de destino
- **THEN** ele não é reinscrito e o histórico diz por quê

### Requirement: E-mail devolvido não encerra sequência mista ou de WhatsApp
O motor MUST NOT encerrar uma sequência mista ou de WhatsApp só porque o e-mail do lead foi devolvido. Nessas sequências o lead SHALL ser tratado como sem e-mail: os blocos "Enviar e-mail" são pulados e os demais blocos rodam. Sequências de canal "e-mail" SHALL continuar encerrando o lead com e-mail devolvido.

#### Scenario: Lead devolvido na sequência de LinkedIn
- **WHEN** um lead com e-mail devolvido está numa sequência mista com blocos de LinkedIn e de e-mail
- **THEN** as tarefas de LinkedIn são criadas e os blocos de e-mail são pulados com "Lead sem e-mail"

### Requirement: Data das notificações de falha
A leitura das mensagens da caixa SHALL entender datas com comentário entre parênteses (ex.: `Thu, 10 Dec 2026 15:53:01 +0000 (GMT+00:00)`). Sem data legível, SHALL usar a data de chegada informada pelo servidor IMAP. A Caixa de entrada MUST NOT mostrar "31/12 21:00" por falha de leitura da data.

#### Scenario: Notificação do Postfix com data comentada
- **WHEN** chega uma notificação com `Date: Thu, 10 Dec 2026 15:53:01 +0000 (GMT+00:00)`
- **THEN** a Caixa de entrada mostra 10/12 12:53 (horário de Brasília)

### Requirement: Leitura automática alcança todas as mensagens novas
A leitura automática SHALL processar as mensagens novas de cada caixa ativa em lotes e gravar o ponto de leitura ao fim de cada lote, de modo que uma execução interrompida continue de onde parou. Se a caixa foi recriada no servidor e a numeração das mensagens recomeçou, a leitura SHALL recomeçar pelas mensagens mais recentes. A falha em uma mensagem ou em uma caixa MUST NOT impedir a leitura das demais. Mensagem relida MUST NOT gerar resposta ou devolução em duplicidade.

#### Scenario: Caixa com muitas mensagens
- **WHEN** chegam 100 mensagens desde a última leitura e a devolução é a mais recente
- **THEN** a devolução é tratada na mesma execução e o lead sai da sequência

#### Scenario: Caixa migrada de servidor
- **WHEN** o ponto de leitura gravado é maior que qualquer número de mensagem da caixa atual
- **THEN** a leitura recomeça pelas mensagens mais recentes e as devoluções são tratadas

#### Scenario: Execução interrompida
- **WHEN** a leitura é interrompida no meio da caixa
- **THEN** a próxima execução continua a partir do último lote concluído
