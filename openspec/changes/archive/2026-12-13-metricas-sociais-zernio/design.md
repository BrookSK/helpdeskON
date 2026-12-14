## Context

A Zernio tem `GET /v1/analytics/dashboard` (perfil, rede, período de até 366 dias, `compare=previous_period`, top posts) e `GET /v1/analytics?postId=` (legenda, miniatura e link de um post). Cada conta local (`zernio_accounts`) tem conexão (API key), `zernio_profile_id`, `platform` e `zernio_account_id`.

## Decisions

- **Nova tela, não remendo.** A tela atual tem três fontes misturadas e muito código de Buffer. Uma view nova só com Zernio é mais simples de ler e manter. O menu e o endereço antigo apontam para ela.
- **Consulta ao vivo com cache de 15 min** (`social_metrics_cache`, chave = conexão+perfil+rede+período). Período livre exige consulta à Zernio; o cache evita esperar e gastar limite a cada clique. "Atualizar" ignora o cache.
- **Uma consulta por perfil+rede.** O dashboard da Zernio soma por perfil e rede; seguidores vêm por conta (`followers.byAccount`). Contas do mesmo perfil e rede compartilham os totais; a tabela por conta mostra os seguidores de cada uma.
- **Regras puras em `SocialMetricsRules`:** período (padrão, atalhos, limite), variação percentual, soma do resumo, interações = curtidas + comentários + compartilhamentos + salvos, série diária somada por dia.
- **Destaques:** só as 5 melhores publicações recebem `GET /v1/analytics?postId=` (legenda, miniatura, link), também em cache. Publicações feitas pelo sistema usam o título do item de Marketing.

## Risks / Trade-offs

- A Zernio pode atrasar métricas (`dataAsOf`); a tela mostra a data dos dados.
- Totais de contas da mesma rede no mesmo perfil não podem ser separados por conta (limitação da Zernio); a tabela avisa.
