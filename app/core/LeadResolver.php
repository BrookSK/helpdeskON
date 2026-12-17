<?php

/**
 * Resolução de identidade única do Lead.
 *
 * TODAS as fontes (Apollo, 99Freelas, manual, envio de e-mail, import) passam por
 * aqui antes de criar/atualizar um Lead. O Lead é o whatsapp_contacts existente —
 * não há base paralela.
 *
 * Ordem de deduplicação (usa o que estiver disponível):
 *   1) e-mail normalizado (lead_email)
 *   2) telefone (últimos 8 dígitos)
 *   3) nome + empresa (heurística fraca — só quando não há e-mail/telefone)
 *
 * Retorna sempre o contact_id (Lead) e registra a origem/interação na timeline.
 */
class LeadResolver
{
    private $db;

    /** true quando o último resolve() criou um lead novo (false = já existia). */
    public $lastWasCreated = false;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Encontra ou cria o Lead a partir de dados de qualquer fonte.
     *
     * @param array $data {
     *   name, email, phone, company, source ('apollo'|'freelas99'|'manual'|'manual_email'|'import'|'form'|'api'),
     *   assigned_to, title, description, source_url, briefing (array opcional)
     * }
     * @param int|null $userId  quem originou (para timeline)
     * @return int|null contact_id, ou null se não foi possível criar
     */
    public function resolve(array $data, $userId = null)
    {
        $email = $this->normalizeEmail($data['email'] ?? null);
        $phoneDigits = $this->normalizePhone($data['phone'] ?? null);

        $linkedin = $this->normalizeLinkedin($data['linkedin_url'] ?? null);
        $existing = $this->findExisting($email, $phoneDigits, $data['name'] ?? null, $data['company'] ?? null, $linkedin);
        $this->lastWasCreated = !$existing;

        if ($existing) {
            $contactId = (int) $existing['id'];
            // Lead excluído (exclusão lógica) importado ou captado de novo: volta a ser
            // usado e o histórico de exclusões registra como voltou.
            if (!empty($existing['deleted_at'])) {
                (new ContactDeletion())->restore($contactId, $userId ? (int) $userId : null, ContactDeletionRules::restoredVia($data['source'] ?? null));
            }
            $this->enrichExisting($contactId, $existing, $data);
            // Registra a nova origem/interação como evento na timeline (não muda origem inicial)
            $this->timeline($contactId, 'origin', 'Nova interação via ' . ($data['source'] ?? 'origem'), [
                'source' => $data['source'] ?? null,
            ], $userId);
            return $contactId;
        }

        // Não existe: cria o Lead
        return $this->createLead($data, $email, $phoneDigits, $userId);
    }

    // ---- Busca de duplicidade ----

    /** Lead que resolve() usaria para este e-mail/telefone, sem gravar nada (null se não houver). */
    public function find($email, $phone = null): ?array
    {
        return $this->findExisting($this->normalizeEmail($email), $this->normalizePhone($phone), null, null) ?: null;
    }

    /** Com um ativo e um excluído para a mesma pessoa, usa o ativo (o excluído só volta se for o único). */
    private function aliveFirst(string $alias = ''): string
    {
        if (!ContactDeletion::available()) return '';
        return ' ORDER BY (' . ($alias !== '' ? $alias . '.' : '') . 'deleted_at IS NULL) DESC';
    }

    private function findExisting($email, $phoneDigits, $name, $company, $linkedin = null)
    {
        // 1) e-mail
        if ($email) {
            $r = $this->db->fetch(
                "SELECT * FROM whatsapp_contacts WHERE lead_email = ? AND COALESCE(is_group,0)=0" . $this->aliveFirst() . " LIMIT 1",
                [$email]
            );
            if ($r) return $r;
        }
        // 1.5) LinkedIn URL (identificador forte da prospecção híbrida).
        // Só consulta se a coluna existir (compatível com migration 080 não aplicada).
        if ($linkedin && $this->hasLinkedinColumn()) {
            $r = $this->db->fetch(
                "SELECT * FROM whatsapp_contacts WHERE linkedin_url = ? AND COALESCE(is_group,0)=0" . $this->aliveFirst() . " LIMIT 1",
                [$linkedin]
            );
            if ($r) return $r;
        }
        // 2) telefone (últimos 8 dígitos)
        if ($phoneDigits && strlen($phoneDigits) >= 8) {
            $last8 = substr($phoneDigits, -8);
            $r = $this->db->fetch(
                "SELECT * FROM whatsapp_contacts
                 WHERE COALESCE(is_group,0)=0
                   AND REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+','') LIKE ?"
                 . $this->aliveFirst() . " LIMIT 1",
                ['%' . $last8]
            );
            if ($r) return $r;
        }
        // 3) nome + empresa (heurística fraca — só se não há e-mail nem telefone)
        if (!$email && !$phoneDigits && !empty($name) && !empty($company)) {
            $r = $this->db->fetch(
                "SELECT wc.* FROM whatsapp_contacts wc
                 LEFT JOIN commercial_briefings b ON b.contact_id = wc.id
                 WHERE wc.contact_name = ? AND COALESCE(is_group,0)=0" . $this->aliveFirst('wc') . " LIMIT 1",
                [$name]
            );
            if ($r) return $r;
        }
        return null;
    }

    // ---- Criação ----

    private function createLead(array $data, $email, $phoneDigits, $userId)
    {
        $instance = $this->db->fetch("SELECT id FROM whatsapp_instances WHERE is_default = 1 LIMIT 1")
            ?: $this->db->fetch("SELECT id FROM whatsapp_instances LIMIT 1");
        if (!$instance) return null; // sem instância não é possível criar contato

        // JID com o código do país (planilha costuma vir sem o 55; sem ele o WhatsApp
        // responde que o número não existe).
        $jid = (WhatsappNumberRules::normalize($phoneDigits) ?: 'lead_' . uniqid()) . '@s.whatsapp.net';
        $insert = [
            'instance_id' => $instance['id'],
            'remote_jid' => $jid,
            'phone' => $phoneDigits ?: null,
            'lead_email' => $email ?: null,
            'contact_name' => $data['name'] ?? 'Lead',
            'assigned_to' => $data['assigned_to'] ?? null,
            'lead_source_url' => $data['source_url'] ?? null,
        ];
        // Só grava a URL do LinkedIn se a coluna existir (migration 080). Assim o
        // import funciona mesmo antes de a migration ser aplicada no servidor.
        if ($this->hasLinkedinColumn()) {
            $insert['linkedin_url'] = $this->normalizeLinkedin($data['linkedin_url'] ?? null);
        }
        // Cargo/empresa em colunas próprias (migration 174), para aparecerem no CRM.
        foreach ($this->profileFields($data) as $col => $val) $insert[$col] = $val;
        $contactId = $this->db->insert('whatsapp_contacts', $insert);

        // Briefing (origem + campos comerciais opcionais)
        $briefing = $data['briefing'] ?? [];
        $briefing['lead_source'] = $data['source'] ?? 'manual';
        if (!empty($data['description']) && empty($briefing['need'])) {
            $briefing['need'] = mb_substr($data['description'], 0, 500);
        }
        $this->saveBriefing($contactId, $briefing, $userId);

        $this->timeline($contactId, 'created', 'Lead criado', ['source' => $data['source'] ?? 'manual'], $userId);
        (new LeadScoreService())->ensure($contactId);

        return $contactId;
    }

    private function enrichExisting($contactId, $existing, array $data)
    {
        $update = [];
        // Preenche e-mail/telefone se estavam vazios (não sobrescreve)
        if (empty($existing['lead_email']) && !empty($data['email'])) {
            $update['lead_email'] = $this->normalizeEmail($data['email']);
        }
        if (empty($existing['phone']) && !empty($data['phone'])) {
            $update['phone'] = $this->normalizePhone($data['phone']);
        }
        if (empty($existing['lead_source_url']) && !empty($data['source_url'])) {
            $update['lead_source_url'] = $data['source_url'];
        }
        // LinkedIn: preenche se o contato ainda não tinha (não sobrescreve).
        // Só quando a coluna existir (compatível com migration 080 não aplicada).
        if ($this->hasLinkedinColumn() && empty($existing['linkedin_url']) && !empty($data['linkedin_url'])) {
            $update['linkedin_url'] = $this->normalizeLinkedin($data['linkedin_url']);
        }
        // Cargo/empresa: preenche se estavam vazios (não sobrescreve).
        foreach ($this->profileFields($data) as $col => $val) {
            if (empty($existing[$col])) $update[$col] = $val;
        }
        if (!empty($update)) {
            $this->db->update('whatsapp_contacts', $update, 'id = ?', [$contactId]);
        }

        // Garante que a fonte do lead fique registrada mesmo quando o contato já
        // existia (dedup). Só grava se ainda não houver fonte definida — não
        // sobrescreve a origem original.
        if (!empty($data['source'])) {
            $briefing = $this->db->fetch(
                "SELECT id, lead_source FROM commercial_briefings WHERE contact_id = ? LIMIT 1",
                [$contactId]
            );
            if (!$briefing || empty($briefing['lead_source'])) {
                $bf = ['lead_source' => $data['source']];
                if (!empty($data['briefing']['notes'])) $bf['notes'] = $data['briefing']['notes'];
                if (!empty($data['briefing']['need'])) $bf['need'] = $data['briefing']['need'];
                $this->saveBriefing($contactId, $bf, null);
            }
        }
    }

    // ---- Helpers ----

    /**
     * Colunas de perfil (cargo/empresa) a gravar, só as que existem no banco
     * (migration 174) e vieram preenchidas. Chaves aceitas: job_title, company.
     */
    private function profileFields(array $data)
    {
        $out = [];
        $title = trim((string) ($data['job_title'] ?? ''));
        $company = trim((string) ($data['company'] ?? ''));
        if ($title !== '' && SchemaInfo::hasColumn('whatsapp_contacts', 'job_title')) $out['job_title'] = mb_substr($title, 0, 190);
        if ($company !== '' && SchemaInfo::hasColumn('whatsapp_contacts', 'company_name')) $out['company_name'] = mb_substr($company, 0, 190);
        return $out;
    }

    /** Normaliza a URL do LinkedIn (trim; ignora vazio). Não faz scraping. */
    public function normalizeLinkedin($url)
    {
        $url = trim((string) $url);
        return $url !== '' ? $url : null;
    }

    /**
     * Detecta se a coluna whatsapp_contacts.linkedin_url existe (migration 080 pode
     * não ter rodado ainda). Mesmo padrão de compatibilidade usado no CrmBoard.
     * Resultado em cache estático para evitar consultas repetidas.
     */
    private function hasLinkedinColumn()
    {
        static $has = null;
        if ($has !== null) return $has;
        try {
            $r = $this->db->fetch(
                "SELECT COUNT(*) c FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'whatsapp_contacts' AND COLUMN_NAME = 'linkedin_url'"
            );
            $has = ((int) ($r['c'] ?? 0) > 0);
        } catch (\Throwable $e) {
            $has = false;
        }
        return $has;
    }

    public function normalizeEmail($email)
    {
        $email = trim((string) $email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
        return mb_strtolower($email);
    }

    public function normalizePhone($phone)
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        return $d !== '' ? $d : null;
    }

    private function saveBriefing($contactId, $data, $userId)
    {
        try {
            (new WhatsappContact())->saveBriefing($contactId, $data, $userId);
        } catch (\Throwable $e) { /* silencioso */ }
    }

    private function timeline($contactId, $type, $desc, $meta, $userId)
    {
        try {
            (new LeadTimelineService())->add($contactId, $type, $desc, $meta, $userId);
        } catch (\Throwable $e) { /* silencioso */ }
    }

    /**
     * Localiza um Lead apenas por e-mail (usado no envio manual e reply detection).
     * @return int|null contact_id
     */
    public function findByEmail($email)
    {
        $email = $this->normalizeEmail($email);
        if (!$email) return null;
        $r = $this->db->fetch("SELECT id FROM whatsapp_contacts WHERE lead_email = ? LIMIT 1", [$email]);
        return $r ? (int) $r['id'] : null;
    }
}
