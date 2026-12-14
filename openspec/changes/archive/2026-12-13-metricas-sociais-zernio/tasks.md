## 1. Dados

- [x] 1.1 Migration 185: `social_metrics_cache`
- [x] 1.2 `ZernioApi`: dashboard com top posts e período; analytics de um post
- [x] 1.3 `SocialMetricsRules` (pura): período, variação, resumo, série diária, interações
- [x] 1.4 `SocialMetricsService`: consulta por perfil+rede com cache, destaques, erros por conta

## 2. Tela

- [x] 2.1 `social/metrics` e `social/metricsData`; menu e `buffer/dashboard` apontam para a nova tela
- [x] 2.2 Resumo explicado, gráfico dia a dia, tabela por conta, destaques, avisos
- [x] 2.3 Foto de perfil com inicial quando não carrega (Nova publicação)

## 3. Testes

- [x] 3.1 Unit: `SocialMetricsRulesTest`
- [x] 3.2 Integração: serviço com HTTP simulado (cache, conta com erro, só Zernio)
- [x] 3.3 E2E: tela com dados simulados
- [x] 3.4 Rodar a suíte e reportar
