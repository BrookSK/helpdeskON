-- =====================================================================
-- QUATRI (company_id 2) — Reunião de 09/12/2026 — v3
-- Ajusta o card novo criado pela v2 ("Checklist de fechamento: lançamentos
-- só vão para o Contas a Receber depois de faturados - Linha do CX"):
--   * atendente: Isaac Garcia
--   * cronograma do cliente: 10/12/2026 a 12/12/2026
-- Rodar DEPOIS da v2. Pode rodar de novo sem efeito.
-- =====================================================================

SET NAMES utf8mb4;
START TRANSACTION;

SET @isaac := (SELECT id FROM users WHERE name LIKE 'Isaac Garcia%' AND is_active = 1 ORDER BY id LIMIT 1);
SELECT @isaac AS isaac_id;

UPDATE planning_cards
SET assigned_to       = COALESCE(@isaac, assigned_to),
    client_start_date = '2026-12-10',
    client_end_date   = '2026-12-12'
WHERE company_id = 2
  AND title = 'Checklist de fechamento: lançamentos só vão para o Contas a Receber depois de faturados - Linha do CX' COLLATE utf8mb4_unicode_ci;

COMMIT;

-- Conferência: atendente Isaac Garcia e as duas datas do cliente preenchidas
SELECT pc.id, pc.title, u.name AS atendente,
       DATE_FORMAT(pc.start_date, '%d/%m/%Y %H:%i') AS inicio_interno,
       DATE_FORMAT(pc.end_date,   '%d/%m/%Y %H:%i') AS fim_interno,
       DATE_FORMAT(pc.client_start_date, '%d/%m/%Y') AS inicio_cliente,
       DATE_FORMAT(pc.client_end_date,   '%d/%m/%Y') AS fim_cliente
FROM planning_cards pc
LEFT JOIN users u ON u.id = pc.assigned_to
WHERE pc.company_id = 2
  AND pc.title = 'Checklist de fechamento: lançamentos só vão para o Contas a Receber depois de faturados - Linha do CX' COLLATE utf8mb4_unicode_ci;
