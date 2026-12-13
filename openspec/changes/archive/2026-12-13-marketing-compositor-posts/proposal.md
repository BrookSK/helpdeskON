## Why

Criar uma publicação no Marketing hoje é um pop-up cru: título, conta, tipo (post, carrossel, vídeo), legenda e anexos. Não dá para ver como o post vai ficar, não há os formatos de cada rede (Story, Reel, Short, documento do LinkedIn) e a pessoa precisa redimensionar a arte fora do sistema antes de subir. Um post para três redes vira três cadastros manuais.

A Zernio já aceita esses formatos (`contentType: "story"` no Instagram, Short automático no YouTube para vídeo vertical de até 3 min, documento PDF no LinkedIn).

## What Changes

- **Nova tela "Nova publicação"** (`marketing/compose`) no lugar do pop-up para criar. O pop-up continua para abrir, editar e aprovar itens existentes.
- **Várias contas de uma vez:** a pessoa marca as contas e, para cada uma, escolhe o formato da rede. Ao salvar, cada conta+formato vira um item próprio, que segue o fluxo de aprovação de hoje.
- **Formatos por rede:** Instagram (Feed, Carrossel, Story, Reel), Facebook (Feed, Carrossel, Vídeo), LinkedIn (Imagem, Várias imagens, Vídeo, Documento PDF), YouTube (Vídeo, Short), TikTok (Vídeo) e um formato genérico para as demais.
- **Pré-visualização:** para cada conta+formato, um mock da rede (card do feed, tela de Story/Reel, post do LinkedIn, player do YouTube) com a mídia, a legenda e o nome/foto da conta. Avisos de legenda acima do limite da rede.
- **Imagem ajustada automaticamente:** a imagem é cortada no navegador para o tamanho do formato (ex.: 1080×1350 no feed, 1080×1920 no Story). A pessoa pode arrastar o enquadramento, dar zoom ou escolher "encaixar com bordas".
- **Vídeo:** o sistema confere proporção, duração e tamanho do formato. Se o servidor tiver FFmpeg, ajusta a proporção (corta ou coloca bordas); se não tiver, avisa antes de enviar.
- **Publicação:** novos tipos `story`, `reel`, `short` e `document` no payload da Zernio; título do vídeo no YouTube vem do título da publicação.

Fora do escopo: acompanhamento de posts, comentários e respostas automáticas (change `marketing-comentarios-respostas`); Story e Reel do Facebook e opções avançadas do TikTok (campos da Zernio ainda não confirmados).

## Capabilities

### New Capabilities
- `marketing-compositor`: criação de publicações com formatos por rede, pré-visualização e ajuste de mídia.

### Modified Capabilities

## Impact

- Novo: `app/core/SocialFormatRules.php`, `app/core/VideoReframer.php`, `app/views/marketing/compose.php`, `public/assets/js/marketing-compose.js`.
- `ZernioRules` (tipos, seleção de mídia, payload), `ZernioPublisher` (mídia por tipo), `MarketingController` (`compose`, `formats`, `reframeVideo`), `MarketingRules` (documento), `app/views/marketing/index.php` e `_modals.php` (botão e tipos).
- Sem migration: `marketing_items.post_type` já é texto.
