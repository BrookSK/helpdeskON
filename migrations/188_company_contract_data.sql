-- 188: dados cadastrais da empresa cliente usados no contrato (razão social, endereço, representante).
-- Rodar no phpMyAdmin. Seguro para rodar mais de uma vez.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'legal_name');
SET @s := IF(@c = 0, "ALTER TABLE companies ADD COLUMN legal_name VARCHAR(255) NULL COMMENT 'Razão social' AFTER name", 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'address');
SET @s := IF(@c = 0, "ALTER TABLE companies ADD COLUMN address VARCHAR(500) NULL COMMENT 'Endereço completo' AFTER document", 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'representative_name');
SET @s := IF(@c = 0, "ALTER TABLE companies ADD COLUMN representative_name VARCHAR(255) NULL COMMENT 'Representante legal' AFTER address", 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'representative_document');
SET @s := IF(@c = 0, "ALTER TABLE companies ADD COLUMN representative_document VARCHAR(30) NULL COMMENT 'CPF do representante' AFTER representative_name", 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SHOW COLUMNS FROM companies;
