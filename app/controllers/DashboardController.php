<?php

class DashboardController extends Controller
{
    public function index()
    {
        $this->requireLogin();
        $user = $this->currentUser();

        // Usuários de marketing têm o módulo Marketing como página principal
        if ($user['role'] === 'marketing') {
            $this->redirect('marketing');
        }

        $ticketModel = new Ticket();
        $messageModel = new TicketMessage();

        $unreadMessages = $messageModel->getUnreadCount($user['id']);

        if ($user['role'] === 'client') {
            $fullUser = (new User())->findById($user['id']);
            if ($fullUser['is_company_owner'] && $fullUser['company_id']) {
                // Responsável da empresa: vê todos os tickets da empresa (inclusive concluídos)
                $data = [
                    'user' => $user,
                    'counts' => $ticketModel->countByCompany($fullUser['company_id']),
                    'unreadMessages' => $unreadMessages,
                    'tickets' => $ticketModel->getByCompany($fullUser['company_id']),
                ];
            } else {
                $data = [
                    'user' => $user,
                    'counts' => $ticketModel->countByStatus($user['id'], $user['role']),
                    'unreadMessages' => $unreadMessages,
                    'tickets' => $ticketModel->getByClient($user['id']),
                ];
            }
            $this->view('client/dashboard', $data);
            return;
        }

        $counts = $ticketModel->countByStatus($user['id'], $user['role']);
        $data = [
            'user' => $user,
            'counts' => $counts,
            'unreadMessages' => $unreadMessages,
        ];

        // Destaque: cards criados por clientes aguardando triagem (responsável/data).
        $data['pendingClient'] = ['cards' => [], 'total' => 0];
        if (PlanningTriageRules::canSeeHighlight($user['role'])) {
            try {
                $data['pendingClient'] = (new PlanningCard())->getPendingClientCards(
                    PlanningTriageRules::companyScope(
                        $user['role'], PlanningCard::getUserAllowedCompanies($user['id'], $user['role'])
                    ), 8
                );
            } catch (\Throwable $e) { /* o destaque nunca derruba o dashboard */ }
        }

        if (in_array($user['role'], ['attendant', 'developer', 'analyst', 'comercial'])) {
            $data['tickets'] = ($user['role'] === 'comercial')
                ? $ticketModel->getByAttendantOrCreator($user['id'])
                : $ticketModel->getByAttendant($user['id']);
            $this->view('attendant/dashboard', $data);
        } else {
            $data['tickets'] = $ticketModel->getAll();
            $userModel = new User();
            $data['totalClients'] = count($userModel->getClients());
            $data['totalAttendants'] = count($userModel->getAttendants());
            $planningModel = new PlanningCard();
            $data['overdueCards'] = $planningModel->getOverdue(10);
            // Demandas em atraso separadas por status: em aberto e em andamento
            // ainda dependem de desenvolvimento; em homologação já estão, na
            // prática, finalizadas (só aguardando validação).
            $data['overdueByStatus'] = $planningModel->getOverdueGroupedByStatus(
                ['open', 'in_progress', 'em_revisao_interna', 'waiting_client', 'em_homologacao'],
                10
            );
            $this->view('admin/dashboard', $data);
        }
    }
}
