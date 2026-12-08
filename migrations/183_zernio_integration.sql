-- Migration 183: Integração Zernio (publicação e métricas de redes sociais).
-- Idempotente: pode ser executada mais de uma vez (MySQL/MariaDB, phpMyAdmin).

-- Contas Zernio (cada uma com sua API key, criptografada). Cada conta Zernio
-- hospeda algumas conexões sociais (2 grátis por conta).
CREATE TABLE IF NOT EXISTS zernio_connections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    api_key_enc TEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_sync_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contas sociais conectadas dentro de cada conta Zernio (Instagram, LinkedIn...).
CREATE TABLE IF NOT EXISTS zernio_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    connection_id INT NOT NULL,
    zernio_account_id VARCHAR(64) NOT NULL,
    zernio_profile_id VARCHAR(64) NULL,
    platform VARCHAR(30) NOT NULL,
    display_name VARCHAR(150) NULL,
    username VARCHAR(150) NULL,
    avatar VARCHAR(500) NULL,
    requires_approval TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = posts passam por aprovação',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    followers INT NULL,
    metrics_json LONGTEXT NULL,
    metrics_updated_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_zernio_account (connection_id, zernio_account_id),
    KEY idx_platform (platform),
    FOREIGN KEY (connection_id) REFERENCES zernio_connections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Novos status: falhou (erro ao publicar) e arquivado.
ALTER TABLE marketing_items
    MODIFY COLUMN status ENUM('rascunho','ideia','em_producao','aguardando_aprovacao','aprovado','agendado','publicado','rejeitado','falhou','arquivado')
    NOT NULL DEFAULT 'ideia';

-- Colunas novas em marketing_items (cada ADD só roda se ainda não existir).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'zernio_account_id');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN zernio_account_id INT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'post_type');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN post_type VARCHAR(20) NOT NULL DEFAULT ''image''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'approval_type');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN approval_type VARCHAR(20) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'approved_by');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN approved_by INT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'approved_at');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN approved_at DATETIME NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'zernio_post_id');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN zernio_post_id VARCHAR(64) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'zernio_status');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN zernio_status VARCHAR(30) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'zernio_url');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN zernio_url VARCHAR(500) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'zernio_error');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN zernio_error TEXT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'marketing_items' AND COLUMN_NAME = 'published_at');
SET @s := IF(@c = 0, 'ALTER TABLE marketing_items ADD COLUMN published_at DATETIME NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
