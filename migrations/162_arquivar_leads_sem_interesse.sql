-- =====================================================================
-- 162_arquivar_leads_sem_interesse.sql
-- ---------------------------------------------------------------------
-- Limpa o chat do WhatsApp e BLOQUEIA a prospecção automática para todos os
-- leads marcados como "Sem Interesse". NÃO apaga nada (reversível).
--
-- Um lead é "sem interesse" se:
--   - tem a etiqueta "sem interesse" (ou grafia "sem interese"), OU
--   - tem card na coluna "Sem Interesse"/"Não interessado" do CRM, OU
--   - já está descadastrado (unsubscribed=1)
--
-- Para cada um (ignorando grupos):
--   unsubscribed = 1  -> a prospecção automática deixa de enviar mensagens
--   is_archived  = 1  -> some da lista do chat do WhatsApp
--   crm_archived = 1  -> some da aba "Meus Leads" do CRM
--
-- Para reverter um contato: UPDATE whatsapp_contacts SET is_archived=0,
-- crm_archived=0, unsubscribed=0 WHERE id = ?;
--
-- Idempotente. Para conferir antes, troque "UPDATE ... SET ..." por SELECT COUNT(*).
-- =====================================================================


UPDATE whatsapp_contacts c
SET c.unsubscribed = 1,
    c.is_archived  = 1,
    c.crm_archived = 1
WHERE COALESCE(c.is_group, 0) = 0
  AND (
        COALESCE(c.unsubscribed, 0) = 1
     OR EXISTS (
          SELECT 1 FROM whatsapp_contact_labels ccl
          JOIN whatsapp_labels l ON l.id = ccl.label_id
          WHERE ccl.contact_id = c.id
            AND LOWER(TRIM(l.name)) IN ('sem interesse', 'sem interese')
        )
     OR EXISTS (
          SELECT 1 FROM crm_cards cc
          JOIN crm_columns col ON col.id = cc.column_id
          WHERE cc.contact_id = c.id
            AND LOWER(TRIM(col.name)) IN ('sem interesse', 'não interessado', 'nao interessado', 'não interessados', 'nao interessados')
        )
  )
  AND (COALESCE(c.unsubscribed, 0) = 0
    OR COALESCE(c.is_archived, 0) = 0
    OR COALESCE(c.crm_archived, 0) = 0);
