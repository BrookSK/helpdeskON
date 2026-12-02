-- =====================================================================
-- 177_google_user_calendar_and_recurrence.sql
-- ---------------------------------------------------------------------
-- 1) Google Agenda POR USUÁRIO: cada pessoa conecta a própria conta e os
--    eventos dela aparecem no calendário do Planejamento (somente leitura).
--    Tabela user_google_accounts: um registro por usuário, com o refresh
--    token e o access token CRIPTOGRAFADOS (CredentialCrypto).
--
-- 2) Recorrência: cards do Planejamento e reuniões da Agenda criados com
--    "Repetir" ganham o mesmo recurrence_group (identifica a série). Cada
--    ocorrência é um registro independente, então editar ou excluir uma não
--    mexe nas outras.
--
-- Idempotente (CREATE TABLE IF NOT EXISTS + checagem no information_schema).
-- Compatível com MariaDB. Aplique no banco correto pela CONEXÃO (não força USE).
-- =====================================================================

CREATE TABLE IF NOT EXISTS user_google_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    google_email VARCHAR(190) NULL,
    refresh_token TEXT NOT NULL COMMENT 'criptografado (CredentialCrypto)',
    access_token TEXT NULL COMMENT 'criptografado (CredentialCrypto)',
    access_expires_at DATETIME NULL,
    calendar_id VARCHAR(190) NOT NULL DEFAULT 'primary',
    connected_at DATETIME NULL,
    last_error VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_google_user (user_id),
    CONSTRAINT fk_user_google_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planning_cards' AND COLUMN_NAME = 'recurrence_group');
SET @s := IF(@c = 0,
    "ALTER TABLE planning_cards ADD COLUMN recurrence_group VARCHAR(40) NULL COMMENT 'identifica a série de cards recorrentes'",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planning_cards' AND INDEX_NAME = 'idx_planning_recurrence');
SET @s := IF(@c = 0,
    "ALTER TABLE planning_cards ADD INDEX idx_planning_recurrence (recurrence_group)",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agenda_meetings' AND COLUMN_NAME = 'recurrence_group');
SET @s := IF(@c = 0,
    "ALTER TABLE agenda_meetings ADD COLUMN recurrence_group VARCHAR(40) NULL COMMENT 'identifica a série de reuniões recorrentes'",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agenda_meetings' AND INDEX_NAME = 'idx_agenda_recurrence');
SET @s := IF(@c = 0,
    "ALTER TABLE agenda_meetings ADD INDEX idx_agenda_recurrence (recurrence_group)",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Conferência
SELECT 'user_google_accounts' AS item, COUNT(*) AS registros FROM user_google_accounts
UNION ALL
SELECT 'planning_cards.recurrence_group', COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planning_cards' AND COLUMN_NAME = 'recurrence_group'
UNION ALL
SELECT 'agenda_meetings.recurrence_group', COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agenda_meetings' AND COLUMN_NAME = 'recurrence_group';
