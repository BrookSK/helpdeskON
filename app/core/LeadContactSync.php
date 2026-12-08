<?php

/**
 * Fonte única para editar nome, telefone e e-mail de um lead.
 *
 * O dado mora em whatsapp_contacts. O card do CRM, os "Meus leads", as
 * sequências de e-mail e o registro do Apollo leem desse contato (ou guardam uma
 * cópia). Editar por qualquer tela passa por aqui, e todas as cópias acompanham,
 * para não haver conflito entre elas.
 *
 * normalize() é puro (sem banco) e fica coberto por teste unitário.
 */
class LeadContactSync
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Normaliza o que veio do formulário e separa só o que mudou.
     *
     * @param array $current contato atual (contact_name, phone, lead_email)
     * @param array $input   campos enviados; só as chaves presentes são avaliadas
     *                       (contact_name, phone, lead_email)
     * @return array {changes: array, error: ?string}
     */
    public static function normalize(array $current, array $input): array
    {
        $changes = [];

        if (array_key_exists('contact_name', $input)) {
            $name = trim(preg_replace('/\s+/', ' ', (string) $input['contact_name']));
            $name = $name === '' ? null : mb_substr($name, 0, 200);
            if ($name !== self::nullIfEmpty($current['contact_name'] ?? null)) {
                $changes['contact_name'] = $name;
            }
        }

        if (array_key_exists('phone', $input)) {
            $phone = preg_replace('/\D/', '', (string) $input['phone']);
            $phone = $phone === '' ? null : $phone;
            if ($phone !== null && (strlen($phone) < 8 || strlen($phone) > 20)) {
                return ['changes' => [], 'error' => 'Telefone inválido. Informe o número com DDD.'];
            }
            if ($phone !== self::nullIfEmpty($current['phone'] ?? null)) {
                $changes['phone'] = $phone;
            }
        }

        if (array_key_exists('lead_email', $input)) {
            $email = trim((string) $input['lead_email']);
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ['changes' => [], 'error' => 'E-mail inválido. Confira o endereço digitado.'];
            }
            $email = $email === '' ? null : $email;
            if ($email !== self::nullIfEmpty($current['lead_email'] ?? null)) {
                $changes['lead_email'] = $email;
            }
        }

        return ['changes' => $changes, 'error' => null];
    }

    private static function nullIfEmpty($v)
    {
        $v = $v === null ? null : trim((string) $v);
        return $v === '' ? null : $v;
    }

    /**
     * Aplica a edição no contato e propaga para tudo que depende dele.
     *
     * @return array {success: bool, error?: string, changed: string[], reactivated: int}
     */
    public function apply(int $contactId, array $input, $actorId = null): array
    {
        $contact = $this->db->fetch("SELECT * FROM whatsapp_contacts WHERE id = ?", [$contactId]);
        if (!$contact) return ['success' => false, 'error' => 'Lead não encontrado.', 'changed' => [], 'reactivated' => 0];

        $norm = self::normalize($contact, $input);
        if ($norm['error'] !== null) {
            return ['success' => false, 'error' => $norm['error'], 'changed' => [], 'reactivated' => 0];
        }
        $changes = $norm['changes'];
        if (!$changes) return ['success' => true, 'changed' => [], 'reactivated' => 0];

        $update = $changes;
        $emailChanged = array_key_exists('lead_email', $changes);

        // E-mail corrigido: o bloqueio de "e-mail devolvido" era do endereço antigo.
        if ($emailChanged && EmailBounceRules::shouldClearBounce($contact['lead_email'] ?? null, $changes['lead_email'])) {
            $update['email_bounced'] = 0;
        }

        // Telefone real num lead captado (JID sintético lead_/manual_): regenera o
        // remote_jid para o real, assim ele passa a aparecer no chat.
        if (!empty($changes['phone']) && preg_match('/^(lead_|manual_)/', (string) $contact['remote_jid'])) {
            $realJid = WhatsappNumberRules::normalize($changes['phone']) . '@s.whatsapp.net'; // com o 55
            $dup = $this->db->fetch(
                "SELECT id FROM whatsapp_contacts WHERE instance_id = ? AND remote_jid = ? AND id <> ?",
                [$contact['instance_id'], $realJid, $contactId]
            );
            if (!$dup) $update['remote_jid'] = $realJid;
        }

        $this->db->update('whatsapp_contacts', $update, 'id = ?', [$contactId]);

        $this->syncCards($contactId, $changes);
        $this->syncApolloLead($contactId, $changes);

        $reactivated = 0;
        if ($emailChanged && !empty($changes['lead_email'])) {
            $reactivated = $this->reactivateBouncedParticipants($contactId);
        }

        // Telefone cadastrado: quem teve o WhatsApp da sequência pulado por falta dele volta para recebê-lo.
        if (!empty($changes['phone'])) {
            try { (new SequenceEngine())->requeueAfterPhone($contactId); } catch (\Throwable $e) {
                if (class_exists('Logger')) Logger::error('LeadContactSync: refazer WhatsApp', ['contact' => $contactId, 'error' => $e->getMessage()]);
            }
        }

        $labels = ['contact_name' => 'nome', 'phone' => 'telefone', 'lead_email' => 'e-mail'];
        $changedLabels = array_values(array_map(fn($k) => $labels[$k], array_keys($changes)));
        try {
            (new LeadTimelineService())->add(
                $contactId, 'contact_updated',
                'Dados do contato atualizados (' . implode(', ', $changedLabels) . ')',
                ['changes' => $changes], $actorId ? (int) $actorId : null
            );
        } catch (\Throwable $e) { /* histórico é complementar */ }

        return ['success' => true, 'changed' => array_keys($changes), 'reactivated' => $reactivated];
    }

    /** Cards do CRM do contato: nome (título) e telefone acompanham o contato. */
    private function syncCards(int $contactId, array $changes): void
    {
        $upd = [];
        if (!empty($changes['contact_name'])) $upd['title'] = mb_substr($changes['contact_name'], 0, 200);
        if (array_key_exists('phone', $changes)) $upd['phone'] = $changes['phone'];
        if (!$upd) return;
        try {
            $this->db->update('crm_cards', $upd, 'contact_id = ?', [$contactId]);
        } catch (\Throwable $e) { /* sem card vinculado */ }
    }

    /** Registro do Apollo guarda cópia de e-mail/telefone/nome do lead. */
    private function syncApolloLead(int $contactId, array $changes): void
    {
        $upd = [];
        if (array_key_exists('lead_email', $changes)) $upd['email'] = $changes['lead_email'];
        if (array_key_exists('phone', $changes)) $upd['phone'] = $changes['phone'];
        if (!empty($changes['contact_name'])) $upd['full_name'] = mb_substr($changes['contact_name'], 0, 300);
        if (!$upd) return;
        try {
            $this->db->update('apollo_leads', $upd, 'contact_id = ?', [$contactId]);
        } catch (\Throwable $e) { /* módulo Apollo ausente */ }
    }

    /**
     * Leads que saíram da sequência por e-mail devolvido voltam de onde pararam,
     * agora com o endereço corrigido. Só mexe em quem parou por 'bounce'.
     */
    private function reactivateBouncedParticipants(int $contactId): int
    {
        $parts = $this->db->fetchAll(
            "SELECT sp.id FROM sequence_participants sp
             JOIN email_sequences s ON s.id = sp.sequence_id
             WHERE sp.contact_id = ? AND sp.status IN ('finished','stopped') AND sp.stop_reason = 'bounce' AND s.is_active = 1",
            [$contactId]
        );
        $n = 0;
        foreach ($parts as $p) {
            $this->db->update('sequence_participants', [
                'status' => 'active', 'stop_reason' => null, 'finished_at' => null,
                'next_run_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$p['id']]);
            $n++;
        }
        return $n;
    }
}
