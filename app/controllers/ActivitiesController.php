<?php

/**
 * CRM → Atividades do dia (comercial).
 *
 * Lista o que cada pessoa tem marcado para o dia: atividades (responder
 * cliente, ligar, follow-up, reunião, tarefa), as reuniões da Agenda e as
 * ações do LinkedIn pendentes. A atividade "Responder o cliente" é criada
 * sozinha pela sequência quando o lead responde (SequenceEngine::createReplyActivity).
 *
 * Escopo: cada um vê as próprias; super_admin pode ver de todos ou filtrar.
 *
 * Rotas:
 *   activities                 tela (GET ?date=Y-m-d&user=id|all)
 *   activities/save            POST nova atividade
 *   activities/done/{id}       POST concluir
 *   activities/reopen/{id}     POST reabrir
 *   activities/delete/{id}     POST excluir
 *   activities/leads?q=        GET busca de leads para vincular
 */
class ActivitiesController extends Controller
{
    private function requireAccess()
    {
        $this->requireModule('crm');
    }

    private function isSuperAdmin($user): bool
    {
        return ($user['role'] ?? '') === 'super_admin';
    }

    /** null = todos (só super_admin); senão o id cujas atividades são mostradas. */
    private function scopeUserId($user): ?int
    {
        if ($this->isSuperAdmin($user)) {
            $q = $_GET['user'] ?? '';
            if ($q === 'all') return null;
            if ($q !== '' && ctype_digit((string) $q)) return (int) $q;
        }
        return (int) $user['id'];
    }

    public function index()
    {
        $this->requireAccess();
        $user = $this->currentUser();
        $today = date('Y-m-d');
        $day = (string) ($_GET['date'] ?? $today);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !strtotime($day)) $day = $today;
        $scope = $this->scopeUserId($user);
        $now = time();

        $available = SalesActivity::isAvailable();
        $activities = [];
        if ($available) {
            foreach ((new SalesActivity())->listForDay($day, $scope, $day === $today) as $a) {
                $a['bucket'] = SalesActivityRules::bucket($a['due_at'], $a['status'], $day, $now);
                $activities[] = $a;
            }
        }

        // Reuniões da Agenda no dia (responsável ou participante).
        $meetings = [];
        try {
            $sql = "SELECT DISTINCT m.id, m.title, m.meeting_at, m.status, m.client_name, wc.contact_name AS crm_contact_name, u.name AS assigned_name
                    FROM agenda_meetings m
                    LEFT JOIN whatsapp_contacts wc ON wc.id = m.contact_id
                    LEFT JOIN users u ON u.id = m.assigned_to
                    LEFT JOIN agenda_meeting_participants p ON p.meeting_id = m.id
                    WHERE m.meeting_at BETWEEN ? AND ? AND m.status NOT IN ('cancelada')";
            $params = [$day . ' 00:00:00', $day . ' 23:59:59'];
            if ($scope !== null) {
                $sql .= " AND (m.assigned_to = ? OR p.user_id = ?)";
                $params[] = $scope;
                $params[] = $scope;
            }
            $meetings = Database::getInstance()->fetchAll($sql . " ORDER BY m.meeting_at ASC", $params);
        } catch (\Throwable $e) { /* agenda indisponível */ }

        // Ações do LinkedIn pendentes até hoje (Minhas Ações).
        $linkedinToday = 0;
        try { $linkedinToday = (new LinkedinTask())->counters($scope)['today'] ?? 0; } catch (\Throwable $e) {}

        $team = [];
        if ($this->isSuperAdmin($user)) {
            $team = Database::getInstance()->fetchAll(
                "SELECT id, name FROM users WHERE role IN ('super_admin','comercial','attendant','whatsapp_agent','developer') AND is_active = 1 ORDER BY name"
            );
        }

        $this->view('activities/index', [
            'user' => $user,
            'day' => $day,
            'today' => $today,
            'scope' => $scope,
            'available' => $available,
            'activities' => $activities,
            'meetings' => $meetings,
            'linkedinToday' => (int) $linkedinToday,
            'team' => $team,
        ]);
    }

    public function save()
    {
        $this->requireAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        if (!SalesActivity::isAvailable()) $this->json(['error' => 'Rode a migration 176 para usar as atividades.'], 400);
        $user = $this->currentUser();

        $v = SalesActivityRules::validateInput($_POST, time());
        if ($v['errors']) $this->json(['error' => implode(' ', $v['errors'])], 400);
        $data = $v['data'];

        // Responsável: a própria pessoa; super_admin pode marcar para outra.
        $assigned = (int) $user['id'];
        if ($this->isSuperAdmin($user) && !empty($_POST['assigned_to']) && ctype_digit((string) $_POST['assigned_to'])) {
            $assigned = (int) $_POST['assigned_to'];
        }
        if ($data['contact_id'] && !$this->canSeeLead($user, (int) $data['contact_id'])) {
            $this->json(['error' => 'Lead não encontrado.'], 404);
        }

        $id = (new SalesActivity())->create($data + [
            'assigned_to' => $assigned,
            'created_by' => (int) $user['id'],
            'source' => SalesActivityRules::SOURCE_MANUAL,
        ]);
        $this->json(['success' => true, 'id' => $id]);
    }

    public function done($id = null)
    {
        $act = $this->requireOwnedActivity($id);
        (new SalesActivity())->markDone((int) $act['id'], (int) $this->currentUser()['id']);
        $this->json(['success' => true]);
    }

    public function reopen($id = null)
    {
        $act = $this->requireOwnedActivity($id);
        (new SalesActivity())->reopen((int) $act['id']);
        $this->json(['success' => true]);
    }

    public function delete($id = null)
    {
        $act = $this->requireOwnedActivity($id);
        (new SalesActivity())->delete((int) $act['id']);
        $this->json(['success' => true]);
    }

    /** Busca de leads para vincular à atividade (nome, e-mail ou telefone). */
    public function leads()
    {
        $this->requireAccess();
        $user = $this->currentUser();
        $q = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) $this->json(['leads' => []]);
        $like = '%' . $q . '%';
        $sql = "SELECT id, contact_name, push_name, phone, lead_email FROM whatsapp_contacts
                WHERE COALESCE(is_group, 0) = 0 AND (contact_name LIKE ? OR push_name LIKE ? OR lead_email LIKE ? OR phone LIKE ?)";
        $params = [$like, $like, $like, $like];
        if (!$this->isSuperAdmin($user)) {
            $sql .= " AND assigned_to = ?";
            $params[] = (int) $user['id'];
        }
        $rows = Database::getInstance()->fetchAll($sql . " ORDER BY contact_name LIMIT 10", $params);
        $this->json(['leads' => array_map(fn($r) => [
            'id' => (int) $r['id'],
            'name' => $r['contact_name'] ?: ($r['push_name'] ?: ('Lead #' . $r['id'])),
            'detail' => trim(($r['lead_email'] ?? '') . ' ' . ($r['phone'] ?? '')),
        ], $rows)]);
    }

    private function canSeeLead($user, int $contactId): bool
    {
        $c = Database::getInstance()->fetch("SELECT assigned_to FROM whatsapp_contacts WHERE id = ?", [$contactId]);
        if (!$c) return false;
        return $this->isSuperAdmin($user) || (int) $c['assigned_to'] === (int) $user['id'];
    }

    private function requireOwnedActivity($id)
    {
        $this->requireAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        if (!SalesActivity::isAvailable()) $this->json(['error' => 'Rode a migration 176 para usar as atividades.'], 400);
        $act = (new SalesActivity())->findById((int) $id);
        $user = $this->currentUser();
        if (!$act || !SalesActivityRules::canManage($act, (int) $user['id'], $user['role'] ?? null)) {
            $this->json(['error' => 'Atividade não encontrada.'], 404);
        }
        return $act;
    }
}
