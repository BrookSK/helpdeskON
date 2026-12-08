## Decisões

- **Várias contas Zernio**: `zernio_connections` guarda a API key criptografada (`CredentialCrypto`, AES-256-GCM). `zernio_accounts` guarda as contas sociais de cada conexão e a flag `requires_approval` (padrão 1).
- **Aprovação fica no helpdeskON**, não no recurso `requiresApproval` da Zernio. O post só é criado na Zernio depois de aprovado, então nada é publicado sem aprovação e o relatório lê do nosso banco.
- **API v2 da Zernio** (`https://api.zernio.com/v2`) para contas, mídia e posts; **v1** (`https://zernio.com/api/v1`) para analytics, que é onde a documentação publica o dashboard.
- **Mídia**: o arquivo anexado é enviado à Zernio por upload pré-assinado (`/media/uploads`), sem depender de URL pública do servidor.
- **Idempotência**: `Idempotency-Key` = id do item + hash do payload; reenvio com o mesmo conteúdo não duplica o post.
- **Status**: `falhou` e `arquivado` são só do sistema (marketing não os define). Itens `agendado` consultam a Zernio (`GET /posts/{id}`) pelo cron ou botão para virar `publicado`/`falhou`.
- **Devolver item agendado**: pedir ajuste, rejeitar, devolver à aprovação ou excluir cancela o post na Zernio (`DELETE /posts/{id}`); se o cancelamento falhar a ação é recusada (evita publicar algo que foi devolvido).
- **Relatório**: `approval_type` (`manual`, `massa`, `dispensada`) e `approved_by/approved_at` gravados no item; rejeição e ajuste vêm do histórico.
- **Métricas**: `GET /analytics/dashboard` por perfil e rede; quando um perfil tem mais de uma conta da mesma rede os totais são do conjunto (aviso na tela). Seguidores vêm por conta (`followers.byAccount`).

## Riscos

- Os campos exatos de `GET /accounts` e de analytics foram lidos da documentação pública; a normalização é defensiva e deve ser conferida com uma API key real.
- Não foi possível testar contra a Zernio real neste ambiente (sem credenciais): os testes usam transporte HTTP simulado.
