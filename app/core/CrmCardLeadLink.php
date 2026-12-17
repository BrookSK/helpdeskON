<?php

/**
 * Liga um card do CRM ao lead do e-mail digitado.
 *
 * O e-mail mora no lead (whatsapp_contacts), não no card. Card criado à mão nasce
 * sem lead; ao informar o e-mail, o lead é encontrado ou criado pelo LeadResolver,
 * como na importação de planilha.
 */
class CrmCardLeadLink
{
    private $board;
    private $resolver;

    public function __construct()
    {
        $this->board = new CrmBoard();
        $this->resolver = new LeadResolver();
    }

    /**
     * Confere tudo antes de gravar: com erro, nada é criado.
     *
     * @param array $data name, email, phone, assigned_to
     * @param bool $allowReuse aceita devolver o card antigo de um lead excluído (só na criação)
     * @return array {error: ?string, contact_id: ?int, phone: ?string, reuse_card_id: ?int}
     *               reuse_card_id: lead excluído que voltou e já tinha card no quadro
     */
    public function link(array $data, int $boardId, ?int $actorId = null, bool $allowReuse = false): array
    {
        $fail = fn(string $msg) => ['error' => $msg, 'contact_id' => null, 'phone' => null, 'reuse_card_id' => null];

        $norm = LeadContactSync::normalize([], ['lead_email' => $data['email'] ?? '', 'phone' => $data['phone'] ?? '']);
        if ($norm['error'] !== null) return $fail($norm['error']);
        if (empty($norm['changes']['lead_email'])) return $fail('Informe o e-mail do lead.');
        $email = mb_strtolower($norm['changes']['lead_email']);
        $phone = $norm['changes']['phone'] ?? null;

        $reuse = null;
        $existing = $this->resolver->find($email, $phone);
        if ($existing) {
            $name = $existing['contact_name'] ?: 'sem nome';
            $current = trim((string) ($existing['lead_email'] ?? ''));
            if ($current !== '' && mb_strtolower($current) !== $email) {
                return $fail("Este telefone já é do lead \"{$name}\", com o e-mail {$current}. Confira o telefone ou deixe-o em branco.");
            }
            $cardId = $this->board->findContactCardInBoard((int) $existing['id'], $boardId);
            if ($cardId && empty($existing['deleted_at'])) {
                $card = $this->board->findCard($cardId);
                return $fail("Este lead já está neste quadro: \"{$name}\", na coluna \"{$card['column_name']}\".");
            }
            if ($cardId && !$allowReuse) {
                return $fail("O lead \"{$name}\" foi excluído e já tinha um card neste quadro. Para recuperá-lo, use \"Novo Card\" com este e-mail.");
            }
            $reuse = $cardId;
        }

        $contactId = $this->resolver->resolve([
            'name' => $data['name'] ?? null,
            'email' => $email,
            'phone' => $phone,
            'source' => 'manual',
            'assigned_to' => $data['assigned_to'] ?? null,
        ], $actorId);
        if (!$contactId) return $fail('Não há uma instância de WhatsApp cadastrada para vincular o lead. Conecte o WhatsApp antes.');

        return ['error' => null, 'contact_id' => (int) $contactId, 'phone' => $phone, 'reuse_card_id' => $reuse];
    }
}
