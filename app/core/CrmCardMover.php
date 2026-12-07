<?php

/**
 * Move um card do CRM para outra coluna com as regras do funil. Fonte única usada pelo
 * arrastar-e-soltar do quadro (CrmController::moveCard) e pela ação em massa de
 * Meus Leads:
 *  - coluna "Fechado": exige quem fechou, marca como convertido e registra a comissão;
 *  - coluna "Perdido": marca como perdido; "Sem Interesse"/"Sem Resposta" também
 *    bloqueiam novos envios ao lead e aos duplicados;
 *  - demais colunas: se o card tinha desfecho (convertido/perdido), reabre o negócio.
 */
class CrmCardMover
{
    private CrmBoard $board;

    public function __construct(?CrmBoard $board = null)
    {
        $this->board = $board ?? new CrmBoard();
    }

    /**
     * $beforeId/$afterId: vizinhos de onde o card foi solto no quadro (o card fica entre eles);
     * sem vizinhos, $position é o índice na coluna (ver CrmBoard::moveCard).
     *
     * @return array{ok:bool, error:?string, requires_closed_by:bool}
     */
    public function move(int $cardId, int $columnId, int $position, ?int $closedBy, int $userId, ?int $beforeId = null, ?int $afterId = null): array
    {
        $newCol = $this->board->findColumn($columnId);
        $name = $newCol['name'] ?? '';

        if (CrmRules::isClosedColumn($name)) {
            // Exigir informação de quem fechou
            if (!$closedBy) {
                return ['ok' => false, 'error' => 'Informe quem fechou o negócio.', 'requires_closed_by' => true];
            }

            // Buscar card para determinar quem prospectou
            $card = $this->board->findCard($cardId);
            $prospectedBy = $card['assigned_to'] ?? $userId;

            $this->board->moveCard($cardId, $columnId, $position, $beforeId, $afterId);

            // Marcar como convertido com as informações de fechamento
            $this->board->updateCard($cardId, [
                'lead_outcome' => 'converted',
                'outcome_at' => date('Y-m-d H:i:s'),
                'converted_by' => $closedBy,
                'prospected_by' => $prospectedBy,
            ]);

            // Registrar atividade
            $closedByName = '';
            if ($closedBy != $userId) {
                $closedUser = (new User())->findById($closedBy);
                $closedByName = $closedUser ? " por {$closedUser['name']}" : '';
            }
            $this->board->addActivity($cardId, $userId, 'move', "Movido para \"{$name}\"");
            $this->board->addActivity($cardId, $userId, 'note', "✅ Lead convertido (fechamento){$closedByName}");
        } elseif (CrmRules::isLostColumn($name)) {
            // Mover para a coluna "Perdido" marca o desfecho como perdido — antes
            // só o botão "Marcar como perdido" fazia isso, e o dashboard subcontava.
            $this->board->moveCard($cardId, $columnId, $position, $beforeId, $afterId);
            $this->board->updateCard($cardId, [
                'lead_outcome' => 'lost',
                'outcome_at' => date('Y-m-d H:i:s'),
            ]);
            $this->board->addActivity($cardId, $userId, 'move', "Movido para \"{$name}\"");
            $this->board->addActivity($cardId, $userId, 'note', '❌ Lead perdido');

            // Colunas terminais de prospecção ("Sem Interesse"/"Sem Resposta")
            // bloqueiam novos envios ao lead e aos seus duplicados (irmãos).
            $card = $this->board->findCard($cardId);
            if (!empty($card['contact_id'])
                && (CrmRules::isNotInterestedColumn($name) || CrmRules::isNoReplyColumn($name))) {
                try {
                    (new WhatsappContact())->unsubscribeWithSiblings(
                        (int) $card['contact_id'],
                        CrmRules::isNotInterestedColumn($name) ? 'Sem interesse' : 'Sem resposta'
                    );
                } catch (\Throwable $e) { /* não bloqueia a movimentação por falha aqui */ }
            }
        } else {
            // Movimentação normal. Se o card estava com desfecho (convertido/perdido)
            // e voltou para uma coluna de funil aberto, reabre o desfecho para não
            // continuar contando como convertido/perdido no dashboard.
            $card = $this->board->findCard($cardId);
            $this->board->moveCard($cardId, $columnId, $position, $beforeId, $afterId);
            if (!empty($card) && ($card['lead_outcome'] ?? 'open') !== 'open') {
                $this->board->updateCard($cardId, [
                    'lead_outcome' => 'open',
                    'outcome_at' => null,
                ]);
                $this->board->addActivity($cardId, $userId, 'note', '↩️ Lead reaberto (voltou ao funil)');
            }
            $this->board->addActivity($cardId, $userId, 'move', "Movido para \"{$name}\"");
        }

        return ['ok' => true, 'error' => null, 'requires_closed_by' => false];
    }
}
