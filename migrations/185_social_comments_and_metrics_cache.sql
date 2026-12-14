-- Migration 185: Comentários e DMs pela Zernio (respostas, regras automáticas,
-- webhook) e cache das Métricas Sociais.
-- Pode ser executada mais de uma vez (MySQL/MariaDB, phpMyAdmin). Não usa
-- information_schema (o usuário do banco em produção não tem acesso).

-- Comentários recebidos (webhook ou consulta) e o que o sistema fez com cada um.
-- Unicidade por conta + id do comentário na rede: base da trava "uma resposta
-- automática por comentário" (webhook e cron podem trazer o mesmo comentário).
CREATE TABLE IF NOT EXISTS social_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_id INT NOT NULL COMMENT 'zernio_accounts.id',
    platform VARCHAR(30) NOT NULL,
    post_id VARCHAR(120) NOT NULL COMMENT 'id do post usado na API de comentários',
    comment_id VARCHAR(190) NOT NULL COMMENT 'id do comentário na rede',
    parent_comment_id VARCHAR(190) NULL,
    author_id VARCHAR(190) NULL,
    author_name VARCHAR(190) NULL,
    author_username VARCHAR(190) NULL,
    author_picture VARCHAR(700) NULL,
    is_owner TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = comentário da própria conta',
    message TEXT NULL,
    commented_at DATETIME NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    replied_at DATETIME NULL,
    replied_by INT NULL COMMENT 'users.id; NULL com replied_at = resposta automática',
    reply_text TEXT NULL,
    dm_sent_at DATETIME NULL,
    dm_by INT NULL,
    dm_text TEXT NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'sync' COMMENT 'webhook | sync | screen',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_social_comment (account_id, comment_id),
    KEY idx_social_comment_post (account_id, post_id),
    KEY idx_social_comment_date (commented_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Regras de resposta automática ("quem comentar olá recebe...").
CREATE TABLE IF NOT EXISTS social_comment_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    keywords VARCHAR(500) NOT NULL COMMENT 'separadas por vírgula',
    match_type VARCHAR(20) NOT NULL DEFAULT 'contains' COMMENT 'contains | exact',
    reply_text TEXT NULL,
    dm_text TEXT NULL,
    account_id INT NULL COMMENT 'NULL = todas as contas',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    position INT NOT NULL DEFAULT 0,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rule_active (is_active, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O que cada regra fez. Unicidade por comentário + ação: no máximo uma resposta
-- e uma DM automáticas por comentário, mesmo com webhook e cron ao mesmo tempo.
CREATE TABLE IF NOT EXISTS social_comment_rule_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_id INT NULL,
    comment_row_id INT NOT NULL COMMENT 'social_comments.id',
    action VARCHAR(10) NOT NULL COMMENT 'reply | dm',
    status VARCHAR(10) NOT NULL DEFAULT 'pending' COMMENT 'pending | ok | error',
    error VARCHAR(500) NULL,
    text_sent TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_rule_run (comment_row_id, action),
    KEY idx_rule_run_rule (rule_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache das consultas de métricas à Zernio (15 min).
CREATE TABLE IF NOT EXISTS social_metrics_cache (
    cache_key VARCHAR(190) NOT NULL PRIMARY KEY,
    payload LONGTEXT NOT NULL,
    fetched_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Webhook da Zernio por conexão (id do cadastro e segredo da assinatura, criptografado).
-- Fica por último: se a migration já foi aplicada, este comando avisa
-- "Duplicate column name 'webhook_id'" e pode ser ignorado (todo o resto já está feito).
ALTER TABLE zernio_connections
    ADD COLUMN webhook_id VARCHAR(64) NULL,
    ADD COLUMN webhook_secret_enc TEXT NULL,
    ADD COLUMN webhook_at DATETIME NULL;

-- Conferência (deve listar as 4 tabelas social_* e as 3 colunas webhook_*)
SHOW TABLES LIKE 'social\\_%';
SHOW COLUMNS FROM zernio_connections LIKE 'webhook%';
