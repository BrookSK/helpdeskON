-- =====================================================================
-- QUATRI (company_id 2) — Dois ajustes pedidos pelo Caio (14 e 15/12/2026)
-- Entram no #547 (Contas a Pagar — permissão do valor e histórico), o card
-- aberto que começa agora (16/12 a 18/12):
--   1) Resumo da proposta (PDF) na mesma ordem da criação da proposta
--   2) Tela de Comissões: separar Automação, LED e Orçamentista
-- Acrescenta os dois blocos no final da descrição e inclui os assuntos no
-- título. Só mexe se o #547 ainda estiver ABERTO (não altera card em
-- andamento/homologação). Não mexe em datas, status nem responsável.
-- Pode rodar de novo sem duplicar.
-- =====================================================================

SET NAMES utf8mb4;
START TRANSACTION;

-- ---------------------------------------------------------------------
-- Descrição: dois itens adicionais
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description = CONCAT(COALESCE(description, ''),
'<p><br></p><p><strong>Itens adicionais — pedidos do Caio (14 e 15/12/2026)</strong></p>',
'<p><em>Dois ajustes pequenos que entraram neste card por serem para agora. Não têm relação com a permissão do valor; podem ser feitos e testados separadamente.</em></p>',

'<p><br></p><p><strong>Item adicional 1 — Resumo da proposta (PDF) na ordem da proposta</strong></p>',
'<p><strong>Problema</strong></p>',
'<p>• No PDF da proposta, a seção "Resumo da proposta" lista as soluções com o valor na frente (ex.: Som ambiente - Magna, Rede Wi-Fi - Ubiquiti, CFTV - Intelbras, Automação áudio, vídeo, ar, iluminação e persiana - Prestige/Essence, Home theater - AAT/Denon, Som ambiente - AAT - Área social, Instalação TV - ELG, Rack).</p>',
'<p>• A ordem desse resumo não segue a ordem em que os itens foram colocados na criação da proposta. Fica "embaralhado". Segundo o Caio, isso acontece há muito tempo.</p>',
'<p><strong>O que fazer</strong></p>',
'<p>1. Ordenar os itens do "Resumo da proposta" na mesma ordem em que foram colocados na criação da proposta (a mesma ordem em que aparecem no corpo do PDF).</p>',
'<p>2. É só ordenação: não muda texto, valores, agrupamento nem total. Confirmado com o Caio em 14/12 ("acredito que apenas reorganizar").</p>',
'<p>3. Onde mexer (levantamento de novembro, confirmar): o PDF é montado em beERP.API/Views/Proposta/PropostaPDF.cshtml e convertido por PropostaGeracaoService. Verificar de onde vem a lista do resumo e por que ela sai em outra ordem (provavelmente um agrupamento sem ordenação ou ordenado por outro campo).</p>',
'<p>4. Usar o campo de ordem/sequência dos itens ou soluções do orçamento, se existir. Se não existir, usar a ordem de inclusão (código do item). Vale para o layout novo e o antigo.</p>',
'<p><strong>Critérios de aceite</strong></p>',
'<p>☐ Gerar a proposta de um orçamento com várias soluções: o "Resumo da proposta" mostra as soluções na mesma ordem da tela de criação e do corpo do PDF.</p>',
'<p>☐ Valores de cada linha e total continuam iguais aos de antes.</p>',
'<p>☐ Mudar a ordem dos itens no orçamento e gerar de novo: o resumo acompanha a nova ordem.</p>',
'<p>☐ Funciona nos dois layouts de proposta (novo e antigo).</p>',

'<p><br></p><p><strong>Item adicional 2 — Tela de Comissões: separar Automação, LED e Orçamentista</strong></p>',
'<p><em>Ajuste na tela de Comissões já entregue (card #410). O Caio disse que a tela "está muito boa"; o pedido é só separar os totais.</em></p>',
'<p><strong>Problema</strong></p>',
'<p>• O "Total vendido" do topo soma também os contratos em que o vendedor foi só orçamentista. Exemplo do print do Caio (dezembro): Total vendido R$ 661.120,00 = R$ 118.900,00 como Consultor 1 + R$ 542.220,00 como orçamentista (#37349 R$ 65.700,00 e #37387 R$ 476.520,00).</p>',
'<p>• A tela não separa venda de Automação de venda de LED. A métrica de comissão é diferente e o LED não entra na meta.</p>',
'<p><strong>O que fazer: três indicadores separados no painel</strong></p>',
'<p>1. <strong>Vendas de Automação:</strong> total dos contratos vendidos pelo vendedor no mês (papel de consultor/vendedor). É só este total que entra na meta e no % atingido.</p>',
'<p>2. <strong>Vendas de LED:</strong> total vendido de painéis de LED, mostrado separado. Não entra na meta de Automação.</p>',
'<p>3. <strong>Orçamentista:</strong> total dos contratos em que ele participou como orçamentista e que foram vendidos por outra pessoa. Comissão específica de 0,5%. Esse valor não entra nos totais nem na meta dos outros indicadores.</p>',
'<p>4. Trocar o "Total vendido" único pelos três totais (ou manter um total geral só se ficar claro que é a soma dos três; confirmar no layout).</p>',
'<p>5. A comissão apurada também separada pelos três grupos, para o vendedor saber quanto vem de cada um.</p>',
'<p>6. O "Detalhamento por orçamento" continua embaixo, como está hoje (orçamento, papel, venda, margem, base, lucratividade, performance, taxa, apurado). Se der, mostrar em cada linha a qual grupo ela pertence (Automação, LED ou Orçamentista).</p>',
'<p><strong>Pontos para conferir no código</strong></p>',
'<p>• Como identificar LED: pelo segmento do orçamento (categoria LED no orc_n_categoriaSegmento) ou pelos itens de painel de LED dentro do orçamento? Ver em aberto.</p>',
'<p>• No print, o #37387 (orçamentista, R$ 476.520,00) saiu com taxa de 0,22% (R$ 1.048,34), e não 0,5% (seria R$ 2.382,60). O #37349 saiu certo, com 0,5%. Verificar o motivo (rateio entre orçamentistas, teto ou erro) e explicar ou corrigir.</p>',
'<p>• No print, a Meta aparece R$ 0,00 e o % atingido 0%. Conferir se a meta do mês não está cadastrada para ele ou se a tela não está lendo a meta.</p>',
'<p>• No topo aparece Pago R$ 0,00, mas na Apuração mensal aparece Pago R$ 3.200,70. Conferir se os dois "Pago" medem a mesma coisa e deixar coerente.</p>',
'<p><strong>Critérios de aceite</strong></p>',
'<p>☐ Com os dados do print: Orçamentista mostra R$ 542.220,00 e não entra no total de Automação nem na meta.</p>',
'<p>☐ Um contrato de LED vendido pelo consultor aparece em Vendas de LED e não soma em Vendas de Automação nem no % da meta.</p>',
'<p>☐ O % atingido usa só Vendas de Automação.</p>',
'<p>☐ Contratos de orçamentista são comissionados a 0,5% (ou a regra explicada, se houver exceção).</p>',
'<p>☐ O detalhamento por orçamento continua listando todos os contratos, como hoje.</p>',
'<p>☐ Um comercial continua vendo só as próprias comissões.</p>',
'<p><strong>Em aberto (confirmar com o Caio/Vitor)</strong></p>',
'<p>• Qual é a comissão das vendas de LED (percentual e regras), já que não entra na meta?</p>',
'<p>• Orçamento que tem Automação e LED juntos: separa por item ou conta tudo num grupo só?</p>',
'<p>• Venda em que ele é consultor e orçamentista ao mesmo tempo: conta só como venda?</p>',

'<p><br></p><p><strong>Origem:</strong> mensagens do Caio no WhatsApp para o Lucas Vacari em 14/12/2026 (resumo da proposta) e 15/12/2026 (tela de comissões, a pedido do Vitor), com prints do resumo da proposta e da tela de comissões.</p>')
WHERE id = 547 AND company_id = 2
  AND status IN ('open', 'waiting_client')
  AND COALESCE(description, '') NOT LIKE '%Itens adicionais — pedidos do Caio (14 e 15/12/2026)%';

-- ---------------------------------------------------------------------
-- Título: inclui os dois assuntos
-- ---------------------------------------------------------------------
UPDATE planning_cards
SET title = LEFT(CONCAT(title, ' + Resumo da proposta na ordem + Comissões (Automação, LED e Orçamentista)'), 255)
WHERE id = 547 AND company_id = 2
  AND status IN ('open', 'waiting_client')
  AND title NOT LIKE '%Resumo da proposta na ordem%' COLLATE utf8mb4_unicode_ci;

COMMIT;

-- ---------------------------------------------------------------------
-- Conferência: título novo e tem_ajustes_caio = 1
-- (se vier 0, o #547 já não estava aberto e nada foi alterado: me avise)
-- ---------------------------------------------------------------------
SELECT pc.id, pc.title, pc.status,
       DATE_FORMAT(pc.start_date, '%d/%m/%Y') AS inicio,
       DATE_FORMAT(pc.end_date, '%d/%m/%Y') AS fim,
       (pc.description LIKE '%Itens adicionais — pedidos do Caio (14 e 15/12/2026)%') AS tem_ajustes_caio
FROM planning_cards pc
WHERE pc.id = 547 AND pc.company_id = 2;
