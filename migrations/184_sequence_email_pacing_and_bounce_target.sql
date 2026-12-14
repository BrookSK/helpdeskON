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
-- Um único ALTER (as três colunas entram juntas ou nenhuma). Se já foi aplicada,
-- avisa "Duplicate column name" e pode ser ignorado. Não usa information_schema
-- (o usuário do banco em produção não tem acesso).
-- Aplique no banco correto pela CONEXÃO (não força USE).
-- =====================================================================

ALTER TABLE email_sequences
    ADD COLUMN email_batch_size SMALLINT UNSIGNED NOT NULL DEFAULT 8 COMMENT 'E-mail: no máximo N envios por conta a cada intervalo',
    ADD COLUMN email_batch_interval_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'E-mail: intervalo do lote (min)',
    ADD COLUMN bounce_target_sequence_id INT NULL DEFAULT NULL COMMENT 'Sequência de destino quando o e-mail do lead voltar';

-- Conferência
SELECT id, name, email_batch_size, email_batch_interval_minutes, bounce_target_sequence_id FROM email_sequences ORDER BY id;
