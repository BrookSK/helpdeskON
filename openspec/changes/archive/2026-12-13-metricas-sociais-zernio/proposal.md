## Why

A tela "Métricas Sociais" mistura três fontes: o Buffer, a integração antiga direta com Meta/LinkedIn e, no fim da página, a Zernio. O usuário não sabe o que é cada número nem de onde vem, e o período padrão é de 365 dias. Hoje as contas são todas da Zernio, então os dados devem vir 100% dela.

Também na tela "Nova publicação" a foto de perfil das contas aparece como imagem quebrada quando o link da rede expira.

## What Changes

- **Métricas Sociais só com a Zernio.** Nova tela (`social/metrics`), no lugar do menu atual. `buffer/dashboard` passa a abrir a nova tela. Buffer e Meta/LinkedIn direto saem da tela (o código antigo fica, sem uso no menu).
- **Período curto:** padrão 7 dias, atalhos 7, 14, 30 e 90 dias e período personalizado (máximo 366 dias, limite da Zernio). Comparação com o período anterior de mesmo tamanho.
- **Leitura clara:**
  - Resumo com seguidores (e novos no período), alcance, impressões, visualizações, interações e taxa de engajamento; cada número com explicação curta e a variação contra o período anterior em texto ("▲ 12% vs. 7 dias anteriores").
  - Gráfico dia a dia com a métrica escolhida.
  - Tabela por conta (rede, seguidores, novos, alcance, impressões, interações, engajamento), clicável para filtrar.
  - Publicações que mais se destacaram, com legenda e imagem quando a Zernio informa, e link para o post.
  - Aviso claro de conta sem dados ou com erro, com o motivo.
  - "Dados da Zernio · atualizado às HH:MM" e botão para atualizar.
- **Cache de 15 minutos** por consulta à Zernio, para a tela abrir rápido sem estourar limite da API.
- **Foto de perfil:** quando a foto não carrega, aparece a inicial da conta, sem ícone de imagem quebrada.

## Capabilities

### New Capabilities
- `metricas-sociais`: painel de métricas das redes vindo da Zernio.

### Modified Capabilities

## Impact

- Migration 185 (junto com os comentários): `social_metrics_cache`.
- `ZernioApi` (dashboard com top posts, analytics por post), `SocialMetricsRules` (pura), `SocialMetricsService`, `SocialController::metrics/metricsData`, view `social/metrics.php`, menu, `BufferController::dashboard` redireciona.
- `marketing-compose.js` e `compose.php` (foto de perfil).
