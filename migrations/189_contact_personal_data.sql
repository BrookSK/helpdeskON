-- 189: dados pessoais do cliente (pessoa física ou jurídica) no card do CRM, usados nas variáveis do contrato.
-- Rodar no phpMyAdmin. Seguro para rodar mais de uma vez.
CREATE TABLE IF NOT EXISTS contact_personal_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    contact_id INT NOT NULL,
    person_type ENUM('pf','pj') NOT NULL DEFAULT 'pf',
    full_name VARCHAR(255) NULL COMMENT 'PF: nome completo',
    document VARCHAR(30) NULL COMMENT 'PF: CPF | PJ: CNPJ',
    rg VARCHAR(30) NULL,
    nationality VARCHAR(60) NULL,
    marital_status VARCHAR(40) NULL,
    profession VARCHAR(120) NULL,
    legal_name VARCHAR(255) NULL COMMENT 'PJ: razão social',
    trade_name VARCHAR(255) NULL COMMENT 'PJ: nome fantasia',
    state_registration VARCHAR(40) NULL COMMENT 'PJ: inscrição estadual',
    representative_name VARCHAR(255) NULL,
    representative_document VARCHAR(30) NULL COMMENT 'CPF do representante',
    representative_role VARCHAR(120) NULL,
    zip VARCHAR(12) NULL,
    street VARCHAR(255) NULL,
    number VARCHAR(20) NULL,
    complement VARCHAR(120) NULL,
    district VARCHAR(120) NULL,
    city VARCHAR(120) NULL,
    state VARCHAR(2) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_contact_personal_contact (contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SHOW COLUMNS FROM contact_personal_data;
