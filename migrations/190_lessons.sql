-- 190: área de Aulas (vídeos e materiais grandes, só super admin). Arquivo fica em storage/lessons (fora do public) ou é um link externo.
-- Rodar no phpMyAdmin. Seguro para rodar mais de uma vez.
CREATE TABLE IF NOT EXISTS lessons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    category VARCHAR(120) NULL,
    kind ENUM('file','link') NOT NULL DEFAULT 'file',
    file_path VARCHAR(255) NULL COMMENT 'nome do arquivo dentro de storage/lessons',
    original_name VARCHAR(255) NULL,
    mime_type VARCHAR(100) NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    external_url VARCHAR(1000) NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lessons_category (category),
    KEY idx_lessons_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SHOW COLUMNS FROM lessons;
