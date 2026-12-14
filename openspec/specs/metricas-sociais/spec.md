# metricas-sociais Specification

## Purpose

TBD - created by archiving change metricas-sociais-zernio. Update Purpose after archive.

## Requirements

### Requirement: Métricas só da Zernio
A tela "Métricas Sociais" SHALL mostrar apenas dados das contas conectadas pela Zernio, buscados na API de analytics da Zernio. Dados do Buffer e da integração direta antiga (Meta/LinkedIn) MUST NOT aparecer na tela. O endereço antigo (`buffer/dashboard`) SHALL abrir a nova tela.

#### Scenario: Conta antiga do Buffer
- **WHEN** existe um canal do Buffer e uma conta Zernio do Instagram
- **THEN** a tela mostra só a conta Zernio

### Requirement: Período curto com comparação
O período padrão SHALL ser os últimos 7 dias, com atalhos de 7, 14, 30 e 90 dias e período personalizado de até 366 dias. Cada número do resumo SHALL mostrar a variação contra o período anterior de mesmo tamanho.

#### Scenario: Abrir a tela
- **WHEN** o usuário abre Métricas Sociais
- **THEN** vê os últimos 7 dias, e cada número diz quanto subiu ou caiu em relação aos 7 dias anteriores

#### Scenario: Período maior que o permitido
- **WHEN** o usuário pede um período de 2 anos
- **THEN** o período é limitado a 366 dias e a tela avisa

### Requirement: Números explicados e por conta
O resumo SHALL ter seguidores (com novos no período), alcance, impressões, visualizações, interações (curtidas, comentários, compartilhamentos e salvos) e taxa de engajamento, cada um com uma explicação curta. A tela SHALL ter o gráfico dia a dia, a tabela por conta e as publicações que mais se destacaram. Uma conta sem dados ou com erro na Zernio SHALL aparecer com o motivo, sem esconder as outras.

#### Scenario: Uma conta com erro
- **WHEN** a Zernio responde erro para a conta do LinkedIn e dados para o Instagram
- **THEN** a tela mostra os números do Instagram e um aviso "LinkedIn: <motivo>"

### Requirement: Foto de perfil que não carrega
Na tela "Nova publicação", quando a foto de perfil de uma conta não carrega, SHALL aparecer a inicial do nome da conta no lugar, sem ícone de imagem quebrada.

#### Scenario: Link da foto expirado
- **WHEN** a URL da foto do Instagram expirou
- **THEN** o cartão da conta mostra a inicial em um círculo
