-- =====================================================================
-- 180_user_unavailabilities_repeat_simple.sql
-- ---------------------------------------------------------------------
-- Mesma coluna da 179 (indisponibilidade recorrente), sem consultar o
-- information_schema (o usuario do banco de producao nao tem acesso a ele).
-- Use ESTA no lugar da 179. Rode UMA vez: se as colunas ja existirem, o banco
-- responde "Duplicate column name" e nada e alterado.
--
-- - repeat_days: dias da semana, 1 = segunda ... 7 = domingo, separados por
--   virgula ("1,2,3,4,5" = segunda a sexta). NULL = nao repete.
-- - repeat_until: ultimo dia da repeticao (inclusive). NULL = sem fim.
-- =====================================================================

ALTER TABLE user_unavailabilities
    ADD COLUMN repeat_days VARCHAR(20) NULL COMMENT 'Dias da semana (1=seg..7=dom, separados por virgula); NULL = nao repete' AFTER all_day,
    ADD COLUMN repeat_until DATE NULL COMMENT 'Ultimo dia da repeticao; NULL = sem fim' AFTER repeat_days;
