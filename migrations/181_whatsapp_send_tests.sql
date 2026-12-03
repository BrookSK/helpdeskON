-- =====================================================================
-- 181_whatsapp_send_tests.sql
-- ---------------------------------------------------------------------
-- Teste de envio de WhatsApp: mensagem repetida a cada N minutos para um
-- numero, saindo de uma ou mais conexoes (instancias) escolhidas.
--
-- whatsapp_send_tests     : a configuracao de cada teste.
-- whatsapp_send_test_logs : cada envio feito (ou tentado), com o resultado.
--
-- Compativel com MariaDB e MySQL. Nao consulta o information_schema.
-- =====================================================================

CREATE TABLE IF NOT EXISTS whatsapp_send_tests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    message TEXT NOT NULL,
    instance_ids VARCHAR(255) NOT NULL COMMENT 'ids de whatsapp_instances separados por virgula',
    mode VARCHAR(10) NOT NULL DEFAULT 'alternate' COMMENT 'alternate = uma conexao por vez em rodizio; all = todas a cada intervalo',
    interval_minutes INT NOT NULL DEFAULT 15,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    next_run_at DATETIME NULL DEFAULT NULL,
    last_run_at DATETIME NULL DEFAULT NULL,
    last_instance_id INT NULL DEFAULT NULL,
    sent_count INT NOT NULL DEFAULT 0,
    fail_count INT NOT NULL DEFAULT 0,
    created_by INT NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_wst_due (is_active, next_run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_send_test_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    test_id INT NOT NULL,
    instance_id INT NULL DEFAULT NULL,
    instance_label VARCHAR(150) NULL DEFAULT NULL,
    phone VARCHAR(20) NOT NULL,
    message TEXT NULL,
    ok TINYINT(1) NOT NULL DEFAULT 0,
    error VARCHAR(500) NULL DEFAULT NULL,
    source VARCHAR(10) NOT NULL DEFAULT 'cron' COMMENT 'cron ou manual',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wstl_test (test_id, id),
    CONSTRAINT fk_wstl_test FOREIGN KEY (test_id) REFERENCES whatsapp_send_tests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
