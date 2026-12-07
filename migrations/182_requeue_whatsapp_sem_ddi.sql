-- =====================================================================
-- 182_requeue_whatsapp_sem_ddi.sql
-- ---------------------------------------------------------------------
-- Devolve para a fila o WhatsApp de quem foi marcado como "Número sem WhatsApp"
-- por erro do sistema: leads de planilha ficavam com o número sem o código do país
-- (ex.: 11917552726) e o sistema perguntava ao WhatsApp por esse número. O WhatsApp
-- respondia que não existe, mesmo o número sendo válido. O código agora consulta
-- com o 55 (WhatsappNumberRules); esta migration refaz o que já falhou.
--
-- Quem entra: participante ATIVO, em sequência ativa, cujo WhatsApp falhou com
-- "Número sem WhatsApp: <10 ou 11 dígitos> ..." (número consultado sem o 55), que
-- ainda não recebeu nenhum WhatsApp e não foi refeito depois da falha.
--
-- O que faz (igual ao "Tentar de novo"): volta o lead para o PRIMEIRO WhatsApp que
-- falhou (a mensagem 1 sai antes da 2) e marca 'requeued' no registro. O envio
-- respeita o ritmo da sequência (dias, horários, intervalo e limite diário).
--
-- Idempotente: depois do 'requeued', a falha antiga não conta mais.
-- Para conferir antes: rode só o CREATE TEMPORARY TABLE e SELECT * FROM tmp_wa_sem_ddi.
-- =====================================================================

DROP TEMPORARY TABLE IF EXISTS tmp_wa_sem_ddi;

CREATE TEMPORARY TABLE tmp_wa_sem_ddi AS
SELECT e.participant_id,
       e.node_id,
       (SELECT COALESCE(MAX(x.attempt), 0) + 1 FROM sequence_executions x
         WHERE x.participant_id = e.participant_id AND x.node_id = e.node_id) AS next_attempt
FROM sequence_executions e
WHERE e.id IN (
    SELECT MIN(f.id)
    FROM sequence_executions f
    JOIN sequence_participants sp ON sp.id = f.participant_id AND sp.status = 'active'
    JOIN email_sequences s ON s.id = sp.sequence_id AND s.is_active = 1
    WHERE f.node_type = 'whatsapp'
      AND f.result = 'failed'
      AND f.detail LIKE 'N_mero sem WhatsApp: %'
      AND f.detail REGEXP 'WhatsApp: [0-9]{10,11} '
      AND f.id > COALESCE((SELECT MAX(r.id) FROM sequence_executions r
                           WHERE r.participant_id = f.participant_id AND r.result = 'requeued'), 0)
      AND NOT EXISTS (SELECT 1 FROM sequence_executions d
                      WHERE d.participant_id = f.participant_id AND d.node_type = 'whatsapp' AND d.result = 'done')
    GROUP BY f.participant_id
);

UPDATE sequence_participants sp
JOIN tmp_wa_sem_ddi t ON t.participant_id = sp.id
SET sp.current_node = t.node_id,
    sp.next_run_at = NOW();

INSERT INTO sequence_executions (participant_id, node_id, node_type, attempt, result, detail)
SELECT t.participant_id, t.node_id, 'whatsapp', t.next_attempt, 'requeued',
       'WhatsApp refeito automaticamente: o número tinha sido consultado sem o código do país (55).'
FROM tmp_wa_sem_ddi t;

DROP TEMPORARY TABLE IF EXISTS tmp_wa_sem_ddi;
