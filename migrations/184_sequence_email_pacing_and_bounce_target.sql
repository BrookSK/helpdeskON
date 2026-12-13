-- =====================================================================
-- 184_sequence_email_pacing_and_bounce_target.sql
-- ---------------------------------------------------------------------
-- Ritmo de envio de e-mail e sequência de destino após devolução
-- (change OpenSpec: ritmo-email-e-devolucao-sequencias).
--
-- Colunas novas em email_sequences:
--   email_batch_size              no máximo N e-mails de sequência por conta...
--   email_batch_interval_minutes  ...a cada M minutos (janela deslizante).
--                                 0 em qualquer um = sem ritmo.
--                                 Padrão para todas (inclusive as existentes): 8 a cada 10 min.
--   bounce_target_sequence_id     quando o e-mail do lead voltar (definitivo), o lead
--                                 sai desta sequência e entra nesta (ex.: LinkedIn).
--                                 NULL = só sai.
--
-- Idempotente (checa information_schema) para reexecução segura.
-- Aplique no banco correto pela CONEXÃO (não força USE).
-- =====================================================================

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_sequences' AND COLUMN_NAME = 'email_batch_size');
SET @s := IF(@c = 0,
    "ALTER TABLE email_sequences ADD COLUMN email_batch_size SMALLINT UNSIGNED NOT NULL DEFAULT 8 COMMENT 'E-mail: no máximo N envios por conta a cada intervalo'",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_sequences' AND COLUMN_NAME = 'email_batch_interval_minutes');
SET @s := IF(@c = 0,
    "ALTER TABLE email_sequences ADD COLUMN email_batch_interval_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'E-mail: intervalo do lote (min)'",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_sequences' AND COLUMN_NAME = 'bounce_target_sequence_id');
SET @s := IF(@c = 0,
    "ALTER TABLE email_sequences ADD COLUMN bounce_target_sequence_id INT NULL DEFAULT NULL COMMENT 'Sequência de destino quando o e-mail do lead voltar'",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Conferência
SELECT id, name, email_batch_size, email_batch_interval_minutes, bounce_target_sequence_id FROM email_sequences ORDER BY id;
