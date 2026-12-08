## Why

O time publica manualmente nas redes sociais e controla aprovação por um fluxo que exige muitos campos (rede, responsável, aprovador, status, briefing). A Zernio permite conectar várias contas sociais (Instagram, LinkedIn etc.) e publicar/agendar por API. Cada conta Zernio inclui 2 conexões gratuitas, então o sistema precisa suportar várias contas Zernio (uma API key por conta).

## What Changes

- Cadastro de várias contas Zernio (API key criptografada) e importação das contas sociais de cada uma.
- Por conta social, um interruptor "exige aprovação" no painel admin.
- Formulário de nova publicação simplificado: título, data/hora, conta, tipo (post, carrossel, vídeo), legenda e anexos. Responsável vem do usuário logado; aprovador, status e briefing deixam de aparecer.
- Fluxo: enviar → (conta exige aprovação) aguardando aprovação → aprovado → agendado na Zernio → publicado; (conta dispensada) aprovado automaticamente e agendado na hora.
- Rejeitar/pedir ajuste devolve ao responsável e notifica; devolver um item agendado cancela o post na Zernio.
- Aprovação e arquivamento em massa; aba Painel (kanban visual por situação); aba Relatórios (aprovados por quem, rejeitados, ajustes, dispensados) com CSV.
- Métricas Sociais mostra seguidores e métricas das contas Zernio; sincronização por botão e pelo cron.
- Novos status `falhou` e `arquivado`.

Fora do escopo: webhooks da Zernio (o status é consultado por polling), remoção do Buffer, publicação em outras plataformas além das conectadas na Zernio.

## Impact

- Migration `183_zernio_integration.sql` (idempotente): tabelas `zernio_connections`, `zernio_accounts`; colunas novas em `marketing_items`; ENUM de status ampliado.
- Código: `ZernioApi`, `ZernioRules`, `ZernioPublisher`, `ZernioController`, modelos Zernio, `MarketingController`, `MarketingItem`, views de Marketing e Métricas Sociais, `cron_sync_all.php`.
