## Context

O item de Marketing (`marketing_items`) tem uma conta Zernio (`zernio_account_id`), um tipo (`post_type`, texto) e anexos (`marketing_attachments`). O fluxo de aprovação, histórico, kanban e relatórios dependem desse item. `ZernioPublisher::schedule` sobe os anexos de mídia para a Zernio e cria o post com `ZernioRules::buildPayload`.

O servidor local não tem GD, Imagick nem FFmpeg. O FFmpeg é opcional em produção (`RecordingMedia::ffmpegBin`).

## Decisions

- **Um item por conta+formato.** Manter o item como unidade preserva aprovação por conta, histórico, kanban e relatórios sem mexer no banco. A tela cria os itens chamando as rotas que já existem (`marketing/create`, `marketing/upload`, `marketing/submit`); só a orquestração é nova.
- **Formatos numa regra pura (`SocialFormatRules`).** Plataforma → formatos, com `post_type`, mídia aceita, quantidade, proporções (a primeira é a padrão) e limites de vídeo. A mesma tabela vai para o navegador (JSON) e valida no servidor.
- **Imagem cortada no navegador (canvas).** Não depende de extensão no servidor, e o usuário vê e ajusta o corte. Exporta JPEG 0,9 no tamanho do formato; transparência vira fundo branco.
- **Vídeo ajustado no servidor só com FFmpeg (`VideoReframer`).** Recodificar vídeo no navegador exigiria FFmpeg em WebAssembly (dezenas de MB). Com FFmpeg: `scale ... force_original_aspect_ratio=increase,crop` (preencher) ou `decrease,pad` (bordas), H.264/AAC. O ajuste roda depois do upload, sobre o anexo do item, e troca o arquivo. Sem FFmpeg, a tela avisa e envia o original.
- **Novos tipos sem migration.** `post_type` é VARCHAR(20): entram `story`, `reel`, `short`, `document`. `image`/`carousel`/`video` continuam como estão.
- **Mídia por tipo (`ZernioRules::selectMedia`).** `document` usa só PDF/PPT/DOC; os outros, só imagem/vídeo. Assim um PDF de briefing anexado não é publicado.
- **Story e Reel do Facebook e opções do TikTok ficam de fora.** A documentação da Zernio lida não traz os campos; publicar formato errado é pior do que não oferecer.

## Risks / Trade-offs

- Ajustar vídeo grande com FFmpeg na requisição pode demorar. Limitado a 200 MB (limite de upload atual) e com tempo de execução estendido; se falhar, o original fica e o erro é mostrado.
- O mock da pré-visualização é uma aproximação do visual de cada rede, não uma captura fiel.
- Itens criados juntos não ficam ligados entre si: editar um não muda os outros.
