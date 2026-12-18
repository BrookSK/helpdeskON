-- 187: permissão de alteração por token do MCP (change helpdesk-mcp-alteracoes).
-- Rodar no phpMyAdmin depois da 186. Todos os tokens existentes ficam só de consulta.

ALTER TABLE mcp_tokens ADD COLUMN can_write TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = o Claude pode alterar cards' AFTER token_hint;

-- Conferência (deve mostrar a coluna can_write)
SHOW COLUMNS FROM mcp_tokens LIKE 'can_write';
