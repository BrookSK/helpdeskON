# Alterações recentes

## Meus Leads
- Nova aba **Descadastrados**: lead descadastrado sai de Ativos e não conta como lead ativo.
- Abas sem sobreposição: Ativos, Descadastrados e Arquivados.

## Quadro do CRM (kanban)
- Cada coluna abre com 50 cards, com o botão **Carregar mais** no fim.
- O número da coluna mostra o total real.
- A busca e o filtro por etiqueta do quadro consultam o banco e acham cards ainda não carregados.
- A animação do arraste foi mantida.
- O card fica exatamente onde foi solto, também depois de recarregar.
- Se a gravação falha, o card volta para o lugar e aparece um aviso.
- As colunas Fechado, Ganho e Convertido pedem "quem fechou".

## E-mails das sequências
- E-mail que falha (ex.: limite do servidor) não é mais pulado. O lead fica no mesmo e-mail até ele sair.
- Os reenvios vão na frente dos envios novos da mesma conta.
- Os e-mails saem na ordem da sequência, mantendo o intervalo entre eles.
- Ao bater no limite, a conta para de tentar naquela rodada e tenta de novo em 1 hora.
- Endereço inexistente: a falha fica registrada e o lead segue.
- Depois de 3 dias tentando, o lead para com a falha visível.
- O último e-mail da sequência não encerra o lead sem ter sido enviado.
- "Executar só esta etapa" num bloco de e-mail agora envia de verdade.

## WhatsApp das sequências
- O sistema consulta e envia com o código do país (55) e tenta o celular com e sem o 9.
- Leads de planilha marcados por engano como "Número sem WhatsApp" voltam para a mensagem 1 (migration 182).
- "Tentar de novo" e a correção do telefone reenviam a partir da primeira mensagem que falhou.
- A linha do lead avisa quando um WhatsApp não saiu e a sequência seguiu adiante.

## Importação de planilha
- Telefone que já tem o 55 fica como veio; sem o 55, o código é acrescentado.

## Apresentação
- Botão **Baixar** ao lado de "Enviar logo" em cada cliente que tem logo.

## Para publicar
- Rodar `php -l`, a suíte PHPUnit (`run_tests.bat`) e a suíte Playwright (`run_e2e.bat`). Ainda não foram rodadas: não havia PHP nesta máquina.
- Aplicar a migration `182_requeue_whatsapp_sem_ddi.sql` depois de subir o código.
