<?php

/**
 * Contrato comercial (Fase 4). Model fino sobre Database.
 * Mantém o contrato, seu histórico e as transições de status (via ContractRules).
 */
class Contract
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function generateToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function findById($id)
    {
        return $this->db->fetch(
            "SELECT c.*, p.title AS proposal_title, u.name AS created_by_name
             FROM contracts c
             LEFT JOIN proposals p ON c.proposal_id = p.id
             LEFT JOIN users u ON c.created_by = u.id
             WHERE c.id = ?",
            [$id]
        );
    }

    public function findByToken($token)
    {
        $token = trim((string)$token);
        if ($token === '') return null;
        return $this->db->fetch("SELECT * FROM contracts WHERE public_token = ? LIMIT 1", [$token]);
    }

    public function findByClickSignDocKey($key)
    {
        $key = trim((string)$key);
        if ($key === '') return null;
        return $this->db->fetch("SELECT * FROM contracts WHERE clicksign_doc_key = ? LIMIT 1", [$key]);
    }

    public function getAll(array $filters = [])
    {
        $sql = "SELECT c.*, u.name AS created_by_name
                FROM contracts c
                LEFT JOIN users u ON c.created_by = u.id
                WHERE 1=1";
        $params = [];
        if (!empty($filters['status'])) { $sql .= " AND c.status = ?"; $params[] = $filters['status']; }
        $sql .= " ORDER BY c.id DESC";
        try { return $this->db->fetchAll($sql, $params); } catch (\Throwable $e) { return []; }
    }

    public function create($data)
    {
        if (empty($data['public_token'])) $data['public_token'] = $this->generateToken();
        return $this->db->insert('contracts', $data);
    }

    public function update($id, $data)
    {
        return $this->db->update('contracts', $data, 'id = ?', [$id]);
    }

    // ================= Eventos =================

    public function addEvent($contractId, $userId, $type, $description = null)
    {
        return $this->db->insert('contract_events', [
            'contract_id' => $contractId,
            'user_id' => $userId,
            'event_type' => $type,
            'description' => $description,
        ]);
    }

    public function getEvents($contractId, $limit = 50)
    {
        return $this->db->fetchAll(
            "SELECT e.*, u.name AS user_name
             FROM contract_events e
             LEFT JOIN users u ON e.user_id = u.id
             WHERE e.contract_id = ?
             ORDER BY e.created_at DESC, e.id DESC
             LIMIT " . (int)$limit,
            [$contractId]
        );
    }

    /**
     * Muda o status validando a transição (ContractRules) e registra evento.
     * @return bool true se mudou; false se transição inválida.
     */
    public function changeStatus($contractId, $newStatus, $userId = null, $extra = []): bool
    {
        $c = $this->findById($contractId);
        if (!$c) return false;
        $from = $c['status'];
        if (!ContractRules::canTransition($from, $newStatus)) return false;

        $this->update($contractId, array_merge(['status' => $newStatus], $extra));
        $this->addEvent($contractId, $userId, 'status', "Status: {$from} -> {$newStatus}");
        return true;
    }

    /**
     * Cria um contrato a partir de uma proposta aceita, aplicando o corpo do
     * modelo escolhido. Copia os dados do cliente da proposta e o CPF/CNPJ do
     * cadastro da empresa, quando houver.
     */
    public function createFromProposal(array $proposal, ?array $template, $userId): int
    {
        $company = null;
        if (!empty($proposal['company_id'])) {
            $company = $this->db->fetch("SELECT * FROM companies WHERE id = ?", [(int)$proposal['company_id']]);
        }
        // Dados pessoais (PF/PJ) do card têm prioridade sobre o cadastro da empresa.
        $personal = !empty($proposal['contact_id']) ? (new WhatsappContact())->getPersonalData((int)$proposal['contact_id']) : null;
        $pv = ContractTemplateVars::personalValues($personal);
        $document = trim($pv['document'] ?: (string)($company['document'] ?? '')) ?: null;
        $address = trim($pv['address'] ?: (string)($company['address'] ?? '')) ?: null;
        $body = $template['body'] ?? '';
        // Substitui as variáveis {{...}} do modelo pelos dados da proposta.
        if ($body !== '' && class_exists('ContractTemplateVars')) {
            $values = $this->templateValues($proposal + ['client_document' => $document, 'client_address' => $address], $proposal, $company['name'] ?? null, $company, $personal);
            $body = ContractTemplateVars::render($body, $values);
        }
        return $this->create([
            'public_token' => $this->generateToken(),
            'title'        => 'Contrato — ' . ($proposal['title'] ?? 'Proposta'),
            'proposal_id'  => $proposal['id'] ?? null,
            'template_id'  => $template['id'] ?? null,
            'contact_id'   => $proposal['contact_id'] ?? null,
            'company_id'   => $proposal['company_id'] ?? null,
            'client_name'  => $proposal['client_name'] ?? null,
            'client_email' => $proposal['client_email'] ?? null,
            'client_phone' => $proposal['client_phone'] ?? null,
            'client_document' => $document,
            'client_address'  => $address,
            'body'         => $body,
            'status'       => ContractRules::STATUS_DRAFT,
            'created_by'   => $userId,
        ]);
    }

    /**
     * Valores das variáveis do modelo para um contrato já existente: dados do
     * cliente do contrato e totais, itens e condição da proposta vinculada.
     */
    public function valuesForContract(array $contract): array
    {
        $proposal = null;
        if (!empty($contract['proposal_id'])) {
            $proposal = (new Proposal())->findById((int)$contract['proposal_id']) ?: null;
        }
        $company = null;
        if (!empty($contract['company_id'])) {
            $company = $this->db->fetch("SELECT * FROM companies WHERE id = ?", [(int)$contract['company_id']]);
        }
        $contactId = $contract['contact_id'] ?? ($proposal['contact_id'] ?? null);
        $personal = $contactId ? (new WhatsappContact())->getPersonalData((int)$contactId) : null;
        $pv = ContractTemplateVars::personalValues($personal);
        // Documento e endereço do contrato; se vazios, vêm dos dados pessoais do card e, depois, do cadastro da empresa.
        $client = [
            'client_name'     => $contract['client_name'] ?? '',
            'client_email'    => $contract['client_email'] ?? '',
            'client_phone'    => $contract['client_phone'] ?? '',
            'client_document' => ($contract['client_document'] ?? '') !== '' ? $contract['client_document'] : ($pv['document'] ?: (string)($company['document'] ?? '')),
            'client_address'  => ($contract['client_address'] ?? '') !== '' ? $contract['client_address'] : ($pv['address'] ?: (string)($company['address'] ?? '')),
        ];
        $base = $proposal ? array_merge($proposal, $client) : $client + ['title' => $contract['title'] ?? ''];
        return $this->templateValues($base, $proposal, $company['name'] ?? null, $company, $personal);
    }

    /** Monta os valores das variáveis com os itens da proposta e as configurações. */
    private function templateValues(array $data, ?array $proposal, ?string $companyName, ?array $company = null, ?array $personal = null): array
    {
        $pv = ContractTemplateVars::personalValues($personal);
        $items = [];
        if (!empty($proposal['id'])) {
            try { $items = (new Proposal())->getItems((int)$proposal['id']); } catch (\Throwable $e) { $items = []; }
        }
        $prestador = class_exists('Config') ? (string) Config::get('app_name') : null;
        $paymentDefault = class_exists('Config') ? (string) Config::get('payment_condition_default') : null;
        $cfg = fn($k) => class_exists('Config') ? trim((string) Config::get($k)) : '';
        $extra = [
            'prestador_razao_social' => $cfg('contractor_legal_name') ?: (string)$prestador,
            'prestador_cnpj' => $cfg('contractor_document'),
            'prestador_endereco' => $cfg('contractor_address'),
            'prestador_representante' => $cfg('contractor_representative'),
            'prestador_representante_cpf' => $cfg('contractor_representative_document'),
            'prestador_email' => $cfg('contractor_email'),
            'prestador_telefone' => $cfg('contractor_phone'),
            'prestador_foro' => $cfg('contractor_forum'),
            'cliente_razao_social' => trim((string)($company['legal_name'] ?? '')) ?: (string)($companyName ?? ''),
            'cliente_representante' => (string)($company['representative_name'] ?? ''),
            'cliente_representante_cpf' => (string)($company['representative_document'] ?? ''),
        ];
        // Dados pessoais preenchidos no card sobrepõem o cadastro da empresa.
        $extra = array_merge($extra, array_filter($pv['extra'], fn($v) => $v !== ''));
        if ($pv['extra'] && $pv['extra']['cliente_razao_social'] !== '') $companyName = $pv['extra']['cliente_razao_social'];
        return ContractTemplateVars::valuesFromProposal($data, $prestador, $companyName, $items, $paymentDefault, $extra);
    }

    /**
     * Devolve o contrato à elaboração (somente admin, checado no controller).
     * Zera aprovação e dados da assinatura; o link público continua o mesmo.
     */
    public function adminReopen($contractId, $userId): bool
    {
        $c = $this->findById($contractId);
        if (!$c || !ContractRules::canAdminReopen($c['status'])) return false;
        $this->update($contractId, [
            'status' => ContractRules::STATUS_DRAFT,
            'approved_at' => null, 'reject_reason' => null, 'sent_signature_at' => null,
            'clicksign_doc_key' => null, 'clicksign_signer_key' => null, 'clicksign_request_key' => null,
        ]);
        $note = $c['status'] === ContractRules::STATUS_AWAITING_SIGNATURE ? ' O documento enviado à ClickSign foi desvinculado.' : '';
        $this->addEvent($contractId, $userId, 'admin_reopen', "Admin devolveu o contrato para edição (estava: {$c['status']}).{$note}");
        return true;
    }
}
