-- =====================================================================
-- 176_sales_activities.sql
-- ---------------------------------------------------------------------
-- Atividades do dia (comercial).
--
-- 1) Tabela sales_activities: atividades marcadas para um dia/horário
--    (responder cliente, ligar, follow-up, reunião, tarefa). Podem ser
--    criadas à mão na tela "Atividades do dia" ou automaticamente pela
--    sequência quando o lead responde (e-mail ou WhatsApp).
-- 2) Coluna email_sequences.reply_creates_activity: liga/desliga, por
--    sequência, a criação automática da atividade "Responder o cliente".
--    Padrão: ligado (1), inclusive nas sequências que já existem.
--
-- Idempotente (CREATE TABLE IF NOT EXISTS + checagem no information_schema).
-- Compatível com MariaDB. Aplique no banco correto pela CONEXÃO (não força USE).
-- =====================================================================

CREATE TABLE IF NOT EXISTS sales_activities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    activity_type VARCHAR(30) NOT NULL DEFAULT 'task' COMMENT 'reply | call | followup | meeting | task',
    channel VARCHAR(20) NULL COMMENT 'email | whatsapp (atividades de resposta)',
    notes TEXT NULL,
    due_at DATETIME NOT NULL COMMENT 'Dia e horário marcados',
    status VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open | done',
    source VARCHAR(30) NOT NULL DEFAULT 'manual' COMMENT 'manual | sequence_reply',
    contact_id INT NULL COMMENT 'Lead do CRM (whatsapp_contacts)',
    sequence_id INT NULL COMMENT 'Sequência que gerou a atividade',
    assigned_to INT NULL COMMENT 'Responsável',
    created_by INT NULL,
    done_at DATETIME NULL,
    done_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_sales_act_owner_due (assigned_to, status, due_at),
    KEY idx_sales_act_contact (contact_id, status),
    CONSTRAINT fk_sales_act_contact FOREIGN KEY (contact_id) REFERENCES whatsapp_contacts(id) ON DELETE CASCADE,
    CONSTRAINT fk_sales_act_assigned FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_sequences' AND COLUMN_NAME = 'reply_creates_activity');
SET @s := IF(@c = 0,
    "ALTER TABLE email_sequences ADD COLUMN reply_creates_activity TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Lead respondeu: cria a atividade Responder o cliente'",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Conferência
SELECT id, name, reply_creates_activity FROM email_sequences ORDER BY id;
