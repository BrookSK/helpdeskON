## 1. Banco
- [x] 1.1 Migration 183 idempotente (conexões, contas, colunas do item, novos status)

## 2. Backend
- [x] 2.1 ZernioApi (contas, mídia, posts, analytics) com transporte injetável
- [x] 2.2 ZernioRules (tipos, payload, aprovação, relatório)
- [x] 2.3 ZernioPublisher (agendar, cancelar, sincronizar status)
- [x] 2.4 Modelos ZernioConnection/ZernioAccount
- [x] 2.5 ZernioController (contas, aprovação por conta, sync de posts e métricas)
- [x] 2.6 MarketingController: submit, aprovação (manual/massa), bulkApprove, bulkArchive, retryPublish, report
- [x] 2.7 Cron: status de publicação e métricas

## 3. Interface
- [x] 3.1 Formulário simplificado
- [x] 3.2 Modal Contas Zernio (admin)
- [x] 3.3 Painel kanban, seleção em massa e Relatórios
- [x] 3.4 Métricas Sociais: seção Zernio

## 4. Testes
- [x] 4.1 Unit: ZernioRules, ZernioApi
- [x] 4.2 Integration: fluxo Zernio com HTTP simulado
