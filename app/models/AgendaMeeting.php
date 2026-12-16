<?php

class AgendaMeeting
{
    private $db;

    // Status em ordem de fluxo (colunas do Kanban).
    // Fonte única: AgendaRules::STATUSES (evita divergência entre validação e model).
    public static $statuses = AgendaRules::STATUSES;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function findById($id)
    {
        return $this->db->fetch(
            "SELECT m.*, u.name AS assigned_name, c.name AS created_by_name,
                    wc.contact_name AS crm_contact_name, wc.phone AS crm_contact_phone,
                    wc.lead_email AS crm_contact_email
             FROM agenda_meetings m
             LEFT JOIN users u ON m.assigned_to = u.id
             LEFT JOIN users c ON m.created_by = c.id
             LEFT JOIN whatsapp_contacts wc ON m.contact_id = wc.id
             WHERE m.id = ?",
            [$id]
        );
    }

    public function getList($filters = [])
    {
        $sql = "SELECT m.*, u.name AS assigned_name,
                       wc.contact_name AS crm_contact_name, wc.phone AS crm_contact_phone
                FROM agenda_meetings m
                LEFT JOIN users u ON m.assigned_to = u.id
                LEFT JOIN whatsapp_contacts wc ON m.contact_id = wc.id
                WHERE 1=1";
        $params = [];
        if (!empty($filters['assigned_to'])) {
            $sql .= " AND m.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        $sql .= " ORDER BY m.meeting_at IS NULL, m.meeting_at ASC, m.position ASC, m.id DESC";
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Reuniões de um lead (aba Agendamentos do card do CRM): onde ele é o cliente principal
     * ou um dos clientes da reunião. Mais recentes primeiro.
     */
    public function getForContact(int $contactId, int $limit = 50): array
    {
        if ($contactId <= 0) return [];
        $limit = max(1, min(200, $limit));
        $base = "SELECT m.id, m.title, m.meeting_type, m.status, m.meeting_at, m.meet_link, m.assigned_to,
                        u.name AS assigned_name
                 FROM agenda_meetings m
                 LEFT JOIN users u ON m.assigned_to = u.id
                 WHERE ";
        $order = " ORDER BY m.meeting_at IS NULL, m.meeting_at DESC, m.id DESC LIMIT {$limit}";
        try {
            return $this->db->fetchAll(
                $base . "(m.contact_id = ? OR m.id IN (SELECT mc.meeting_id FROM agenda_meeting_clients mc WHERE mc.contact_id = ?))" . $order,
                [$contactId, $contactId]
            );
        } catch (\Throwable $e) {
            // Sem a tabela de clientes da reunião (migration 162): só o cliente principal.
            return $this->db->fetchAll($base . "m.contact_id = ?" . $order, [$contactId]);
        }
    }

    /**
     * Colunas do Kanban da Agenda. Séries recorrentes aparecem por uma reunião
     * só (a próxima; ver RecurrenceSeriesRules::currentMeetingId), com o selo
     * da série (rec_total, rec_done, rec_label).
     */
    public function getGroupedByStatus($filters = [])
    {
        $grouped = [];
        foreach (self::$statuses as $s) $grouped[$s] = [];
        $rows = $this->withRecurrenceInfo(RecurrenceSeriesRules::collapseMeetings($this->getList($filters)));
        foreach ($rows as $m) {
            $grouped[$m['status']][] = $m;
        }
        return $grouped;
    }

    /** Reuniões de uma série, em ordem (id = ordem de data na criação). */
    public function getSeries(?string $group): array
    {
        if (!$group || !SchemaInfo::hasColumn('agenda_meetings', 'recurrence_group')) return [];
        return $this->db->fetchAll(
            "SELECT id, status, meeting_at, google_event_id FROM agenda_meetings WHERE recurrence_group = ? ORDER BY id ASC",
            [$group]
        );
    }

    /** Acrescenta às reuniões de série: rec_total, rec_done e rec_label ("toda semana"). */
    public function withRecurrenceInfo(array $rows): array
    {
        $groups = array_values(array_unique(array_filter(array_map(fn($r) => $r['recurrence_group'] ?? null, $rows))));
        if (!$groups) return $rows;
        $ph = implode(',', array_fill(0, count($groups), '?'));
        $bySeries = [];
        foreach ($this->db->fetchAll(
            "SELECT id, status, meeting_at, recurrence_group FROM agenda_meetings WHERE recurrence_group IN ($ph) ORDER BY id ASC",
            $groups
        ) as $r) {
            $bySeries[$r['recurrence_group']][] = $r;
        }
        $info = [];
        foreach ($bySeries as $g => $series) {
            $p = RecurrenceSeriesRules::progress($series, RecurrenceSeriesRules::MEETING_DONE);
            $info[$g] = [
                'rec_total' => $p['total'],
                'rec_done'  => $p['done'],
                'rec_label' => RecurrenceSeriesRules::rhythm(array_column(array_slice($series, 0, 2), 'meeting_at')),
            ];
        }
        foreach ($rows as &$r) {
            $g = $r['recurrence_group'] ?? null;
            if ($g && isset($info[$g])) $r = $r + $info[$g];
        }
        unset($r);
        return $rows;
    }

    public function getForCalendar($start, $end, $filters = [])
    {
        $sql = "SELECT m.*, u.name AS assigned_name, wc.contact_name AS crm_contact_name
                FROM agenda_meetings m
                LEFT JOIN users u ON m.assigned_to = u.id
                LEFT JOIN whatsapp_contacts wc ON m.contact_id = wc.id
                WHERE m.meeting_at BETWEEN ? AND ?";
        $params = [$start, $end];
        if (!empty($filters['assigned_to'])) {
            $sql .= " AND m.assigned_to = ?";
            $params[] = $filters['assigned_to'];
        }
        $sql .= " ORDER BY m.meeting_at ASC";
        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Reuniões para o Planejamento: no período, não canceladas, em que a pessoa
     * é responsável OU participante. Já devolve os eventos montados por
     * PlanningMeetingRules (com o nome dos participantes).
     *
     * @param int[]|null $userIds null = todas as reuniões; [] = nenhuma
     */
    public function getForPlanning($start, $end, ?array $userIds = null): array
    {
        if ($userIds !== null && !$userIds) return [];

        $sql = "SELECT m.*, u.name AS assigned_name, wc.contact_name AS crm_contact_name
                FROM agenda_meetings m
                LEFT JOIN users u ON m.assigned_to = u.id
                LEFT JOIN whatsapp_contacts wc ON m.contact_id = wc.id
                WHERE m.meeting_at IS NOT NULL AND m.meeting_at BETWEEN ? AND ?
                  AND m.status <> 'cancelada'";
        $params = [$start, $end];
        if ($userIds !== null) {
            $ph = implode(',', array_fill(0, count($userIds), '?'));
            $sql .= " AND (m.assigned_to IN ($ph)
                           OR EXISTS (SELECT 1 FROM agenda_meeting_participants p
                                      WHERE p.meeting_id = m.id AND p.user_id IN ($ph)))";
            $params = array_merge($params, $userIds, $userIds);
        }
        $sql .= " ORDER BY m.meeting_at ASC, m.id ASC";
        $rows = $this->db->fetchAll($sql, $params);
        if (!$rows) return [];

        $ids = array_map(fn($r) => (int) $r['id'], $rows);
        $names = [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        foreach ($this->db->fetchAll(
            "SELECT p.meeting_id, u.name FROM agenda_meeting_participants p
             JOIN users u ON u.id = p.user_id WHERE p.meeting_id IN ($ph) ORDER BY u.name",
            $ids
        ) as $r) {
            $names[(int) $r['meeting_id']][] = $r['name'];
        }

        $events = [];
        foreach ($rows as $r) {
            if (!PlanningMeetingRules::isShown($r)) continue;
            $events[] = PlanningMeetingRules::toEvent($r, $names[(int) $r['id']] ?? []);
        }
        return $events;
    }

    public function create($data)
    {
        return $this->db->insert('agenda_meetings', $data);
    }

    public function update($id, $data)
    {
        return $this->db->update('agenda_meetings', $data, 'id = ?', [$id]);
    }

    public function updateStatus($id, $status, $position = 0)
    {
        return $this->db->update('agenda_meetings', ['status' => $status, 'position' => $position], 'id = ?', [$id]);
    }

    public function delete($id)
    {
        return $this->db->delete('agenda_meetings', 'id = ?', [$id]);
    }

    // --- Participantes internos da reunião ---

    /**
     * Define os participantes da reunião (substitui os existentes).
     */
    public function setParticipants($meetingId, array $userIds)
    {
        $this->db->delete('agenda_meeting_participants', 'meeting_id = ?', [$meetingId]);
        foreach ($userIds as $uid) {
            if (!$uid) continue;
            $this->db->insert('agenda_meeting_participants', [
                'meeting_id' => (int)$meetingId,
                'user_id' => (int)$uid,
            ]);
        }
    }

    /**
     * Retorna os participantes (users) de uma reunião.
     */
    public function getParticipants($meetingId)
    {
        return $this->db->fetchAll(
            "SELECT u.id, u.name, u.email, u.phone, u.role
             FROM agenda_meeting_participants p
             JOIN users u ON p.user_id = u.id
             WHERE p.meeting_id = ?
             ORDER BY u.name",
            [$meetingId]
        );
    }

    /**
     * Retorna nome, e-mail e telefone dos participantes internos de uma reunião,
     * usado para disparar notificações (WhatsApp + e-mail).
     */
    public function getParticipantContacts($meetingId)
    {
        return $this->db->fetchAll(
            "SELECT u.id, u.name, u.email, u.phone
             FROM agenda_meeting_participants p
             JOIN users u ON p.user_id = u.id
             WHERE p.meeting_id = ?
             ORDER BY u.name",
            [$meetingId]
        );
    }

    /**
     * Retorna apenas os emails dos participantes internos de uma reunião.
     */
    public function getParticipantEmails($meetingId)
    {
        $rows = $this->db->fetchAll(
            "SELECT u.email FROM agenda_meeting_participants p
             JOIN users u ON p.user_id = u.id
             WHERE p.meeting_id = ? AND u.email IS NOT NULL AND u.email <> ''",
            [$meetingId]
        );
        return array_column($rows, 'email');
    }

    // --- Clientes (comerciais) da reunião: N por reunião ---

    /**
     * Define os clientes da reunião (substitui os existentes).
     *
     * Espera uma lista normalizada por AgendaRules::parseClients:
     * [['contact_id'=>?int,'name'=>,'email'=>,'phone'=>], ...]. A ordem define
     * a posição (0 = cliente principal).
     */
    public function setClients($meetingId, array $clients)
    {
        $this->db->delete('agenda_meeting_clients', 'meeting_id = ?', [$meetingId]);
        $pos = 0;
        foreach ($clients as $c) {
            $cid = isset($c['contact_id']) ? (int) $c['contact_id'] : 0;
            $this->db->insert('agenda_meeting_clients', [
                'meeting_id'   => (int) $meetingId,
                'contact_id'   => $cid > 0 ? $cid : null,
                'client_name'  => ($c['name'] ?? '') !== '' ? $c['name'] : null,
                'client_phone' => ($c['phone'] ?? '') !== '' ? $c['phone'] : null,
                'client_email' => ($c['email'] ?? '') !== '' ? $c['email'] : null,
                'position'     => $pos++,
            ]);
        }
    }

    /**
     * Retorna os clientes da reunião em ordem (posição 0 = principal).
     * O snapshot gravado tem prioridade; se faltar algum campo, completa com
     * os dados do contato do CRM vinculado (whatsapp_contacts).
     */
    public function getClients($meetingId)
    {
        return $this->db->fetchAll(
            "SELECT mc.id, mc.contact_id, mc.position,
                    COALESCE(NULLIF(mc.client_name, ''),  wc.contact_name) AS name,
                    COALESCE(NULLIF(mc.client_phone, ''), wc.phone)        AS phone,
                    COALESCE(NULLIF(mc.client_email, ''), wc.lead_email)   AS email,
                    wc.remote_jid AS jid
             FROM agenda_meeting_clients mc
             LEFT JOIN whatsapp_contacts wc ON mc.contact_id = wc.id
             WHERE mc.meeting_id = ?
             ORDER BY mc.position ASC, mc.id ASC",
            [$meetingId]
        );
    }

    /**
     * Retorna os clientes da reunião com os canais de contato prontos para a
     * notificação (nome, e-mail, telefone). Útil para iterar e-mail + WhatsApp.
     */
    public function getClientContacts($meetingId)
    {
        $rows = $this->getClients($meetingId);
        return array_map(function ($r) {
            return [
                'contact_id' => $r['contact_id'] !== null ? (int) $r['contact_id'] : null,
                'name'  => trim((string) ($r['name'] ?? '')),
                'email' => trim((string) ($r['email'] ?? '')),
                'phone' => preg_replace('/\D/', '', trim((string) ($r['phone'] ?? ''))),
                'jid'   => (string) ($r['jid'] ?? ''),
            ];
        }, $rows);
    }

    // --- Métricas de performance para o Dashboard Comercial ---

    /**
     * Conta reuniões por status para um ou todos os usuários em um período.
     * Retorna array associativo: [user_id => [status => count, ...], ...]
     */
    public function getPerformanceStats($startDate = null, $endDate = null, $userId = null)
    {
        $sql = "SELECT m.assigned_to, u.name AS user_name, m.status, COUNT(*) AS total
                FROM agenda_meetings m
                JOIN users u ON m.assigned_to = u.id
                WHERE m.assigned_to IS NOT NULL";
        $params = [];

        if ($startDate) {
            $sql .= " AND m.created_at >= ?";
            $params[] = $startDate . ' 00:00:00';
        }
        if ($endDate) {
            $sql .= " AND m.created_at <= ?";
            $params[] = $endDate . ' 23:59:59';
        }
        if ($userId) {
            $sql .= " AND m.assigned_to = ?";
            $params[] = $userId;
        }

        $sql .= " GROUP BY m.assigned_to, u.name, m.status ORDER BY u.name, m.status";
        $rows = $this->db->fetchAll($sql, $params);

        $result = [];
        foreach ($rows as $r) {
            $uid = $r['assigned_to'];
            if (!isset($result[$uid])) {
                $result[$uid] = ['user_name' => $r['user_name'], 'total' => 0];
                foreach (self::$statuses as $s) $result[$uid][$s] = 0;
            }
            $result[$uid][$r['status']] = (int)$r['total'];
            $result[$uid]['total'] += (int)$r['total'];
        }
        return $result;
    }

    /**
     * Contatos únicos atendidos (com reunião marcada) por usuário em um período.
     */
    public function getUniqueContactsByUser($startDate = null, $endDate = null, $userId = null)
    {
        $sql = "SELECT m.assigned_to, COUNT(DISTINCT m.contact_id) AS contacts
                FROM agenda_meetings m
                WHERE m.assigned_to IS NOT NULL AND m.contact_id IS NOT NULL";
        $params = [];

        if ($startDate) {
            $sql .= " AND m.created_at >= ?";
            $params[] = $startDate . ' 00:00:00';
        }
        if ($endDate) {
            $sql .= " AND m.created_at <= ?";
            $params[] = $endDate . ' 23:59:59';
        }
        if ($userId) {
            $sql .= " AND m.assigned_to = ?";
            $params[] = $userId;
        }

        $sql .= " GROUP BY m.assigned_to";
        $rows = $this->db->fetchAll($sql, $params);

        $result = [];
        foreach ($rows as $r) {
            $result[$r['assigned_to']] = (int)$r['contacts'];
        }
        return $result;
    }

    /**
     * Série mensal de reuniões por status (últimos N meses), opcionalmente por usuário.
     */
    public function getMonthlyTrend($months = 6, $userId = null, $endAnchor = null, ?array $userIds = null)
    {
        // $userIds: restringe a série a um conjunto de pessoas (ex.: só a equipe
        // comercial no Dashboard Comercial). Lista vazia = ninguém → série zerada.
        $userIds = $userIds === null ? null : array_values(array_filter(array_map('intval', $userIds)));
        if ($userIds !== null && !$userIds) $userIds = [0];

        // Âncora do último mês da série: por padrão o mês atual; quando o dashboard
        // filtra um período, ancora no fim do período para a série refletir o filtro.
        $anchorTs = $endAnchor ? strtotime((string) $endAnchor) : time();
        if (!$anchorTs) $anchorTs = time();
        $anchorYm = date('Y-m-01', $anchorTs);

        $result = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months", strtotime($anchorYm)));
            $sql = "SELECT status, COUNT(*) as total FROM agenda_meetings
                    WHERE DATE_FORMAT(created_at, '%Y-%m') = ?";
            $params = [$ym];
            if ($userId) {
                $sql .= " AND assigned_to = ?";
                $params[] = $userId;
            } elseif ($userIds !== null) {
                $sql .= " AND assigned_to IN (" . implode(',', array_fill(0, count($userIds), '?')) . ")";
                $params = array_merge($params, $userIds);
            }
            $sql .= " GROUP BY status";
            $rows = $this->db->fetchAll($sql, $params);

            $entry = ['month' => $ym, 'label' => date('m/Y', strtotime($ym . '-01'))];
            foreach (self::$statuses as $s) $entry[$s] = 0;
            foreach ($rows as $r) {
                $entry[$r['status']] = (int)$r['total'];
            }
            $result[] = $entry;
        }
        return $result;
    }

    /**
     * Métricas de fechamento: quantas reuniões convertidas cada usuário fechou ele mesmo vs terceiros.
     * Retorna: [user_id => ['closed_self' => X, 'closed_by_others' => Y], ...]
     */
    public function getClosingStats($startDate = null, $endDate = null, $userId = null)
    {
        // Fechamentos onde o próprio responsável fechou (assigned_to == closed_by)
        $sqlSelf = "SELECT m.assigned_to AS user_id, COUNT(*) AS total
                    FROM agenda_meetings m
                    WHERE m.status = 'convertida' AND m.closed_by IS NOT NULL AND m.assigned_to = m.closed_by";
        $params = [];
        if ($startDate) { $sqlSelf .= " AND m.created_at >= ?"; $params[] = $startDate . ' 00:00:00'; }
        if ($endDate) { $sqlSelf .= " AND m.created_at <= ?"; $params[] = $endDate . ' 23:59:59'; }
        if ($userId) { $sqlSelf .= " AND m.assigned_to = ?"; $params[] = $userId; }
        $sqlSelf .= " GROUP BY m.assigned_to";
        $selfRows = $this->db->fetchAll($sqlSelf, $params);

        // Fechamentos onde outra pessoa fechou (assigned_to != closed_by) — perspectiva do prospector
        $sqlOther = "SELECT m.assigned_to AS user_id, COUNT(*) AS total
                     FROM agenda_meetings m
                     WHERE m.status = 'convertida' AND m.closed_by IS NOT NULL AND m.assigned_to != m.closed_by";
        $params2 = [];
        if ($startDate) { $sqlOther .= " AND m.created_at >= ?"; $params2[] = $startDate . ' 00:00:00'; }
        if ($endDate) { $sqlOther .= " AND m.created_at <= ?"; $params2[] = $endDate . ' 23:59:59'; }
        if ($userId) { $sqlOther .= " AND m.assigned_to = ?"; $params2[] = $userId; }
        $sqlOther .= " GROUP BY m.assigned_to";
        $otherRows = $this->db->fetchAll($sqlOther, $params2);

        // Fechamentos que o user realizou para outros (ele como closed_by mas não é o assigned_to)
        $sqlClosedFor = "SELECT m.closed_by AS user_id, COUNT(*) AS total
                         FROM agenda_meetings m
                         WHERE m.status = 'convertida' AND m.closed_by IS NOT NULL AND m.assigned_to != m.closed_by";
        $params3 = [];
        if ($startDate) { $sqlClosedFor .= " AND m.created_at >= ?"; $params3[] = $startDate . ' 00:00:00'; }
        if ($endDate) { $sqlClosedFor .= " AND m.created_at <= ?"; $params3[] = $endDate . ' 23:59:59'; }
        if ($userId) { $sqlClosedFor .= " AND m.closed_by = ?"; $params3[] = $userId; }
        $sqlClosedFor .= " GROUP BY m.closed_by";
        $closedForRows = $this->db->fetchAll($sqlClosedFor, $params3);

        $result = [];
        foreach ($selfRows as $r) {
            $uid = $r['user_id'];
            if (!isset($result[$uid])) $result[$uid] = ['closed_self' => 0, 'closed_by_others' => 0, 'closed_for_others' => 0];
            $result[$uid]['closed_self'] = (int)$r['total'];
        }
        foreach ($otherRows as $r) {
            $uid = $r['user_id'];
            if (!isset($result[$uid])) $result[$uid] = ['closed_self' => 0, 'closed_by_others' => 0, 'closed_for_others' => 0];
            $result[$uid]['closed_by_others'] = (int)$r['total'];
        }
        foreach ($closedForRows as $r) {
            $uid = $r['user_id'];
            if (!isset($result[$uid])) $result[$uid] = ['closed_self' => 0, 'closed_by_others' => 0, 'closed_for_others' => 0];
            $result[$uid]['closed_for_others'] = (int)$r['total'];
        }
        return $result;
    }

    /**
     * Retorna o token da gravação mais recente com ata gerada (transcribe_status='done'
     * e summary não-vazio) vinculada à reunião via video_rooms.meeting_id.
     * Retorna null se não houver nenhuma.
     */
    public function getLatestMinutesToken($meetingId)
    {
        $meetingId = (int)$meetingId;
        if ($meetingId <= 0) return null;
        $row = $this->db->fetch(
            "SELECT r.token
             FROM video_recordings r
             JOIN video_rooms vr ON vr.id = r.room_id
             WHERE vr.meeting_id = ?
               AND r.transcribe_status = 'done'
               AND r.summary IS NOT NULL
               AND r.summary <> ''
             ORDER BY r.created_at DESC
             LIMIT 1",
            [$meetingId]
        );
        return $row ? $row['token'] : null;
    }
}
