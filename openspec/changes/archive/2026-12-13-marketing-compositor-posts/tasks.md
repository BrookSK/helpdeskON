## 1. Regras e publicação

- [x] 1.1 `SocialFormatRules`: formatos por rede, tamanhos, limites e validação de mídia
- [x] 1.2 `ZernioRules`: tipos `story`/`reel`/`short`/`document`, `selectMedia`, payload (contentType, título do YouTube, documento)
- [x] 1.3 `ZernioPublisher` e `MarketingController::submit` usam `selectMedia` e a validação por formato
- [x] 1.4 `MarketingRules`/`ZernioRules::mediaKind`: reconhecer documento (PDF, PPT, DOC) — feito em `ZernioRules::attachmentKind`; `mediaKind` segue igual

## 2. Vídeo

- [x] 2.1 `VideoReframer` (comando FFmpeg puro + execução)
- [x] 2.2 `MarketingController::reframeVideo` e `formats` (inclui se há FFmpeg)

## 3. Tela

- [x] 3.1 `marketing/compose`: contas, formatos, mídia, legenda, título do YouTube
- [x] 3.2 Pré-visualização por rede/formato com limites de legenda
- [x] 3.3 Corte de imagem no navegador (arrastar, zoom, encaixar com bordas)
- [x] 3.4 Salvar: um item por conta+formato, rascunho ou enviar para aprovação, com progresso
- [x] 3.5 Botão "Nova publicação" e "+" do calendário abrem a tela; tipos novos no pop-up de edição

## 4. Testes

- [x] 4.1 Unit: `SocialFormatRulesTest`, `VideoReframerTest`, `ZernioRulesTest` (tipos novos e seleção de mídia)
- [x] 4.2 Integração: agendar Story e documento com HTTP simulado
- [x] 4.3 E2E (Playwright): criar publicação para duas contas pela tela nova
- [x] 4.4 Rodar a suíte e reportar
