## Context

O e-mail do lead mora em `whatsapp_contacts.lead_email`. O card criado à mão não tem `contact_id`, então não havia onde guardar o e-mail.

## Decisions

- **Não criar coluna de e-mail no card.** Seria uma segunda fonte do mesmo dado. O e-mail cria ou encontra o lead pelo `LeadResolver`, o mesmo caminho da importação de planilha.
- **Só o e-mail dispara o vínculo.** Card só com nome ou telefone continua como hoje.
- **Conferir antes de gravar.** `LeadResolver::find` localiza o lead sem efeito colateral, para recusar duplicidade antes de criar qualquer coisa.
- **Telefone de um lead com outro e-mail é recusado.** O `LeadResolver` não troca o e-mail existente, e o digitado se perderia sem aviso.
- **Lead excluído volta**, como na importação. Se já tinha card no quadro, "Novo Card" reaproveita esse card.

## Risks / Trade-offs

- Sem nenhuma instância de WhatsApp cadastrada não dá para criar lead: o sistema avisa e não cria o card.
