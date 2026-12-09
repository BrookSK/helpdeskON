-- =====================================================================
-- QUATRI (company_id 2) — Reunião de 09/12/2026 — v4
-- 1) Tira do card #763 (em andamento) o bloco "Atualização — reunião de
--    09/12/2026" colocado pela v1/v2. O texto que já existia antes fica igual.
-- 2) Leva o pedido da comissão para o #530 (Compras — Lançamento financeiro),
--    o próximo card aberto do cronograma (09/12 a 15/12): acrescenta o bloco
--    da comissão e inclui no título "+ Comissão visível para o comercial".
--    Só mexe no #530 se ele ainda NÃO estiver em andamento/homologação.
-- Não mexe em datas, status nem responsáveis.
-- Pode rodar de novo sem efeito.
-- =====================================================================

SET NAMES utf8mb4;
START TRANSACTION;

-- ---------------------------------------------------------------------
-- 1) #763: remove o bloco da reunião de 09/12
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description =
  CASE
    WHEN LOCATE('<p><br></p><p><strong>Atualização — reunião de 09/12/2026', description) > 0
      THEN LEFT(description, LOCATE('<p><br></p><p><strong>Atualização — reunião de 09/12/2026', description) - 1)
    ELSE LEFT(description, LOCATE('<p><strong>Atualização — reunião de 09/12/2026', description) - 1)
  END
WHERE id = 763 AND company_id = 2
  AND description LIKE '%Atualização — reunião de 09/12/2026%';

-- ---------------------------------------------------------------------
-- 2a) #530: bloco da comissão no final da descrição
-- ---------------------------------------------------------------------
UPDATE planning_cards SET description = CONCAT(COALESCE(description, ''),
'<p><br></p><p><strong>Item adicional — Comissão visível para o comercial no Financeiro (reunião de 09/12/2026)</strong></p>',
'<p><em>Prioridade: fazer junto com este card. Entrou aqui porque o card onde o assunto de comissão estava (#763) já está em andamento.</em></p>',
'<p><strong>Problema</strong></p>',
'<p>• No Financeiro, a comissão aparece para o Vitor, mas não aparece para o pessoal do comercial, que é quem recebe a comissão.</p>',
'<p>• O Vacari conferiu na reunião e a tela de comissão não está nos níveis de permissão. O Narciso também achou que a regra está fixa no código, e não na permissão.</p>',
'<p><strong>O que fazer</strong></p>',
'<p>1. Achar no código onde o acesso à tela/menu de comissão do Financeiro é decidido (provavelmente uma checagem fixa de perfil ou usuário) e trocar por uma permissão que apareça nos níveis de permissão.</p>',
'<p>2. Liberar essa permissão para o perfil do comercial.</p>',
'<p>3. Cada comercial vê só a própria comissão. Um comercial não pode ver a comissão nem a venda de outro (regra do Vitor desde 14/10). A checagem tem que valer também na API, não só esconder o menu.</p>',
'<p>4. Quem já vê tudo hoje (Vitor e gestão) continua vendo tudo.</p>',
'<p><strong>Critérios de aceite (como testar)</strong></p>',
'<p>☐ Usuário do comercial com a permissão nova vê o menu e a tela de comissão, só com as comissões dele.</p>',
'<p>☐ Sem a permissão, o menu não aparece e a API recusa o acesso.</p>',
'<p>☐ Um comercial não consegue ver a comissão de outro, nem pela tela nem pela API.</p>',
'<p>☐ O Vitor continua vendo as comissões de todos.</p>',
'<p><strong>Reunião:</strong> <a href="https://fathom.video/share/QdVwG_HrsgRbvh6LxXB7w4-UDYrW-HyT" target="_blank">09/12/2026 — Compras, Expedição e Financeiro</a>, por volta de 18:21 a 20:40.</p>',
'<p><strong>Atenção, desenvolvedor:</strong> assista ao trecho citado antes de começar, para confirmar o pedido, e verifique se algum ponto já não foi resolvido em outra demanda.</p>')
WHERE id = 530 AND company_id = 2
  AND status NOT IN ('in_progress', 'em_homologacao', 'aprovado_producao', 'completed', 'archived', 'denied')
  AND COALESCE(description, '') NOT LIKE '%Comissão visível para o comercial no Financeiro%';

-- ---------------------------------------------------------------------
-- 2b) #530: inclui a comissão no título
-- ---------------------------------------------------------------------
UPDATE planning_cards
SET title = LEFT(CONCAT(title, ' + Comissão visível para o comercial'), 255)
WHERE id = 530 AND company_id = 2
  AND status NOT IN ('in_progress', 'em_homologacao', 'aprovado_producao', 'completed', 'archived', 'denied')
  AND title NOT LIKE '%Comissão visível para o comercial%' COLLATE utf8mb4_unicode_ci;

COMMIT;

-- ---------------------------------------------------------------------
-- Conferência
--   #763: tem_bloco_0912 = 0
--   #530: titulo com "+ Comissão visível para o comercial" e tem_comissao = 1
--         (se vier 0, o #530 já estava em andamento e não foi alterado: me avise)
-- ---------------------------------------------------------------------
SELECT pc.id, pc.title, pc.status,
       DATE_FORMAT(pc.start_date, '%d/%m/%Y') AS inicio,
       DATE_FORMAT(pc.end_date, '%d/%m/%Y') AS fim,
       (pc.description LIKE '%reunião de 09/12/2026%') AS tem_bloco_0912,
       (pc.description LIKE '%Comissão visível para o comercial no Financeiro%') AS tem_comissao
FROM planning_cards pc
WHERE pc.company_id = 2 AND pc.id IN (763, 530)
ORDER BY pc.id;
