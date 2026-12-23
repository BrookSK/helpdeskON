## Context

`AsaasApi` já faz `GET /payments`, com a chave de cada conta em `finance_accounts`. A cobrança traz só o id do cliente. A tela que lê todas as cobranças das contas (Controle Financeiro) é exclusiva do super administrador.

## Decisions

- **Direto do Asaas, não do banco**: a importação do Controle Financeiro traz só as 100 primeiras cobranças e não atualiza o status, então não bateria com a tela do Asaas.
- **Vencida é o que o Asaas marca como `OVERDUE`**. Cobrança em negativação tem outro status e não entra na lista de vencidas.
- **Permissão por `isSuperAdmin`**: `canAccess('developer', 'financial_admin')` devolve verdadeiro, mas a tela barra o desenvolvedor.
- **Leitura isolada**: `AsaasChargeQuery` só chama métodos GET, e os testes usam um Asaas falso que quebra se outro método for chamado.
- **Chave**: fica em `AsaasApi`. O erro devolvido vem do código HTTP; o texto do Asaas não é repassado nem registrado.
- **Conta inteira ou erro**: se uma página falha, a conta aparece como não consultada e o total como parcial.
- **Total**: separado por conta, para conferir com cada tela do Asaas. Conta sandbox fica fora do total e chave repetida é consultada uma vez.
- **Filtro de cliente**: feito no servidor pelo nome (sem diferenciar acento) ou CPF/CNPJ completo.

## Risks

- Muitas cobranças deixam a resposta lenta: 100 por chamada, com teto de 5.000 por conta.
