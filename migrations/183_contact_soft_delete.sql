-- =====================================================================
-- 183_contact_soft_delete.sql
-- ---------------------------------------------------------------------
-- Exclusão LÓGICA de leads/contatos, com permissão por usuário e histórico.
--
-- Colunas novas:
--   whatsapp_contacts.deleted_at  quando o contato foi excluído (NULL = ativo).
--   whatsapp_contacts.deleted_by  quem excluiu (users.id).
--       O contato excluído some das listas (Meus Leads, chat, quadro do CRM,
--       campanhas) e não recebe envios. Os dados (mensagens, briefing, etiquetas,
--       cards) ficam guardados. Volta a ser usado só quando é importado ou captado
--       de novo (LeadResolver).
--   users.can_delete_leads  1 = o usuário pode excluir leads e contatos
--       (o administrador sempre pode).
--
-- Tabela nova:
--   contact_deletions  histórico de exclusões: dados do contato na hora
--       (snapshot JSON), quem excluiu, data/hora, de onde (tela), IP e
--       navegador; e, se voltou, quando, por quem e como.
--
-- Idempotente (checa information_schema) para reexecução segura.
-- Aplique no banco correto pela CONEXÃO (não força USE).
-- =====================================================================
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contacts' AND COLUMN_NAME = 'deleted_at');
SET @s := IF(@c = 0,
    "ALTER TABLE whatsapp_contacts ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL COMMENT 'exclusao logica (NULL = ativo)', ADD COLUMN deleted_by INT NULL DEFAULT NULL COMMENT 'users.id de quem excluiu', ADD KEY idx_wc_deleted_at (deleted_at)",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'can_delete_leads');
SET @s := IF(@c = 0,
    "ALTER TABLE users ADD COLUMN can_delete_leads TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'pode excluir leads e contatos (exclusao logica)'",
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS contact_deletions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    contact_id INT NOT NULL,
    contact_name VARCHAR(190) NULL DEFAULT NULL,
    phone VARCHAR(40) NULL DEFAULT NULL,
    lead_email VARCHAR(190) NULL DEFAULT NULL,
    snapshot LONGTEXT NULL COMMENT 'JSON: contato, briefing, etiquetas, cards, sequencias e pontos na hora da exclusao',
    deleted_by INT NULL DEFAULT NULL,
    deleted_by_name VARCHAR(190) NULL DEFAULT NULL,
    deleted_at DATETIME NOT NULL,
    origin VARCHAR(40) NULL DEFAULT NULL COMMENT 'tela de onde veio: meus_leads, chat',
    ip VARCHAR(45) NULL DEFAULT NULL,
    user_agent VARCHAR(255) NULL DEFAULT NULL,
    restored_at DATETIME NULL DEFAULT NULL,
    restored_by INT NULL DEFAULT NULL,
    restored_via VARCHAR(40) NULL DEFAULT NULL COMMENT 'import, captacao, ...',
    KEY idx_cd_contact (contact_id),
    KEY idx_cd_deleted_at (deleted_at),
    KEY idx_cd_deleted_by (deleted_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
