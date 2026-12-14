<?php

class PlanningController extends Controller
{
    private $cardModel;

    /**
     * Quantos cards renderizar por coluna no 1º carregamento do Kanban. O
     * excedente vem por "Carregar mais" (columnCards). Valor alto o bastante
     * para o uso diário caber de primeira, mas que evita pintar centenas de
     * cards de uma vez (lag/altura gigante) em colunas como "Concluído".
     */
    private const KANBAN_PAGE_SIZE = 50;

    public function __construct()
    {
        $this->cardModel = new PlanningCard();
    }

    // Página principal — Kanban + Calendário
    public function index()
    {
        $this->requireLogin();
        $user = $this->currentUser();

        // Cliente é redirecionado para o cronograma dele (calendário + Gantt)
        if ($user['role'] === 'client') {
            $this->redirect('planning/clientSchedule');
            return;
        }

        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);

        $filters = $this->kanbanFiltersFromRequest($_GET, $user);
        $allowedCompanies = $filters['allowed_companies'] ?? null;

        // Kanban paginado: renderiza só o 1º lote por coluna (evita página gigante
        // e lag quando uma coluna tem centenas de cards). O resto vem via
        // columnCards() sob demanda ("Carregar mais"). As contagens totais
        // alimentam o botão. KANBAN_PAGE_SIZE é grande o bastante para o uso
        // normal caber de primeira, mas limita colunas enormes (ex.: Concluído).
        $grouped = $this->cardModel->getGroupedByStatus($filters, self::KANBAN_PAGE_SIZE);
        $columnCounts = $this->cardModel->getColumnCounts($filters);

        $companyModel = new Company();
        // Atendente/agent só vê empresas que tem acesso
        if ($allowedCompanies !== null && !in_array(0, $allowedCompanies)) {
            $allCompanies = $companyModel->getAll();
            $companies = array_filter($allCompanies, fn($c) => in_array($c['id'], $allowedCompanies));
        } else {
            $companies = $companyModel->getAll();
        }

        $userModel = new User();

        // whatsapp_agent/developer/analyst/comercial só veem a si mesmos na lista de responsáveis
        if (in_array($user['role'], ['whatsapp_agent', 'developer', 'analyst', 'comercial'])) {
            $teamMembers = [['id' => $user['id'], 'name' => $user['name']]];
        } else {
            // Filtro "Responsáveis": mesmos papéis que podem ser DONOS do card
            // (inclui developer), para que seja possível filtrar por qualquer dono.
            $teamMembers = $userModel->getByRoles(['super_admin', 'attendant', 'whatsapp_agent', 'analyst', 'developer']);
        }

        // Listas específicas por papel para os seletores do card. A elegibilidade
        // de cada campo (Atendente/Técnico/Analista) vem de AssignmentRules —
        // fonte única usada também na validação do servidor (store/update), para
        // que dropdown e persistência nunca divirjam.
        // Regra: atendente e analista PODEM ser técnico; developer (técnico) NÃO
        // pode ser analista.
        $attendantsList = $userModel->getByRoles(AssignmentRules::rolesForField(AssignmentRules::FIELD_ATTENDANT));
        $techniciansList = $userModel->getByRoles(AssignmentRules::rolesForField(AssignmentRules::FIELD_TECHNICAL));
        $analystsList = $userModel->getByRoles(AssignmentRules::rolesForField(AssignmentRules::FIELD_ANALYST));

        // Lista de solicitantes (criadores dos cards) para o filtro
        $requesters = $this->cardModel->getRequesters($allowedCompanies);

        // (Atividade predecessora agora usa autocomplete via planning/searchCards,
        // em vez de um <select> com todos os cards — inviável com muitos cards.)

        // Contadores dos atalhos do Planejamento no celular. Cada um aplica os
        // filtros atuais + o próprio atalho (é o número que a lista vai mostrar).
        $quickCounts = [
            'mine'  => $this->cardModel->countCards(array_merge(array_diff_key($filters, ['assigned_none' => 1]), ['assigned_to' => [$user['id']]])),
            'late'  => $this->cardModel->countCards(array_merge($filters, ['deadline' => 'late'])),
            'today' => $this->cardModel->countCards(array_merge($filters, ['deadline' => 'today'])),
        ];

        // Destaque: cards criados por clientes que ainda precisam de triagem.
        $pendingClient = ['cards' => [], 'total' => 0];
        if (PlanningTriageRules::canSeeHighlight($user['role'])) {
            try {
                $pendingClient = $this->cardModel->getPendingClientCards(
                    PlanningTriageRules::companyScope($user['role'], $allowedCompanies), 8
                );
            } catch (\Throwable $e) { /* o destaque nunca derruba a tela */ }
        }

        // Próximas reuniões da Agenda do próprio usuário (hoje + 7 dias).
        $upcomingMeetings = [];
        try {
            $upcomingMeetings = (new AgendaMeeting())->getForPlanning(
                date('Y-m-d 00:00:00'), date('Y-m-d 23:59:59', strtotime('+7 days')), [(int) $user['id']]
            );
            // Hoje: some o que já terminou.
            $nowTs = time();
            $upcomingMeetings = array_values(array_filter(
                $upcomingMeetings,
                fn($m) => strtotime($m['end_at']) >= $nowTs
            ));
        } catch (\Throwable $e) { /* reuniões são complementares */ }

        // Mural "Quem está indisponível": hoje + próximos dias, de todas as pessoas.
        $unavailBoard = [];
        try {
            $nowStr = date('Y-m-d H:i:s');
            $unavailBoard = UnavailabilityRules::boardItems(
                (new Unavailability())->getForRange(
                    $nowStr, date('Y-m-d 23:59:59', strtotime('+' . (UnavailabilityRules::BOARD_DAYS - 1) . ' days'))
                ),
                $nowStr
            );
            // Quem pode editar/excluir cada item (botão de lápis no mural).
            foreach ($unavailBoard as &$ubItem) {
                $ubItem['can_manage'] = UnavailabilityRules::canManage((string) $user['role'], (int) $user['id'], (int) $ubItem['user_id']);
            }
            unset($ubItem);
        } catch (\Throwable $e) { /* o mural nunca derruba a tela (tabela ausente, etc.) */ }

        // Formulário de reunião da Agenda (agenda/_modal.php), para editar e excluir
        // reuniões pelo Planejamento. Só para quem tem acesso à Agenda.
        $meetingModal = null;
        if (Permissions::canAccess($user['role'], 'agenda')) {
            try {
                $meetingModal = [
                    'team' => $userModel->getByRoles(['super_admin', 'comercial', 'marketing']),
                    'leads' => (new WhatsappContact())->getLeadsForSelect(),
                    'companies' => $companyModel->getAll(),
                    'participants' => $userModel->getGroupedByRole(['super_admin', 'attendant', 'developer', 'analyst', 'comercial', 'marketing', 'whatsapp_agent']),
                ];
            } catch (\Throwable $e) { $meetingModal = null; }
        }

        $this->view('planning/index', [
            'user' => $user,
            'meetingModal' => $meetingModal,
            'pendingClient' => $pendingClient,
            'upcomingMeetings' => $upcomingMeetings,
            'unavailBoard' => $unavailBoard,
            'canOpenAgenda' => Permissions::canAccess($user['role'], 'agenda'),
            'googleCalendar' => (new GoogleUserCalendar())->statusFor((int) $user['id']),
            'grouped' => $grouped,
            'companies' => $companies,
            'teamMembers' => $teamMembers,
            'attendantsList' => $attendantsList,
            'techniciansList' => $techniciansList,
            'analystsList' => $analystsList,
            'requesters' => $requesters,
            'columnCounts' => $columnCounts,
            'kanbanPageSize' => self::KANBAN_PAGE_SIZE,
            'filters' => $filters,
            'quickCounts' => $quickCounts,
            // Qual visão abrir (kanban|calendar) — preserva a aba ao filtrar.
            'activeView' => (($_GET['view'] ?? '') === 'calendar') ? 'calendar' : 'kanban',
        ]);
    }

    /**
     * Filtros do Kanban a partir da query string + escopo do usuário. Fonte
     * única para index(), columnCards() e countCards(), para que o 1º lote, o
     * "Carregar mais" e os contadores usem exatamente o mesmo recorte.
     *
     * - company_id[], assigned_to[] (com 'none'), created_by[], statuses[], order, q
     * - priority[] (low|medium|high|urgent), technical[] (ids ou 'none'),
     *   deadline (late|today|week) — usados pelos filtros da tela do celular.
     * - Papéis whatsapp_agent/developer/analyst/comercial: só os próprios cards.
     * - super_admin/attendant: sem show_all e sem responsável escolhido, pré-filtra
     *   pelo próprio usuário.
     */
    private function kanbanFiltersFromRequest(array $src, array $user): array
    {
        $list = fn($key) => array_values(array_filter((array) ($src[$key] ?? []), fn($v) => $v !== '' && $v !== null));

        $filters = [];
        foreach (['company_id', 'assigned_to', 'created_by', 'statuses'] as $key) {
            if (!empty($src[$key])) $filters[$key] = $list($key);
        }
        if (!empty($src['order'])) $filters['order'] = (string) $src['order'];
        if (isset($src['q']) && trim((string) $src['q']) !== '') $filters['q'] = trim((string) $src['q']);

        $prios = array_values(array_intersect(['low', 'medium', 'high', 'urgent'], $list('priority')));
        if (!empty($prios)) $filters['priority'] = $prios;
        $tech = array_values(array_filter($list('technical'), fn($v) => $v === 'none' || ctype_digit((string) $v)));
        if (!empty($tech)) $filters['technical'] = $tech;
        $deadline = (string) ($src['deadline'] ?? '');
        if (in_array($deadline, ['late', 'today', 'week'], true)) $filters['deadline'] = $deadline;

        if (in_array($user['role'], ['whatsapp_agent', 'developer', 'analyst', 'comercial'])) {
            $filters['assigned_to'] = [$user['id']];
        } elseif (in_array($user['role'], ['super_admin', 'attendant'])) {
            if (empty($src['show_all']) && empty($src['assigned_to'])) {
                $filters['assigned_to'] = [$user['id']];
            }
        }

        $allowedCompanies = PlanningCard::getUserAllowedCompanies($user['id'], $user['role']);
        if ($allowedCompanies !== null) {
            $filters['allowed_companies'] = $allowedCompanies;
        }

        // Séries recorrentes aparecem por uma ocorrência só no Kanban.
        $filters['collapse_recurrence'] = true;

        return $filters;
    }

    /**
     * API: total de cards para um conjunto de filtros (mesmos parâmetros do
     * Kanban). Usado pelo botão "Ver N cards" dos filtros no celular.
     */
    public function countCards()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        $filters = $this->kanbanFiltersFromRequest($_GET, $this->currentUser());
        $this->json(['total' => $this->cardModel->countCards($filters)]);
    }

    /**
     * Exporta, em PDF, o cronograma consolidado das atividades do Planejamento
     * agrupadas pela empresa responsável.
     *
     * Reaproveita os MESMOS filtros da tela (empresa, responsável, solicitante,
     * status, busca) e o controle de acesso por empresa do Kanban — ou seja, o
     * PDF reflete exatamente o recorte que o usuário está vendo.
     *
     * Por padrão mostra só as atividades ativas (próximas etapas), ocultando
     * concluídas/negadas/arquivadas; o usuário escolhe na hora incluir todas
     * passando ?all=1 (checkbox "Incluir concluídas/arquivadas" na tela).
     *
     * A montagem/ordenação/agrupamento fica em PlanningScheduleRules (regra pura
     * testável), que é a fonte única de verdade com os testes.
     */
    public function exportSchedulePdf()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        $user = $this->currentUser();

        // O cronograma em PDF agora é um CALENDÁRIO mensal visual (uma página
        // por mês), fiel ao calendário da tela. O único filtro oferecido na
        // exportação é a empresa (uma ou várias); "geral" = todas as que o
        // usuário pode ver. As cores saem da mesma regra de prazo/status do
        // calendário (PlanningScheduleRules::deadlineCategory).
        $filters = [];
        if (!empty($_GET['company_id'])) {
            $filters['company_id'] = array_filter((array)$_GET['company_id'], fn($v) => $v !== '');
        }

        // whatsapp_agent/developer/analyst/comercial só exportam os próprios cards.
        if (in_array($user['role'], ['whatsapp_agent', 'developer', 'analyst', 'comercial'])) {
            $filters['assigned_to'] = [$user['id']];
        }

        // Controle de acesso por empresa (igual ao Kanban/calendário). Vale
        // sempre, independente dos filtros: nunca exporta empresa sem acesso.
        $allowedCompanies = PlanningCard::getUserAllowedCompanies($user['id'], $user['role']);
        if ($allowedCompanies !== null) {
            $filters['allowed_companies'] = $allowedCompanies;
        }

        // Só demandas ATIVAS entram no calendário (espelha o calendário da tela,
        // que oculta concluídas/negadas/arquivadas do fluxo visual de datas).
        $filters['statuses'] = array_values(array_filter(
            array_keys(PlanningScheduleRules::STATUS_LABELS),
            fn($s) => PlanningScheduleRules::isActive($s)
        ));

        // Busca todas as demandas (dentro do escopo/empresa). O recorte por mês
        // é feito depois, a partir das datas reais das demandas.
        $cards = $this->cardModel->getForSchedule($filters);

        // Mantém apenas as demandas que têm pelo menos uma data (as sem data não
        // aparecem no calendário) e descobre os meses a renderizar: um por mês
        // tocado, do primeiro ao último (intervalo contíguo).
        $dated = array_values(array_filter(
            $cards,
            fn($c) => !empty(PlanningScheduleRules::cardDays($c))
        ));
        $months = PlanningScheduleRules::monthsForCards($dated);
        $total = count($dated);

        if (!PdfGenerator::isAvailable()) {
            $this->renderSchedulePdfUnavailable();
            return;
        }

        // Pré-monta, para cada mês, as semanas do grid já com os SEGMENTOS
        // contínuos (uma faixa por demanda ao longo dos dias, em vez de repetir
        // a demanda em cada célula). A view só desenha o que vem pronto daqui.
        $today = date('Y-m-d');
        $viewMonths = [];
        foreach ($months as $ym) {
            $y = (int) substr($ym, 0, 4);
            $m = (int) substr($ym, 5, 2);
            $grid = PlanningScheduleRules::monthGrid($y, $m);
            $weeks = [];
            foreach ($grid as $weekDays) {
                // Recorta as faixas ao mês da página: nada aparece sobre dias de
                // outro mês; faixas que atravessam a virada continuam do dia 1.
                $seg = PlanningScheduleRules::weekSegments($dated, $weekDays, $today, $ym);
                $weeks[] = [
                    'days'     => $weekDays,
                    'segments' => $seg['segments'],
                    'lanes'    => $seg['lanes'],
                ];
            }
            $viewMonths[] = [
                'ym'    => $ym,
                'label' => PlanningScheduleRules::monthLabel($ym),
                'weeks' => $weeks,
            ];
        }

        // Monta o HTML do documento a partir da view dedicada.
        ob_start();
        $viewTotal = $total;
        $viewWeekdays = PlanningScheduleRules::WEEKDAY_LABELS;
        $viewLegend = PlanningScheduleRules::legendForCards($dated, $today);
        $viewGeneratedAt = date('d/m/Y H:i');
        // O único filtro escolhido pelo usuário na exportação é a empresa; o
        // 'statuses' acima é regra fixa (só ativas), não entra no resumo.
        $labelFilters = [];
        if (!empty($filters['company_id'])) $labelFilters['company_id'] = $filters['company_id'];
        $resolvedLabels = $this->scheduleFilterLabels($labelFilters, $allowedCompanies);
        $viewFiltersLabel = PlanningScheduleRules::filtersSummary($resolvedLabels);

        // ----- Dados da CAPA (1ª página) -----
        // Empresa: nomes selecionados, ou "Todas as empresas" quando "Geral".
        $viewCompanyLabel = trim((string) ($resolvedLabels['company'] ?? ''));
        if ($viewCompanyLabel === '') {
            $viewCompanyLabel = 'Todas as empresas';
        }
        // Período derivado dos meses com demanda (ex.: "Agosto 2026 – Setembro 2026").
        $viewPeriodLabel = PlanningScheduleRules::periodLabel($months);

        require APP_PATH . '/views/planning/schedule_pdf.php';
        $html = ob_get_clean();

        try {
            // Documento HTML completo (com @page e CSS próprios): usamos
            // fromDocument para o dompdf NÃO injetar o CSS genérico de tabela
            // do wrap() (que quebrava a largura/bordas do calendário).
            $pdf = PdfGenerator::fromDocument($html, APP_PATH, null, 'A4', 'landscape');
        } catch (\Throwable $e) {
            $this->renderSchedulePdfUnavailable($e->getMessage());
            return;
        }

        $name = 'cronograma-planejamento-' . date('Y-m-d') . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store');
        echo $pdf;
        exit;
    }

    /**
     * Resolve os nomes legíveis dos filtros aplicados, para o resumo no
     * cabeçalho do PDF. Retorna o mapa esperado por
     * PlanningScheduleRules::filtersSummary (chaves company/assigned/requester/
     * statuses/q). Não expõe o escopo de empresas (allowed_companies), que é
     * controle de acesso, não um filtro escolhido pelo usuário.
     */
    private function scheduleFilterLabels(array $filters, $allowedCompanies = null): array
    {
        $labels = [];

        // Empresas.
        if (!empty($filters['company_id'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)$filters['company_id']))));
            if (!empty($ids)) {
                $companyModel = new Company();
                $names = [];
                foreach ($companyModel->getAll() as $c) {
                    if (in_array((int)$c['id'], $ids, true)) $names[] = $c['name'];
                }
                if (!empty($names)) $labels['company'] = implode(', ', $names);
            }
        }

        // Responsáveis (com 'none' = sem responsável).
        if (!empty($filters['assigned_to'])) {
            $raw = (array)$filters['assigned_to'];
            $ids = array_values(array_unique(array_filter(array_map('intval', $raw))));
            $names = [];
            if (!empty($ids)) {
                $userModel = new User();
                foreach ($userModel->getByRoles(['super_admin', 'attendant', 'whatsapp_agent', 'analyst', 'developer', 'comercial']) as $u) {
                    if (in_array((int)$u['id'], $ids, true)) $names[] = $u['name'];
                }
            }
            if (in_array('none', $raw, true)) $names[] = 'Sem responsável';
            if (!empty($names)) $labels['assigned'] = implode(', ', $names);
        }

        // Solicitantes.
        if (!empty($filters['created_by'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)$filters['created_by']))));
            if (!empty($ids)) {
                $names = [];
                foreach ($this->cardModel->getRequesters($allowedCompanies) as $r) {
                    if (in_array((int)$r['id'], $ids, true)) $names[] = $r['name'];
                }
                if (!empty($names)) $labels['requester'] = implode(', ', $names);
            }
        }

        // Status.
        if (!empty($filters['statuses'])) {
            $sts = array_values(array_filter((array)$filters['statuses'], fn($v) => $v !== ''));
            if (!empty($sts)) {
                $labels['statuses'] = implode(', ', array_map(
                    fn($s) => PlanningScheduleRules::statusLabel($s),
                    $sts
                ));
            }
        }

        // Busca livre.
        if (isset($filters['q']) && trim((string)$filters['q']) !== '') {
            $labels['q'] = '"' . trim((string)$filters['q']) . '"';
        }

        return $labels;
    }

    /** Mensagem amigável quando o gerador de PDF não está disponível. */
    private function renderSchedulePdfUnavailable(string $detail = ''): void
    {
        http_response_code(503);
        $msg = 'Não foi possível gerar o PDF do cronograma.';
        if ($detail !== '') {
            $msg .= ' ' . $detail;
        }
        header('Content-Type: text/plain; charset=UTF-8');
        echo $msg;
        exit;
    }

    /**
     * Monta os filtros do calendário a partir do $_GET + escopo do usuário.
     * Reutilizado por calendar() e calendarUndated() para não duplicar as
     * regras de empresa/responsável/busca.
     */
    private function calendarFilters(array $user): array
    {
        $filters = [];
        if (!empty($_GET['company_id'])) $filters['company_id'] = array_filter((array)$_GET['company_id'], fn($v) => $v !== '');
        if (!empty($_GET['assigned_to'])) $filters['assigned_to'] = array_filter((array)$_GET['assigned_to'], fn($v) => $v !== '');
        if (!empty($_GET['statuses'])) $filters['statuses'] = array_filter((array)$_GET['statuses'], fn($v) => $v !== '');
        if (!empty($_GET['hide_completed'])) $filters['hide_completed'] = true;
        if (isset($_GET['q']) && trim((string)$_GET['q']) !== '') $filters['q'] = trim((string)$_GET['q']);

        // whatsapp_agent/developer/analyst/comercial só veem os próprios cards
        if (in_array($user['role'], ['whatsapp_agent', 'developer', 'analyst', 'comercial'])) {
            $filters['assigned_to'] = [$user['id']];
        }

        // Controle de acesso por empresa
        $allowedCompanies = PlanningCard::getUserAllowedCompanies($user['id'], $user['role']);
        if ($allowedCompanies !== null) {
            $filters['allowed_companies'] = $allowedCompanies;
        }

        return $filters;
    }

    // API: Retornar cards para o calendário (JSON)
    public function calendar()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        $user = $this->currentUser();

        $start = $_GET['start'] ?? date('Y-m-01');
        $end = $_GET['end'] ?? date('Y-m-t 23:59:59');

        $filters = $this->calendarFilters($user);

        $cards = $this->cardModel->getForCalendar($start, $end, $filters);

        $events = [];
        foreach ($cards as $card) {
            $events[] = [
                'id' => $card['id'],
                'title' => $card['title'],
                'start_date' => $card['start_date'],
                'end_date' => $card['end_date'],
                'due_date' => $card['due_date'],
                'priority' => $card['priority'],
                'status' => $card['status'],
                'assigned_name' => $card['assigned_name'] ?? 'Não atribuído',
                'company_name' => $card['company_name'] ?? '',
            ];
        }

        // Contagem de demandas ATIVAS sem nenhuma data (não entram no calendário).
        // Alimenta o aviso "X demandas sem data" + botão Revisar.
        $undatedCount = count($this->cardModel->getUndated($filters));

        // Períodos de recesso visíveis na faixa, para o calendário pintar as
        // faixas de "ninguém trabalha". Tolerante a ambiente sem a tabela.
        $recess = [];
        try {
            $recessModel = new RecessPeriod();
            foreach ($recessModel->getForRange($start, $end) as $rp) {
                $recess[] = [
                    'id'         => (int) $rp['id'],
                    'title'      => $rp['title'],
                    'start_date' => $rp['start_date'],
                    'end_date'   => $rp['end_date'],
                    'company_id' => $rp['company_id'] !== null ? (int) $rp['company_id'] : null,
                ];
            }
        } catch (\Throwable $e) {
            $recess = [];
        }

        // Reuniões da Agenda (responsável ou participante). Mesmo recorte do filtro
        // "Responsável"; quem não é super_admin vê só as próprias.
        $meetings = [];
        try {
            $scope = PlanningMeetingRules::scopeUserIds(
                (string) $user['role'], (int) $user['id'], array_values((array) ($filters['assigned_to'] ?? []))
            );
            $meetings = (new AgendaMeeting())->getForPlanning($start, $end, $scope);
        } catch (\Throwable $e) {
            $meetings = [];
        }

        // Eventos do Google Agenda de quem conectou a própria conta (só leitura).
        $google = ['connected' => false, 'events' => []];
        try {
            $google = (new GoogleUserCalendar())->eventsForUser((int) $user['id'], $start, $end);
        } catch (\Throwable $e) {
            $google = ['connected' => false, 'events' => []];
        }

        // Indisponibilidades: todos veem as de todos (o objetivo é enxergar a
        // disponibilidade da equipe), sem depender do filtro "Responsável" dos cards.
        $unavailabilities = [];
        try {
            foreach ((new Unavailability())->getForRange($start, $end) as $row) {
                $canManage = UnavailabilityRules::canManage((string) $user['role'], (int) $user['id'], (int) $row['user_id']);
                // Quem repete vira uma ocorrência por dia dentro da faixa (mesmo id da série).
                foreach (UnavailabilityRules::occurrences($row, (string) $start, (string) $end) as $occ) {
                    $unavailabilities[] = UnavailabilityRules::toEvent($row, $canManage, $occ);
                }
            }
        } catch (\Throwable $e) {
            $unavailabilities = [];
        }

        $this->json([
            'events' => $events,
            'meetings' => $meetings,
            'unavailabilities' => $unavailabilities,
            'google_events' => $google['events'],
            'google_error' => $google['error'] ?? null,
            'undated_count' => $undatedCount,
            'recess' => $recess,
        ]);
    }

    /**
     * API: Lista as demandas ATIVAS sem data (para o modal "Revisar").
     * Mesmo escopo/filtros do calendário.
     */
    public function calendarUndated()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        $user = $this->currentUser();

        $filters = $this->calendarFilters($user);
        $cards = $this->cardModel->getUndated($filters);

        $out = [];
        foreach ($cards as $card) {
            $out[] = [
                'id' => $card['id'],
                'title' => $card['title'],
                'priority' => $card['priority'],
                'status' => $card['status'],
                'assigned_name' => $card['assigned_name'] ?? 'Não atribuído',
                'company_name' => $card['company_name'] ?? '',
            ];
        }

        $this->json(['cards' => $out]);
    }

    /**
     * API: busca de cards para o autocomplete de "atividade predecessora".
     * ?q=termo&exclude=cardId — retorna até 30 cards (id, título, empresa, status).
     * Respeita o escopo de empresas do usuário.
     */
    public function searchCards()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        $user = $this->currentUser();

        $q = trim((string) ($_GET['q'] ?? ''));
        $exclude = !empty($_GET['exclude']) ? (int) $_GET['exclude'] : null;

        $allowedCompanies = PlanningCard::getUserAllowedCompanies($user['id'], $user['role']);
        $cards = $this->cardModel->getSelectableCards($exclude, $allowedCompanies, $q, 30);

        $out = [];
        foreach ($cards as $c) {
            $out[] = [
                'id' => (int) $c['id'],
                'title' => $c['title'],
                'company_name' => $c['company_name'] ?? '',
                'status' => $c['status'],
            ];
        }
        $this->json(['cards' => $out]);
    }

    /**
     * Períodos de recesso (datas em que ninguém trabalha). Cadastro usado pela
     * cascata de atividade predecessora para deslocar automaticamente cards que
     * cairiam dentro do recesso.
     *
     * - GET  planning/recessPeriods        -> lista todos (JSON).
     * - POST planning/recessPeriods        -> cria (title, start_date, end_date,
     *                                          company_id opcional).
     * Apenas super_admin gerencia (regra global que afeta todo o cronograma).
     */
    public function recessPeriods()
    {
        $this->requireRole(['super_admin']);
        $recessModel = new RecessPeriod();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $title = trim((string) ($_POST['title'] ?? ''));
            $start = trim((string) ($_POST['start_date'] ?? ''));
            $end = trim((string) ($_POST['end_date'] ?? ''));
            $companyId = !empty($_POST['company_id']) ? (int) $_POST['company_id'] : null;

            if ($title === '' || $start === '' || $end === '') {
                $this->json(['error' => 'Título, início e fim são obrigatórios.'], 400);
            }
            $startTs = strtotime($start);
            $endTs = strtotime($end);
            if ($startTs === false || $endTs === false) {
                $this->json(['error' => 'Datas inválidas.'], 400);
            }
            if ($endTs < $startTs) {
                $this->json(['error' => 'O fim do recesso não pode ser antes do início.'], 400);
            }

            $user = $this->currentUser();
            $id = $recessModel->create([
                'title'      => $title,
                'start_date' => date('Y-m-d', $startTs),
                'end_date'   => date('Y-m-d', $endTs),
                'company_id' => $companyId,
                'created_by' => $user['id'] ?? null,
            ]);
            $this->json(['success' => true, 'recess' => $recessModel->findById($id)]);
        }

        // GET: lista todos.
        $this->json(['recess' => $recessModel->all()]);
    }

    /**
     * Exclui um período de recesso. POST planning/deleteRecess/{id}.
     * Só super_admin. Excluir um recesso NÃO recalcula cards já gravados —
     * o deslocamento só reage a mudanças de data em cascata.
     */
    public function deleteRecess($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $recessModel = new RecessPeriod();
        $recessModel->delete((int) $id);
        $this->json(['success' => true]);
    }

    /**
     * Indisponibilidade por pessoa (horários em que alguém não está disponível).
     *
     * - GET  planning/unavailabilities  -> lista o que ainda não terminou (JSON):
     *        as do próprio usuário; super_admin vê as de todos.
     * - POST planning/unavailabilities  -> cria (start_date, start_time, end_date,
     *        end_time, all_day, reason; user_id só vale para super_admin).
     * Todos os papéis do Planejamento registram as próprias; super_admin, de qualquer um.
     */
    public function unavailabilities()
    {
        $this->requireRole(UnavailabilityRules::ROLES);
        $user = $this->currentUser();
        $role = (string) $user['role'];
        $model = new Unavailability();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $parsed = UnavailabilityRules::parse($_POST);
            if ($parsed['error']) {
                $this->json(['error' => $parsed['error']], 400);
            }
            if ($parsed['data']['repeat_days'] !== null && !$model->supportsRepeat()) {
                $this->json(['error' => 'Para repetir, aplique a migration 179_user_unavailabilities_repeat.sql no banco.'], 500);
            }

            $ownerId = UnavailabilityRules::resolveOwner($role, (int) $user['id'], $_POST['user_id'] ?? 0);
            if ($ownerId !== (int) $user['id'] && !(new User())->findById($ownerId)) {
                $this->json(['error' => 'Pessoa não encontrada.'], 404);
            }

            try {
                $id = $model->create($parsed['data'] + [
                    'user_id'    => $ownerId,
                    'created_by' => (int) $user['id'],
                ]);
            } catch (\Throwable $e) {
                // Causa mais comum: migration 178 ainda não aplicada no banco.
                Logger::exception($e, ['ctx' => 'planning/unavailabilities']);
                $this->json(['error' => 'Não foi possível salvar. Verifique se a migration 178_user_unavailabilities.sql foi executada no banco.'], 500);
            }

            $row = $model->findById($id);
            $this->json(['success' => true, 'unavailability' => UnavailabilityRules::toEvent(
                $row, UnavailabilityRules::canManage($role, (int) $user['id'], (int) $row['user_id'])
            )]);
        }

        $rows = [];
        try {
            $rows = $model->getUpcoming(date('Y-m-d H:i:s'), $role === 'super_admin' ? null : (int) $user['id']);
        } catch (\Throwable $e) {
            $rows = [];
        }
        $this->json(['unavailabilities' => array_map(
            fn($r) => UnavailabilityRules::toEvent($r, UnavailabilityRules::canManage($role, (int) $user['id'], (int) $r['user_id'])),
            $rows
        )]);
    }

    /**
     * Edita uma indisponibilidade. POST planning/updateUnavailability/{id} com os
     * mesmos campos do cadastro. Cada pessoa edita as próprias; super_admin, as de
     * qualquer um (e só ele pode trocar a pessoa).
     */
    public function updateUnavailability($id = null)
    {
        $this->requireRole(UnavailabilityRules::ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $user = $this->currentUser();
        $role = (string) $user['role'];
        $model = new Unavailability();
        $row = $model->findById((int) $id);
        if (!$row) {
            $this->json(['error' => 'Indisponibilidade não encontrada.'], 404);
        }
        if (!UnavailabilityRules::canManage($role, (int) $user['id'], (int) $row['user_id'])) {
            $this->json(['error' => 'Você só pode editar as suas próprias indisponibilidades.'], 403);
        }

        $parsed = UnavailabilityRules::parse($_POST);
        if ($parsed['error']) {
            $this->json(['error' => $parsed['error']], 400);
        }
        if ($parsed['data']['repeat_days'] !== null && !$model->supportsRepeat()) {
            $this->json(['error' => 'Para repetir, aplique a migration 179_user_unavailabilities_repeat.sql no banco.'], 500);
        }

        // O dono só muda se for super_admin escolhendo outra pessoa; senão continua o mesmo.
        $ownerId = UnavailabilityRules::resolveOwner($role, (int) $row['user_id'], $_POST['user_id'] ?? 0);
        if ($ownerId !== (int) $row['user_id'] && !(new User())->findById($ownerId)) {
            $this->json(['error' => 'Pessoa não encontrada.'], 404);
        }

        $model->update((int) $id, $parsed['data'] + ['user_id' => $ownerId]);

        $fresh = $model->findById((int) $id);
        $this->json(['success' => true, 'unavailability' => UnavailabilityRules::toEvent(
            $fresh, UnavailabilityRules::canManage($role, (int) $user['id'], (int) $fresh['user_id'])
        )]);
    }

    /**
     * Exclui uma indisponibilidade. POST planning/deleteUnavailability/{id}.
     * Cada pessoa exclui as próprias; super_admin, qualquer uma.
     */
    public function deleteUnavailability($id = null)
    {
        $this->requireRole(UnavailabilityRules::ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }
        $user = $this->currentUser();
        $model = new Unavailability();
        $row = $model->findById((int) $id);
        if (!$row) {
            $this->json(['error' => 'Indisponibilidade não encontrada.'], 404);
        }
        if (!UnavailabilityRules::canManage((string) $user['role'], (int) $user['id'], (int) $row['user_id'])) {
            $this->json(['error' => 'Você só pode excluir as suas próprias indisponibilidades.'], 403);
        }
        $model->delete((int) $id);
        $this->json(['success' => true]);
    }

    /**
     * API: próximo lote de cards de UMA coluna do Kanban (paginação por coluna).
     * Recebe ?status=&offset= e os mesmos filtros do Kanban. Devolve os cards já
     * com os campos usados pelo card do board, para o front injetar sem reload.
     */
    public function columnCards()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        $user = $this->currentUser();

        $status = $_GET['status'] ?? '';
        $validStatuses = ['open', 'in_progress', 'em_revisao_interna', 'waiting_client', 'em_homologacao', 'aprovado_producao', 'completed', 'denied', 'archived'];
        if (!in_array($status, $validStatuses, true)) {
            $this->json(['error' => 'Status inválido'], 400);
        }
        $offset = max(0, (int) ($_GET['offset'] ?? 0));

        // Reconstrói os mesmos filtros do Kanban (index), para o lote bater com o
        // que já está na tela.
        $filters = $this->kanbanFiltersFromRequest($_GET, $user);

        $cards = $this->cardModel->getColumnCards($status, $filters, $offset, self::KANBAN_PAGE_SIZE);

        $this->json(['cards' => $cards, 'status' => $status, 'offset' => $offset, 'page_size' => self::KANBAN_PAGE_SIZE]);
    }

    // Criar card
    public function create()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('planning');
        }

        $user = $this->currentUser();

        $title = trim($_POST['title'] ?? '');
        if (empty($title)) {
            if ($this->isAjax()) {
                $this->json(['error' => 'Título obrigatório'], 400);
            }
            flash('error', 'Título obrigatório.');
            $this->redirect('planning');
        }

        $data = [
            'title' => $title,
            'description' => $_POST['description'] ?? '',
            'company_id' => !empty($_POST['company_id']) ? $_POST['company_id'] : null,
            'assigned_to' => !empty($_POST['assigned_to']) ? $_POST['assigned_to'] : null,
            'technical_responsible_id' => !empty($_POST['technical_responsible_id']) ? $_POST['technical_responsible_id'] : null,
            'analyst_id' => !empty($_POST['analyst_id']) ? $_POST['analyst_id'] : null,
            'created_by' => $user['id'],
            'priority' => $_POST['priority'] ?? 'medium',
            'status' => $_POST['status'] ?? 'open',
            'due_date' => !empty($_POST['due_date']) ? $_POST['due_date'] : null,
            'start_date' => !empty($_POST['start_date']) ? $_POST['start_date'] : null,
            'end_date' => !empty($_POST['end_date']) ? $_POST['end_date'] : null,
            'client_start_date' => !empty($_POST['client_start_date']) ? $_POST['client_start_date'] : null,
            'client_end_date' => !empty($_POST['client_end_date']) ? $_POST['client_end_date'] : null,
            'predecessor_id' => !empty($_POST['predecessor_id']) ? (int) $_POST['predecessor_id'] : null,
            'predecessor_lag_days' => isset($_POST['predecessor_lag_days']) ? max(0, (int) $_POST['predecessor_lag_days']) : 0,
            'position' => 0,
        ];

        // Valida a elegibilidade dos responsáveis informados (Atendente/Técnico/
        // Analista) contra AssignmentRules. Na criação todos os três campos são
        // "novos", então todos os que vierem preenchidos são validados.
        $assignError = $this->validateAssignments([
            AssignmentRules::FIELD_ATTENDANT => $data['assigned_to'],
            AssignmentRules::FIELD_TECHNICAL => $data['technical_responsible_id'],
            AssignmentRules::FIELD_ANALYST   => $data['analyst_id'],
        ]);
        if ($assignError !== null) {
            if ($this->isAjax()) {
                $this->json(['error' => $assignError], 422);
            }
            flash('error', $assignError);
            $this->redirect('planning');
        }

        // Recorrência ("Repetir"): valida antes de criar qualquer coisa.
        $recParsed = RecurrenceRules::parse($_POST);
        $recConfig = $recParsed['config'];
        $recAnchor = $recConfig ? ($data['start_date'] ?: ($data['due_date'] ?: $data['end_date'])) : null;
        $recError = $recParsed['error'];
        if (!$recError && $recConfig && !$recAnchor) {
            $recError = 'Informe o início do desenvolvimento ou o prazo para repetir o card.';
        }
        if ($recError) {
            if ($this->isAjax()) {
                $this->json(['error' => $recError], 422);
            }
            flash('error', $recError);
            $this->redirect('planning');
        }

        $cardId = $this->cardModel->create($data);

        // Se o card nasce com predecessor e ainda não tem datas próprias, já as
        // deriva do término do predecessor (começa logo após ele). A cascata
        // em PlanningRules respeita o due_date como teto.
        if ($data['predecessor_id']) {
            $predecessor = $this->cardModel->findById($data['predecessor_id']);
            if ($predecessor && !empty($predecessor['end_date'])) {
                // Recessos aplicáveis à empresa do card (globais + da empresa),
                // para o cálculo automático já nascer pulando o recesso.
                $recess = [];
                try {
                    $recessModel = new RecessPeriod();
                    $recess = $recessModel->getApplicable(
                        !empty($data['company_id']) ? (int) $data['company_id'] : null
                    );
                } catch (\Throwable $e) {
                    $recess = [];
                }
                $newDates = PlanningRules::recalcDependentDatesWithRecess(
                    $predecessor['end_date'],
                    $data['start_date'],
                    $data['end_date'],
                    $data['due_date'],
                    $data['predecessor_lag_days'],
                    $recess
                );
                if ($newDates !== null) {
                    $this->cardModel->update($cardId, [
                        'start_date' => $newDates['start_date'],
                        'end_date'   => $newDates['end_date'],
                    ]);
                }
            }
        }

        // Notificar responsável se atribuído
        if ($data['assigned_to'] && $data['assigned_to'] != $user['id']) {
            $this->notifyAssignment($cardId, $data['assigned_to'], $user, $title);
        }

        // Notificar o técnico responsável (com o link individual do card)
        if (!empty($data['technical_responsible_id']) && $data['technical_responsible_id'] != $user['id']) {
            $this->notifyTechnicalResponsible($cardId, $user, $title);
        }

        // Webhook WhatsApp para qualquer card criado (mesmo sem atribuição)
        if (!($data['assigned_to'] && $data['assigned_to'] != $user['id'])) {
            $this->triggerCardWebhook($cardId, $user, $title);
        }

        // Cria as demais ocorrências da série (a primeira já foi criada acima).
        $recurrenceCount = 1;
        if ($recConfig) {
            $recurrenceCount = $this->createRecurringCards($cardId, $data, $recConfig, $recAnchor);
        }

        if ($this->isAjax()) {
            $card = $this->cardModel->findById($cardId);
            $this->json(['success' => true, 'card' => $card, 'recurrence_count' => $recurrenceCount]);
        }

        flash('success', $recurrenceCount > 1
            ? "Card criado com sucesso! Mais " . ($recurrenceCount - 1) . " repetições foram criadas."
            : 'Card criado com sucesso!');

        // Preserva o filtro que estava aplicado ao criar o card: volta para
        // a mesma listagem (mesma query string) em vez de resetar os filtros.
        // Reconstruímos via parse_str/http_build_query para garantir uma query
        // válida (empresas, responsáveis, solicitantes, status e ordenação).
        $returnQuery = '';
        if (!empty($_POST['return_query'])) {
            parse_str(ltrim($_POST['return_query'], '?&'), $returnParams);
            unset($returnParams['url']);
            $returnQuery = http_build_query($returnParams);
        }
        $this->redirect('planning' . ($returnQuery !== '' ? '?' . $returnQuery : ''));
    }

    /**
     * Gera as repetições de um card recém-criado. Cada ocorrência é um card
     * independente (mesmo recurrence_group), com as datas deslocadas e sem
     * predecessor. Retorna o total de cards da série (a primeira inclusive).
     */
    private function createRecurringCards(int $firstCardId, array $data, array $config, string $anchor): int
    {
        $hasGroup = SchemaInfo::hasColumn('planning_cards', 'recurrence_group');
        $group = RecurrenceRules::newGroup();
        if ($hasGroup) {
            $this->cardModel->update($firstCardId, ['recurrence_group' => $group]);
        }

        $dates = RecurrenceRules::occurrences($anchor, $config);
        $total = 1;
        foreach (array_slice($dates, 1) as $occurrence) {
            $delta = RecurrenceRules::dayDelta($dates[0], $occurrence);
            $copy = $data;
            foreach (['due_date', 'start_date', 'end_date', 'client_start_date', 'client_end_date'] as $field) {
                $copy[$field] = RecurrenceRules::shift($data[$field] ?? null, $delta);
            }
            // Predecessor vale só para a primeira ocorrência; as demais seguem as próprias datas.
            $copy['predecessor_id'] = null;
            $copy['predecessor_lag_days'] = 0;
            $copy['status'] = 'open';
            $copy['position'] = 0;
            if ($hasGroup) $copy['recurrence_group'] = $group;
            $this->cardModel->create($copy);
            $total++;
        }
        return $total;
    }

    // Obter card (JSON)
    public function get($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if (!$id) $this->json(['error' => 'ID não informado'], 400);

        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $comments = $this->cardModel->getComments($id);
        $attachments = $this->cardModel->getAttachments($id);

        $response = [
            'card' => $card,
            'comments' => $comments,
            'attachments' => $attachments,
            'tasks' => $this->cardModel->getTasks($id),
            'history' => $this->cardModel->getHistory($id),
            'series' => null,
        ];

        // Série recorrente: todas as ocorrências, com data, status e o ritmo.
        $series = $this->cardModel->getSeries($card['recurrence_group'] ?? null);
        if ($series) {
            $progress = RecurrenceSeriesRules::progress($series, RecurrenceSeriesRules::CARD_DONE);
            $response['series'] = [
                'label' => RecurrenceSeriesRules::rhythm(array_map([PlanningCard::class, 'seriesAnchor'], array_slice($series, 0, 2))),
                'done' => $progress['done'],
                'total' => $progress['total'],
                'current_id' => RecurrenceSeriesRules::currentCardId($series),
                'items' => array_map(fn($r) => [
                    'id' => (int) $r['id'],
                    'status' => $r['status'],
                    'date' => PlanningCard::seriesAnchor($r),
                    'updated_at' => $r['updated_at'] ?? null,
                ], $series),
            ];
        }

        // Se o card está vinculado a uma demanda, buscar dados da demanda
        if (!empty($card['ticket_id'])) {
            $ticketModel = new Ticket();
            $ticket = $ticketModel->findById($card['ticket_id']);
            $response['ticket'] = $ticket;

            // Mensagens da demanda (conversação com o cliente)
            $ticketMessageModel = new TicketMessage();
            $response['ticket_messages'] = $ticketMessageModel->getByTicket($card['ticket_id']);

            // Anexos da demanda (arquivos que o cliente/atendente enviou)
            $ticketAttachmentModel = new TicketAttachment();
            $response['ticket_attachments'] = $ticketAttachmentModel->getByTicket($card['ticket_id']);

            // Notas internas da demanda
            $db = Database::getInstance();
            $response['ticket_internal_notes'] = $db->fetchAll(
                "SELECT n.*, u.name as user_name
                 FROM ticket_internal_notes n
                 LEFT JOIN users u ON n.user_id = u.id
                 WHERE n.ticket_id = ?
                 ORDER BY n.created_at ASC",
                [$card['ticket_id']]
            );
        }

        $this->json($response);
    }

    // Atualizar card
    public function update($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $user = $this->currentUser();

        $data = [];
        if (isset($_POST['title'])) $data['title'] = trim($_POST['title']);
        // Descrição pode vir como arquivo (para contornar limite do ModSecurity)
        if (!empty($_FILES['description_file']['tmp_name']) && $_FILES['description_file']['error'] === UPLOAD_ERR_OK) {
            $data['description'] = file_get_contents($_FILES['description_file']['tmp_name']);
        } elseif (isset($_POST['description'])) {
            $data['description'] = $_POST['description'];
        }
        if (isset($_POST['company_id'])) $data['company_id'] = $_POST['company_id'] ?: null;
        if (isset($_POST['assigned_to'])) $data['assigned_to'] = $_POST['assigned_to'] ?: null;
        if (isset($_POST['technical_responsible_id'])) $data['technical_responsible_id'] = $_POST['technical_responsible_id'] ?: null;
        if (isset($_POST['analyst_id'])) $data['analyst_id'] = $_POST['analyst_id'] ?: null;
        if (isset($_POST['priority'])) $data['priority'] = $_POST['priority'];
        if (isset($_POST['status'])) $data['status'] = $_POST['status'];
        if (isset($_POST['due_date'])) $data['due_date'] = $_POST['due_date'] ?: null;
        if (isset($_POST['start_date'])) $data['start_date'] = $_POST['start_date'] ?: null;
        if (isset($_POST['end_date'])) $data['end_date'] = $_POST['end_date'] ?: null;
        if (isset($_POST['client_start_date'])) $data['client_start_date'] = $_POST['client_start_date'] ?: null;
        if (isset($_POST['client_end_date'])) $data['client_end_date'] = $_POST['client_end_date'] ?: null;
        // Atividade predecessora (dependência de cronograma). Valida ciclo antes
        // de aceitar: um card não pode depender de si mesmo nem formar laço.
        if (isset($_POST['predecessor_id'])) {
            $predId = !empty($_POST['predecessor_id']) ? (int) $_POST['predecessor_id'] : null;
            if ($predId !== null) {
                $map = $this->cardModel->getPredecessorMap();
                if (PlanningRules::wouldCreateCycle((int) $id, $predId, $map)) {
                    $this->json(['error' => 'Vínculo inválido: criaria uma dependência circular entre os cards.'], 400);
                }
            }
            $data['predecessor_id'] = $predId;
        }
        if (isset($_POST['predecessor_lag_days'])) $data['predecessor_lag_days'] = max(0, (int) $_POST['predecessor_lag_days']);
        // Campos CX Hub
        if (isset($_POST['cx_hub_number'])) $data['cx_hub_number'] = trim($_POST['cx_hub_number']) ?: null;
        if (isset($_POST['cx_hub_name'])) $data['cx_hub_name'] = trim($_POST['cx_hub_name']) ?: null;
        if (isset($_POST['branch_name'])) $data['branch_name'] = trim($_POST['branch_name']) ?: null;
        if (isset($_POST['branch_name_2'])) $data['branch_name_2'] = trim($_POST['branch_name_2']) ?: null;
        if (isset($_POST['pr_number'])) $data['pr_number'] = trim($_POST['pr_number']) ?: null;

        if (empty($data)) {
            $this->json(['error' => 'Nenhum campo para atualizar'], 400);
        }

        // Valida a elegibilidade APENAS dos responsáveis que mudaram nesta
        // requisição (o modal envia os três sempre). Preserva cards antigos com
        // um valor fora da regra atual: sem isso, trocar só o Atendente falhava
        // por causa do Técnico/Analista que já estava gravado.
        $assignError = $this->validateAssignments(AssignmentRules::changedForValidation($card, $data));
        if ($assignError !== null) {
            $this->json(['error' => $assignError], 422);
        }

        // Se o prazo (due_date) mudou, zera o carimbo do lembrete de vencimento
        // para que o NOVO prazo volte a ser elegível ao aviso de <24h do cron.
        if (PlanningRules::dueDateChanged($card, $data)) {
            $data['due_reminder_sent_at'] = null;
        }

        // Snapshot das datas ANTES da cascata, para registrar no histórico dos
        // dependentes o que o recálculo automático mudou (ver abaixo).
        $dependentsBefore = [];
        if (PlanningRules::scheduleChanged($card, $data)) {
            foreach ($this->cardModel->getDependentsDeep((int) $id) as $dep) {
                $dependentsBefore[(int) $dep['id']] = $dep;
            }
        }

        $this->cardModel->update($id, $data);

        // Histórico: registra a edição MANUAL (diff entre o card antigo e os
        // campos gravados), com quem alterou. Antes da resposta, para garantir
        // que fica persistido mesmo que as notificações (lentas) falhem.
        $manualChanges = PlanningRules::diffCardChanges($card, $data);
        if (!empty($manualChanges)) {
            $this->cardModel->logHistory((int) $id, $user['id'] ?? null, $manualChanges, 'manual');
        }

        // Atividade predecessora: se a data de término (ou o prazo) deste card
        // mudou, recalcula em cascata as datas dos cards que dependem dele —
        // sempre respeitando o due_date de cada dependente (ver PlanningRules).
        // A lista de afetados vai na resposta para o board atualizar sem reload.
        $affectedCards = [];
        if (PlanningRules::scheduleChanged($card, $data)) {
            $affectedCards = $this->cardModel->cascadeRecalcDependents((int) $id);

            // Histórico dos dependentes: registra o deslocamento AUTOMÁTICO
            // (source=cascade), comparando as datas de cada dependente antes e
            // depois do recálculo, para o histórico explicar a mudança "sozinha".
            foreach ($affectedCards as $aff) {
                $before = $dependentsBefore[(int) $aff['id']] ?? null;
                if (!$before) continue;
                $cascadeChanges = PlanningRules::diffCardChanges($before, [
                    'start_date' => $aff['start_date'] ?? null,
                    'end_date'   => $aff['end_date'] ?? null,
                ]);
                if (!empty($cascadeChanges)) {
                    $this->cardModel->logHistory((int) $aff['id'], $user['id'] ?? null, $cascadeChanges, 'cascade');
                }
            }
        }

        // Resposta IMEDIATA ao navegador: devolve o card já atualizado e encerra
        // a conexão do cliente ANTES de rodar as notificações. As notificações
        // (WhatsApp/e-mail/webhook) são chamadas de rede síncronas e lentas; se
        // rodassem antes da resposta, segurariam o salvamento por vários
        // segundos. Aqui o UPDATE (rápido) já foi persistido, então respondemos
        // na hora e disparamos os avisos em segundo plano.
        $updatedCard = $this->cardModel->findById($id);
        if ($updatedCard) $updatedCard = $this->cardModel->withRecurrenceInfo([$updatedCard])[0];
        $seriesAdvance = (isset($data['status']) && $data['status'] !== $card['status'])
            ? $this->seriesAdvance($card, (string) $data['status']) : [];
        $this->respondAndContinue(['success' => true, 'card' => $updatedCard, 'affected_cards' => $affectedCards] + $seriesAdvance);

        // ===== A partir daqui roda em segundo plano (resposta já enviada) =====

        // Notificar responsável se mudou
        if (isset($data['assigned_to']) && $data['assigned_to'] != $card['assigned_to'] && $data['assigned_to'] != $user['id']) {
            $this->notifyAssignment($id, $data['assigned_to'], $user, $card['title']);
        }

        // Avisar todos os superadmins quando a data/horário (prazo ou range de
        // desenvolvimento) do card mudar — auditoria de reagendamentos.
        if (PlanningRules::scheduleChanged($card, $data)) {
            $this->notifySuperAdminsScheduleChange($id, $card, $data, $user);
        }

        // Se mudou status e card está vinculado a ticket, sincronizar
        if (isset($data['status']) && $card['ticket_id']) {
            $ticketModel = new Ticket();
            $ticketModel->updateStatus($card['ticket_id'], $data['status']);
        }

        exit;
    }

    /**
     * Envia a resposta JSON e libera o navegador imediatamente, permitindo que
     * o restante do script (notificações lentas) continue em segundo plano.
     *
     * Em FPM usa fastcgi_finish_request(); fora dele, fecha a conexão via
     * Content-Length + flush. Também encerra a sessão (session_write_close) para
     * não travar outras requisições do mesmo usuário enquanto os avisos saem.
     *
     * Observação: NÃO dá exit aqui — o chamador segue executando o trabalho de
     * segundo plano e encerra com exit ao final.
     */
    private function respondAndContinue($data): void
    {
        $payload = json_encode($data);

        @set_time_limit(0);
        @ignore_user_abort(true);

        http_response_code(200);
        header('Content-Type: application/json');

        // Libera o lock da sessão: já lemos o usuário e não gravamos mais nela.
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        if (function_exists('fastcgi_finish_request')) {
            echo $payload;
            fastcgi_finish_request();
        } else {
            // Fallback (Apache mod_php / CLI server): declara o tamanho e manda
            // fechar a conexão para o cliente não ficar aguardando o restante.
            header('Connection: close');
            header('Content-Length: ' . strlen($payload));
            echo $payload;
            @ob_end_flush();
            @flush();
        }
    }

    // Atualizar status via drag-and-drop (Kanban)
    public function updateStatus($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $status = $_POST['status'] ?? '';
        $position = intval($_POST['position'] ?? 0);

        $validStatuses = ['open', 'in_progress', 'em_revisao_interna', 'waiting_client', 'em_homologacao', 'aprovado_producao', 'completed', 'denied', 'archived'];
        if (!in_array($status, $validStatuses)) {
            $this->json(['error' => 'Status inválido'], 400);
        }

        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $this->cardModel->updatePosition($id, $position, $status);

        // Sincronizar ticket vinculado e enviar notificação de status
        if ($card['ticket_id']) {
            $ticketModel = new Ticket();
            $previousStatus = $card['status'];
            $ticketModel->updateStatus($card['ticket_id'], $status);

            // Enviar notificação WhatsApp de mudança de status (mesmo formato do TicketsController)
            if ($previousStatus !== $status) {
                $ticket = $ticketModel->findById($card['ticket_id']);
                if ($ticket) {
                    $this->sendPlanningStatusNotification($ticket, $status, $previousStatus);
                }
            }
        }

        $this->json(['success' => true] + $this->seriesAdvance($card, $status));
    }

    /**
     * Card de série que acabou de ser finalizado: devolve a próxima ocorrência,
     * para o Kanban mostrá-la no lugar (o Kanban só mostra a atual).
     */
    private function seriesAdvance(array $card, string $newStatus): array
    {
        if (empty($card['recurrence_group']) || !in_array($newStatus, RecurrenceSeriesRules::CARD_DONE, true)) return [];
        try {
            $next = $this->cardModel->nextOpenInSeries($card['recurrence_group'], (int) $card['id']);
        } catch (\Throwable $e) {
            return [];
        }
        return ['series_done' => true, 'next_card' => $next];
    }

    // Reordenar cards de uma coluna (persiste a ordem completa)
    public function reorder()
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Método inválido'], 405);
        }

        $status = $_POST['status'] ?? '';
        $idsRaw = $_POST['card_ids'] ?? '';

        $validStatuses = ['open', 'in_progress', 'em_revisao_interna', 'waiting_client', 'em_homologacao', 'aprovado_producao', 'completed', 'denied', 'archived'];
        if (!in_array($status, $validStatuses)) {
            $this->json(['error' => 'Status inválido'], 400);
        }

        // card_ids vem como string separada por vírgula: "12,5,8,3"
        $ids = array_filter(array_map('intval', explode(',', $idsRaw)));
        if (empty($ids)) {
            $this->json(['error' => 'Lista de cards vazia'], 400);
        }

        $this->cardModel->reorderCards($ids, $status);
        $this->json(['success' => true]);
    }

    // Deletar card
    public function delete($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        // Card de série: "this" (só este), "following" (este e os próximos) ou "all".
        $scope = (string) ($_POST['scope'] ?? 'this');
        $ids = RecurrenceSeriesRules::scopeIds(
            $this->cardModel->getSeries($card['recurrence_group'] ?? null), (int) $id, $scope
        );
        foreach ($ids as $cardId) {
            $this->cardModel->delete($cardId);
        }
        $this->json(['success' => true, 'deleted' => count($ids)]);
    }

    // Excluir permanentemente o card e a demanda vinculada (apenas super_admin)
    public function deletePermanent($id = null)
    {
        $this->requireRole(['super_admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $ticketId = $card['ticket_id'] ?? null;

        // Remove o card (e seus comentários/anexos via cascade) e a demanda vinculada
        $this->cardModel->deletePermanent($id, $ticketId);

        $this->json(['success' => true]);
    }

    // Adicionar comentário
    public function comment($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $user = $this->currentUser();
        $message = trim($_POST['message'] ?? '');

        if (empty($message)) {
            $this->json(['error' => 'Mensagem vazia'], 400);
        }

        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $commentId = $this->cardModel->addComment($id, $user['id'], $message);

        // Notificar responsável do card (se não for quem comentou)
        if ($card['assigned_to'] && $card['assigned_to'] != $user['id']) {
            $db = Database::getInstance();
            $db->insert('notifications', [
                'user_id' => $card['assigned_to'],
                'title' => 'Novo comentário no card',
                'message' => "{$user['name']} comentou no card \"{$card['title']}\"",
                'type' => 'system',
            ]);
        }

        // Notificar criador do card (se diferente do responsável e de quem comentou)
        if ($card['created_by'] && $card['created_by'] != $user['id'] && $card['created_by'] != $card['assigned_to']) {
            $db = Database::getInstance();
            $db->insert('notifications', [
                'user_id' => $card['created_by'],
                'title' => 'Novo comentário no card',
                'message' => "{$user['name']} comentou no card \"{$card['title']}\"",
                'type' => 'system',
            ]);
        }

        $this->json([
            'success' => true,
            'comment' => [
                'id' => $commentId,
                'user_name' => $user['name'],
                'message' => $message,
                'created_at' => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    // Upload de anexo no card
    public function upload($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $user = $this->currentUser();
        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        if (empty($_FILES['file']['name']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->json(['error' => 'Nenhum arquivo enviado'], 400);
        }

        $file = $_FILES['file'];
        $maxSize = 10 * 1024 * 1024; // 10MB
        if ($file['size'] > $maxSize) {
            $this->json(['error' => 'Arquivo muito grande (máx 10MB)'], 400);
        }

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = uniqid() . '_' . time() . '.' . $ext;
        $uploadDir = PUBLIC_PATH . '/uploads/planning';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filePath = 'uploads/planning/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], PUBLIC_PATH . '/' . $filePath)) {
            $this->json(['error' => 'Erro ao salvar arquivo'], 500);
        }

        $attachmentId = $this->cardModel->addAttachment([
            'card_id' => $id,
            'user_id' => $user['id'],
            'file_name' => $file['name'],
            'file_path' => $filePath,
            'file_type' => $file['type'],
            'file_size' => $file['size'],
        ]);

        $this->json([
            'success' => true,
            'attachment' => [
                'id' => $attachmentId,
                'file_name' => $file['name'],
                'file_path' => $filePath,
                'file_type' => $file['type'],
            ],
        ]);
    }

    // Deletar anexo
    public function deleteAttachment($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $attachment = $this->cardModel->findAttachment($id);
        if (!$attachment) $this->json(['error' => 'Anexo não encontrado'], 404);

        // Deletar arquivo físico
        $fullPath = PUBLIC_PATH . '/' . $attachment['file_path'];
        if (file_exists($fullPath)) {
            unlink($fullPath);
        }

        $this->cardModel->deleteAttachment($id);
        $this->json(['success' => true]);
    }

    // Upload de imagem colada no editor (Quill)
    public function uploadImage($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        if (empty($_FILES['image']['name']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $this->json(['error' => 'Nenhuma imagem enviada'], 400);
        }

        $file = $_FILES['image'];
        $maxSize = 10 * 1024 * 1024; // 10MB
        if ($file['size'] > $maxSize) {
            $this->json(['error' => 'Imagem muito grande (máx 10MB)'], 400);
        }

        // Validar tipo
        $allowedTypes = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'];
        if (!in_array($file['type'], $allowedTypes)) {
            $this->json(['error' => 'Tipo de imagem não permitido'], 400);
        }

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'png';
        $fileName = 'img_' . uniqid() . '_' . time() . '.' . $ext;
        $uploadDir = PUBLIC_PATH . '/uploads/planning';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filePath = 'uploads/planning/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], PUBLIC_PATH . '/' . $filePath)) {
            $this->json(['error' => 'Erro ao salvar imagem'], 500);
        }

        $this->json([
            'success' => true,
            'url' => baseUrl($filePath),
        ]);
    }

    // ========================
    // TASKS INTERNAS DO CARD
    // ========================

    // Listar tasks de um card (JSON)
    public function tasks($cardId = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if (!$cardId) $this->json(['error' => 'ID do card não informado'], 400);

        $card = $this->cardModel->findById($cardId);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $tasks = $this->cardModel->getTasks($cardId);
        $this->json(['success' => true, 'tasks' => $tasks]);
    }

    // Criar task no card
    public function createTask($cardId = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$cardId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $user = $this->currentUser();
        $card = $this->cardModel->findById($cardId);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $title = trim($_POST['title'] ?? '');
        if (empty($title)) {
            $this->json(['error' => 'Título da task obrigatório'], 400);
        }

        $taskId = $this->cardModel->createTask([
            'card_id' => $cardId,
            'title' => $title,
            'description' => trim($_POST['description'] ?? '') ?: null,
            'created_by' => $user['id'],
            'position' => intval($_POST['position'] ?? 0),
        ]);

        // Notificar responsável do card sobre nova task (se diferente de quem criou)
        if ($card['assigned_to'] && $card['assigned_to'] != $user['id']) {
            $db = Database::getInstance();

            // Notificação no sistema
            $db->insert('notifications', [
                'user_id' => $card['assigned_to'],
                'title' => 'Nova task no card',
                'message' => "{$user['name']} criou a task \"{$title}\" no card \"{$card['title']}\"",
                'type' => 'system',
            ]);

            // Notificação via WhatsApp para o responsável
            $userModel = new User();
            $assignedUser = $userModel->findById($card['assigned_to']);
            if ($assignedUser && !empty($assignedUser['phone'])) {
                $whatsMessage = "📋 *Nova Task no Card*\n\n"
                    . "*Card:* #{$card['id']} — {$card['title']}\n"
                    . "*Task:* {$title}\n"
                    . ($task['description'] ?? '' ? "*Descrição:* " . trim($_POST['description'] ?? '') . "\n" : '')
                    . "*Criada por:* {$user['name']}\n\n"
                    . "Acesse o planejamento para ver os detalhes.";

                WhatsappNotifier::sendToPhone(
                    $assignedUser['phone'],
                    $whatsMessage,
                    $assignedUser['name']
                );
            }
        }

        // Notificar também o técnico, se diferente do assigned_to e de quem criou
        if (!empty($card['technical_responsible_id'])
            && $card['technical_responsible_id'] != $user['id']
            && $card['technical_responsible_id'] != ($card['assigned_to'] ?? null)
        ) {
            $db = Database::getInstance();

            $db->insert('notifications', [
                'user_id' => $card['technical_responsible_id'],
                'title' => 'Nova task no card',
                'message' => "{$user['name']} criou a task \"{$title}\" no card \"{$card['title']}\"",
                'type' => 'system',
            ]);

            if (!isset($userModel)) $userModel = new User();
            $techUser = $userModel->findById($card['technical_responsible_id']);
            if ($techUser && !empty($techUser['phone'])) {
                $whatsMessage = "📋 *Nova Task no Card*\n\n"
                    . "*Card:* #{$card['id']} — {$card['title']}\n"
                    . "*Task:* {$title}\n"
                    . ($task['description'] ?? '' ? "*Descrição:* " . trim($_POST['description'] ?? '') . "\n" : '')
                    . "*Criada por:* {$user['name']}\n\n"
                    . "Acesse o planejamento para ver os detalhes.";

                WhatsappNotifier::sendToPhone(
                    $techUser['phone'],
                    $whatsMessage,
                    $techUser['name']
                );
            }
        }

        $task = $this->cardModel->findTask($taskId);
        $task['images'] = [];
        $task['created_by_name'] = $user['name'];

        $this->json(['success' => true, 'task' => $task]);
    }

    // Atualizar task (título/descrição)
    public function updateTask($taskId = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$taskId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $task = $this->cardModel->findTask($taskId);
        if (!$task) $this->json(['error' => 'Task não encontrada'], 404);

        $data = [];
        if (isset($_POST['title'])) $data['title'] = trim($_POST['title']);
        if (isset($_POST['description'])) $data['description'] = trim($_POST['description']) ?: null;
        if (isset($_POST['position'])) $data['position'] = intval($_POST['position']);

        if (!empty($data)) {
            $this->cardModel->updateTask($taskId, $data);
        }

        $this->json(['success' => true]);
    }

    // Toggle completar/descompletar task
    public function toggleTask($taskId = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$taskId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $user = $this->currentUser();
        $task = $this->cardModel->findTask($taskId);
        if (!$task) $this->json(['error' => 'Task não encontrada'], 404);

        $this->cardModel->toggleTaskComplete($taskId, $user['id']);

        // Recarregar task atualizada
        $updatedTask = $this->cardModel->findTask($taskId);

        $this->json([
            'success' => true,
            'is_completed' => (bool)$updatedTask['is_completed'],
            'completed_by' => $user['name'],
        ]);
    }

    // Deletar task
    public function deleteTask($taskId = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$taskId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $task = $this->cardModel->findTask($taskId);
        if (!$task) $this->json(['error' => 'Task não encontrada'], 404);

        // Deletar imagens físicas da task
        $images = $this->cardModel->getTaskImages($taskId);
        foreach ($images as $img) {
            $fullPath = PUBLIC_PATH . '/' . $img['file_path'];
            if (file_exists($fullPath)) {
                unlink($fullPath);
            }
        }

        $this->cardModel->deleteTask($taskId);
        $this->json(['success' => true]);
    }

    // Upload de imagem na task
    public function uploadTaskImage($taskId = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$taskId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $user = $this->currentUser();
        $task = $this->cardModel->findTask($taskId);
        if (!$task) $this->json(['error' => 'Task não encontrada'], 404);

        if (empty($_FILES['image']['name']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $this->json(['error' => 'Nenhuma imagem enviada'], 400);
        }

        $file = $_FILES['image'];
        $maxSize = 10 * 1024 * 1024; // 10MB
        if ($file['size'] > $maxSize) {
            $this->json(['error' => 'Imagem muito grande (máx 10MB)'], 400);
        }

        // Validar tipo (imagens)
        $allowedTypes = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'];
        if (!in_array($file['type'], $allowedTypes)) {
            $this->json(['error' => 'Tipo de arquivo não permitido. Apenas imagens.'], 400);
        }

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'png';
        $fileName = 'task_' . uniqid() . '_' . time() . '.' . $ext;
        $uploadDir = PUBLIC_PATH . '/uploads/planning/tasks';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filePath = 'uploads/planning/tasks/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], PUBLIC_PATH . '/' . $filePath)) {
            $this->json(['error' => 'Erro ao salvar imagem'], 500);
        }

        $imageId = $this->cardModel->addTaskImage([
            'task_id' => $taskId,
            'file_name' => $file['name'],
            'file_path' => $filePath,
            'file_type' => $file['type'],
            'file_size' => $file['size'],
            'user_id' => $user['id'],
        ]);

        $this->json([
            'success' => true,
            'image' => [
                'id' => $imageId,
                'file_name' => $file['name'],
                'file_path' => $filePath,
                'file_type' => $file['type'],
                'user_name' => $user['name'],
            ],
        ]);
    }

    // Deletar imagem de task
    public function deleteTaskImage($imageId = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$imageId) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $image = $this->cardModel->findTaskImage($imageId);
        if (!$image) $this->json(['error' => 'Imagem não encontrada'], 404);

        // Deletar arquivo físico
        $fullPath = PUBLIC_PATH . '/' . $image['file_path'];
        if (file_exists($fullPath)) {
            unlink($fullPath);
        }

        $this->cardModel->deleteTaskImage($imageId);
        $this->json(['success' => true]);
    }

    // PR Feito: salva PR, move card para em_revisao_interna e notifica analista
    public function prDone($id = null)
    {
        $this->requireRole(['super_admin', 'attendant', 'whatsapp_agent', 'developer', 'analyst', 'comercial']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) {
            $this->json(['error' => 'Requisição inválida'], 400);
        }

        $user = $this->currentUser();
        $card = $this->cardModel->findById($id);
        if (!$card) $this->json(['error' => 'Card não encontrado'], 404);

        $prNumber = trim($_POST['pr_number'] ?? '');
        if (empty($prNumber)) {
            $this->json(['error' => 'Número do PR obrigatório'], 400);
        }

        // Atualizar campos CX Hub e PR
        $data = [
            'pr_number' => $prNumber,
            'status' => 'em_revisao_interna',
        ];
        if (!empty($_POST['cx_hub_number'])) $data['cx_hub_number'] = trim($_POST['cx_hub_number']);
        if (!empty($_POST['cx_hub_name'])) $data['cx_hub_name'] = trim($_POST['cx_hub_name']);
        if (!empty($_POST['branch_name'])) $data['branch_name'] = trim($_POST['branch_name']);
        if (isset($_POST['branch_name_2'])) $data['branch_name_2'] = trim($_POST['branch_name_2']) ?: null;

        $previousStatus = $card['status'];
        $this->cardModel->update($id, $data);

        // Sincronizar ticket vinculado
        if ($card['ticket_id']) {
            $ticketModel = new Ticket();
            $ticketModel->updateStatus($card['ticket_id'], 'em_revisao_interna');
        }

        // Recarregar card com dados atualizados
        $card = $this->cardModel->findById($id);

        // Notificar analista (se atribuído ao card)
        $db = Database::getInstance();
        $notifiedUsers = [];

        if (!empty($card['analyst_id']) && $card['analyst_id'] != $user['id']) {
            $this->notifyPrDone($card, $user, $card['analyst_id'], 'analista');
            $notifiedUsers[] = $card['analyst_id'];
        }

        // Notificar também o técnico se diferente do analista e de quem fez o PR
        if (!empty($card['technical_responsible_id'])
            && $card['technical_responsible_id'] != $user['id']
            && !in_array($card['technical_responsible_id'], $notifiedUsers)
        ) {
            $this->notifyPrDone($card, $user, $card['technical_responsible_id'], 'técnico');
            $notifiedUsers[] = $card['technical_responsible_id'];
        }

        // Se não tem analista definido, notificar todos os analistas ativos
        if (empty($card['analyst_id'])) {
            $analysts = $db->fetchAll("SELECT id FROM users WHERE role = 'analyst' AND is_active = 1");
            foreach ($analysts as $analyst) {
                if ($analyst['id'] != $user['id'] && !in_array($analyst['id'], $notifiedUsers)) {
                    $this->notifyPrDone($card, $user, $analyst['id'], 'analista');
                    $notifiedUsers[] = $analyst['id'];
                }
            }
        }

        // Notificação WhatsApp de mudança de status (grupo)
        if ($card['ticket_id']) {
            $ticketModel = $ticketModel ?? new Ticket();
            $ticket = $ticketModel->findById($card['ticket_id']);
            if ($ticket) {
                $this->sendPlanningStatusNotification($ticket, 'em_revisao_interna', $previousStatus);
            }
        }

        $this->json(['success' => true]);
    }

    /**
     * Notifica um usuário sobre PR feito: sistema + WhatsApp com dados do CX Hub.
     */
    private function notifyPrDone($card, $fromUser, $toUserId, $roleLabel)
    {
        $db = Database::getInstance();
        $userModel = new User();
        $recipient = $userModel->findById($toUserId);
        if (!$recipient) return;

        $prNumber = $card['pr_number'] ?? '';
        $branchName = $card['branch_name'] ?? '';
        $branchName2 = $card['branch_name_2'] ?? '';
        $cxNumber = $card['cx_hub_number'] ?? '';
        $cxName = $card['cx_hub_name'] ?? '';

        // Notificação no sistema
        $message = "{$fromUser['name']} finalizou o PR #{$prNumber} no card \"{$card['title']}\". Aguardando revisão.";
        $db->insert('notifications', [
            'user_id' => $toUserId,
            'title' => "PR #{$prNumber} pronto para revisão",
            'message' => $message,
            'type' => 'system',
        ]);

        // Notificação WhatsApp
        if (!empty($recipient['phone'])) {
            $priorityText = priorityLabel($card['priority'] ?? 'medium');
            $priorityEmoji = match($card['priority'] ?? 'medium') {
                'urgent' => '🔴',
                'high' => '🟠',
                'medium' => '🟡',
                'low' => '🟢',
                default => '⚪',
            };

            $whatsMsg = "🚀 *PR Pronto para Revisão*\n\n"
                . "*Card:* #{$card['id']} — {$card['title']}\n"
                . "━━━━━━━━━━━━━━━━━━━\n"
                . "{$priorityEmoji} *Prioridade:* {$priorityText}\n"
                . "🏢 *Empresa:* " . ($card['company_name'] ?? 'N/A') . "\n"
                . "👨‍💻 *Desenvolvedor:* {$fromUser['name']}\n"
                . "━━━━━━━━━━━━━━━━━━━\n"
                . "🔀 *PR:* #{$prNumber}\n"
                . ($branchName ? "🌿 *Branch:* {$branchName}\n" : '')
                . ($branchName2 ? "🌿 *Branch 2:* {$branchName2}\n" : '')
                . ($cxNumber ? "📋 *CX Hub:* #{$cxNumber}" . ($cxName ? " — {$cxName}" : '') . "\n" : '')
                . "━━━━━━━━━━━━━━━━━━━\n"
                . "📌 *Status:* Em Revisão Interna\n"
                . "👤 *Para:* {$recipient['name']} ({$roleLabel})\n\n"
                . "Por favor, revise o PR e aprove para homologação.";

            WhatsappNotifier::sendToPhone($recipient['phone'], $whatsMsg, $recipient['name']);
        }
    }

    /**
     * Envia notificação WhatsApp de mudança de status quando card é movido no kanban do planejamento.
     */
    private function sendPlanningStatusNotification($ticket, $status, $previousStatus)
    {
        $label = statusLabel($status);
        $prevLabel = statusLabel($previousStatus);
        $priorityText = priorityLabel($ticket['priority'] ?? 'medium');
        $priorityEmoji = match($ticket['priority'] ?? 'medium') {
            'urgent' => '🔴',
            'high' => '🟠',
            'medium' => '🟡',
            'low' => '🟢',
            default => '⚪',
        };

        $db = Database::getInstance();
        $clientUser = $db->fetch("SELECT company_id FROM users WHERE id = ?", [$ticket['client_id']]);
        $companyName = '';
        $company = null;
        if (!empty($clientUser['company_id'])) {
            $company = $db->fetch("SELECT name, whatsapp_group_jid FROM companies WHERE id = ?", [$clientUser['company_id']]);
            $companyName = $company['name'] ?? '';
        }

        // Buscar prazo do card de planejamento vinculado
        $dueDate = '';
        $planningCard = $db->fetch("SELECT due_date FROM planning_cards WHERE ticket_id = ?", [$ticket['id']]);
        if ($planningCard && !empty($planningCard['due_date'])) {
            $dueDate = date('d/m/Y H:i', strtotime($planningCard['due_date']));
        }

        $baseMsg = "🔔 *Atualização de Demanda*\n\n"
            . "*#{$ticket['id']}* — {$ticket['title']}\n"
            . "━━━━━━━━━━━━━━━━━━━\n"
            . "{$priorityEmoji} *Prioridade:* {$priorityText}\n"
            . "👤 *Cliente:* " . ($ticket['client_name'] ?? '-') . "\n"
            . ($companyName ? "🏢 *Empresa:* {$companyName}\n" : '')
            . "👨‍💻 *Atendente:* " . ($ticket['attendant_name'] ?? 'Não atribuído') . "\n"
            . ($ticket['technical_name'] ?? '' ? "🔧 *Técnico:* {$ticket['technical_name']}\n" : '')
            . "━━━━━━━━━━━━━━━━━━━\n"
            . "📌 *Status anterior:* {$prevLabel}\n"
            . "📌 *Novo status:* {$label}\n"
            . ($dueDate ? "⏰ *Prazo:* {$dueDate}\n" : '');

        // Grupo padrão
        WhatsappNotifier::sendToDefaultGroup($baseMsg);

        // Grupo da empresa do cliente
        if ($company && !empty($company['whatsapp_group_jid'])) {
            if ($status === 'em_homologacao') {
                $msg = "✅ *Demanda em Homologação*\n\n"
                    . "*#{$ticket['id']}* — {$ticket['title']}\n"
                    . "━━━━━━━━━━━━━━━━━━━\n"
                    . "{$priorityEmoji} *Prioridade:* {$priorityText}\n"
                    . "👤 *Cliente:* " . ($ticket['client_name'] ?? '-') . "\n"
                    . "🏢 *Empresa:* {$companyName}\n"
                    . "👨‍💻 *Atendente:* " . ($ticket['attendant_name'] ?? 'Não atribuído') . "\n"
                    . "━━━━━━━━━━━━━━━━━━━\n"
                    . "A demanda está pronta para homologação.\n"
                    . "Por favor, validem e retornem com o parecer. 🙏";
                WhatsappNotifier::sendToGroup($company['whatsapp_group_jid'], $msg);
            } else {
                WhatsappNotifier::sendToGroup($company['whatsapp_group_jid'], $baseMsg);
            }
        }
    }

    /**
     * Valida os responsáveis informados para um card contra AssignmentRules.
     *
     * $assignments: mapa campo (AssignmentRules::FIELD_*) => id do usuário (ou
     * null/'' = sem atribuição, que é sempre permitido). Para cada id não-vazio,
     * busca o papel real do usuário e checa se ele pode ocupar aquele campo.
     *
     * Retorna null quando tudo é válido, ou uma mensagem de erro (string) com o
     * primeiro problema encontrado — para o controller responder ao cliente.
     */
    private function validateAssignments(array $assignments): ?string
    {
        $labels = [
            AssignmentRules::FIELD_ATTENDANT => 'Atendente',
            AssignmentRules::FIELD_TECHNICAL => 'Técnico',
            AssignmentRules::FIELD_ANALYST   => 'Analista',
        ];
        $userModel = new User();

        foreach ($assignments as $field => $userId) {
            // Sem atribuição (vazio/null) é permitido: significa "não atribuído".
            if (empty($userId)) {
                continue;
            }
            $assignee = $userModel->findById((int) $userId);
            if (!$assignee) {
                return 'Usuário selecionado para ' . ($labels[$field] ?? $field) . ' não existe.';
            }
            if (!AssignmentRules::canAssign($field, $assignee['role'] ?? null)) {
                return 'O usuário "' . ($assignee['name'] ?? '')
                    . '" (' . roleLabel($assignee['role'] ?? '')
                    . ') não pode ser vinculado como ' . ($labels[$field] ?? $field) . '.';
            }
        }

        return null;
    }

    // Notificação de atribuição (sistema + email + webhook)
    private function notifyAssignment($cardId, $assignedTo, $currentUser, $cardTitle)    {
        $db = Database::getInstance();
        $card = $this->cardModel->findById($cardId);

        // Link individual do card (abre direto o card em um modal).
        $cardLink = baseUrl('planning?card=' . $cardId);

        // Notificação no sistema
        $db->insert('notifications', [
            'user_id' => $assignedTo,
            'title' => 'Card atribuído a você',
            'message' => "{$currentUser['name']} atribuiu o card \"{$cardTitle}\" para você.",
            'type' => 'system',
        ]);

        // Email para o responsável
        $userModel = new User();
        $assignedUser = $userModel->findById($assignedTo);

        // WhatsApp direto para o telefone do atendente atribuído (mesma conexão do chat).
        // Complementa o webhook: garante que o responsável selecionado seja avisado.
        if ($assignedUser && !empty($assignedUser['phone'])) {
            $startStr = $card['start_date'] ? date('d/m/Y', strtotime($card['start_date'])) : 'Não definido';
            $endStr = $card['end_date'] ? date('d/m/Y', strtotime($card['end_date'])) : 'Não definido';
            $dueStr = $card['due_date'] ? date('d/m/Y H:i', strtotime($card['due_date'])) : 'Não definido';
            $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
            $priorityLabel = $priorityLabels[$card['priority']] ?? $card['priority'];

            $whatsMessage = "📋 *Novo Card Atribuído a Você*\n\n"
                . "*Card:* #{$card['id']} — {$cardTitle}\n"
                . "*Empresa:* " . ($card['company_name'] ?? 'N/A') . "\n"
                . "*Prioridade:* {$priorityLabel}\n"
                . "*Desenvolvimento:* {$startStr} até {$endStr}\n"
                . "*Entrega:* {$dueStr}\n"
                . "*Atribuído por:* {$currentUser['name']}\n\n"
                . "🔗 *Link do card:* {$cardLink}\n\n"
                . "Acesse o link acima para ver os detalhes.";

            try {
                WhatsappNotifier::sendToPhone($assignedUser['phone'], $whatsMessage, $assignedUser['name']);
            } catch (\Throwable $e) {
                // Silencioso — WhatsApp é canal complementar
            }
        }

        if ($assignedUser && $assignedUser['email']) {
            $startStr = $card['start_date'] ? date('d/m/Y', strtotime($card['start_date'])) : 'Não definido';
            $endStr = $card['end_date'] ? date('d/m/Y', strtotime($card['end_date'])) : 'Não definido';
            $dueStr = $card['due_date'] ? date('d/m/Y H:i', strtotime($card['due_date'])) : 'Não definido';
            $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
            $priorityLabel = $priorityLabels[$card['priority']] ?? $card['priority'];

            $emailBody = "
                <p>Olá, <strong>{$assignedUser['name']}</strong>!</p>
                <p>Uma nova tarefa foi atribuída a você:</p>
                <div style='background:#f8fafc;border-radius:8px;padding:16px 20px;margin:16px 0;border-left:4px solid #00BFA6;'>
                    <table style='width:100%;border-collapse:collapse;'>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Card</td><td style='padding:6px 0;font-weight:600;color:#333;'>#{$card['id']} — {$cardTitle}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Empresa</td><td style='padding:6px 0;color:#333;'>" . ($card['company_name'] ?? 'Não definida') . "</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Prioridade</td><td style='padding:6px 0;color:#333;'>{$priorityLabel}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Desenvolvimento</td><td style='padding:6px 0;color:#333;'>{$startStr} até {$endStr}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Prazo de Entrega</td><td style='padding:6px 0;font-weight:600;color:#e65100;'>{$dueStr}</td></tr>
                        <tr><td style='padding:6px 0;color:#666;font-size:0.85rem;'>Atribuído por</td><td style='padding:6px 0;color:#333;'>{$currentUser['name']}</td></tr>
                    </table>
                </div>
                <p style='margin-top:20px;'>
                    <a href='" . $cardLink . "' style='display:inline-block;background:#00BFA6;color:#fff;padding:10px 24px;border-radius:6px;text-decoration:none;font-weight:600;font-size:0.9rem;'>Abrir Card</a>
                </p>
            ";
            $htmlBody = Mailer::template('Nova Tarefa Atribuída', $emailBody);
            Mailer::send($assignedUser['email'], "Nova tarefa: {$cardTitle}", $htmlBody);
        }

        // Webhook WhatsApp
        $webhookEnabled = Config::get('webhook_enabled');
        if ($webhookEnabled) {
            $webhookUrl = Config::get('webhook_url');
            if (!empty($webhookUrl)) {
                $startStr = $card['start_date'] ? date('d/m/Y', strtotime($card['start_date'])) : '?';
                $endStr = $card['end_date'] ? date('d/m/Y', strtotime($card['end_date'])) : '?';
                $dueStr = $card['due_date'] ? date('d/m/Y', strtotime($card['due_date'])) : '?';
                $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];

                $webhookMessage = "📋 *Nova Tarefa Atribuída*\n\n"
                    . "*Card:* #{$card['id']} — {$cardTitle}\n"
                    . "*Empresa:* " . ($card['company_name'] ?? 'N/A') . "\n"
                    . "*Prioridade:* " . ($priorityLabels[$card['priority']] ?? '') . "\n"
                    . "*Desenvolvimento:* {$startStr} até {$endStr}\n"
                    . "*Entrega:* {$dueStr}\n"
                    . "*Atribuído por:* {$currentUser['name']}\n"
                    . "*Responsável:* " . ($assignedUser['name'] ?? '') . "\n\n"
                    . "🔗 *Link do card:* {$cardLink}\n\n"
                    . "Acesse o link acima para ver os detalhes.";

                // Enviar diretamente via cURL para cada telefone configurado
                $phonesRaw = Config::get('webhook_phones') ?: Config::get('webhook_phone') ?: '';
                $namesRaw = Config::get('webhook_names') ?: Config::get('webhook_name') ?: 'Admin';
                $phones = array_map('trim', explode(',', $phonesRaw));
                $names = array_map('trim', explode(',', $namesRaw));

                foreach ($phones as $index => $phone) {
                    $phone = preg_replace('/[^0-9]/', '', $phone);
                    if (empty($phone)) continue;
                    $recipientName = $names[$index] ?? ($names[0] ?? 'Admin');

                    $payload = json_encode([
                        'phone' => $phone,
                        'name' => $recipientName,
                        'message' => $webhookMessage,
                    ]);

                    $ch = curl_init($webhookUrl);
                    curl_setopt_array($ch, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => $payload,
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT => 10,
                    ]);
                    curl_exec($ch);
                    curl_close($ch);
                }
            }
        }
    }

    // Notifica o técnico responsável via WhatsApp na criação do card, com o link individual.
    private function notifyTechnicalResponsible($cardId, $currentUser, $cardTitle)
    {
        $card = $this->cardModel->findById($cardId);
        if (empty($card['technical_responsible_id'])) return;

        $userModel = new User();
        $techUser = $userModel->findById($card['technical_responsible_id']);
        if (!$techUser || empty($techUser['phone'])) return;

        $cardLink = baseUrl('planning?card=' . $cardId);
        $startStr = $card['start_date'] ? date('d/m/Y', strtotime($card['start_date'])) : 'Não definido';
        $endStr = $card['end_date'] ? date('d/m/Y', strtotime($card['end_date'])) : 'Não definido';
        $dueStr = $card['due_date'] ? date('d/m/Y H:i', strtotime($card['due_date'])) : 'Não definido';
        $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
        $priorityLabel = $priorityLabels[$card['priority']] ?? $card['priority'];

        $techMessage = "🔧 *Novo Card — Você é o Responsável Técnico*\n\n"
            . "*Card:* #{$card['id']} — {$cardTitle}\n"
            . "*Empresa:* " . ($card['company_name'] ?? 'N/A') . "\n"
            . "*Prioridade:* {$priorityLabel}\n"
            . "*Desenvolvimento:* {$startStr} até {$endStr}\n"
            . "*Entrega:* {$dueStr}\n"
            . "*Atribuído por:* {$currentUser['name']}\n\n"
            . "🔗 *Link do card:* {$cardLink}\n\n"
            . "Acesse o link acima para ver os detalhes.";

        try {
            WhatsappNotifier::sendToPhone($techUser['phone'], $techMessage, $techUser['name']);
        } catch (\Throwable $e) {
            // Silencioso — WhatsApp é canal complementar
        }
    }

    // Webhook para criação de card (quando não há atribuição)
    /**
     * Avisa TODOS os superadmins ativos, por WhatsApp, que a data/horário de um
     * card mudou. Mostra os campos de data que efetivamente mudaram (de → para).
     *
     * @param int   $cardId  ID do card.
     * @param array $old      Estado do card ANTES do update (com as datas antigas).
     * @param array $new      Campos gravados (com as datas novas).
     * @param array $byUser   Usuário que fez a alteração.
     */
    private function notifySuperAdminsScheduleChange($cardId, $old, $new, $byUser)
    {
        $admins = (new User())->getByRoles(['super_admin']);
        if (empty($admins)) return;

        $labels = [
            'due_date'   => 'Prazo de entrega',
            'start_date' => 'Início do desenvolvimento',
            'end_date'   => 'Fim do desenvolvimento',
        ];

        // Monta a lista "campo: antes → depois" só dos que mudaram.
        $lines = [];
        foreach ($labels as $field => $label) {
            if (!array_key_exists($field, $new)) continue;
            $before = PlanningRules::normalizeDateTime($old[$field] ?? null);
            $after = PlanningRules::normalizeDateTime($new[$field]);
            if ($before === $after) continue;
            $beforeStr = $before ? date('d/m/Y H:i', strtotime($before)) : 'Não definido';
            $afterStr = $after ? date('d/m/Y H:i', strtotime($after)) : 'Não definido';
            $lines[] = "*{$label}:* {$beforeStr} → {$afterStr}";
        }
        if (empty($lines)) return;

        // Atendente = responsável atual pela demanda. Se o assigned_to mudou no
        // mesmo salvamento, usa o novo; senão, o que já estava no card.
        $attendantName = 'Não atribuído';
        $assignedId = array_key_exists('assigned_to', $new) ? ($new['assigned_to'] ?: null) : ($old['assigned_to'] ?? null);
        if (!empty($assignedId)) {
            if (array_key_exists('assigned_to', $new) && $new['assigned_to'] && $new['assigned_to'] != ($old['assigned_to'] ?? null)) {
                $assignedUser = (new User())->findById($assignedId);
                $attendantName = $assignedUser['name'] ?? 'Não atribuído';
            } else {
                $attendantName = $old['assigned_name'] ?? 'Não atribuído';
            }
        }

        $title = $old['title'] ?? ('#' . $cardId);
        $cardLink = baseUrl('planning?card=' . $cardId);
        $msg = "🗓️ *Data/horário de card alterado*\n\n"
            . "*Card:* #{$cardId} — {$title}\n"
            . "*Empresa:* " . ($old['company_name'] ?? 'N/A') . "\n"
            . "*Atendente:* {$attendantName}\n"
            . "*Alterado por:* " . ($byUser['name'] ?? 'Sistema') . "\n\n"
            . implode("\n", $lines) . "\n\n"
            . "🔗 *Link do card:* {$cardLink}";

        $db = Database::getInstance();
        foreach ($admins as $admin) {
            // Notificação no sistema (sempre) — WhatsApp só se tiver telefone.
            try {
                $db->insert('notifications', [
                    'user_id' => $admin['id'],
                    'title' => 'Data de card alterada',
                    'message' => ($byUser['name'] ?? 'Alguém') . " alterou a data do card \"{$title}\".",
                    'type' => 'system',
                ]);
            } catch (\Throwable $e) {}

            if (empty($admin['phone'])) continue;
            try {
                WhatsappNotifier::sendToPhone($admin['phone'], $msg, $admin['name']);
            } catch (\Throwable $e) {
                // Silencioso — WhatsApp é canal complementar.
            }
        }
    }

    private function triggerCardWebhook($cardId, $currentUser, $cardTitle)
    {
        $webhookEnabled = Config::get('webhook_enabled');
        if (!$webhookEnabled) return;

        $webhookUrl = Config::get('webhook_url');
        if (empty($webhookUrl)) return;

        $card = $this->cardModel->findById($cardId);
        $priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
        $dueStr = $card['due_date'] ? date('d/m/Y', strtotime($card['due_date'])) : '?';
        $cardLink = baseUrl('planning?card=' . $cardId);

        $webhookMessage = "📋 *Novo Card Criado*\n\n"
            . "*Card:* #{$card['id']} — {$cardTitle}\n"
            . "*Empresa:* " . ($card['company_name'] ?? 'N/A') . "\n"
            . "*Prioridade:* " . ($priorityLabels[$card['priority']] ?? '') . "\n"
            . "*Entrega:* {$dueStr}\n"
            . "*Criado por:* {$currentUser['name']}\n\n"
            . "🔗 *Link do card:* {$cardLink}\n\n"
            . "Acesse o link acima para ver os detalhes.";

        $phonesRaw = Config::get('webhook_phones') ?: Config::get('webhook_phone') ?: '';
        $namesRaw = Config::get('webhook_names') ?: Config::get('webhook_name') ?: 'Admin';
        $phones = array_map('trim', explode(',', $phonesRaw));
        $names = array_map('trim', explode(',', $namesRaw));

        foreach ($phones as $index => $phone) {
            $phone = preg_replace('/[^0-9]/', '', $phone);
            if (empty($phone)) continue;
            $recipientName = $names[$index] ?? ($names[0] ?? 'Admin');

            $payload = json_encode([
                'phone' => $phone,
                'name' => $recipientName,
                'message' => $webhookMessage,
            ]);

            $ch = curl_init($webhookUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
            ]);
            curl_exec($ch);
            curl_close($ch);
        }
    }

    /**
     * View de demandas (planning cards) para o cliente.
     * Exibe em formato de lista, sem informações sensíveis (prazo, datas, atendente técnico).
     */
    public function clientDemands()
    {
        // Compatibilidade: rota antiga passa a apontar para o cronograma.
        $this->requireLogin();
        $this->redirect('planning/clientSchedule');
    }

    /**
     * Cronograma do cliente: tela em que o cliente acompanha o andamento das
     * demandas da empresa dele em calendário e em gráfico de Gantt, usando as
     * datas de início/fim definidas pela equipe (client_start_date/_end_date).
     */
    public function clientSchedule()
    {
        $this->requireLogin();
        $user = $this->currentUser();
        if ($user['role'] !== 'client') {
            $this->redirect('planning');
            return;
        }

        $fullUser = (new User())->findById($user['id']);
        $companyId = $fullUser['company_id'] ?? null;

        $filters = [];
        if (!empty($_GET['status'])) $filters['status'] = $_GET['status'];
        if (!empty($_GET['hide_completed'])) $filters['hide_completed'] = true;

        $cards = $companyId
            ? $this->cardModel->getClientSchedule($companyId, $filters)
            : [];

        $this->view('client/schedule', [
            'user' => $user,
            'cards' => $cards,
            'filters' => $filters,
        ]);
    }

    /**
     * Dados do cronograma do cliente em JSON (alimenta calendário e Gantt).
     */
    public function clientScheduleData()
    {
        $this->requireLogin();
        $user = $this->currentUser();
        if ($user['role'] !== 'client') {
            $this->json(['error' => 'Acesso negado'], 403);
        }

        $fullUser = (new User())->findById($user['id']);
        $companyId = $fullUser['company_id'] ?? null;

        $filters = [];
        if (!empty($_GET['status'])) $filters['status'] = $_GET['status'];
        if (!empty($_GET['hide_completed'])) $filters['hide_completed'] = true;

        $cards = $companyId
            ? $this->cardModel->getClientSchedule($companyId, $filters)
            : [];

        $events = array_map(function ($c) {
            return [
                'id' => (int)$c['id'],
                'title' => $c['title'],
                'status' => $c['status'],
                'priority' => $c['priority'],
                'start_date' => $c['client_start_date'],
                'end_date' => $c['client_end_date'] ?: $c['client_start_date'],
            ];
        }, $cards);

        $this->json($events);
    }

    /**
     * Detalhe de uma demanda do cronograma para o cliente (JSON). Só devolve
     * campos não sensíveis e valida que o card pertence à empresa do cliente.
     */
    public function clientCardDetail($id = null)
    {
        $this->requireLogin();
        $user = $this->currentUser();
        if ($user['role'] !== 'client') {
            $this->json(['error' => 'Acesso negado'], 403);
        }
        if (!$id) {
            $this->json(['error' => 'ID não informado'], 400);
        }

        $fullUser = (new User())->findById($user['id']);
        $companyId = $fullUser['company_id'] ?? null;
        if (!$companyId) {
            $this->json(['error' => 'Sem empresa vinculada'], 404);
        }

        $card = $this->cardModel->getClientCardDetail((int)$id, $companyId);
        if (!$card) {
            $this->json(['error' => 'Demanda não encontrada'], 404);
        }

        $this->json(['card' => $card]);
    }
}


