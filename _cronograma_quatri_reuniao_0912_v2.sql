-- =====================================================================
-- QUATRI (company_id 2) — Reunião de 09/12/2026 — v2
-- https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT
--
-- Substitui a v1. Serve tanto se a v1 já rodou quanto se não rodou:
--   * Cria o card novo do ajuste do Checklist de fechamento (o #565 já está
--     em homologação e não recebe mais ajustes). 10/12 a 12/12/2026.
--   * #565: tira o bloco da reunião de 09/12, se a v1 tiver colocado.
--   * #421: o aviso passa a apontar para o card novo.
--   * #530, #682, #413, #763: acrescenta o bloco da reunião (se a v1 já
--     colocou, não faz nada).
-- Não mexe em datas, status nem responsáveis dos cards que já existem.
-- Em transação. Pode rodar de novo sem duplicar nada.
-- =====================================================================

SET NAMES utf8mb4;
START TRANSACTION;

SET @campagna := (SELECT id FROM users WHERE name LIKE 'Lucas Campagna%' AND is_active = 1 ORDER BY id LIMIT 1);
SET @author   := COALESCE(@campagna, (SELECT id FROM users WHERE role = 'super_admin' AND is_active = 1 ORDER BY id LIMIT 1));

-- ---------------------------------------------------------------------
-- Card novo: ajuste do Checklist de fechamento (referência #565)
-- ---------------------------------------------------------------------
INSERT INTO planning_cards (title, description, company_id, assigned_to, created_by, priority, status, position,
  start_date, end_date, due_date, client_start_date, client_end_date, predecessor_id, predecessor_lag_days)
SELECT
  'Checklist de fechamento: lançamentos só vão para o Contas a Receber depois de faturados - Linha do CX',
  CONCAT(
  '<p><strong>Relacionado ao card #565 (Checklist de fechamento de vendas)</strong>, que já está em homologação e não recebe mais ajustes. Este card é o ajuste pedido na reunião de 09/12/2026.</p>',
  '<p><br></p>',
  '<p><strong>Como está hoje (#565 em homologação)</strong></p>',
  '<p>• A tela de checklist de fechamento só marca os passos. Ao abrir, mostra à direita as condições negociadas (parcelas, valores, forma de pagamento e datas).</p>',
  '<p>• Ao gerar o contrato, os lançamentos continuam indo direto para o Contas a Receber.</p>',
  '<p><br></p>',
  '<p><strong>O que mudar</strong></p>',
  '<p>1. Ao gerar o contrato, os lançamentos deixam de ir direto para o Contas a Receber. Vão para a tela do checklist de fechamento, que vira a etapa de faturamento.</p>',
  '<p>2. Nessa tela o financeiro revisa as parcelas, os valores, a forma de pagamento e as datas, emite os boletos e confirma com o cliente.</p>',
  '<p>3. Permitir ajustar o valor das parcelas nessa tela, se precisar.</p>',
  '<p>4. Quando o financeiro marca o contrato como faturado, os lançamentos entram no Contas a Receber. Antes disso não aparecem lá, nem nos totais de "a receber".</p>',
  '<p>5. O mesmo modelo vai ser usado depois em Compras, com a tela "Aprovação de contas" antes do Contas a Pagar (card #530). Vale fazer pensando em reaproveitar.</p>',
  '<p><br></p>',
  '<p><strong>Por que</strong></p>',
  '<p>• O comercial lança coisas que ainda não estão confirmadas e elas aparecem como a receber. Exemplo citado: R$ 3 mil aparecendo para receber, com a data do dia 20 ainda a confirmar com o cliente. O financeiro só quer ver no Contas a Receber o que já foi faturado, com boleto emitido e confirmado com o cliente.</p>',
  '<p>• É o mesmo pedido do item "A faturar" registrado no card #421 (reunião de 27/11 com a Jéssica).</p>',
  '<p><br></p>',
  '<p><strong>Critérios de aceite (como testar)</strong></p>',
  '<p>☐ Gerar um contrato novo: as parcelas aparecem no checklist de fechamento e não aparecem no Contas a Receber.</p>',
  '<p>☐ Ajustar o valor de uma parcela no checklist: o valor novo é o que vai para o Contas a Receber.</p>',
  '<p>☐ Marcar como faturado: as parcelas passam a aparecer no Contas a Receber, uma vez só, com valores, datas e forma de pagamento revisados.</p>',
  '<p>☐ Contrato cancelado antes de faturar não deixa nenhum lançamento no Contas a Receber.</p>',
  '<p>☐ Contratos que já estão no Contas a Receber hoje continuam lá como estão.</p>',
  '<p><br></p>',
  '<p><strong>Em aberto — confirmar com o cliente</strong></p>',
  '<p>• Quem pode marcar como faturado: só o financeiro?</p>',
  '<p>• Dá para faturar só parte das parcelas de um contrato, ou é tudo de uma vez?</p>',
  '<p><br></p>',
  '<p><strong>Reunião:</strong> <a href="https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT" target="_blank">09/12/2026 — Compras, Expedição e Financeiro</a>. Trechos: tela intermediária por volta de 18:21 a 19:44; checklist e faturamento por volta de 26:30 a 29:20 ("eu não quero que vá direto para o contas a receber").</p>',
  '<p><strong>Atenção, desenvolvedor:</strong> assista aos trechos citados antes de começar, para confirmar o pedido, e verifique se algum ponto já não foi resolvido em outra demanda.</p>'
  ),
  2, @campagna, @author, 'high', 'open', 0,
  '2026-12-10 09:00:00', '2026-12-12 18:30:00', '2026-12-12 18:30:00', NULL, NULL, NULL, 0
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM planning_cards
  WHERE company_id = 2
    AND title = 'Checklist de fechamento: lançamentos só vão para o Contas a Receber depois de faturados - Linha do CX' COLLATE utf8mb4_unicode_ci
);

SET @novo := (SELECT id FROM planning_cards
  WHERE company_id = 2
    AND title = 'Checklist de fechamento: lançamentos só vão para o Contas a Receber depois de faturados - Linha do CX' COLLATE utf8mb4_unicode_ci
  ORDER BY id LIMIT 1);

-- ---------------------------------------------------------------------
-- #565: remove o bloco da reunião de 09/12, se a v1 tiver colocado
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description =
  CASE
    WHEN LOCATE('<p><br></p><p><strong>Atualização — reunião de 09/12/2026', description) > 0
      THEN LEFT(description, LOCATE('<p><br></p><p><strong>Atualização — reunião de 09/12/2026', description) - 1)
    ELSE LEFT(description, LOCATE('<p><strong>Atualização — reunião de 09/12/2026', description) - 1)
  END
WHERE id = 565 AND company_id = 2
  AND description LIKE '%Atualização — reunião de 09/12/2026%';

-- ---------------------------------------------------------------------
-- #421: aviso apontando para o card novo (troca o aviso da v1, se houver)
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description = CONCAT(
  CASE
    WHEN LOCATE('<p><br></p><p><strong>Atualização — reunião de 09/12/2026', COALESCE(description, '')) > 0
      THEN LEFT(description, LOCATE('<p><br></p><p><strong>Atualização — reunião de 09/12/2026', description) - 1)
    WHEN LOCATE('<p><strong>Atualização — reunião de 09/12/2026', COALESCE(description, '')) > 0
      THEN LEFT(description, LOCATE('<p><strong>Atualização — reunião de 09/12/2026', description) - 1)
    ELSE COALESCE(description, '')
  END,
  '<p><br></p><p><strong>Atualização — reunião de 09/12/2026 (Quatri)</strong></p>',
  '<p>• O item "A faturar" deste card vai ser feito no card #', @novo, ' (ajuste do Checklist de fechamento): ao gerar o contrato, os lançamentos vão para a tela do checklist e só entram no Contas a Receber depois de marcados como faturados. Os detalhes estão no card #', @novo, '.</p>',
  '<p>• A emissão de boleto deste card deve funcionar a partir dessa tela.</p>',
  '<p><strong>Reunião:</strong> <a href="https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT" target="_blank">09/12/2026 — Compras, Expedição e Financeiro</a>, por volta de 26:30 a 29:20.</p>')
WHERE id = 421 AND company_id = 2 AND @novo IS NOT NULL
  AND COALESCE(description, '') NOT LIKE '%(ajuste do Checklist de fechamento)%';

-- ---------------------------------------------------------------------
-- #530 — Compras — Lançamento financeiro (NF, pagamento) e cartão
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description = CONCAT(COALESCE(description, ''),
'<p><br></p><p><strong>Atualização — reunião de 09/12/2026 (Quatri)</strong></p>',
'<p>O Ciro é o novo responsável por Compras e ainda está mapeando o sistema. Os pontos abaixo já foram confirmados como correções. O resto do fluxo de compras sai da reunião de fluxograma (ver #682).</p>',
'<p><strong>1. Campo "Código do fornecedor" no pedido de compra</strong></p>',
'<p>• A Quatri usa esse campo para gravar o número do pedido do fornecedor (ex.: SO4951) e depois rastrear o pedido na expedição e no recebimento.</p>',
'<p>• Não mudar o comportamento do campo. Trocar o nome para "Código do pedido / NF", porque às vezes o fornecedor manda só a nota.</p>',
'<p>• O Narciso ficou de confirmar no código se o campo é texto livre ou o código do cadastro do fornecedor. Se for do cadastro, tem que vir preenchido sozinho ao escolher o fornecedor.</p>',
'<p><strong>2. Forma de pagamento no pedido de compra</strong></p>',
'<p>• Hoje a lista mostra também as formas usadas no comercial (ex.: o cartão da operadora das vendas). Mostrar só as formas de pagamento de compras.</p>',
'<p><strong>3. Bug: datas do pedido não chegam ao Contas a Pagar</strong></p>',
'<p>• As datas cadastradas nas condições de pagamento do pedido não estão indo para o Contas a Pagar. Ao fazer o pedido, nenhum lançamento é gerado. Hoje a Silvia está lançando e corrigindo à mão.</p>',
'<p><strong>4. Tela intermediária "Aprovação de contas" antes do Contas a Pagar</strong></p>',
'<p>• Mesmo modelo da etapa de faturamento do Contas a Receber (tela do Checklist de fechamento, #565, com o ajuste do card criado em 09/12).</p>',
'<p>• O pedido não vai direto para o Contas a Pagar. Vai para essa tela, onde o financeiro (Silvia) confere a nota, o pedido, as datas e as formas de pagamento.</p>',
'<p>• Ao aprovar, o lançamento entra no Contas a Pagar e Compras é avisado de que a conta foi liberada. Se a nota veio errada, o financeiro avisa Compras antes de aprovar.</p>',
'<p>• Hoje quem aprova é o Vitor, e ele quer sair dessa função.</p>',
'<p>• A aprovação de contas é uma tela separada do DRE por pedido/contrato. O Narciso perguntou se juntava as duas; a resposta foi manter separadas, porque o financeiro entra nela só para aprovar.</p>',
'<p><strong>5. Tudo do pedido vai junto para o financeiro</strong></p>',
'<p>• Além das datas, o número da nota fiscal, o pedido e os arquivos. O financeiro precisa abrir a NF e o pedido a partir do lançamento.</p>',
'<p><strong>6. Dash de Compras: quadro das três datas</strong></p>',
'<p>• Quadro com as três datas de pagamento de compras (8, 18 e 28) e o valor total a pagar em cada data. O Vitor pediu para antecipar.</p>',
'<p>• Verificar se já está em homologação (o Vacari ficou de conferir e dar retorno ao Ciro). Os dados vêm do Contas a Pagar.</p>',
'<p><strong>Reunião:</strong> <a href="https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT" target="_blank">09/12/2026 — Compras, Expedição e Financeiro</a>. Trechos: campo do fornecedor por volta de 3:51 a 6:37; forma de pagamento por volta de 6:39; datas e tela de aprovação por volta de 7:14 a 9:11; Dash de Compras por volta de 16:31 a 18:21; NF e pedido para o financeiro e tela separada por volta de 20:44 a 23:07.</p>',
'<p><strong>Atenção, desenvolvedor:</strong> assista aos trechos citados antes de começar, para confirmar o pedido, e verifique se algum ponto já não foi resolvido em outra demanda.</p>')
WHERE id = 530 AND company_id = 2
  AND COALESCE(description, '') NOT LIKE '%Atualização — reunião de 09/12/2026%';

-- ---------------------------------------------------------------------
-- #682 — Setor de Compras / Fabricação
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description = CONCAT(COALESCE(description, ''),
'<p><br></p><p><strong>Atualização — reunião de 09/12/2026 (Quatri)</strong></p>',
'<p>• O Ciro é o novo responsável por Compras. Ele está conhecendo o sistema e, quando estiver pronto, volta com a lista completa, para não pedir coisas que depois precisem ser refeitas. As correções já confirmadas estão no #530.</p>',
'<p><strong>Próximo passo: reunião do fluxo de compras</strong></p>',
'<p>• Reunião só sobre o fluxo de compras, com o Ciro, o Lucas Narciso e o Lucas Vacari (prevista para 10/12 ou 11/12). Sai dela um fluxograma, que também vai servir para treinar a equipe.</p>',
'<p><strong>Ideias já citadas para o fluxo (confirmar no fluxograma)</strong></p>',
'<p>• Card de compra que acompanha tudo, da solicitação até a finalização, como o card da gestão de obra: guarda histórico, conversa, fotos, proposta, mapa comparativo e concorrência. Hoje a solicitação fecha e o pedido não carrega a informação dela.</p>',
'<p>• Um projeto pode ter vários pedidos ligados a ele, com todo o histórico num lugar só.</p>',
'<p>• Ao abrir um fornecedor, ver todo o histórico dele.</p>',
'<p>• Histórico de preço por fornecedor e produto. Não existe hoje. Serve para negociar com fornecedor e para contratos guarda-chuva de 12 meses.</p>',
'<p>• Regra: nada de compra fora do sistema. Tudo passa pelo fluxo e fica registrado.</p>',
'<p><strong>Pedido avulso: relatório de fornecedores</strong></p>',
'<p>• Lista com todos os dados do cadastro de fornecedores (nome, telefone, e-mail, representante e o que mais tiver) para o Ciro trabalhar. Pode ser extraída direto do banco.</p>',
'<p>• A limpeza dos cadastros duplicados fica com a Quatri.</p>',
'<p><strong>Reunião:</strong> <a href="https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT" target="_blank">09/12/2026 — Compras, Expedição e Financeiro</a>. Trechos: Ciro em Compras por volta de 1:13; reunião do fluxograma por volta de 15:00 a 16:27; card de compra com histórico por volta de 23:51 a 24:31; histórico de preço por volta de 24:31 a 26:30; relatório de fornecedores por volta de 29:31 a 30:13.</p>',
'<p><strong>Atenção, desenvolvedor:</strong> assista aos trechos citados antes de começar, para confirmar o pedido, e verifique se algum ponto já não foi resolvido em outra demanda.</p>')
WHERE id = 682 AND company_id = 2
  AND COALESCE(description, '') NOT LIKE '%Atualização — reunião de 09/12/2026%';

-- ---------------------------------------------------------------------
-- #413 — 2.1 Expedição — Pedido Quatri / Produção
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description = CONCAT(COALESCE(description, ''),
'<p><br></p><p><strong>Atualização — reunião de 09/12/2026 (Quatri)</strong></p>',
'<p>Esta reunião trouxe os ajustes da Expedição que estavam aguardando a Quatri. Ela responde às dúvidas de 14/10 sobre as colunas "A Comprar" e "A Alocar".</p>',
'<p><strong>Colunas da tela de Expedição (nova ordem)</strong></p>',
'<p>1. Aguardando recebimento</p>',
'<p>2. A separar</p>',
'<p>3. Separado</p>',
'<p>4. Expedido</p>',
'<p><strong>O que sai</strong></p>',
'<p>• "A comprar": o responsável pela expedição não precisa saber o que falta comprar.</p>',
'<p>• "Recebido": não faz parte do trabalho dele. Para conferir, ele usa a tela de recebimento.</p>',
'<p>• "Sem vínculo": deixa de existir, porque toda compra passa a ser obrigatoriamente vinculada a um cliente ou obra (ver o fluxo de compras no #682).</p>',
'<p><strong>Aguardando recebimento</strong></p>',
'<p>• Hoje o botão do card pede para vincular uma OS. Não é isso: tem que abrir a tela de recebimento daquele pedido, para dar entrada no estoque. Nessa etapa não se vincula OS.</p>',
'<p><strong>A separar, Separado e Expedido</strong></p>',
'<p>• As três são ligadas à OS. "A separar" nasce quando a OS é criada; "Separado" é quando confirma a retirada do material; "Expedido" é quando o material saiu.</p>',
'<p><strong>Modo tela cheia</strong></p>',
'<p>• Botão que recolhe a barra lateral e o resto da tela e mostra só os cards. A ideia é deixar a tela fixa num monitor na expedição, como um painel de pedidos de lanchonete.</p>',
'<p><strong>Reunião:</strong> <a href="https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT" target="_blank">09/12/2026 — Compras, Expedição e Financeiro</a>. Trechos: colunas e recebimento por volta de 9:11 a 12:41; separado e expedido por volta de 12:41 a 13:30; tela cheia por volta de 13:30 a 14:52.</p>',
'<p><strong>Atenção, desenvolvedor:</strong> assista aos trechos citados antes de começar, para confirmar o pedido, e verifique se algum ponto já não foi resolvido em outra demanda.</p>')
WHERE id = 413 AND company_id = 2
  AND COALESCE(description, '') NOT LIKE '%Atualização — reunião de 09/12/2026%';

-- ---------------------------------------------------------------------
-- #763 — Ajustes da reunião com o Vitor (comissão)
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description = CONCAT(COALESCE(description, ''),
'<p><br></p><p><strong>Atualização — reunião de 09/12/2026 (Quatri)</strong></p>',
'<p><strong>Comissão não aparece para o comercial</strong></p>',
'<p>• No Financeiro, a comissão aparece para o Vitor, mas não aparece para o pessoal do comercial, que é quem recebe a comissão.</p>',
'<p>• O Vacari conferiu na reunião e a tela de comissão não está nos níveis de permissão. A regra deve estar fixa no código.</p>',
'<p>• Corrigir para que cada comercial veja a própria comissão, com acesso controlado pelo nível de permissão. Manter a regra de que um comercial não vê a comissão do outro.</p>',
'<p><strong>Reunião:</strong> <a href="https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT" target="_blank">09/12/2026 — Compras, Expedição e Financeiro</a>, por volta de 18:21 a 20:40.</p>',
'<p><strong>Atenção, desenvolvedor:</strong> assista ao trecho citado antes de começar, para confirmar o pedido, e verifique se algum ponto já não foi resolvido em outra demanda.</p>')
WHERE id = 763 AND company_id = 2
  AND COALESCE(description, '') NOT LIKE '%Atualização — reunião de 09/12/2026%';

COMMIT;

-- ---------------------------------------------------------------------
-- Conferência
--   card novo: aparece com 10/12 a 12/12 e atendente Lucas Campagna
--   #565: tem_bloco_0912 = 0
--   #421, #530, #682, #413, #763: tem_bloco_0912 = 1
-- ---------------------------------------------------------------------
SELECT pc.id, pc.title, pc.status, pc.priority,
       DATE_FORMAT(pc.start_date, '%d/%m/%Y %H:%i') AS inicio,
       DATE_FORMAT(pc.end_date,   '%d/%m/%Y %H:%i') AS fim,
       u.name AS atendente,
       (pc.description LIKE '%reunião de 09/12/2026%') AS tem_bloco_0912
FROM planning_cards pc
LEFT JOIN users u ON u.id = pc.assigned_to
WHERE pc.company_id = 2
  AND (pc.id IN (565, 421, 530, 682, 413, 763) OR pc.id = @novo)
ORDER BY pc.id;
