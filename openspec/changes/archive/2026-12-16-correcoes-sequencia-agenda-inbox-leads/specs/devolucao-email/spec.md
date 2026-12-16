## ADDED Requirements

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
