-- =====================================================================
-- 178_user_unavailabilities.sql
-- ---------------------------------------------------------------------
-- Indisponibilidade por pessoa: horários em que alguém NÃO está disponível
-- (compromisso pessoal, médico, viagem, folga...). Aparece como bloco cinza
-- no calendário do Planejamento (Mês/Semana/Dia) e no mural "Quem está
-- indisponível", no topo do Planejamento.
--
-- - all_day = 1: dia(s) inteiro(s); start_at/end_at guardam 00:00:00 do
--   primeiro dia e 23:59:59 do último.
-- - Cada pessoa gerencia as próprias; super_admin gerencia as de qualquer um.
--
-- Idempotente (CREATE TABLE IF NOT EXISTS). Compatível com MariaDB e MySQL.
-- Aplique no banco correto pela CONEXÃO (não força USE).
-- =====================================================================

CREATE TABLE IF NOT EXISTS user_unavailabilities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL COMMENT 'Quem está indisponível',
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    all_day TINYINT(1) NOT NULL DEFAULT 0,
    reason VARCHAR(255) NULL,
    created_by INT NULL COMMENT 'Quem registrou',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_unav_user_start (user_id, start_at),
    KEY idx_unav_range (start_at, end_at),
    CONSTRAINT fk_unav_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_unav_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conferência
SELECT COUNT(*) AS indisponibilidades_cadastradas FROM user_unavailabilities;
