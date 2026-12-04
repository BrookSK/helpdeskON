<?php

/**
 * Ações em massa sobre leads (tela "Meus Leads"): mover de etapa do CRM e
 * adicionar/remover etiqueta. Cada ação devolve quantos leads foram alterados e quais
 * não puderam ser.
 */
class LeadBulkActions
{
    private $db;
    private CrmBoard $board;
    private WhatsappContact $contacts;

    public function __construct(?CrmBoard $board = null, ?WhatsappContact $contacts = null)
    {
        $this->db = Database::getInstance();
        $this->board = $board ?? new CrmBoard();
        $this->contacts = $contacts ?? new WhatsappContact();
    }

    /**
     * Move os leads para uma etapa (coluna) do CRM. Lead que ainda não tem card ganha um
     * na coluna escolhida. A coluna "Fechado" não é aceita aqui (exige informar quem
     * fechou, por lead): faça pelo quadro.
     *
     * @param int[] $contactIds
     * @return array{ok:bool, error:?string, moved:int, created:int, unchanged:int, column:?string}
     */
    public function moveToColumn(array $contactIds, int $columnId, int $userId): array
    {
        $col = $this->board->findColumn($columnId);
        $res = ['ok' => false, 'error' => null, 'moved' => 0, 'created' => 0, 'unchanged' => 0, 'column' => $col['name'] ?? null];
        if (!$col) { $res['error'] = 'Etapa não encontrada.'; return $res; }
        if (CrmRules::isClosedColumn($col['name'])) {
            $res['error'] = 'A etapa "' . $col['name'] . '" é de fechamento e exige informar quem fechou cada negócio. Mova esses leads pelo quadro do CRM.';
            return $res;
        }

        $mover = new CrmCardMover($this->board);
        $timeline = new LeadTimelineService();
        foreach ($contactIds as $cid) {
            $cid = (int)$cid;
            $contact = $this->db->fetch("SELECT id, contact_name, push_name, phone, assigned_to FROM whatsapp_contacts WHERE id = ?", [$cid]);
            if (!$contact) continue;

            $card = $this->db->fetch("SELECT id, column_id FROM crm_cards WHERE contact_id = ? ORDER BY id DESC LIMIT 1", [$cid]);
            if ($card && (int)$card['column_id'] === $columnId) { $res['unchanged']++; continue; }

            $pos = (int)($this->db->fetch("SELECT COALESCE(MAX(position), -1) + 1 AS p FROM crm_cards WHERE column_id = ?", [$columnId])['p'] ?? 0);
            if (!$card) {
                $cardId = (int)$this->board->createCard([
                    'column_id' => $columnId,
                    'title' => $contact['contact_name'] ?: ($contact['push_name'] ?: ($contact['phone'] ?: 'Lead #' . $cid)),
                    'phone' => $contact['phone'],
                    'contact_id' => $cid,
                    'assigned_to' => $contact['assigned_to'] ?: null,
                    'created_by' => $userId,
                ]);
                $res['created']++;
            } else {
                $cardId = (int)$card['id'];
                $res['moved']++;
            }
            $r = $mover->move($cardId, $columnId, $pos, null, $userId);
            if (!$r['ok']) { $res['error'] = $r['error']; return $res; }
            $timeline->add($cid, 'board_move', 'Etapa do CRM alterada em massa para "' . $col['name'] . '".', ['column_id' => $columnId], $userId);
        }
        $res['ok'] = true;
        return $res;
    }

    /**
     * Acha (ou cria) a etiqueta. Com $name, procura pelo nome sem diferenciar maiúsculas
     * e cria se não existir.
     */
    public function resolveLabel(int $labelId, string $name, string $color, int $userId): ?int
    {
        $name = trim($name);
        if ($labelId > 0) {
            return $this->db->fetch("SELECT id FROM whatsapp_labels WHERE id = ?", [$labelId]) ? $labelId : null;
        }
        if ($name === '') return null;
        $found = $this->db->fetch("SELECT id FROM whatsapp_labels WHERE LOWER(TRIM(name)) = ? LIMIT 1", [mb_strtolower($name)]);
        if ($found) return (int)$found['id'];
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#25d366';
        return (int)$this->contacts->createLabel($name, $color, $userId ?: null);
    }

    /**
     * @param int[] $contactIds
     * @return array{changed:int, unchanged:int}
     */
    public function addLabel(array $contactIds, int $labelId, int $userId): array
    {
        $label = $this->db->fetch("SELECT name FROM whatsapp_labels WHERE id = ?", [$labelId]);
        $timeline = new LeadTimelineService();
        $changed = 0; $unchanged = 0;
        foreach ($contactIds as $cid) {
            $cid = (int)$cid;
            $has = $this->db->fetch("SELECT 1 AS x FROM whatsapp_contact_labels WHERE contact_id = ? AND label_id = ?", [$cid, $labelId]);
            if ($has) { $unchanged++; continue; }
            $this->contacts->addLabel($cid, $labelId);
            $timeline->add($cid, 'tag', 'Etiqueta adicionada em massa: ' . ($label['name'] ?? ('#' . $labelId)), ['label_id' => $labelId], $userId);
            $changed++;
        }
        return ['changed' => $changed, 'unchanged' => $unchanged];
    }

    /**
     * @param int[] $contactIds
     * @return array{changed:int, unchanged:int}
     */
    public function removeLabel(array $contactIds, int $labelId, int $userId): array
    {
        $label = $this->db->fetch("SELECT name FROM whatsapp_labels WHERE id = ?", [$labelId]);
        $timeline = new LeadTimelineService();
        $changed = 0; $unchanged = 0;
        foreach ($contactIds as $cid) {
            $cid = (int)$cid;
            $has = $this->db->fetch("SELECT 1 AS x FROM whatsapp_contact_labels WHERE contact_id = ? AND label_id = ?", [$cid, $labelId]);
            if (!$has) { $unchanged++; continue; }
            $this->contacts->removeLabel($cid, $labelId);
            $timeline->add($cid, 'tag', 'Etiqueta removida em massa: ' . ($label['name'] ?? ('#' . $labelId)), ['label_id' => $labelId], $userId);
            $changed++;
        }
        return ['changed' => $changed, 'unchanged' => $unchanged];
    }
}
