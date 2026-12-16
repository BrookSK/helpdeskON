-- 186: MCP do helpdesk (consulta de cards e reuniões pelo Claude Code).
-- Rodar no phpMyAdmin. Só cria tabelas novas.

-- Token pessoal. Guarda o SHA-256: o token em si aparece uma vez, na criação.
CREATE TABLE IF NOT EXISTS mcp_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(80) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    token_hint VARCHAR(8) NOT NULL COMMENT 'últimos caracteres, para reconhecer na tela',
    expires_at DATETIME NULL,
    revoked_at DATETIME NULL,
    last_used_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uk_mcp_token_hash (token_hash),
    KEY idx_mcp_token_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O que foi consultado, por quem.
CREATE TABLE IF NOT EXISTS mcp_access_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    token_id INT NOT NULL,
    user_id INT NOT NULL,
    tool VARCHAR(60) NOT NULL,
    arguments TEXT NULL,
    results INT NOT NULL DEFAULT 0,
    status VARCHAR(10) NOT NULL DEFAULT 'ok' COMMENT 'ok | error',
    created_at DATETIME NOT NULL,
    KEY idx_mcp_log_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conferência (deve listar as 2 tabelas)
SHOW TABLES LIKE 'mcp\_%';
