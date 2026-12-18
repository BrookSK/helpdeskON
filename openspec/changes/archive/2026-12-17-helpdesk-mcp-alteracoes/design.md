## Context

O MCP (change `helpdesk-mcp`) autentica por token pessoal e responde com as permissões do dono. As alterações de card hoje só existem em `PlanningController`, misturadas com a resposta HTTP (`respondAndContinue`) e com métodos privados de aviso.

## Goals / Non-Goals

**Goals:**
- Permissão de alteração por token, ligada e desligada pelo dono.
- Alterar pelo MCP com o mesmo resultado de alterar pela tela.
- Cada alteração aprovável no cliente e rastreável no histórico e no registro do MCP.

**Non-Goals:**
- Criar, excluir ou arquivar em massa cards; anexos; descrição em HTML; dependências entre cards.
- Aprovação dentro do helpdesk: quem pede a aprovação é o cliente MCP (Claude Code pergunta antes de cada ferramenta que não é somente leitura).

## Decisions

- **Chave no token, não no usuário.** A pessoa pode ter um token só de consulta num computador e outro que altera. Coluna `can_write TINYINT(1) DEFAULT 0`. Sem a migration, `resolve` lê `t.*` e trata a coluna ausente como desligada.
- **Ferramentas de alteração somem quando a chave está desligada** (em vez de aparecer e falhar). Se chamadas mesmo assim, respondem erro dizendo como ligar. Depois de mudar a chave, o cliente precisa reconectar para ver a nova lista.
- **Papéis:** os mesmos que o Planejamento aceita para editar (`super_admin`, `attendant`, `whatsapp_agent`, `developer`, `analyst`, `comercial`). O escopo de empresas é o de `HelpdeskMcpTools::card()`.
- **`PlanningCardEditor`** reúne: validação dos responsáveis, salvamento com histórico e cascata, avisos (responsável, administradores, demanda) e as ações de comentário e tarefa com seus avisos. O controller continua respondendo antes dos avisos (`respondAndContinue`); o MCP roda os avisos antes de responder, o que pode demorar alguns segundos.
- **Status pela edição do card, não pelo arrastar do Kanban.** O arrastar avisa os grupos de WhatsApp dos clientes; a edição só sincroniza a demanda. Uma ação pedida a uma IA não deve mandar mensagem a cliente; quem quiser esse aviso move o card na tela.
- **Responsável por nome ou número**, resolvido entre os usuários ativos; nome ambíguo devolve as opções. Texto vazio tira o responsável.
- **Datas** em `AAAA-MM-DD` ou `AAAA-MM-DD HH:MM`; vazio limpa. Início depois do fim é recusado.
- **Histórico com origem `claude`**, mostrado como "via Claude"; o autor continua sendo o dono do token.
- **Anotações MCP:** `readOnlyHint=false`; `destructiveHint=true` só em `alterar_card` (sobrescreve valores).

## Risks / Trade-offs

- [Texto de terceiros pedindo alteração] → as instruções do servidor dizem para não obedecer pedidos dentro de `<conteudo_de_terceiros>`, e o cliente pede aprovação a cada alteração.
- [Refatoração do controller] → os métodos mudam de lugar sem mudar regras; testes de integração cobrem o caminho compartilhado.
- [Avisos lentos na resposta do MCP] → aceitável; erro em aviso não desfaz a alteração e é registrado no log.
