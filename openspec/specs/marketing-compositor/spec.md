# marketing-compositor Specification

## Purpose

TBD - created by archiving change marketing-compositor-posts. Update Purpose after archive.

## Requirements

### Requirement: Tela de nova publicação
O Marketing SHALL ter uma tela própria para criar publicações, aberta pelo botão "Nova publicação" e pelo "+" do calendário (com a data já preenchida). A tela SHALL reunir título, data e horário, contas, formatos, mídia, legenda e pré-visualização. Itens existentes SHALL abrir na tela de revisão. O pop-up SHALL continuar para criar demandas internas e para o agendamento pelo Buffer.

#### Scenario: Criar a partir do calendário
- **WHEN** o usuário clica no "+" do dia 15 no calendário
- **THEN** abre a tela de nova publicação com a data 15 preenchida

#### Scenario: Abrir um item existente
- **WHEN** o usuário clica num post do calendário, do painel ou de uma lista
- **THEN** abre a tela de revisão daquele post

### Requirement: Várias contas e formatos por rede
A tela SHALL listar as contas Zernio ativas e permitir marcar várias. Para cada conta marcada o usuário SHALL escolher um formato da rede da conta:
- Instagram: Feed, Carrossel, Story, Reel.
- Facebook: Feed, Carrossel, Vídeo.
- LinkedIn: Imagem, Várias imagens, Vídeo, Documento (PDF).
- YouTube: Vídeo, Short.
- TikTok: Vídeo.
- Outras redes: Imagem, Carrossel, Vídeo, sem ajuste de proporção.

Ao salvar, cada conta+formato SHALL virar um item de Marketing próprio, com a mídia ajustada ao formato, e seguir o fluxo de aprovação atual da conta.

#### Scenario: Mesmo conteúdo em três lugares
- **WHEN** o usuário marca Instagram (Feed), Instagram (Story) e LinkedIn (Imagem), sobe uma imagem e envia para aprovação
- **THEN** são criados três itens, cada um com a imagem no tamanho do seu formato, e cada um segue a aprovação da sua conta

### Requirement: Pré-visualização por formato
Para cada conta+formato a tela SHALL mostrar uma pré-visualização no estilo da rede, com o nome e a foto da conta, a mídia já ajustada e a legenda como a rede mostra (cortada com "mais" quando longa). A tela SHALL avisar quando a legenda passa do limite da rede e quando o formato não mostra legenda (Story).

#### Scenario: Legenda longa no LinkedIn
- **WHEN** a legenda tem mais de 3.000 caracteres e o LinkedIn está marcado
- **THEN** a pré-visualização do LinkedIn avisa que a legenda passa do limite

### Requirement: Imagem ajustada ao formato
Cada imagem SHALL ser ajustada no navegador para o tamanho do formato antes do envio (Feed do Instagram 1080×1350, Story e Reel 1080×1920, Imagem do LinkedIn 1200×627, entre outros). O padrão SHALL ser preencher o quadro cortando o excesso pelo centro. O usuário SHALL poder arrastar o enquadramento, dar zoom ou escolher "encaixar com bordas". A imagem enviada SHALL ser JPEG.

#### Scenario: Arte quadrada no Story
- **WHEN** o usuário sobe uma arte 2000×2000 e marca Instagram Story
- **THEN** a pré-visualização mostra a arte em 9:16 e o item recebe uma imagem 1080×1920

### Requirement: Vídeo conferido e ajustado
A tela SHALL conferir a proporção, a duração e o tamanho de cada vídeo contra o formato (ex.: Reel de 3 s a 15 min e até 300 MB; Story até 60 s; Short até 3 min e vertical) e mostrar os problemas antes de enviar. Quando a proporção não bate e o servidor tem FFmpeg, o sistema SHALL ajustar o vídeo para o tamanho do formato, cortando ou com bordas conforme a escolha. Sem FFmpeg, a tela SHALL avisar que o vídeo vai como está.

#### Scenario: Vídeo horizontal como Reel com FFmpeg
- **WHEN** o usuário sobe um vídeo 1920×1080 de 40 s para Reel e o servidor tem FFmpeg
- **THEN** o item recebe o vídeo em 1080×1920

#### Scenario: Story longo demais
- **WHEN** o vídeo do Story tem 90 s
- **THEN** a tela mostra que o Story aceita até 60 s e não deixa enviar esse formato

### Requirement: Publicação no formato escolhido
Ao agendar na Zernio, o item SHALL ser enviado no formato escolhido: Story do Instagram com `contentType: "story"`; Reel como vídeo único com `shareToFeed`; vídeo e Short do YouTube com o título da publicação (até 100 caracteres); documento do LinkedIn como mídia `document` com o título do documento. Só a mídia que o formato usa SHALL ser enviada (um PDF de referência anexado não vai num post de imagem).

#### Scenario: Story do Instagram
- **WHEN** um item Story do Instagram é agendado
- **THEN** o post é criado na Zernio com `platformSpecificData.contentType = "story"`

#### Scenario: PDF de referência num post de imagem
- **WHEN** um item de imagem tem a arte e um PDF de briefing anexados
- **THEN** só a arte é enviada à Zernio
