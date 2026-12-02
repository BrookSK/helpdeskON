## ADDED Requirements

### Requirement: E-mails contados por responsável
O Dashboard Comercial SHALL contar os e-mails enviados a partir de `email_messages`, a mesma fonte do Dashboard CRM, creditando cada e-mail a: quem enviou, quando o e-mail é manual; senão o dono do lead; senão quem inscreveu o lead na sequência; senão o dono da conta de envio. Envios antigos que só existem no histórico sem registro rastreado MUST ser creditados a quem enviou, sem contar em dobro os que têm registro rastreado.

#### Scenario: Captação automática
- **WHEN** a sequência de uma campanha envia e-mails para leads cujo dono é a pessoa da campanha, usando uma conta de envio que pertence a um administrador
- **THEN** os e-mails contam para a pessoa da campanha e não para o administrador

#### Scenario: Período
- **WHEN** o usuário filtra um período
- **THEN** só entram os e-mails enviados nele (falhas pela data de criação)

### Requirement: Comparativo mostra a equipe comercial
O comparativo por pessoa, os totais e o gráfico mensal SHALL incluir por padrão apenas usuários com papel comercial ou marketing. O administrador SHALL poder incluir administradores marcando "Incluir administradores" ou escolher uma pessoa no filtro "Usuário". Usuários não administradores MUST ver apenas os próprios números. A tela SHALL oferecer atalhos de período: mês atual, mês passado, últimos 30 dias e todo o período.

#### Scenario: Padrão
- **WHEN** o administrador abre o Dashboard Comercial sem filtros
- **THEN** a tabela lista só a equipe comercial e os administradores não aparecem

#### Scenario: Pessoa escolhida
- **WHEN** o administrador escolhe um administrador no filtro "Usuário"
- **THEN** a tabela mostra apenas essa pessoa
