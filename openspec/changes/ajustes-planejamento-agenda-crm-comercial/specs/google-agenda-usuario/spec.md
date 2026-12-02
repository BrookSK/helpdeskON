## ADDED Requirements

### Requirement: Botão só existe com a integração configurada
O sistema SHALL mostrar "Conectar Google Agenda" (Planejamento e Agenda) somente quando o Client ID e o Client Secret do Google estiverem cadastrados em Configurações. Sem eles, nenhum botão, chave ou aviso do Google MUST aparecer.

#### Scenario: Não configurado
- **WHEN** o Client ID ou o Client Secret está vazio
- **THEN** nenhuma tela mostra o botão de conectar

#### Scenario: Configurado e não conectado
- **WHEN** o Client ID e o Client Secret estão preenchidos e o usuário não conectou
- **THEN** o usuário vê "Conectar Google Agenda"

### Requirement: Cada usuário conecta a própria conta
O usuário SHALL autorizar a própria conta Google com acesso somente leitura ao calendário. O sistema MUST validar o parâmetro `state` na volta do Google, guardar o refresh token e o access token criptografados, e permitir desconectar a qualquer momento, o que revoga o acesso e apaga o que foi guardado.

#### Scenario: Conexão concluída
- **WHEN** o usuário autoriza no Google e volta ao sistema com um `state` válido
- **THEN** a conexão é gravada e o usuário vê que está conectado

#### Scenario: State inválido
- **WHEN** a volta do Google traz um `state` diferente do guardado na sessão
- **THEN** nada é gravado e o usuário vê um aviso para tentar de novo

### Requirement: Eventos do Google no calendário do Planejamento
Para quem conectou, o calendário do Planejamento SHALL mostrar os eventos do Google Agenda da pessoa (somente leitura), no horário certo nas visões Dia e Semana e como itens de dia inteiro quando for o caso, com uma chave "Meu Google" para ocultá-los. Eventos cancelados ou recusados pelo usuário MUST NOT aparecer. Uma falha ao ler o Google MUST NOT quebrar o calendário: o sistema mostra um aviso discreto.

#### Scenario: Evento com horário
- **WHEN** o usuário conectado tem um evento às 14:00 no Google
- **THEN** a visão Dia mostra o evento às 14:00

#### Scenario: Autorização expirada
- **WHEN** o Google recusa a renovação do acesso
- **THEN** o calendário continua funcionando e mostra o aviso para reconectar
