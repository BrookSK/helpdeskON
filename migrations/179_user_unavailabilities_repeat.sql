-- =====================================================================
-- 179_user_unavailabilities_repeat.sql
-- ---------------------------------------------------------------------
-- Indisponibilidade recorrente (ex.: todo dia útil das 16:30 às 17:30).
--
-- - repeat_days: dias da semana em que repete, 1 = segunda ... 7 = domingo,
--   separados por vírgula ("1,2,3,4,5" = segunda a sexta). NULL = não repete.
-- - repeat_until: último dia da repetição (inclusive). NULL = sem fim.
--
-- Em uma indisponibilidade que repete, start_at/end_at guardam a PRIMEIRA
-- ocorrência (data de início + horários, no mesmo dia). Cada dia que casa com
-- repeat_days gera a mesma janela de horário, a partir dessa data.
--
-- Idempotente (checa information_schema antes do ALTER). Compatível com MariaDB.
-- Aplique depois da 178.
-- =====================================================================

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_unavailabilities' AND COLUMN_NAME = 'repeat_days');
SET @s := IF(@c = 0,
    "ALTER TABLE user_unavailabilities
        ADD COLUMN repeat_days VARCHAR(20) NULL COMMENT 'Dias da semana (1=seg..7=dom, separados por virgula); NULL = nao repete' AFTER all_day,
        ADD COLUMN repeat_until DATE NULL COMMENT 'Ultimo dia da repeticao; NULL = sem fim' AFTER repeat_days",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Conferência
SELECT COLUMN_NAME AS coluna, COLUMN_TYPE AS tipo
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_unavailabilities' AND COLUMN_NAME IN ('repeat_days', 'repeat_until');
