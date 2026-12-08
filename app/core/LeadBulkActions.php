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
     * Muda a temperatura (fica como "à mão" no briefing). 'auto' volta para a temperatura
     * dos pontos de engajamento.
     *
     * @param int[] $contactIds
     * @return array{changed:int, unchanged:int}
     */
    public function setTemperature(array $contactIds, string $temperature, int $userId): array
    {
        $labels = ['frio' => 'Frio', 'morno' => 'Morno', 'quente' => 'Quente'];
        $timeline = new LeadTimelineService();
        $changed = 0; $unchanged = 0;
        foreach ($contactIds as $cid) {
            $cid = (int)$cid;
            $row = $this->db->fetch(
                "SELECT b.lead_temperature, (SELECT ls.score FROM lead_score ls WHERE ls.contact_id = c.id) AS score
                 FROM whatsapp_contacts c LEFT JOIN commercial_briefings b ON b.contact_id = c.id WHERE c.id = ?",
                [$cid]
            );
            if (!$row) continue;
            $new = $temperature === 'auto' ? LeadTemperatureRules::temperature((int)($row['score'] ?? 0)) : $temperature;
            if (($row['lead_temperature'] ?? null) === $new) { $unchanged++; continue; }
            $this->contacts->saveBriefing($cid, ['lead_temperature' => $new], $userId ?: null);
            $timeline->add($cid, 'note', 'Temperatura alterada em massa para ' . ($labels[$new] ?? $new)
                . ($temperature === 'auto' ? ' (pelos pontos de engajamento)' : '') . '.', ['temperature' => $new], $userId);
            $changed++;
        }
        return ['changed' => $changed, 'unchanged' => $unchanged];
    }

    /**
     * Troca a sequência (mesma regra do "Trocar sequência" de um lead: encerra as do mesmo
     * canal e inscreve na nova, reiniciando quem já tinha passado por ela).
     *
     * @param int[] $contactIds
     * @return array{moved:int, failed:int, errors:array<string,int>}
     */
    public function moveSequence(array $contactIds, int $sequenceId, int $userId, ?SequenceEngine $engine = null): array
    {
        $engine = $engine ?? new SequenceEngine();
        $res = ['moved' => 0, 'failed' => 0, 'errors' => []];
        foreach ($contactIds as $cid) {
            $r = $engine->moveToSequence((int)$cid, $sequenceId, $userId);
            if (!empty($r['success'])) { $res['moved']++; continue; }
            $res['failed']++;
            $msg = (string)($r['error'] ?? 'Falha ao trocar a sequência.');
            $res['errors'][$msg] = ($res['errors'][$msg] ?? 0) + 1;
        }
        arsort($res['errors']);
        return $res;
    }

    /**
     * Exclui os contatos (exclusão lógica, com histórico: ContactDeletion).
     *
     * @param int[] $contactIds
     * @param array $actor ['id' => int, 'name' => string] quem está excluindo
     * @return array{deleted:int, skipped:int}
     */
    public function deleteContacts(array $contactIds, array $actor, string $origin = ContactDeletionRules::ORIGIN_MEUS_LEADS): array
    {
        $svc = new ContactDeletion();
        $deleted = 0; $skipped = 0;
        foreach ($contactIds as $cid) {
            if ($svc->delete((int)$cid, $actor, $origin)) $deleted++; else $skipped++;
        }
        return ['deleted' => $deleted, 'skipped' => $skipped];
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
