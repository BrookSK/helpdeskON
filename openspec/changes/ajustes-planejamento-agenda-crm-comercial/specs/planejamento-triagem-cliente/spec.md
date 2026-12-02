## ADDED Requirements

### Requirement: Equipe é avisada quando o cliente cria um card
Quando um usuário com papel cliente cria uma demanda, o sistema SHALL gerar um aviso no sistema para desenvolvedores e analistas ativos, além dos avisos que já existem para atendentes com acesso à empresa e administradores, e SHALL enviar WhatsApp e e-mail a quem tiver telefone ou e-mail cadastrado. O aviso MUST ter o link direto do card. Demandas criadas pela equipe MUST NOT gerar esse aviso extra.

#### Scenario: Cliente cria um card
- **WHEN** um cliente cria um card de suporte
- **THEN** cada desenvolvedor e analista ativo recebe um aviso "Cliente criou um card" com o nome do cliente e da empresa

#### Scenario: Demanda criada pela equipe
- **WHEN** um desenvolvedor cria uma demanda
- **THEN** analistas e outros desenvolvedores não recebem o aviso de card de cliente

### Requirement: Cards de clientes ficam em destaque até a triagem
O Dashboard (administrador, atendente, desenvolvedor e analista) e o Planejamento SHALL mostrar, em destaque, os cards ativos criados por clientes que estão sem responsável ou sem nenhuma data (início, fim e prazo). Cada item MUST mostrar título, empresa, cliente, há quanto tempo foi criado e o que falta, com botão para revisar. Cards com mais de 24 horas MUST ser sinalizados. Cards concluídos, negados ou arquivados MUST NOT aparecer. Desenvolvedores e analistas veem os cards de todas as empresas; atendentes respeitam o acesso por empresa.

#### Scenario: Card recém-criado
- **WHEN** um cliente cria um card
- **THEN** ele aparece no destaque com "Sem responsável" e "Sem data"

#### Scenario: Card triado
- **WHEN** alguém define o responsável e uma data
- **THEN** o card sai do destaque

#### Scenario: Responsável sem data
- **WHEN** o card tem responsável mas nenhuma data
- **THEN** ele continua no destaque com "Sem data"
