<?php $pageTitle = 'Planejamento - ON Solutions Helpdesk'; $currentPage = 'planning'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<?php
// Helpers da tag/selo de categoria (mesmas cores da tela da demanda).
if (!function_exists('categoryBadgeClass')) {
    function categoryBadgeClass(?string $category): string
    {
        switch (strtolower(trim((string)$category))) {
            case 'suporte':         return 'bg-danger';
            case 'desenvolvimento': return 'bg-primary';
            case 'design':          return 'text-white';
            case 'marketing':       return 'bg-warning text-dark';
            default:                return 'bg-secondary';
        }
    }
}
if (!function_exists('categoryBadgeStyle')) {
    function categoryBadgeStyle(?string $category): string
    {
        return strtolower(trim((string)$category)) === 'design' ? 'background-color:#6f42c1;' : '';
    }
}
if (!function_exists('categoryLabel')) {
    function categoryLabel(?string $category): string
    {
        $c = strtolower(trim((string)$category));
        $map = ['suporte' => 'Suporte', 'desenvolvimento' => 'Desenvolvimento', 'design' => 'Design', 'marketing' => 'Marketing', 'outro' => 'Outro'];
        return $map[$c] ?? ucfirst($c);
    }
}
?>

<?php
$statusLabels = [
    'open' => ['Aberto', '#1565c0'],
    'in_progress' => ['Em andamento', '#e65100'],
    'em_revisao_interna' => ['Em Revisão Interna', '#5c6bc0'],
    'waiting_client' => ['Aguardando', '#7b1fa2'],
    'em_homologacao' => ['Em Homologação', '#0097a7'],
    'aprovado_producao' => ['Aprov. Produção', '#8bc34a'],
    'completed' => ['Concluído', '#2e7d32'],
    'denied' => ['Negado', '#d84315'],
    'archived' => ['Arquivado', '#546e7a'],
];
$priorityLabels = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
?>

<div class="main-content">
    <!-- Avisos no topo (desktop e celular): retorno do Google, cards de clientes aguardando
         triagem e as próximas reuniões da Agenda. -->
    <div class="pl-notices">
    <?php foreach (['success' => 'success', 'error' => 'danger'] as $flashKey => $flashClass): ?>
        <?php if ($flashMsg = flash($flashKey)): ?>
        <div class="alert alert-<?= $flashClass ?> alert-dismissible fade show py-2" role="alert"><?= escape($flashMsg) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php
    // Cards criados por clientes aguardando triagem (sem responsável e/ou sem data).
    $pendingClientInPlanning = true;
    require __DIR__ . '/_pending_client_banner.php';
    // Reuniões da Agenda em que o usuário participa (próximos dias).
    require __DIR__ . '/_upcoming_meetings.php';
    // Mural de quem está indisponível (hoje + próximos dias).
    require __DIR__ . '/_unavailability_board.php';
    ?>
    </div>
    <style>
        /* No celular o conteúdo vai de borda a borda (padding 0): dá respiro aos avisos. */
        body.pm-on .pl-notices { padding: 8px 10px 0; }
        body.pm-on .pl-notices .alert,
        body.pm-on .pl-notices .pending-client-banner,
        body.pm-on .pl-notices .unavail-board,
        body.pm-on .pl-notices .upcoming-meetings { margin-bottom: 10px; }
    </style>
    <?php
    // Planejamento no celular/tablet (< 992px): lista vertical com abas de status,
    // filtros em gaveta e ações rápidas. No desktop fica oculto (Kanban normal).
    require __DIR__ . '/_mobile_markup.php';
    ?>
    <div class="top-bar d-flex justify-content-between align-items-center flex-wrap gap-2 pm-desktop-only">
        <div>
            <h5 class="mb-0">Planejamento</h5>
            <small class="text-muted">Gerencie cards da equipe</small>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <div class="btn-group btn-group-sm" id="view-toggle">
                <button type="button" class="btn btn-outline-primary active" data-view="kanban"><i class="bi bi-kanban"></i> Kanban</button>
                <button type="button" class="btn btn-outline-primary" data-view="calendar"><i class="bi bi-calendar3"></i> Calendário</button>
            </div>
            <div class="btn-group btn-group-sm" role="group">
                <a id="export-schedule-btn" href="<?= baseUrl('planning/exportSchedulePdf') ?>" target="_blank"
                   class="btn btn-outline-primary" title="Exportar o cronograma em calendário (PDF)">
                    <i class="bi bi-file-earmark-pdf"></i> Exportar PDF
                </a>
                <button type="button" class="btn btn-outline-primary dropdown-toggle dropdown-toggle-split"
                        data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <span class="visually-hidden">Opções de exportação</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-2" style="min-width:240px;max-height:320px;overflow-y:auto;">
                    <div class="small text-muted px-2 pb-1">Empresa do calendário</div>
                    <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1 fw-medium" style="cursor:pointer;">
                        <input class="form-check-input mt-0" type="radio" name="export-company-mode" value="all" id="export-company-all" checked>
                        <span class="small">Geral (todas as empresas)</span>
                    </label>
                    <div class="dropdown-divider my-1"></div>
                    <?php foreach ($companies as $c): ?>
                    <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1" style="cursor:pointer;">
                        <input class="form-check-input mt-0 export-company-check" type="checkbox" value="<?= (int)$c['id'] ?>">
                        <span class="small"><?= escape($c['name']) ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-unavail" onclick="openUnavailModal()" title="Registrar um horário em que você não está disponível">
                <i class="bi bi-slash-circle"></i> Indisponibilidade
            </button>
            <button class="btn btn-primary btn-sm" onclick="openCreateModal()"><i class="bi bi-plus-lg"></i> Novo Card</button>
        </div>
    </div>

    <!-- Filtros -->
    <div class="card mb-3 pm-desktop-only">
        <div class="card-body py-2 px-3">
            <?php
            // Valores selecionados (arrays) para marcar os checkboxes
            $selCompanies = array_map('intval', (array)($filters['company_id'] ?? []));
            $rawAssignedSel = (array)($filters['assigned_to'] ?? []);
            $selAssignedNone = in_array('none', $rawAssignedSel, true) || !empty($filters['assigned_none']);
            $selAssigned  = array_map('intval', array_filter($rawAssignedSel, fn($v) => $v !== 'none'));
            $selRequesters = array_map('intval', (array)($filters['created_by'] ?? []));
            $selStatuses  = (array)($filters['statuses'] ?? []);
            ?>
            <form method="GET" class="row g-2 align-items-center" id="filters-form">
                <input type="hidden" name="show_all" id="show_all_input" value="1">
                <!-- Visão atual (kanban|calendar): preserva a aba ao aplicar o filtro. -->
                <input type="hidden" name="view" id="view_input" value="<?= escape($activeView ?? 'kanban') ?>">

                <!-- Busca por nome/descrição do card -->
                <div class="col-12 col-md-auto">
                    <div class="input-group input-group-sm" style="min-width:220px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" name="q" class="form-control form-control-sm"
                               placeholder="Buscar por nome ou descrição"
                               value="<?= escape($_GET['q'] ?? '') ?>">
                    </div>
                </div>

                <!-- Empresas (múltipla escolha) -->
                <div class="col-6 col-md-auto">
                    <div class="dropdown multi-filter">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle w-100 text-start" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <span data-ph="Todas Empresas" data-single="empresa" data-plural="empresas">Todas Empresas</span>
                        </button>
                        <div class="dropdown-menu p-2" style="max-height:280px;overflow-y:auto;min-width:220px;">
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1 fw-medium" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-all" type="checkbox">
                                <span class="small">Selecionar todas</span>
                            </label>
                            <div class="dropdown-divider my-1"></div>
                            <?php foreach ($companies as $c): ?>
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-check" type="checkbox" name="company_id[]" value="<?= $c['id'] ?>" <?= in_array((int)$c['id'], $selCompanies, true) ? 'checked' : '' ?>>
                                <span class="small"><?= escape($c['name']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Responsáveis (múltipla escolha) -->
                <div class="col-6 col-md-auto">
                    <div class="dropdown multi-filter">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle w-100 text-start" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <span data-ph="Todos Responsáveis" data-single="responsável" data-plural="responsáveis">Todos Responsáveis</span>
                        </button>
                        <div class="dropdown-menu p-2" style="max-height:280px;overflow-y:auto;min-width:220px;">
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1 fw-medium" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-all" type="checkbox">
                                <span class="small">Selecionar todos</span>
                            </label>
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-none" type="checkbox" name="assigned_to[]" value="none" <?= $selAssignedNone ? 'checked' : '' ?>>
                                <span class="small fst-italic text-muted">Sem responsável</span>
                            </label>
                            <div class="dropdown-divider my-1"></div>
                            <?php foreach ($teamMembers as $m): ?>
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-check" type="checkbox" name="assigned_to[]" value="<?= $m['id'] ?>" <?= in_array((int)$m['id'], $selAssigned, true) ? 'checked' : '' ?>>
                                <span class="small"><?= escape($m['name']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Solicitantes (múltipla escolha) -->
                <div class="col-6 col-md-auto">
                    <div class="dropdown multi-filter">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle w-100 text-start" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <span data-ph="Todos Solicitantes" data-single="solicitante" data-plural="solicitantes">Todos Solicitantes</span>
                        </button>
                        <div class="dropdown-menu p-2" style="max-height:280px;overflow-y:auto;min-width:220px;">
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1 fw-medium" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-all" type="checkbox">
                                <span class="small">Selecionar todos</span>
                            </label>
                            <div class="dropdown-divider my-1"></div>
                            <?php foreach (($requesters ?? []) as $r): ?>
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-check" type="checkbox" name="created_by[]" value="<?= $r['id'] ?>" <?= in_array((int)$r['id'], $selRequesters, true) ? 'checked' : '' ?>>
                                <span class="small"><?= escape($r['name']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Status (múltipla escolha) -->
                <div class="col-6 col-md-auto">
                    <div class="dropdown multi-filter">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle w-100 text-start" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <span data-ph="Todos os Status" data-single="status" data-plural="status">Todos os Status</span>
                        </button>
                        <div class="dropdown-menu p-2" style="max-height:280px;overflow-y:auto;min-width:220px;">
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1 fw-medium" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-all" type="checkbox">
                                <span class="small">Selecionar todos</span>
                            </label>
                            <div class="dropdown-divider my-1"></div>
                            <?php foreach ($statusLabels as $s => $info): ?>
                            <label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1" style="cursor:pointer;">
                                <input class="form-check-input mt-0 mf-check" type="checkbox" name="statuses[]" value="<?= $s ?>" <?= in_array($s, $selStatuses, true) ? 'checked' : '' ?>>
                                <span class="small" style="color:<?= $info[1] ?>;"><?= $info[0] ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-auto">
                    <select name="order" class="form-select form-select-sm">
                        <option value="" <?= empty($_GET['order']) ? 'selected' : '' ?>>Ordenação padrão</option>
                        <option value="overdue" <?= ($_GET['order'] ?? '') === 'overdue' ? 'selected' : '' ?>>Vencidos primeiro</option>
                        <option value="priority" <?= ($_GET['order'] ?? '') === 'priority' ? 'selected' : '' ?>>Por prioridade</option>
                        <option value="newest" <?= ($_GET['order'] ?? '') === 'newest' ? 'selected' : '' ?>>Mais recentes</option>
                    </select>
                </div>
                <div class="col-12 col-md-auto">
                    <button type="submit" class="btn btn-sm btn-primary">Filtrar</button>
                    <a href="<?= baseUrl('planning') ?>?show_all=1" class="btn btn-sm btn-outline-secondary">Limpar</a>
                </div>
            </form>
        </div>
    </div>

    <style>
        /* Barra de rolagem horizontal fixa acima do Kanban */
        #kanban-topscroll {
            position: sticky;
            top: 0;
            z-index: 20;
            overflow-x: auto;
            overflow-y: hidden;
            /* Mostra somente a barra de rolagem, sem conteúdo visível */
            height: 16px;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
            margin-bottom: 8px;
            /* Só aparece quando há transbordamento horizontal (controlado via JS) */
            display: none;
        }
        #kanban-topscroll-inner {
            height: 1px;
        }
        /* Deixa a barra de rolagem sempre visível e mais evidente (WebKit) */
        #kanban-topscroll::-webkit-scrollbar { height: 12px; }
        #kanban-topscroll::-webkit-scrollbar-track { background: #f1f1f4; border-radius: 8px; }
        #kanban-topscroll::-webkit-scrollbar-thumb { background: #b9bcc9; border-radius: 8px; }
        #kanban-topscroll::-webkit-scrollbar-thumb:hover { background: #9aa0b3; }
        /* Firefox */
        #kanban-topscroll { scrollbar-width: thin; scrollbar-color: #b9bcc9 #f1f1f4; }
    </style>

    <!-- KANBAN VIEW -->
    <div id="kanban-view">
        <!-- Barra de rolagem horizontal fixa (sincronizada com o Kanban abaixo) -->
        <div id="kanban-topscroll" aria-hidden="true">
            <div id="kanban-topscroll-inner"></div>
        </div>
        <div class="kanban-scroll" style="overflow-x:auto;-webkit-overflow-scrolling:touch;padding-bottom:10px;">
            <div class="d-flex gap-3" id="kanban-track" style="min-width:max-content;">
                <?php
                // Se o usuário filtrou status específicos, mostra apenas essas colunas.
                $visibleStatuses = !empty($selStatuses) ? array_intersect(array_keys($statusLabels), $selStatuses) : array_keys($statusLabels);
                ?>
                <?php foreach ($statusLabels as $status => $info): ?>
                <?php if (!in_array($status, $visibleStatuses, true)) continue; ?>
                <div style="width:260px;flex-shrink:0;">
                    <div class="kanban-column">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="mb-0 fw-bold" style="color:<?= $info[1] ?>;font-size:0.85rem;"><?= $info[0] ?></h6>
                            <span class="badge rounded-pill" style="background:<?= $info[1] ?>;color:#fff;font-size:0.7rem"><?= count($grouped[$status] ?? []) ?></span>
                        </div>
                        <?php
                        $colTotal = $columnCounts[$status] ?? count($grouped[$status] ?? []);
                        $colShown = count($grouped[$status] ?? []);
                        ?>
                        <div class="kanban-list" data-status="<?= $status ?>" data-total="<?= (int) $colTotal ?>" data-shown="<?= (int) $colShown ?>" style="min-height:60px;">
                            <?php foreach (($grouped[$status] ?? []) as $card): ?>
                            <?php
                            // Card em atraso: tem prazo no passado e não está concluído/arquivado
                            $isOverdue = !empty($card['due_date'])
                                && strtotime($card['due_date']) < time()
                                && !in_array($card['status'], ['completed', 'archived']);
                            ?>
                            <div class="kanban-card planning-card<?= $isOverdue ? ' overdue' : '' ?>" data-id="<?= $card['id'] ?>" onclick="openCardModal(<?= $card['id'] ?>)">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <span class="text-muted" style="font-size:0.7rem">#<?= $card['id'] ?></span>
                                    <span class="priority-<?= $card['priority'] ?>" style="font-size:0.7rem"><?= $priorityLabels[$card['priority']] ?? '' ?></span>
                                </div>
                                <div class="fw-medium" style="font-size:0.82rem;word-break:break-word;"><?= escape($card['title']) ?></div>
                                <?php if (!empty($card['rec_total'])): ?>
                                <div class="pl-rec-badge" title="Card recorrente: aparece uma ocorrência por vez. Ao finalizar, entra a próxima."><i class="bi bi-arrow-repeat"></i> Recorrente · <?= escape($card['rec_label'] ?? '') ?> · <?= (int) $card['rec_done'] ?>/<?= (int) $card['rec_total'] ?> feitas</div>
                                <?php endif; ?>
                                <?php
                                // Tag de MARCO de aprovação (uma só, da mais avançada para a menos):
                                //  1) Aprovado p/ Produção (status aprovado_producao)
                                //  2) Recusado (escopo recusado pelo cliente, não reaprovado)
                                //  3) Aprovado (escopo aprovado pelo cliente)
                                $milestoneTag = null;
                                if (($card['status'] ?? '') === 'aprovado_producao') {
                                    $milestoneTag = ['label' => 'Aprov. Produção', 'class' => 'bg-success', 'title' => 'Aprovado para produção'];
                                } elseif (!empty($card['scope_rejected_reason'])) {
                                    $milestoneTag = ['label' => 'Recusado', 'class' => 'bg-danger', 'title' => 'Escopo recusado pelo cliente'];
                                } elseif (!empty($card['scope_approved_at'])) {
                                    $milestoneTag = ['label' => 'Aprovado', 'class' => 'bg-success', 'title' => 'Escopo aprovado pelo cliente'];
                                }
                                ?>
                                <?php if (!empty($card['category']) || $milestoneTag !== null): ?>
                                <div class="mt-1 d-flex flex-wrap gap-1">
                                    <?php if (!empty($card['category'])): ?>
                                    <span class="badge <?= categoryBadgeClass($card['category']) ?>" style="font-size:0.62rem;<?= categoryBadgeStyle($card['category']) ?>"><?= escape(categoryLabel($card['category'])) ?></span>
                                    <?php endif; ?>
                                    <?php if ($milestoneTag !== null): ?>
                                    <span class="badge <?= $milestoneTag['class'] ?>" style="font-size:0.62rem;" title="<?= escape($milestoneTag['title']) ?>"><?= escape($milestoneTag['label']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <div class="text-muted mt-2" style="font-size:0.7rem">
                                    <?php if ($card['company_name']): ?>
                                    <span><i class="bi bi-building"></i> <?= escape($card['company_name']) ?></span><br>
                                    <?php endif; ?>
                                    <?php if (!empty($card['created_by_name'])): ?>
                                    <span><i class="bi bi-person-badge"></i> <?= escape($card['created_by_name']) ?></span><br>
                                    <?php endif; ?>
                                    <span><i class="bi bi-person"></i> <?= escape($card['assigned_name'] ?? 'Não atribuído') ?></span>
                                    <?php if ($card['due_date']): ?>
                                    <span class="float-end <?= $isOverdue ? 'text-danger fw-semibold' : '' ?>"><i class="bi bi-clock"></i> <?= date('d/m H:i', strtotime($card['due_date'])) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($colTotal > $colShown): ?>
                        <div class="kanban-loadmore" data-status="<?= $status ?>">
                            <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="loadMoreColumn('<?= $status ?>', this)">
                                <i class="bi bi-chevron-down"></i> Carregar mais
                                <span class="kanban-loadmore-count">(<?= (int) ($colTotal - $colShown) ?> restantes)</span>
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- CALENDAR VIEW -->
    <div id="calendar-view" style="display:none;">
        <div class="card">
            <div class="card-body p-2 p-md-3">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                    <div class="btn-group btn-group-sm" id="cal-mode-toggle">
                        <button type="button" class="btn btn-outline-secondary active" data-mode="month">Mês</button>
                        <button type="button" class="btn btn-outline-secondary" data-mode="week">Semana</button>
                        <button type="button" class="btn btn-outline-secondary" data-mode="day">Dia</button>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button class="btn btn-sm btn-outline-secondary" id="cal-prev"><i class="bi bi-chevron-left"></i></button>
                        <span class="fw-medium" id="cal-title" style="font-size:0.9rem;min-width:140px;text-align:center;"></span>
                        <button class="btn btn-sm btn-outline-secondary" id="cal-next"><i class="bi bi-chevron-right"></i></button>
                        <button class="btn btn-sm btn-outline-primary" id="cal-today">Hoje</button>
                        <?php $googleReturn = 'planning'; $googleShowToggle = true; require APP_PATH . '/views/partials/_google_connect.php'; ?>
                        <?php if (($user['role'] ?? '') === 'super_admin'): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="openRecessModal()" title="Gerenciar períodos de recesso">
                            <i class="bi bi-calendar-x"></i> Recessos
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- Legenda de cores por prazo/status -->
                <div class="cal-legend" aria-label="Legenda de cores do calendário">
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-overdue"></span>Passado e não concluído</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-done"></span>Passado e concluído</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-on_track"></span>Dentro do prazo</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-near_due"></span>Próximo do vencimento</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-due_today"></span>Na data de vencimento</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-in_progress"></span>Em andamento</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-revisao"></span>Em revisão interna</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-waiting"></span>Aguardando cliente</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-homolog"></span>Em homologação</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch cat-denied"></span>Negada</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch legend-recess"></span>Recesso (ninguém trabalha)</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch legend-meeting"></span>Reunião (Agenda)</span>
                    <span class="cal-legend-item"><span class="cal-legend-swatch legend-unavail"></span>Indisponível</span>
                    <?php if (!empty($googleCalendar['connected'])): ?>
                    <span class="cal-legend-item"><span class="cal-legend-swatch legend-google"></span>Google Agenda</span>
                    <?php endif; ?>
                </div>
                <div id="cal-google-error" class="alert alert-warning py-1 px-2 small mb-2" style="display:none;"></div>
                <!-- Aviso de demandas sem data: aparece só quando há cards ativos
                     sem prazo/janela. O botão "Revisar" abre o modal de revisão. -->
                <div id="cal-undated-banner" class="cal-undated-banner" style="display:none;" role="status">
                    <div class="cal-undated-msg">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span><strong id="cal-undated-count">0</strong> <span id="cal-undated-text">demandas sem data definida</span></span>
                        <span class="cal-undated-sub">não aparecem no calendário até receberem um prazo.</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-warning" onclick="openUndatedModal()">
                        <i class="bi bi-calendar-check"></i> Revisar
                    </button>
                </div>
                <div id="calendar-container"></div>
            </div>
        </div>
    </div>

    <!-- MODAL REVISAR DEMANDAS SEM DATA -->
    <div class="modal fade" id="undatedModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0 fw-bold"><i class="bi bi-calendar-check text-warning"></i> Demandas sem data</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-2">Estas demandas ativas não têm prazo nem janela de desenvolvimento, por isso não aparecem no calendário. Clique para abrir e definir uma data.</p>
                    <div id="undated-list">
                        <div class="text-center py-4 text-muted small"><span class="spinner-border spinner-border-sm"></span> Carregando...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL DETALHE DE REUNIÃO (Agenda) / EVENTO DO GOOGLE -->
    <div class="modal fade" id="calInfoModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0 fw-bold" id="calInfoTitle"></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small" id="calInfoBody"></div>
                <div class="modal-footer py-2 flex-wrap gap-2" id="calInfoFooter"></div>
            </div>
        </div>
    </div>

    <!-- MODAL GERENCIAR RECESSOS (super_admin) -->
    <div class="modal fade" id="recessModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0 fw-bold"><i class="bi bi-calendar-x text-secondary"></i> Períodos de recesso</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Datas em que ninguém trabalha. Ao recalcular um cronograma (atividade predecessora), os cards que cairiam dentro de um recesso são deslocados automaticamente para depois dele.</p>

                    <!-- Formulário de novo recesso -->
                    <form id="recessForm" class="border rounded p-2 mb-3">
                        <div class="row g-2 align-items-end">
                            <div class="col-12">
                                <label class="form-label small mb-1">Título</label>
                                <input type="text" class="form-control form-control-sm" name="title" placeholder="Ex.: Recesso de fim de ano" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Início</label>
                                <input type="date" class="form-control form-control-sm" name="start_date" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Fim</label>
                                <input type="date" class="form-control form-control-sm" name="end_date" required>
                            </div>
                            <div class="col-12 d-grid">
                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Adicionar recesso</button>
                            </div>
                        </div>
                        <div id="recess-form-error" class="text-danger small mt-2" style="display:none;"></div>
                    </form>

                    <!-- Lista de recessos cadastrados -->
                    <div id="recess-list">
                        <div class="text-center py-3 text-muted small"><span class="spinner-border spinner-border-sm"></span> Carregando...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL INDISPONIBILIDADE (cada pessoa registra a própria; super_admin, a de qualquer um) -->
    <div class="modal fade" id="unavailModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0 fw-bold"><i class="bi bi-slash-circle text-secondary"></i> Indisponibilidade</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Registre os horários em que você não está disponível. Eles aparecem no calendário e no mural "Quem está indisponível", visíveis para a equipe.</p>

                    <form id="unavailForm" class="border rounded p-2 mb-3" autocomplete="off">
                        <div class="small fw-semibold mb-2" id="unavail-form-title">Nova indisponibilidade</div>
                        <div class="row g-2 align-items-end">
                            <?php if (($user['role'] ?? '') === 'super_admin'): ?>
                            <div class="col-12">
                                <label class="form-label small mb-1">Pessoa</label>
                                <select class="form-select form-select-sm" name="user_id" id="unavail-user">
                                    <?php foreach ($teamMembers as $tm): ?>
                                    <option value="<?= (int) $tm['id'] ?>" <?= (int) $tm['id'] === (int) $user['id'] ? 'selected' : '' ?>><?= escape($tm['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="all_day" value="1" id="unavail-allday">
                                    <label class="form-check-label small" for="unavail-allday">Dia inteiro</label>
                                </div>
                            </div>
                            <div class="col-7">
                                <label class="form-label small mb-1" id="unavail-start-label">Data de início</label>
                                <input type="date" class="form-control form-control-sm" name="start_date" id="unavail-start-date" required>
                            </div>
                            <div class="col-5 unavail-time">
                                <label class="form-label small mb-1">Hora</label>
                                <input type="time" class="form-control form-control-sm" name="start_time" id="unavail-start-time" required>
                            </div>
                            <div class="col-7" id="unavail-enddate-col">
                                <label class="form-label small mb-1">Data de fim <span class="text-muted">(vazio = mesmo dia)</span></label>
                                <input type="date" class="form-control form-control-sm" name="end_date" id="unavail-end-date">
                            </div>
                            <div class="col-5 unavail-time" id="unavail-endtime-col">
                                <label class="form-label small mb-1" id="unavail-endtime-label">Hora</label>
                                <input type="time" class="form-control form-control-sm" name="end_time" id="unavail-end-time" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small mb-1" for="unavail-repeat">Repetir</label>
                                <select class="form-select form-select-sm" name="repeat" id="unavail-repeat">
                                    <option value="">Não repete</option>
                                    <option value="weekdays">De segunda a sexta</option>
                                    <option value="daily">Todos os dias</option>
                                    <option value="custom">Escolher os dias da semana</option>
                                </select>
                            </div>
                            <div class="col-12" id="unavail-repeat-days" style="display:none;">
                                <?php foreach ([1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'] as $iso => $dn): ?>
                                <div class="form-check form-check-inline me-2">
                                    <input class="form-check-input" type="checkbox" name="repeat_days[]" value="<?= $iso ?>" id="unavail-day-<?= $iso ?>">
                                    <label class="form-check-label small" for="unavail-day-<?= $iso ?>"><?= $dn ?></label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="col-12" id="unavail-repeat-until-col" style="display:none;">
                                <label class="form-label small mb-1">Repetir até <span class="text-muted">(vazio = sem fim)</span></label>
                                <input type="date" class="form-control form-control-sm" name="repeat_until" id="unavail-repeat-until">
                            </div>
                            <div class="col-12">
                                <label class="form-label small mb-1">Motivo <span class="text-muted">(a equipe vê)</span></label>
                                <input type="text" class="form-control form-control-sm" name="reason" id="unavail-reason" maxlength="255" placeholder="Ex.: Consulta médica">
                            </div>
                            <div class="col-12 d-grid gap-2">
                                <button type="submit" class="btn btn-sm btn-primary" id="unavail-submit"><i class="bi bi-plus-lg"></i> Registrar indisponibilidade</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="unavail-cancel-edit" style="display:none;">Cancelar edição</button>
                            </div>
                        </div>
                        <div id="unavail-form-error" class="text-danger small mt-2" style="display:none;"></div>
                    </form>

                    <div class="small fw-semibold mb-1" id="unavail-list-title">Próximas indisponibilidades</div>
                    <div id="unavail-list">
                        <div class="text-center py-3 text-muted small"><span class="spinner-border spinner-border-sm"></span> Carregando...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL CRIAR CARD -->
    <div class="modal fade" id="createCardModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title">Novo Card</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="<?= baseUrl('planning/create') ?>" method="POST" id="createCardForm">
                    <?php
                    // Query string dos filtros atuais, sem o parâmetro interno "url"
                    // (usado pelo roteador). Fallback caso o envio via AJAX falhe.
                    $returnParams = $_GET;
                    unset($returnParams['url']);
                    $returnQueryStr = http_build_query($returnParams);
                    ?>
                    <input type="hidden" name="return_query" value="<?= escape($returnQueryStr) ?>">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Título *</label>
                            <input type="text" name="title" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Descrição</label>
                            <textarea name="description" class="form-control form-control-sm" rows="3" placeholder="Descreva os detalhes do card..."></textarea>
                        </div>
                        <div class="row g-2">
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Empresa</label>
                                <select name="company_id" class="form-select form-select-sm">
                                    <option value="">Nenhuma</option>
                                    <?php foreach ($companies as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= escape($c['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Atendente</label>
                                <select name="assigned_to" class="form-select form-select-sm">
                                    <option value="">Não atribuído</option>
                                    <?php foreach (($attendantsList ?? []) as $m): ?>
                                    <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Técnico</label>
                                <select name="technical_responsible_id" class="form-select form-select-sm">
                                    <option value="">Não atribuído</option>
                                    <?php foreach (($techniciansList ?? []) as $m): ?>
                                    <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Analista</label>
                                <select name="analyst_id" class="form-select form-select-sm">
                                    <option value="">Não atribuído</option>
                                    <?php foreach (($analystsList ?? []) as $m): ?>
                                    <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-12 mb-3 d-lg-none">
                                <span class="form-label small fw-medium d-block">Prioridade</span>
                                <div class="pm-seg pm-seg-c4" data-target="create-priority">
                                    <button type="button" data-v="high" style="--c:#d6293e" aria-pressed="false"><span class="dot"></span>Alta</button>
                                    <button type="button" data-v="medium" style="--c:#f08c00" aria-pressed="true"><span class="dot"></span>Média</button>
                                    <button type="button" data-v="low" style="--c:#3b82f6" aria-pressed="false"><span class="dot"></span>Baixa</button>
                                    <button type="button" data-v="urgent" style="--c:#9c27b0" aria-pressed="false"><span class="dot"></span>Urgente</button>
                                </div>
                            </div>
                            <div class="col-sm-4 mb-3 d-none d-lg-block">
                                <label class="form-label small fw-medium">Prioridade</label>
                                <select name="priority" id="create-priority" class="form-select form-select-sm">
                                    <option value="low">Baixa</option>
                                    <option value="medium" selected>Média</option>
                                    <option value="high">Alta</option>
                                    <option value="urgent">Urgente</option>
                                </select>
                            </div>
                            <div class="col-sm-4 mb-3">
                                <label class="form-label small fw-medium">Status</label>
                                <select name="status" id="create-status" class="form-select form-select-sm">
                                    <?php foreach ($statusLabels as $s => $info): ?>
                                    <option value="<?= $s ?>"><?= $info[0] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-4 mb-3">
                                <label class="form-label small fw-medium">Prazo</label>
                                <input type="datetime-local" name="due_date" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Início Desenvolvimento</label>
                                <input type="datetime-local" name="start_date" class="form-control form-control-sm">
                            </div>
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Fim Desenvolvimento</label>
                                <input type="datetime-local" name="end_date" class="form-control form-control-sm">
                            </div>
                        </div>
                        <!-- Atividade predecessora: este card só começa depois que o
                             predecessor terminar. Se o predecessor atrasar, as datas
                             deste card são recalculadas (respeitando o prazo). -->
                        <div class="row g-2">
                            <div class="col-sm-8 mb-3">
                                <label class="form-label small fw-medium">
                                    <i class="bi bi-diagram-3 text-primary"></i> Atividade predecessora
                                </label>
                                <!-- Autocomplete: digite para buscar o card predecessor -->
                                <div class="pred-autocomplete" data-pred-root>
                                    <input type="hidden" name="predecessor_id" class="pred-input-id" value="">
                                    <input type="text" class="form-control form-control-sm pred-input-search" autocomplete="off"
                                           placeholder="Buscar card por nº, título ou empresa...">
                                    <div class="pred-results" style="display:none;"></div>
                                </div>
                                <small class="text-muted" style="font-size:0.68rem;">Digite para buscar. Só inicia após o término da atividade escolhida.</small>
                            </div>
                            <div class="col-sm-4 mb-3">
                                <label class="form-label small fw-medium">Folga (dias)</label>
                                <input type="number" name="predecessor_lag_days" class="form-control form-control-sm" min="0" value="0" title="Dias de folga entre o fim do predecessor e o início deste card">
                            </div>
                        </div>
                        <hr class="my-2">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bi bi-calendar-range text-primary"></i>
                            <span class="small fw-semibold">Cronograma do Cliente</span>
                            <span class="text-muted" style="font-size:0.72rem;">visível para o cliente no painel dele</span>
                        </div>
                        <div class="row g-2">
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Início (cliente)</label>
                                <input type="date" name="client_start_date" class="form-control form-control-sm">
                            </div>
                            <div class="col-sm-6 mb-3">
                                <label class="form-label small fw-medium">Fim (cliente)</label>
                                <input type="date" name="client_end_date" class="form-control form-control-sm">
                            </div>
                        </div>
                        <hr class="my-2">
                        <?php $recAnchorHint = 'do início do desenvolvimento (ou do prazo, se não houver início)'; require APP_PATH . '/views/partials/_recurrence_fields.php'; ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-sm btn-primary"><span class="d-none d-lg-inline">Criar Card</span><span class="d-lg-none"><i class="bi bi-plus-lg"></i> <span id="create-submit-mobile-label">Criar card</span></span></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL DETALHE DO CARD -->
    <div class="modal fade" id="cardDetailModal" tabindex="-1">
        <!-- Abaixo de lg (celular/tablet) as colunas empilham: o modal vira tela cheia,
             o corpo rola inteiro e uma barra fixa no rodapé dá acesso a Status/Salvar. -->
        <div class="modal-dialog modal-xl modal-fullscreen-lg-down">
            <div class="modal-content">
                <div class="modal-header py-2 border-bottom card-detail-header">
                    <div class="card-detail-title-wrap d-flex align-items-center gap-2">
                        <span class="badge bg-secondary" id="detail-id-badge">#</span>
                        <h6 class="modal-title mb-0 fw-bold" id="detail-title" style="word-break:break-word;white-space:normal;">Card</h6>
                    </div>
                    <div class="card-detail-badges d-flex align-items-center gap-2">
                        <span class="badge" id="detail-category-badge" style="display:none;"></span>
                        <span class="badge rounded-pill" id="detail-priority-badge"></span>
                        <span class="badge rounded-pill" id="detail-status-badge"></span>
                    </div>
                    <button type="button" class="btn-close card-detail-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body p-0 card-detail-body">
                    <div class="row g-0 h-100">
                        <!-- Painel esquerdo: Info principal -->
                        <div class="col-lg-8 card-detail-main">
                            <!-- Abas de navegação -->
                            <ul class="nav nav-tabs nav-fill px-3 pt-2 border-bottom sticky-top bg-white" id="cardTabs" role="tablist" style="z-index:10;">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active small py-2" id="tab-descricao" data-bs-toggle="tab" data-bs-target="#pane-descricao" type="button" role="tab">
                                        <i class="bi bi-file-text"></i> Descrição
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link small py-2" id="tab-demanda" data-bs-toggle="tab" data-bs-target="#pane-demanda" type="button" role="tab">
                                        <i class="bi bi-ticket-detailed"></i> Demanda <span class="badge bg-primary ms-1" id="tab-demanda-badge" style="display:none;font-size:0.6rem;"></span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link small py-2" id="tab-anexos" data-bs-toggle="tab" data-bs-target="#pane-anexos" type="button" role="tab">
                                        <i class="bi bi-paperclip"></i> Anexos <span class="badge bg-secondary ms-1" id="tab-anexos-badge" style="font-size:0.6rem;">0</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link small py-2" id="tab-tasks" data-bs-toggle="tab" data-bs-target="#pane-tasks" type="button" role="tab">
                                        <i class="bi bi-check2-square"></i> Tasks <span class="badge bg-secondary ms-1" id="tab-tasks-badge" style="font-size:0.6rem;">0</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link small py-2" id="tab-comentarios" data-bs-toggle="tab" data-bs-target="#pane-comentarios" type="button" role="tab">
                                        <i class="bi bi-chat-dots"></i> Comentários <span class="badge bg-secondary ms-1" id="tab-comentarios-badge" style="font-size:0.6rem;">0</span>
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link small py-2" id="tab-historico" data-bs-toggle="tab" data-bs-target="#pane-historico" type="button" role="tab">
                                        <i class="bi bi-clock-history"></i> Histórico <span class="badge bg-secondary ms-1" id="tab-historico-badge" style="font-size:0.6rem;">0</span>
                                    </button>
                                </li>
                                <!-- Aba Escopo: escopo técnico, previsão e suporte da demanda vinculada.
                                     Fica desabilitada quando o card não está ligado a uma demanda. -->
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link small py-2" id="tab-escopo" data-bs-toggle="tab" data-bs-target="#pane-escopo" type="button" role="tab">
                                        <i class="bi bi-file-earmark-text"></i> Escopo
                                    </button>
                                </li>
                            </ul>

                            <div class="tab-content p-3">
                                <!-- ABA DESCRIÇÃO -->
                                <div class="tab-pane fade show active" id="pane-descricao" role="tabpanel">
                                    <div id="quill-editor" style="min-height:300px;background:#fff;border-radius:0 0 6px 6px;"></div>
                                </div>

                                <!-- ABA DEMANDA VINCULADA -->
                                <div class="tab-pane fade" id="pane-demanda" role="tabpanel">
                                    <div id="ticket-link-section">
                                        <div class="alert alert-light border text-center py-4" id="no-ticket-msg">
                                            <i class="bi bi-ticket-detailed fs-3 text-muted"></i>
                                            <p class="mb-0 text-muted small mt-2">Este card não está vinculado a nenhuma demanda.</p>
                                        </div>
                                        <div id="ticket-data-section" style="display:none;">
                                            <!-- Info da demanda -->
                                            <div class="card mb-3">
                                                <div class="card-header py-2 px-3 bg-light d-flex justify-content-between align-items-center">
                                                    <span class="fw-medium small"><i class="bi bi-ticket-detailed"></i> Demanda <a href="#" id="ticket-link" target="_blank" class="text-decoration-none">#</a></span>
                                                    <span class="badge bg-info" id="ticket-status-badge"></span>
                                                </div>
                                                <div class="card-body p-2">
                                                    <p class="small mb-1"><strong>Título:</strong> <span id="ticket-title-text"></span></p>
                                                    <p class="small mb-1"><strong>Cliente:</strong> <span id="ticket-client-name"></span></p>
                                                    <p class="small mb-0"><strong>Criado em:</strong> <span id="ticket-created-at"></span></p>
                                                </div>
                                            </div>

                                            <!-- Anexos da demanda (prints, vídeos, arquivos do cliente) -->
                                            <div class="mb-3">
                                                <h6 class="fw-bold small mb-2"><i class="bi bi-images"></i> Anexos da Demanda</h6>
                                                <div id="ticket-attachments-grid" class="row g-2"></div>
                                                <p class="text-muted small" id="no-ticket-attachments" style="display:none;">Nenhum anexo na demanda.</p>
                                            </div>

                                            <!-- Mensagens/Conversação da demanda -->
                                            <div class="mb-3">
                                                <h6 class="fw-bold small mb-2"><i class="bi bi-chat-left-text"></i> Conversação da Demanda</h6>
                                                <div id="ticket-messages-list" style="max-height:300px;overflow-y:auto;"></div>
                                                <p class="text-muted small" id="no-ticket-messages" style="display:none;">Nenhuma mensagem na demanda.</p>
                                            </div>

                                            <!-- Notas internas -->
                                            <div class="mb-3">
                                                <h6 class="fw-bold small mb-2"><i class="bi bi-journal-text"></i> Observações Internas</h6>
                                                <div id="ticket-internal-notes-list" style="max-height:250px;overflow-y:auto;"></div>
                                                <p class="text-muted small" id="no-ticket-notes" style="display:none;">Nenhuma observação interna.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- ABA ANEXOS DO CARD -->
                                <div class="tab-pane fade" id="pane-anexos" role="tabpanel">
                                    <div id="detail-attachments" class="mb-3"></div>
                                    <div class="d-flex gap-2 align-items-center">
                                        <input type="file" id="detail-file-input" class="form-control form-control-sm" style="max-width:300px;">
                                        <button class="btn btn-sm btn-outline-primary" onclick="uploadCardFile()"><i class="bi bi-upload"></i> Enviar</button>
                                    </div>
                                </div>

                                <!-- ABA TASKS -->
                                <div class="tab-pane fade" id="pane-tasks" role="tabpanel">
                                    <!-- Formulário criar task -->
                                    <div class="card mb-3 border-0 shadow-sm">
                                        <div class="card-body p-3">
                                            <div class="d-flex gap-2 align-items-start">
                                                <div class="flex-grow-1">
                                                    <input type="text" id="new-task-title" class="form-control form-control-sm mb-2" placeholder="Título da task...">
                                                    <textarea id="new-task-description" class="form-control form-control-sm" rows="2" placeholder="Descrição (opcional)..."></textarea>
                                                </div>
                                                <button class="btn btn-sm btn-primary" onclick="createTask()" style="white-space:nowrap;">
                                                    <i class="bi bi-plus-lg"></i> Criar
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Progress bar -->
                                    <div class="mb-3" id="tasks-progress-container" style="display:none;">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <small class="text-muted fw-medium">Progresso</small>
                                            <small class="text-muted" id="tasks-progress-text">0/0</small>
                                        </div>
                                        <div class="progress" style="height:6px;">
                                            <div class="progress-bar bg-success" id="tasks-progress-bar" style="width:0%"></div>
                                        </div>
                                    </div>

                                    <!-- Lista de tasks -->
                                    <div id="tasks-list"></div>
                                </div>

                                <!-- ABA COMENTÁRIOS -->
                                <div class="tab-pane fade" id="pane-comentarios" role="tabpanel">
                                    <div id="detail-comments" class="mb-3" style="max-height:400px;overflow-y:auto;"></div>
                                    <div class="d-flex gap-2 mt-2 align-items-end">
                                        <textarea id="comment-input" class="form-control form-control-sm" placeholder="Escreva um comentário..." rows="2" style="resize:vertical;" onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();addComment();}"></textarea>
                                        <button class="btn btn-sm btn-primary" onclick="addComment()" style="height:fit-content;"><i class="bi bi-send"></i></button>
                                    </div>
                                </div>

                                <!-- ABA HISTÓRICO (alterações do card: datas, status, responsável...) -->
                                <div class="tab-pane fade" id="pane-historico" role="tabpanel">
                                    <p class="text-muted small mb-2"><i class="bi bi-clock-history"></i> Todas as alterações do card (datas, cronograma, status, responsável, etc.), da mais recente para a mais antiga.</p>
                                    <div id="detail-history" style="max-height:440px;overflow-y:auto;"></div>
                                </div>

                                <!-- ABA ESCOPO (escopo técnico / previsão / suporte da demanda) -->
                                <div class="tab-pane fade" id="pane-escopo" role="tabpanel">
                                    <!-- Mensagem quando o card não tem demanda vinculada -->
                                    <div class="alert alert-light border text-center py-4" id="scope-no-ticket-msg" style="display:none;">
                                        <i class="bi bi-file-earmark-text fs-3 text-muted"></i>
                                        <p class="mb-0 text-muted small mt-2">Este card não está vinculado a nenhuma demanda. O escopo técnico, a previsão e o suporte só se aplicam a cards com demanda.</p>
                                    </div>

                                    <div id="scope-fields-section">
                                        <div class="alert alert-light border small mb-3">
                                            Demanda <strong id="scope-ticket-ref">#</strong>
                                        </div>

                                        <!-- Escopo técnico -->
                                        <div class="card mb-3">
                                            <div class="card-header bg-white py-2"><h6 class="mb-0" style="font-size:0.85rem"><i class="bi bi-file-earmark-text"></i> Escopo técnico</h6></div>
                                            <div class="card-body">
                                                <div class="mb-2">
                                                    <label class="form-label fw-medium small">O que será desenvolvido</label>
                                                    <textarea id="scope-incluido" class="form-control form-control-sm" rows="3"></textarea>
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label fw-medium small">O que NÃO será desenvolvido</label>
                                                    <textarea id="scope-excluido" class="form-control form-control-sm" rows="3"></textarea>
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label fw-medium small">Como será executado</label>
                                                    <textarea id="scope-execucao" class="form-control form-control-sm" rows="3"></textarea>
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label fw-medium small">Estimativa (dias)</label>
                                                    <input type="number" id="scope-estimativa" class="form-control form-control-sm" min="0">
                                                </div>
                                                <div class="d-flex gap-2 flex-wrap">
                                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="saveScopeAjax(false)">Salvar escopo</button>
                                                    <button type="button" class="btn btn-primary btn-sm" onclick="saveScopeAjax(true)">Enviar ao cliente para aprovação</button>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Previsão de publicação -->
                                        <div class="card mb-3">
                                            <div class="card-header bg-white py-2"><h6 class="mb-0" style="font-size:0.85rem"><i class="bi bi-calendar-event"></i> Previsão de publicação</h6></div>
                                            <div class="card-body">
                                                <div class="d-flex gap-2 align-items-end flex-wrap">
                                                    <div class="flex-grow-1">
                                                        <label class="form-label fw-medium small">Data</label>
                                                        <input type="date" id="scope-previsao" class="form-control form-control-sm">
                                                    </div>
                                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="savePrevisaoAjax()">Salvar</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Painel direito: Propriedades -->
                        <div class="col-lg-4 bg-light card-detail-side" id="card-detail-props">
                            <div class="p-3">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h6 class="fw-bold small text-muted mb-0 text-uppercase card-detail-props-title"><i class="bi bi-gear"></i> Propriedades</h6>
                                    <button class="btn btn-sm btn-primary d-none d-lg-inline-block" onclick="saveCard()"><i class="bi bi-check-lg"></i> Salvar</button>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-medium text-muted">Título</label>
                                    <textarea id="detail-title-input" class="form-control form-control-sm" rows="2" style="resize:vertical;"></textarea>
                                </div>

                                <!-- Celular/tablet: Status e Prioridade em botões grandes (espelham os
                                     selects #detail-status/#detail-priority, que o saveCard envia). -->
                                <div class="d-lg-none card-detail-segs">
                                    <div class="mb-3">
                                        <span class="form-label small fw-medium text-muted d-block">Status</span>
                                        <div class="pm-seg pm-seg-c2" id="detail-status-seg" data-target="detail-status">
                                            <?php foreach ($statusLabels as $s => $info): ?>
                                            <button type="button" data-v="<?= $s ?>" style="--c:<?= $info[1] ?>" aria-pressed="false"><span class="dot"></span><?= $info[0] ?></button>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <span class="form-label small fw-medium text-muted d-block">Prioridade</span>
                                        <div class="pm-seg pm-seg-c4" id="detail-priority-seg" data-target="detail-priority">
                                            <button type="button" data-v="high" style="--c:#d6293e" aria-pressed="false"><span class="dot"></span>Alta</button>
                                            <button type="button" data-v="medium" style="--c:#f08c00" aria-pressed="false"><span class="dot"></span>Média</button>
                                            <button type="button" data-v="low" style="--c:#3b82f6" aria-pressed="false"><span class="dot"></span>Baixa</button>
                                            <button type="button" data-v="urgent" style="--c:#9c27b0" aria-pressed="false"><span class="dot"></span>Urgente</button>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-medium text-muted">Atendente</label>
                                    <select id="detail-assigned" class="form-select form-select-sm">
                                        <option value="">Não atribuído</option>
                                        <?php foreach (($attendantsList ?? []) as $m): ?>
                                        <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-medium text-muted">Técnico</label>
                                    <select id="detail-technical" class="form-select form-select-sm">
                                        <option value="">Não atribuído</option>
                                        <?php foreach (($techniciansList ?? []) as $m): ?>
                                        <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-medium text-muted">Analista</label>
                                    <select id="detail-analyst" class="form-select form-select-sm">
                                        <option value="">Não atribuído</option>
                                        <?php foreach (($analystsList ?? []) as $m): ?>
                                        <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-medium text-muted">Empresa</label>
                                    <select id="detail-company" class="form-select form-select-sm">
                                        <option value="">Nenhuma</option>
                                        <?php foreach ($companies as $c): ?>
                                        <option value="<?= $c['id'] ?>"><?= escape($c['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="row g-2 mb-3 d-none d-lg-flex">
                                    <div class="col-6">
                                        <label class="form-label small fw-medium text-muted">Prioridade</label>
                                        <select id="detail-priority" class="form-select form-select-sm">
                                            <option value="low">Baixa</option>
                                            <option value="medium">Média</option>
                                            <option value="high">Alta</option>
                                            <option value="urgent">Urgente</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-medium text-muted">Status</label>
                                        <select id="detail-status" class="form-select form-select-sm">
                                            <?php foreach ($statusLabels as $s => $info): ?>
                                            <option value="<?= $s ?>"><?= $info[0] ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-medium text-muted">Prazo Entrega</label>
                                    <input type="datetime-local" id="detail-due-date" class="form-control form-control-sm">
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label small fw-medium text-muted">Início Dev</label>
                                        <input type="datetime-local" id="detail-start-date" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label small fw-medium text-muted">Fim Dev</label>
                                        <input type="datetime-local" id="detail-end-date" class="form-control form-control-sm">
                                    </div>
                                </div>

                                <!-- Atividade predecessora (autocomplete) -->
                                <div class="row g-2 mb-3">
                                    <div class="col-8">
                                        <label class="form-label small fw-medium text-muted"><i class="bi bi-diagram-3"></i> Atividade predecessora</label>
                                        <div class="pred-autocomplete" data-pred-root>
                                            <input type="hidden" id="detail-predecessor" class="pred-input-id" value="">
                                            <div class="input-group input-group-sm">
                                                <input type="text" id="detail-predecessor-search" class="form-control form-control-sm pred-input-search" autocomplete="off"
                                                       placeholder="Buscar card por nº, título ou empresa...">
                                                <!-- Botão explícito para REMOVER o predecessor (zera hidden + texto). -->
                                                <button type="button" class="btn btn-outline-secondary pred-clear" title="Remover atividade predecessora" tabindex="-1">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            </div>
                                            <div class="pred-results" style="display:none;"></div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small fw-medium text-muted">Folga (dias)</label>
                                        <input type="number" id="detail-predecessor-lag" class="form-control form-control-sm" min="0" value="0">
                                    </div>
                                </div>
                                <div class="mb-3" id="detail-predecessor-hint" style="display:none;">
                                    <small class="text-muted" style="font-size:0.68rem;"><i class="bi bi-info-circle"></i> Ao mover o prazo/fim desta atividade, as dependentes são reagendadas automaticamente (respeitando o prazo de cada uma).</small>
                                </div>

                                <hr class="my-2">
                                <h6 class="fw-bold small text-muted mb-2 text-uppercase"><i class="bi bi-calendar-range"></i> Cronograma do Cliente</h6>
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label small fw-medium text-muted">Início (cliente)</label>
                                        <input type="date" id="detail-client-start-date" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-medium text-muted">Fim (cliente)</label>
                                        <input type="date" id="detail-client-end-date" class="form-control form-control-sm">
                                    </div>
                                </div>

                                <hr class="my-2">
                                <h6 class="fw-bold small text-muted mb-2 text-uppercase"><i class="bi bi-git"></i> Referência CX Hub</h6>
                                <div class="row g-2 mb-2">
                                    <div class="col-5">
                                        <label class="form-label small fw-medium text-muted">Nº Demanda CX</label>
                                        <input type="text" id="detail-cx-hub-number" class="form-control form-control-sm" placeholder="Ex: 1234">
                                    </div>
                                    <div class="col-7">
                                        <label class="form-label small fw-medium text-muted">Nome Demanda CX</label>
                                        <input type="text" id="detail-cx-hub-name" class="form-control form-control-sm" placeholder="Título no CX Hub">
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-medium text-muted">Branch</label>
                                    <input type="text" id="detail-branch-name" class="form-control form-control-sm" placeholder="Ex: feature/1234-nome-da-branch">
                                </div>
                                <!-- Segunda branch: escondida até o usuário acionar "+ segunda branch" -->
                                <div class="mb-2" id="detail-branch-2-wrapper" style="display:none;">
                                    <label class="form-label small fw-medium text-muted">Branch</label>
                                    <input type="text" id="detail-branch-name-2" class="form-control form-control-sm" placeholder="Ex: feature/1234-nome-da-branch">
                                </div>
                                <div class="mb-2" id="detail-branch-2-toggle-wrapper">
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="showSecondBranch()">
                                        <i class="bi bi-plus-lg"></i> segunda branch
                                    </button>
                                </div>
                                <div class="row g-2 mb-2 align-items-end">
                                    <div class="col">
                                        <label class="form-label small fw-medium text-muted">Nº do PR</label>
                                        <input type="text" id="detail-pr-number" class="form-control form-control-sm" placeholder="Ex: 87">
                                    </div>
                                    <div class="col-auto">
                                        <button class="btn btn-sm btn-success" onclick="prDone()" title="Salvar PR e enviar para Revisão Interna">
                                            <i class="bi bi-check2-circle"></i> PR Feito
                                        </button>
                                    </div>
                                </div>

                                <hr class="my-2">
                                <div class="mb-3">
                                    <label class="form-label small fw-medium text-muted"><i class="bi bi-link-45deg"></i> Link do Card</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" id="detail-card-link" class="form-control form-control-sm" readonly style="font-size:0.72rem;background:#fff;">
                                        <button class="btn btn-outline-secondary" type="button" onclick="copyCardLink()" title="Copiar link"><i class="bi bi-clipboard" id="detail-card-link-icon"></i></button>
                                        <a class="btn btn-outline-secondary" id="detail-card-link-open" href="#" target="_blank" title="Abrir link"><i class="bi bi-box-arrow-up-right"></i></a>
                                    </div>
                                    <small class="text-muted" style="font-size:0.68rem;">Compartilhe para abrir este card diretamente.</small>
                                </div>

                                <hr class="my-2">
                                <small class="text-muted d-block mb-2" id="detail-meta" style="font-size:0.72rem;line-height:1.4;"></small>

                                <hr class="my-2">
                                <div class="d-flex gap-2 flex-wrap">
                                    <button class="btn btn-sm btn-outline-danger d-none d-lg-inline-block" onclick="deleteCard()"><i class="bi bi-trash"></i> Excluir</button>
                                    <?php if (($user['role'] ?? '') === 'super_admin'): ?>
                                    <button class="btn btn-sm btn-danger" onclick="deleteCardPermanent()"><i class="bi bi-trash3-fill"></i> Excluir Permanente</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Rodapé fixo só no celular/tablet: Excluir + Salvar sempre à mão. -->
                <div class="modal-footer card-detail-mobilebar d-lg-none">
                    <button type="button" class="btn pm-btn pm-btn-danger" onclick="deleteCard()" aria-label="Excluir card" title="Excluir card"><i class="bi bi-trash"></i></button>
                    <button type="button" class="btn pm-btn pm-btn-pri" onclick="saveCard()"><i class="bi bi-check-lg"></i> Salvar</button>
                </div>
            </div>
        </div>
    </div>
</div><!-- end main-content -->

<!-- Quill Editor -->
<link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
<!-- SortableJS -->
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>

<style>
.planning-card { cursor: pointer; transition: box-shadow 0.2s; }
.planning-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
.planning-card.overdue { border: 1.5px solid #dc3545 !important; box-shadow: 0 0 0 1px rgba(220,53,69,0.15); }
.kanban-ghost { opacity: 0.4; background: var(--primary-50) !important; border: 2px dashed var(--primary) !important; }
.kanban-drag { box-shadow: 0 8px 25px rgba(0,0,0,0.15) !important; transform: rotate(1deg); }
/* Botão "Carregar mais" por coluna (paginação do Kanban) */
.kanban-loadmore { margin-top: 8px; }
.kanban-loadmore .btn { font-size: 0.72rem; }
.kanban-loadmore-count { opacity: 0.7; font-size: 0.68rem; }
/* Autocomplete de atividade predecessora */
.pred-autocomplete { position: relative; }
.pred-results { position: absolute; top: 100%; left: 0; right: 0; z-index: 1080; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 6px 20px rgba(0,0,0,0.12); max-height: 240px; overflow-y: auto; margin-top: 2px; }
.pred-result-item { display: block; width: 100%; text-align: left; border: none; background: none; padding: 7px 10px; cursor: pointer; border-bottom: 1px solid #f1f1f4; }
.pred-result-item:last-child { border-bottom: none; }
.pred-result-item:hover { background: #f0faf8; }
.pred-result-title { display: block; font-size: 0.78rem; font-weight: 600; color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pred-result-company { display: block; font-size: 0.68rem; color: #888; }
.pred-result-empty { padding: 8px 10px; font-size: 0.74rem; color: #999; }

/* Modal card detail styles */
#cardDetailModal .modal-content { border-radius: 12px; overflow: hidden; }
#cardDetailModal .modal-header { background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); }
#cardDetailModal .nav-tabs .nav-link { font-size: 0.78rem; color: #6c757d; border: none; border-bottom: 2px solid transparent; }
#cardDetailModal .nav-tabs .nav-link.active { color: var(--primary, #00BFA6); border-bottom-color: var(--primary, #00BFA6); background: transparent; font-weight: 600; }
#cardDetailModal .nav-tabs .nav-link:hover:not(.active) { color: #333; border-bottom-color: #dee2e6; }
#cardDetailModal .card-detail-header { gap: 8px; }
#cardDetailModal .card-detail-title-wrap { flex: 1 1 auto; min-width: 0; }
#cardDetailModal .card-detail-close { margin: 0 0 0 4px; flex-shrink: 0; }
/* Desktop: duas colunas lado a lado, cada uma com rolagem própria. */
@media (min-width: 992px) {
    #cardDetailModal .card-detail-body { max-height: 80vh; overflow: hidden; }
    #cardDetailModal .card-detail-main,
    #cardDetailModal .card-detail-side { max-height: 80vh; overflow-y: auto; }
    #cardDetailModal .card-detail-main { border-right: 1px solid var(--bs-border-color, #dee2e6); }
}
/* Layout do celular/tablet (< 992px): ver app/views/planning/_mobile.php */
.ticket-msg-bubble { padding: 8px 12px; border-radius: 10px; font-size: 0.8rem; max-width: 85%; word-wrap: break-word; }
.ticket-msg-client { background: #e3f2fd; margin-right: auto; border-bottom-left-radius: 2px; }
.ticket-msg-internal { background: #fff3e0; margin-left: auto; border-bottom-right-radius: 2px; }
.ticket-msg-attendant { background: #e8f5e9; margin-left: auto; border-bottom-right-radius: 2px; }
.ticket-attachment-thumb { width: 100%; aspect-ratio: 16/10; object-fit: cover; border-radius: 8px; cursor: pointer; transition: transform 0.2s; }
.ticket-attachment-thumb:hover { transform: scale(1.03); }
.ticket-attachment-video { width: 100%; border-radius: 8px; max-height: 200px; }
.internal-note-card { background: #fffde7; border: 1px solid #fff9c4; border-radius: 8px; padding: 10px 12px; margin-bottom: 8px; }
.internal-note-card .note-meta { font-size: 0.7rem; color: #666; }
.internal-note-card .note-text { font-size: 0.8rem; margin-top: 4px; }

/* Tasks styles */
.task-item { background: #fff; border: 1px solid #e9ecef; border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; transition: all 0.2s; }
.task-item:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.08); border-color: #dee2e6; }
.task-item.task-completed { background: #f8fdf8; border-color: #c8e6c9; }
.task-item.task-completed .task-title { text-decoration: line-through; color: #888; }
.task-title { font-size: 0.85rem; font-weight: 600; margin: 0; }
.task-description { font-size: 0.78rem; color: #555; margin-top: 4px; white-space: pre-wrap; }
.task-meta { font-size: 0.68rem; color: #999; margin-top: 6px; }
.task-images-grid { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.task-image-thumb { width: 80px; height: 60px; object-fit: cover; border-radius: 6px; cursor: pointer; border: 1px solid #e9ecef; transition: transform 0.2s; }
.task-image-thumb:hover { transform: scale(1.08); box-shadow: 0 2px 8px rgba(0,0,0,0.15); }
.task-checkbox { width: 18px; height: 18px; cursor: pointer; accent-color: #2e7d32; }
.task-upload-zone { border: 2px dashed #dee2e6; border-radius: 8px; padding: 8px; text-align: center; cursor: pointer; transition: all 0.2s; }
.task-upload-zone:hover { border-color: var(--primary, #00BFA6); background: #f0fdf4; }

#calendar-container table { width: 100%; border-collapse: collapse; }
#calendar-container th, #calendar-container td { border: 1px solid #e9ecef; padding: 4px; vertical-align: top; font-size: 0.8rem; }
#calendar-container th { background: #f8f9fa; text-align: center; font-weight: 600; }
#calendar-container td { min-height: 120px; height: 120px; }
/* Notion-style month calendar grid */
.cal-month-grid { width: 100%; }
.cal-month-header { display: grid; grid-template-columns: repeat(7, 1fr); border-bottom: 2px solid #e2e8f0; }
.cal-month-header-cell { text-align: center; font-weight: 600; font-size: 0.78rem; padding: 8px 4px; color: #555; background: #f8f9fa; border-right: 1px solid #e9ecef; }
.cal-month-header-cell:last-child { border-right: none; }
.cal-month-week { border-bottom: 1px solid #e9ecef; }
.cal-month-days-row { display: grid; grid-template-columns: repeat(7, 1fr); border-bottom: 1px solid #f0f0f0; }
.cal-month-day-num { padding: 6px 8px 4px; font-size: 0.78rem; font-weight: 600; color: #555; border-right: 1px solid #f0f0f0; min-height: 28px; display: flex; align-items: center; justify-content: space-between; gap: 4px; }
.cal-month-day-num:last-child { border-right: none; }
.cal-month-day-num.other-month { opacity: 0.3; }
/* Dia em recesso: fundo listrado discreto (ninguém trabalha). O "+" some para
   não sugerir criação automática ali (criação manual ainda é possível pelo modal). */
.cal-month-day-num.is-recess { background: repeating-linear-gradient(45deg, #f1f5f9, #f1f5f9 6px, #e2e8f0 6px, #e2e8f0 12px); color: #64748b; }
.cal-month-day-num.is-recess .cal-day-add { display: none; }
.cal-legend-swatch.legend-recess { background: repeating-linear-gradient(45deg, #f1f5f9, #f1f5f9 4px, #e2e8f0 4px, #e2e8f0 8px); border-left-color: #94a3b8; }
.cal-month-day-num.today .day-number { background: var(--primary, #00BFA6); color: #fff; border-radius: 50%; width: 24px; height: 24px; display: inline-flex; align-items: center; justify-content: center; font-size: 0.75rem; }
/* Botão "+" para criar card com prazo no dia (aparece no hover do dia) */
.cal-day-add { border: none; background: transparent; color: var(--primary, #00BFA6); cursor: pointer; padding: 0; width: 20px; height: 20px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 0.72rem; line-height: 1; opacity: 0; transition: opacity 0.12s, background 0.12s; flex-shrink: 0; }
.cal-month-days-row .cal-month-day-num:hover .cal-day-add { opacity: 1; }
.cal-day-add:hover { background: var(--primary, #00BFA6); color: #fff; }
/* Em telas touch não há hover: deixa o "+" sempre visível, discreto */
@media (hover: none) {
    .cal-day-add { opacity: 0.5; }
}
.cal-month-events { position: relative; min-height: 30px; padding: 2px 0; overflow: visible; }
/* Barra de evento com extensão multi-dia (estilo Google Agenda) */
.cal-span-event { position: absolute; height: 22px; display: flex; align-items: center; gap: 5px; padding: 2px 8px; cursor: pointer; overflow: hidden; white-space: nowrap; transition: filter 0.15s, box-shadow 0.15s; z-index: 1; }
.cal-span-event:hover { filter: brightness(0.96); box-shadow: 0 2px 8px rgba(0,0,0,0.12); z-index: 10; }
.cal-span-title { font-size: 0.7rem; font-weight: 600; overflow: hidden; text-overflow: ellipsis; }
.cal-span-info { font-size: 0.6rem; opacity: 0.85; margin-left: 4px; overflow: hidden; text-overflow: ellipsis; flex-shrink: 1; }
.cal-span-info i { font-size: 0.55rem; }
.cal-span-badges { display: flex; gap: 2px; margin-left: auto; flex-shrink: 0; }
/* Tag discreta (prioridade) que herda a cor do bloco */
.cal-span-tag { font-size: 0.55rem; padding: 1px 6px; border-radius: 10px; font-weight: 600; white-space: nowrap; background: rgba(255,255,255,0.55); }
/* Evento na visão semana/dia */
.cal-time-event { position: relative; font-size: 0.7rem; padding: 3px 7px; border-radius: 4px; cursor: pointer; margin-bottom: 2px; display: flex; align-items: center; gap: 5px; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.cal-time-event:hover { filter: brightness(0.96); }
.cal-time-title { font-weight: 600; overflow: hidden; text-overflow: ellipsis; }
/* Week/Day view */
.cal-time-slot { height: 50px; border-bottom: 1px solid #eee; position: relative; }
.cal-time-label { font-size: 0.7rem; color: #999; width: 50px; text-align: right; padding-right: 8px; }
/* Visão Dia/Semana: grade de horas com eventos posicionados pelo horário */
.tg-scroll { overflow-x: auto; }
.tg-wrap { --tg-hour: 48px; border: 1px solid #e9ecef; border-radius: 6px; overflow: hidden; background: #fff; }
.tg-wrap.is-week { min-width: 680px; }
.tg-row { display: grid; grid-template-columns: 52px repeat(var(--tg-days), minmax(0, 1fr)); }
.tg-head { background: #f8f9fa; border-bottom: 1px solid #e9ecef; }
.tg-corner { border-right: 1px solid #e9ecef; }
.tg-dayhead { text-align: center; padding: 6px 4px; font-size: .78rem; font-weight: 600; color: #555; border-right: 1px solid #e9ecef; cursor: pointer; }
.tg-dayhead:last-child { border-right: none; }
.tg-dayhead:hover { background: #eef6f4; }
.tg-dayhead.is-today { color: var(--primary, #00BFA6); }
.tg-dayhead.is-today b { background: var(--primary, #00BFA6); color: #fff; border-radius: 50%; display: inline-flex; width: 24px; height: 24px; align-items: center; justify-content: center; }
.tg-allday { border-bottom: 2px solid #e2e8f0; background: #fcfcfd; }
.tg-allday-label { font-size: .62rem; color: #999; text-align: right; padding: 4px 6px 0 0; border-right: 1px solid #e9ecef; }
.tg-allday-band { grid-column: 2 / -1; position: relative; }
.tg-body { max-height: 640px; overflow-y: auto; position: relative; }
.tg-gutter { border-right: 1px solid #e9ecef; }
.tg-hour-label { height: var(--tg-hour); font-size: .66rem; color: #999; text-align: right; padding: 0 6px; transform: translateY(-7px); box-sizing: border-box; }
.tg-col { position: relative; border-right: 1px solid #f0f0f0; cursor: cell;
          background-image: repeating-linear-gradient(to bottom, transparent 0, transparent calc(var(--tg-hour) - 1px), #eef0f2 calc(var(--tg-hour) - 1px), #eef0f2 var(--tg-hour)); }
.tg-col:last-child { border-right: none; }
.tg-col.is-today { background-color: #f6fbfa; }
.tg-col.is-recess { background-color: #eef2f6; }
.tg-now { position: absolute; left: 0; right: 0; height: 0; border-top: 2px solid #ef4444; z-index: 5; pointer-events: none; }
.tg-now::before { content: ''; position: absolute; left: -4px; top: -5px; width: 8px; height: 8px; border-radius: 50%; background: #ef4444; }
.tg-ev { position: absolute; box-sizing: border-box; padding: 2px 6px; border-radius: 4px; font-size: .7rem; line-height: 1.25; overflow: hidden; cursor: pointer; z-index: 2; border-left: 3px solid #94a3b8; box-shadow: 0 1px 2px rgba(0,0,0,.08); }
.tg-ev:hover { filter: brightness(.96); z-index: 6; box-shadow: 0 3px 10px rgba(0,0,0,.15); }
.tg-ev .tg-ev-time { font-weight: 700; font-size: .64rem; opacity: .85; }
.tg-ev .tg-ev-title { font-weight: 600; display: block; overflow: hidden; text-overflow: ellipsis; }
.tg-ev .tg-ev-sub { font-size: .62rem; opacity: .85; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tg-ev.is-short .tg-ev-sub { display: none; }
.tg-ev.is-due { border-style: dashed; border-left-width: 3px; }
/* Card recorrente (série) no Kanban e histórico da série no card */
.pl-rec-badge { font-size: 0.66rem; color: #1d4ed8; margin-top: 3px; }
.pl-series { border: 1px solid #dbeafe; background: #f5f9ff; border-radius: 8px; padding: 8px 10px; margin-top: 8px; font-size: 0.78rem; }
.pl-series-head { display: flex; align-items: center; gap: 6px; color: #1e3a8a; font-weight: 600; }
.pl-series-list { display: flex; flex-direction: column; gap: 2px; margin-top: 6px; max-height: 190px; overflow-y: auto; }
.pl-series-item { display: flex; align-items: center; gap: 8px; padding: 3px 6px; border-radius: 5px; cursor: pointer; color: #334155; }
.pl-series-item:hover { background: #e0ecff; }
.pl-series-item.is-here { background: #dbeafe; font-weight: 600; cursor: default; }
.pl-series-item .pl-s-date { min-width: 74px; font-variant-numeric: tabular-nums; }
.pl-series-item .pl-s-st { margin-left: auto; font-size: 0.68rem; }
.pl-series-item.is-done .pl-s-date { color: #15803d; }
/* Reunião da Agenda e evento do Google */
.cal-ext-meeting, .tg-ev.ev-meeting { background: #e0f2fe; border-left: 3px solid #0284c7; color: #075985; }
.cal-ext-google, .tg-ev.ev-google { background: #f1f5f9; border-left: 3px solid #64748b; color: #334155; }
/* Indisponibilidade: bloco cinza listrado */
.cal-ext-unavail, .tg-ev.ev-unavail { background: repeating-linear-gradient(135deg, #f1f5f9, #f1f5f9 6px, #e2e8f0 6px, #e2e8f0 12px); border-left: 3px solid #475569; color: #334155; }
.cal-legend-swatch.legend-unavail { background: repeating-linear-gradient(135deg, #f1f5f9, #f1f5f9 4px, #cbd5e1 4px, #cbd5e1 8px); border-left-color: #475569; }
.unavail-row { display: flex; align-items: center; gap: 8px; border: 1px solid #e2e8f0; border-radius: 6px; padding: 6px 8px; margin-bottom: 4px; }
.cal-ext-chip { position: absolute; height: 22px; display: flex; align-items: center; gap: 4px; padding: 2px 6px; cursor: pointer; overflow: hidden; white-space: nowrap; font-size: .68rem; font-weight: 600; border-radius: 4px; z-index: 1; }
.cal-ext-chip:hover { filter: brightness(.96); z-index: 10; }
.cal-ext-chip .t { overflow: hidden; text-overflow: ellipsis; }
.cal-legend-swatch.legend-meeting { background: #e0f2fe; border-left-color: #0284c7; }
.cal-legend-swatch.legend-google { background: #f1f5f9; border-left-color: #64748b; }
.cal-month-day-num .day-number { cursor: pointer; }
.cal-month-day-num .day-number:hover { text-decoration: underline; }
/* Legenda de cores */
.cal-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; align-items: center; padding: 8px 4px 12px; border-bottom: 1px solid #eef0f2; margin-bottom: 8px; }
.cal-legend-item { display: inline-flex; align-items: center; gap: 6px; font-size: 0.72rem; color: #556; }
.cal-legend-swatch { width: 14px; height: 14px; border-radius: 3px; border-left-width: 3px; border-left-style: solid; flex-shrink: 0; }
/* Paleta compartilhada por prazo/status (blocos, tempo e legenda) */
.cat-overdue     { --cat-bg:#fde8e8; --cat-border:#dc2626; }
.cat-done        { --cat-bg:rgba(129,199,132,0.5); --cat-border:rgba(76,175,80,0.6); }
.cat-on_track    { --cat-bg:#e7effd; --cat-border:#2563eb; }
.cat-near_due    { --cat-bg:#fef7d6; --cat-border:#f59e0b; }
.cat-due_today   { --cat-bg:#fde8e8; --cat-border:#dc2626; }
.cat-in_progress { --cat-bg:#ede9fe; --cat-border:#7c3aed; }
.cat-revisao     { --cat-bg:#ffedd5; --cat-border:#ea580c; }
.cat-waiting     { --cat-bg:#f3e5f5; --cat-border:#7b1fa2; }
.cat-homolog     { --cat-bg:#d7f3f7; --cat-border:#0097a7; }
.cat-denied      { --cat-bg:#f1f1f3; --cat-border:#9ca3af; }
.cat-none        { --cat-bg:#eef1f4; --cat-border:#94a3b8; }
.cal-legend-swatch.cat-overdue,
.cal-legend-swatch.cat-done,
.cal-legend-swatch.cat-on_track,
.cal-legend-swatch.cat-near_due,
.cal-legend-swatch.cat-due_today,
.cal-legend-swatch.cat-in_progress,
.cal-legend-swatch.cat-revisao,
.cal-legend-swatch.cat-waiting,
.cal-legend-swatch.cat-homolog,
.cal-legend-swatch.cat-denied { background: var(--cat-bg); border-left-color: var(--cat-border); }
/* Aviso de demandas sem data (acima do calendário) */
.cal-undated-banner { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; background: #fff8e6; border: 1px solid #fde68a; border-radius: 8px; padding: 8px 12px; margin-bottom: 10px; }
.cal-undated-msg { display: flex; align-items: center; gap: 8px; font-size: 0.82rem; color: #7a5900; flex-wrap: wrap; }
.cal-undated-msg > span:first-of-type { white-space: nowrap; }
.cal-undated-msg .bi { color: #f59e0b; }
.cal-undated-sub { color: #9a7b2e; font-size: 0.74rem; }
/* Itens do modal de revisão */
.undated-item { display: flex; align-items: center; gap: 10px; width: 100%; text-align: left; border: 1px solid #eef0f2; background: #fff; border-radius: 8px; padding: 8px 12px; margin-bottom: 6px; cursor: pointer; transition: background 0.15s, border-color 0.15s; }
.undated-item:hover { background: #f0faf8; border-color: var(--primary, #00BFA6); }
.undated-item-main { display: flex; flex-direction: column; flex: 1; min-width: 0; }
.undated-item-title { font-size: 0.82rem; font-weight: 600; color: #333; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.undated-item-meta { font-size: 0.7rem; color: #888; display: flex; gap: 10px; flex-wrap: wrap; }
.undated-item-pr { font-size: 0.68rem; font-weight: 600; white-space: nowrap; }
@media (max-width: 768px) {
    .cal-month-day-num { padding: 4px 4px 2px; font-size: 0.7rem; }
    .cal-span-event { height: 18px; padding: 1px 4px; }
    .cal-span-title { font-size: 0.6rem; }
    .cal-span-info { display: none; }
    .cal-span-badges { display: none; }
    .cal-time-label { width: 35px; font-size: 0.6rem; }
    .cal-legend-item { font-size: 0.66rem; }
}
</style>

<script>
const BASE = '<?= baseUrl("") ?>';
let currentCardId = null;
// Demanda (ticket) vinculada ao card aberto. Alimenta o pop-up de Escopo/Previsão/Suporte.
let currentTicket = null;
let quill = null;
let calendarEvents = [];
// Reuniões da Agenda (responsável/participante) e eventos do Google Agenda do usuário.
let calendarMeetings = [];
// Indisponibilidades da equipe (blocos cinza no calendário).
let calendarUnavail = [];
let googleEvents = [];
// Rolar a grade de horas (Dia/Semana) até a hora atual/08:00 na próxima renderização.
let tgScrollPending = true;
const GOOGLE_CONNECTED = <?= json_encode(!empty($googleCalendar['connected'])) ?>;
const CAN_OPEN_AGENDA = <?= json_encode(!empty($canOpenAgenda)) ?>;
// Períodos de recesso (ninguém trabalha) para pintar faixas no calendário.
let recessPeriods = [];
let calDate = new Date();
let calMode = 'month';

// Filtros EFETIVOS aplicados pelo servidor (inclui o pré-filtro implícito do
// usuário, ex.: "meus cards", que pode não estar na query string). O calendário
// usa estes filtros para mostrar exatamente o mesmo recorte do Kanban.
const EFFECTIVE_FILTERS = <?= json_encode([
    'company_id'  => array_values(array_map('strval', (array)($filters['company_id'] ?? []))),
    'assigned_to' => array_values(array_map('strval', (array)($filters['assigned_to'] ?? []))),
    'created_by'  => array_values(array_map('strval', (array)($filters['created_by'] ?? []))),
    'statuses'    => array_values((array)($filters['statuses'] ?? [])),
    'order'       => $filters['order'] ?? '',
    'q'           => $filters['q'] ?? '',
    'priority'    => array_values((array)($filters['priority'] ?? [])),
    'technical'   => array_values(array_map('strval', (array)($filters['technical'] ?? []))),
    'deadline'    => $filters['deadline'] ?? '',
], JSON_UNESCAPED_UNICODE) ?>;

// Visão com que a página deve abrir (preserva a aba ao aplicar filtro).
const ACTIVE_VIEW = '<?= escape($activeView ?? 'kanban') ?>';

// Monta os params de filtro do calendário a partir dos filtros EFETIVOS
// (não da query string), para refletir o mesmo recorte do Kanban.
function calendarFilterParams() {
    const p = new URLSearchParams();
    p.set('show_all', '1');
    (EFFECTIVE_FILTERS.company_id  || []).forEach(v => p.append('company_id[]', v));
    (EFFECTIVE_FILTERS.assigned_to || []).forEach(v => p.append('assigned_to[]', v));
    (EFFECTIVE_FILTERS.created_by  || []).forEach(v => p.append('created_by[]', v));
    (EFFECTIVE_FILTERS.statuses    || []).forEach(v => p.append('statuses[]', v));
    if (EFFECTIVE_FILTERS.order) p.set('order', EFFECTIVE_FILTERS.order);
    if (EFFECTIVE_FILTERS.q)     p.set('q', EFFECTIVE_FILTERS.q);
    (EFFECTIVE_FILTERS.priority  || []).forEach(v => p.append('priority[]', v));
    (EFFECTIVE_FILTERS.technical || []).forEach(v => p.append('technical[]', v));
    if (EFFECTIVE_FILTERS.deadline) p.set('deadline', EFFECTIVE_FILTERS.deadline);
    return p;
}

const priorityColors = {low:'#6b7280',medium:'#f59e0b',high:'#ef4444',urgent:'#dc2626'};
const statusColors = {open:'#1565c0',in_progress:'#e65100',em_revisao_interna:'#5c6bc0',waiting_client:'#7b1fa2',em_homologacao:'#0097a7',aprovado_producao:'#8bc34a',completed:'#2e7d32',denied:'#d84315',archived:'#546e7a'};

// === FILTER FORM ===
// show_all fica sempre em 1: sem responsáveis marcados = ver todos os cards
// (o pré-filtro pelo usuário logado só ocorre no primeiro acesso, sem parâmetros).

// === EXPORTAR PDF (cronograma em calendário) ===
// O único filtro da exportação é a empresa: "Geral" (todas as visíveis) ou uma
// ou várias empresas marcadas. Monta o link do botão com company_id[] a partir
// dessa seleção dedicada (independente dos filtros da tela).
(function() {
    const btn = document.getElementById('export-schedule-btn');
    const allRadio = document.getElementById('export-company-all');
    if (!btn) return;

    const checks = Array.from(document.querySelectorAll('.export-company-check'));

    // Marcar uma empresa desliga o "Geral"; desmarcar todas religa "Geral".
    checks.forEach(chk => chk.addEventListener('change', function() {
        if (allRadio) allRadio.checked = !checks.some(c => c.checked);
    }));
    if (allRadio) allRadio.addEventListener('change', function() {
        if (allRadio.checked) checks.forEach(c => { c.checked = false; });
    });

    function buildUrl() {
        const params = new URLSearchParams();
        const selected = checks.filter(c => c.checked).map(c => c.value);
        // "Geral" = nenhuma empresa específica => sem company_id (o controller
        // aplica o escopo de acesso do usuário). Caso contrário, só as marcadas.
        if (selected.length > 0) {
            selected.forEach(id => params.append('company_id[]', id));
        }
        const qs = params.toString();
        return BASE + 'planning/exportSchedulePdf' + (qs ? ('?' + qs) : '');
    }

    // Atualiza o href no momento do clique (pega a seleção mais recente).
    btn.addEventListener('click', function() { btn.href = buildUrl(); });
})();

// === VIEW TOGGLE ===
// Aplica uma visão (kanban|calendar): alterna os painéis, marca o botão ativo,
// guarda a escolha no hidden do form (para o filtro preservar a aba) e reflete
// na URL sem recarregar (para F5/compartilhar manter a visão).
function applyView(view, pushUrl) {
    view = (view === 'calendar') ? 'calendar' : 'kanban';
    document.querySelectorAll('#view-toggle button').forEach(b => {
        b.classList.toggle('active', b.dataset.view === view);
    });
    const kv = document.getElementById('kanban-view');
    const cv = document.getElementById('calendar-view');
    if (kv) kv.style.display = view === 'kanban' ? '' : 'none';
    if (cv) cv.style.display = view === 'calendar' ? '' : 'none';
    const viewInput = document.getElementById('view_input');
    if (viewInput) viewInput.value = view;
    if (pushUrl) {
        const u = new URL(window.location.href);
        u.searchParams.set('view', view);
        history.replaceState(null, '', u.toString());
    }
    if (view === 'calendar') loadCalendar();
}

document.querySelectorAll('#view-toggle button').forEach(btn => {
    btn.addEventListener('click', function() {
        applyView(this.dataset.view, true);
    });
});

// Abre a página na visão que veio do servidor (preserva a aba ao filtrar).
if (ACTIVE_VIEW === 'calendar') {
    applyView('calendar', false);
}

// === BARRA DE ROLAGEM HORIZONTAL FIXA (sincronizada com o Kanban) ===
(function() {
    const scroll = document.querySelector('#kanban-view .kanban-scroll');
    const track = document.getElementById('kanban-track');
    const topBar = document.getElementById('kanban-topscroll');
    const topInner = document.getElementById('kanban-topscroll-inner');
    if (!scroll || !track || !topBar || !topInner) return;

    let syncing = false;

    // Ajusta a largura do "fantasma" da barra superior à largura real do Kanban
    // e mostra/esconde a barra conforme houver transbordamento horizontal.
    function refresh() {
        const fullWidth = track.scrollWidth;         // largura total das colunas
        const visible = scroll.clientWidth;           // largura visível
        topInner.style.width = fullWidth + 'px';
        const overflowing = fullWidth > visible + 1;
        topBar.style.display = overflowing ? 'block' : 'none';
        if (overflowing) topBar.scrollLeft = scroll.scrollLeft; // mantém alinhado
    }

    // Sincronização bidirecional (evita loop com a flag "syncing")
    topBar.addEventListener('scroll', function() {
        if (syncing) { syncing = false; return; }
        syncing = true;
        scroll.scrollLeft = topBar.scrollLeft;
    });
    scroll.addEventListener('scroll', function() {
        if (syncing) { syncing = false; return; }
        syncing = true;
        topBar.scrollLeft = scroll.scrollLeft;
    });

    window.addEventListener('resize', refresh);

    // Recalcula ao alternar de volta para a visão Kanban (larguras medem 0 quando oculto)
    document.querySelectorAll('#view-toggle button').forEach(btn => {
        btn.addEventListener('click', function() {
            if (this.dataset.view === 'kanban') setTimeout(refresh, 50);
        });
    });

    // Expõe globalmente para recomputar após adicionar/remover cards dinamicamente
    window.refreshKanbanTopScroll = refresh;

    document.addEventListener('DOMContentLoaded', refresh);
    // Estado inicial (caso o DOM já esteja pronto)
    refresh();
})();

// === KANBAN DRAG & DROP ===
document.querySelectorAll('#kanban-view .kanban-list').forEach(list => {
    new Sortable(list, {
        group: 'planning',
        animation: 200,
        ghostClass: 'kanban-ghost',
        dragClass: 'kanban-drag',
        filter: 'a',
        onEnd: function(evt) {
            const cardId = evt.item.dataset.id;
            const newStatus = evt.to.dataset.status;
            const oldStatus = evt.from.dataset.status;

            // Se mudou de coluna, atualizar status primeiro (dispara notificações de ticket)
            if (newStatus !== oldStatus) {
                const formData = new FormData();
                formData.append('status', newStatus);
                formData.append('position', evt.newIndex);
                fetch(BASE + 'planning/updateStatus/' + cardId, { method: 'POST', body: formData, headers: {'X-Requested-With':'XMLHttpRequest'} })
                    .then(r => r.json())
                    .then(data => {
                        if (!data.success) { evt.from.appendChild(evt.item); updateKanbanCounts(); return; }
                        // Persistir ordem completa da coluna destino
                        reorderColumn(evt.to);
                        if (data.series_done) advanceSeriesOnBoard(cardId, data.next_card);
                        updateKanbanCounts();
                    })
                    .catch(() => { evt.from.appendChild(evt.item); updateKanbanCounts(); });
            } else {
                // Apenas reordenamento dentro da mesma coluna
                reorderColumn(evt.to);
            }
        }
    });
});

// Card de série finalizado: some do Kanban e entra a próxima ocorrência da série
// (o Kanban mostra uma ocorrência por série).
function advanceSeriesOnBoard(doneId, next) {
    const doneEl = document.querySelector('.planning-card[data-id="' + doneId + '"]');
    if (doneEl) doneEl.remove();
    if (next && next.id && !document.querySelector('.planning-card[data-id="' + next.id + '"]')) {
        addCardToBoard(next);
    }
    updateKanbanCounts();
    showSeriesToast(next);
}

function showSeriesToast(next) {
    let t = document.getElementById('pl-series-toast');
    if (!t) {
        t = document.createElement('div');
        t.id = 'pl-series-toast';
        t.style.cssText = 'position:fixed;bottom:20px;left:50%;transform:translateX(-50%);z-index:2000;background:#1e293b;color:#fff;padding:9px 16px;border-radius:8px;font-size:.85rem;box-shadow:0 6px 20px rgba(0,0,0,.2);max-width:90vw;';
        document.body.appendChild(t);
    }
    let when = '';
    const d = next ? (next.start_date || next.due_date || next.end_date) : null;
    if (d) when = ' (' + String(d).slice(0, 10).split('-').reverse().join('/') + ')';
    t.innerHTML = '<i class="bi bi-check2-circle"></i> Feito! ' + (next ? 'A próxima ocorrência #' + Number(next.id) + when + ' já está no quadro.' : 'Era a última ocorrência da série.');
    t.style.display = '';
    clearTimeout(t._h);
    t._h = setTimeout(() => { t.style.display = 'none'; }, 4500);
}

// Persiste a ordem completa de uma coluna no backend
function reorderColumn(listEl) {
    const status = listEl.dataset.status;
    const ids = [...listEl.querySelectorAll('.planning-card')].map(el => el.dataset.id);
    if (!ids.length) return;

    const fd = new FormData();
    fd.append('status', status);
    fd.append('card_ids', ids.join(','));
    fetch(BASE + 'planning/reorder', { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => { if (!data.success) console.warn('Erro ao salvar ordem:', data.error); });
}
function updateKanbanCounts() {
    document.querySelectorAll('.kanban-column').forEach(col => {
        const list = col.querySelector('.kanban-list');
        const badge = col.querySelector('.badge');
        if (!list || !badge) return;
        // O badge mostra o TOTAL da coluna (data-total), não só os cards já
        // carregados — senão numa coluna paginada ficaria "50" em vez de "297".
        const loaded = list.querySelectorAll('.planning-card').length;
        const total = parseInt(list.dataset.total || '0', 10);
        badge.textContent = total > loaded ? total : loaded;
        // Mantém o data-shown coerente com o que está no DOM (drag/drop, criação).
        list.dataset.shown = String(loaded);
    });
}

// === MODALS ===
// Formata uma data LOCAL como YYYY-MM-DD (sem o deslocamento de fuso que o
// toISOString causaria perto da meia-noite).
function calYmd(d) {
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

// Reseta o autocomplete de predecessor do form de criar (sem resíduo do uso
// anterior). O form de criação não exclui nenhum card (card ainda não existe).
function resetCreatePredecessor() {
    const form = document.getElementById('createCardForm');
    if (!form) return;
    const root = form.querySelector('[data-pred-root]');
    if (!root) return;
    const idEl = root.querySelector('.pred-input-id');
    const searchEl = root.querySelector('.pred-input-search');
    const resEl = root.querySelector('.pred-results');
    if (idEl) idEl.value = '';
    if (searchEl) searchEl.value = '';
    if (resEl) { resEl.style.display = 'none'; resEl.innerHTML = ''; }
    delete root.dataset.excludeId;
}

function resetCreateRecurrence() {
    const root = document.querySelector('#createCardForm [data-rec-root]');
    if (root && window.recReset) window.recReset(root);
}

function openCreateModal() {
    resetCreatePredecessor();
    resetCreateRecurrence();
    // Garante que o prazo não fica preso de uma abertura anterior pelo atalho do dia.
    const dueEl = document.querySelector('#createCardForm [name="due_date"]');
    if (dueEl) dueEl.value = '';
    document.querySelectorAll('#createCardModal .pm-seg[data-target]').forEach(syncSegFromSelect);
    new bootstrap.Modal(document.getElementById('createCardModal')).show();
}

// Atalho do calendário: abre o modal de criar card já com o PRAZO DE ENTREGA
// (due_date) preenchido no dia clicado. Hora padrão 18:00 (fim do dia útil);
// na visão Dia/Semana, clicar num horário vazio passa o horário clicado (hhmm).
function openCreateForDate(ymd, hhmm) {
    resetCreatePredecessor();
    resetCreateRecurrence();
    const dueEl = document.querySelector('#createCardForm [name="due_date"]');
    if (dueEl) dueEl.value = ymd + 'T' + (hhmm || '18:00');
    new bootstrap.Modal(document.getElementById('createCardModal')).show();
}

// Cria o card via AJAX para NÃO recarregar a página — assim os filtros
// aplicados na aba de Planejamento permanecem exatamente como estavam.
(function () {
    const form = document.getElementById('createCardForm');
    if (!form) return;

    form.addEventListener('submit', function (e) {
        e.preventDefault();

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalHtml = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) { submitBtn.disabled = true; submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Criando...'; }

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success || !data.card) {
                alert(data.error || 'Erro ao criar o card.');
                return;
            }
            // Série recorrente: várias ocorrências foram criadas; recarrega (o Kanban mostra a atual com o selo).
            if (data.recurrence_count && data.recurrence_count > 1) {
                location.reload();
                return;
            }
            // Reflete o novo card na visão ATIVA, sem F5:
            // - Calendário: recarrega os eventos (o card novo aparece se tiver data).
            // - Kanban: insere o card na coluna correspondente.
            const calView = document.getElementById('calendar-view');
            const isCalendar = calView && calView.style.display !== 'none';
            if (isCalendar) {
                loadCalendar();
            } else if (window.PM && PM.isActive()) {
                PM.onCardCreated(data.card);
            } else {
                addCardToBoard(data.card);
            }
            // Fecha o modal e limpa o formulário para o próximo card.
            const modalEl = document.getElementById('createCardModal');
            const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modal.hide();
            form.reset();
            // O form.reset() não limpa o hidden do predecessor nem o due_date do
            // atalho do dia — garante estado limpo para a próxima criação.
            resetCreatePredecessor();
        })
        .catch(() => {
            // Fallback: se o AJAX falhar, faz o envio tradicional (recarrega a página).
            form.submit();
        })
        .finally(() => {
            if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = originalHtml; }
        });
    });
})();

// Verifica se um card está em atraso (prazo no passado e não concluído/arquivado).
function cardIsOverdue(card) {
    return !!card.due_date
        && (new Date(String(card.due_date).replace(' ', 'T')).getTime() < Date.now())
        && card.status !== 'completed' && card.status !== 'archived';
}

// Carrega o próximo lote de cards de uma coluna do Kanban (paginação por coluna).
// Os cards vêm do backend (columnCards) e são anexados ao FIM da coluna, sem
// recarregar a página. Mantém o drag & drop (os cards novos entram na mesma
// lista Sortable). Atualiza o offset (data-shown) e o contador do botão.
const KANBAN_PAGE_SIZE = <?= (int) ($kanbanPageSize ?? 50) ?>;
function loadMoreColumn(status, btn) {
    const list = document.querySelector('.kanban-list[data-status="' + status + '"]');
    if (!list) return;
    const total = parseInt(list.dataset.total || '0', 10);
    const shown = parseInt(list.dataset.shown || '0', 10);
    if (shown >= total) { const w = btn.closest('.kanban-loadmore'); if (w) w.remove(); return; }

    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:0.8rem;height:0.8rem;"></span> Carregando...';

    // Usa os filtros EFETIVOS (mesmo recorte do Kanban, incluindo pré-filtro
    // implícito do usuário), não só a query string.
    const params = calendarFilterParams();
    params.set('status', status);
    params.set('offset', String(shown));

    fetch(BASE + 'planning/columnCards?' + params.toString(), { headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => {
            const cards = (data && data.cards) ? data.cards : [];
            cards.forEach(card => {
                const div = document.createElement('div');
                div.className = 'kanban-card planning-card' + (cardIsOverdue(card) ? ' overdue' : '');
                div.dataset.id = card.id;
                div.setAttribute('onclick', 'openCardModal(' + card.id + ')');
                div.innerHTML = buildCardInner(card);
                list.appendChild(div);
            });
            const newShown = shown + cards.length;
            list.dataset.shown = String(newShown);
            updateKanbanCounts();
            if (typeof refreshKanbanTopScroll === 'function') refreshKanbanTopScroll();

            const wrapper = btn.closest('.kanban-loadmore');
            const remaining = total - newShown;
            if (remaining > 0 && cards.length > 0) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-chevron-down"></i> Carregar mais <span class="kanban-loadmore-count">(' + remaining + ' restantes)</span>';
            } else if (wrapper) {
                wrapper.remove();
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.innerHTML = original;
            if (typeof showToast === 'function') showToast('Falha ao carregar mais cards.');
        });
}

// ====== Autocomplete de "atividade predecessora" ======
// Cada bloco [data-pred-root] tem: hidden (.pred-input-id), input de texto
// (.pred-input-search) e um container de resultados (.pred-results). Digitar
// busca cards via planning/searchCards (debounce) e clicar seleciona (preenche
// o hidden com o id e o texto com "#id — título"). Limpar o texto zera o id.
function initPredecessorAutocomplete(root) {
    if (!root || root.dataset.predInit === '1') return;
    root.dataset.predInit = '1';
    const idInput = root.querySelector('.pred-input-id');
    const search  = root.querySelector('.pred-input-search');
    const results = root.querySelector('.pred-results');
    if (!idInput || !search || !results) return;

    const clearBtn = root.querySelector('.pred-clear');

    let timer = null;
    let lastQuery = '';

    function close() { results.style.display = 'none'; results.innerHTML = ''; }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])); }

    function render(cards) {
        if (!cards.length) {
            results.innerHTML = '<div class="pred-result-empty">Nenhum card encontrado</div>';
            results.style.display = '';
            return;
        }
        results.innerHTML = cards.map(c =>
            '<button type="button" class="pred-result-item" data-id="' + c.id + '" data-label="#' + c.id + ' — ' + esc(c.title) + '">' +
                '<span class="pred-result-title">#' + c.id + ' — ' + esc(c.title) + '</span>' +
                (c.company_name ? '<span class="pred-result-company"><i class="bi bi-building"></i> ' + esc(c.company_name) + '</span>' : '') +
            '</button>'
        ).join('');
        results.style.display = '';
        results.querySelectorAll('.pred-result-item').forEach(btn => {
            btn.addEventListener('click', function() {
                idInput.value = this.dataset.id;
                search.value = this.dataset.label;
                close();
            });
        });
    }

    function doSearch() {
        const q = search.value.trim();
        lastQuery = q;
        const exclude = root.dataset.excludeId || '';
        const params = new URLSearchParams();
        params.set('q', q);
        if (exclude) params.set('exclude', exclude);
        fetch(BASE + 'planning/searchCards?' + params.toString(), { headers: {'X-Requested-With':'XMLHttpRequest'} })
            .then(r => r.json())
            .then(data => { if (search.value.trim() === lastQuery) render((data && data.cards) || []); })
            .catch(() => close());
    }

    search.addEventListener('input', function() {
        // Digitar invalida a seleção anterior até escolher um item da lista.
        idInput.value = '';
        clearTimeout(timer);
        const q = search.value.trim();
        if (q === '') { close(); return; }
        timer = setTimeout(doSearch, 250);
    });
    search.addEventListener('focus', function() {
        if (search.value.trim() !== '' && results.innerHTML !== '') results.style.display = '';
        else if (search.value.trim() === '') { doSearch(); } // mostra os mais recentes
    });
    // Botão "remover predecessor": zera o hidden E o texto de forma garantida.
    // Resolve o caso de "não consigo tirar a predecessora" — independe de como o
    // navegador dispara o evento input ao apagar o texto manualmente.
    if (clearBtn) {
        clearBtn.addEventListener('click', function(e) {
            e.preventDefault();
            idInput.value = '';
            search.value = '';
            close();
            search.focus();
        });
    }
    // Fecha ao clicar fora.
    document.addEventListener('click', function(e) {
        if (!root.contains(e.target)) close();
    });
}

// Inicializa todos os autocompletes de predecessor presentes na página.
document.querySelectorAll('[data-pred-root]').forEach(initPredecessorAutocomplete);

// Monta o HTML INTERNO de um card do Kanban a partir do JSON do backend.
// Espelha exatamente o markup renderizado em PHP no board (inclui tags de
// categoria e de marco de aprovação), para que criar/atualizar via AJAX gere
// o mesmo resultado de um reload da página.
// Selo de card recorrente: o Kanban mostra só a ocorrência atual da série.
function recurrenceBadgeHtml(card) {
    if (!card || !Number(card.rec_total)) return '';
    const label = String(card.rec_label || '').replace(/[&<>"']/g, '');
    return '<div class="pl-rec-badge" title="Card recorrente: aparece uma ocorrência por vez. Ao finalizar, entra a próxima.">' +
        '<i class="bi bi-arrow-repeat"></i> Recorrente · ' + label + ' · ' + Number(card.rec_done) + '/' + Number(card.rec_total) + ' feitas</div>';
}

function buildCardInner(card) {
    const priorityLabelsMap = {low:'Baixa',medium:'Média',high:'Alta',urgent:'Urgente'};
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

    const isOverdue = cardIsOverdue(card);

    let dueHtml = '';
    if (card.due_date) {
        const d = new Date(String(card.due_date).replace(' ', 'T'));
        const dd = String(d.getDate()).padStart(2,'0');
        const mm = String(d.getMonth()+1).padStart(2,'0');
        const hh = String(d.getHours()).padStart(2,'0');
        const mi = String(d.getMinutes()).padStart(2,'0');
        dueHtml = '<span class="float-end ' + (isOverdue ? 'text-danger fw-semibold' : '') + '"><i class="bi bi-clock"></i> ' + dd + '/' + mm + ' ' + hh + ':' + mi + '</span>';
    }

    // Tag de MARCO de aprovação (uma só, da mais avançada para a menos) —
    // mesma precedência do PHP: aprovado_producao > recusado > aprovado.
    let milestoneHtml = '';
    if ((card.status || '') === 'aprovado_producao') {
        milestoneHtml = '<span class="badge bg-success" style="font-size:0.62rem;" title="Aprovado para produção">Aprov. Produção</span>';
    } else if (card.scope_rejected_reason) {
        milestoneHtml = '<span class="badge bg-danger" style="font-size:0.62rem;" title="Escopo recusado pelo cliente">Recusado</span>';
    } else if (card.scope_approved_at) {
        milestoneHtml = '<span class="badge bg-success" style="font-size:0.62rem;" title="Escopo aprovado pelo cliente">Aprovado</span>';
    }

    const categoryHtml = card.category ? categoryBadgeHtml(card.category) : '';
    const tagsRow = (categoryHtml || milestoneHtml)
        ? '<div class="mt-1 d-flex flex-wrap gap-1">' + categoryHtml + milestoneHtml + '</div>'
        : '';

    return '<div class="d-flex justify-content-between align-items-start mb-1">' +
            '<span class="text-muted" style="font-size:0.7rem">#' + card.id + '</span>' +
            '<span class="priority-' + esc(card.priority) + '" style="font-size:0.7rem">' + (priorityLabelsMap[card.priority] || '') + '</span>' +
        '</div>' +
        '<div class="fw-medium" style="font-size:0.82rem;word-break:break-word;">' + esc(card.title) + '</div>' +
        recurrenceBadgeHtml(card) +
        tagsRow +
        '<div class="text-muted mt-2" style="font-size:0.7rem">' +
            (card.company_name ? '<span><i class="bi bi-building"></i> ' + esc(card.company_name) + '</span><br>' : '') +
            (card.created_by_name ? '<span><i class="bi bi-person-badge"></i> ' + esc(card.created_by_name) + '</span><br>' : '') +
            '<span><i class="bi bi-person"></i> ' + esc(card.assigned_name || 'Não atribuído') + '</span>' +
            dueHtml +
        '</div>';
}

// Insere um card recém-criado na coluna correta do Kanban, sem recarregar.
function addCardToBoard(card) {
    const list = document.querySelector('.kanban-list[data-status="' + card.status + '"]');
    if (!list) return; // Coluna do status não está visível no filtro atual.

    const div = document.createElement('div');
    div.className = 'kanban-card planning-card' + (cardIsOverdue(card) ? ' overdue' : '');
    div.dataset.id = card.id;
    div.setAttribute('onclick', 'openCardModal(' + card.id + ')');
    div.innerHTML = buildCardInner(card);

    list.prepend(div);
    updateKanbanCounts();
}

// Atualiza um card já existente no Kanban a partir do JSON do backend, sem
// recarregar a página. Reescreve o conteúdo, ajusta a classe de atraso e,
// se o status mudou, move o card para a coluna correta.
// Retorna true se conseguiu refletir a mudança no board; false quando o card
// não está visível no DOM (ex.: filtros escondem a coluna) — nesse caso o
// chamador deve recarregar para garantir consistência.
function updateCardOnBoard(card) {
    const el = document.querySelector('.planning-card[data-id="' + card.id + '"]');
    if (!el) return false;

    el.innerHTML = buildCardInner(card);
    el.classList.toggle('overdue', cardIsOverdue(card));

    // Se o status mudou, mover o card para a coluna correspondente.
    const currentList = el.closest('.kanban-list');
    const currentStatus = currentList ? currentList.dataset.status : null;
    if (currentStatus !== card.status) {
        const targetList = document.querySelector('.kanban-list[data-status="' + card.status + '"]');
        if (!targetList) {
            // A coluna do novo status não está visível (filtro). Remove o card
            // da coluna atual e sinaliza que não há como posicioná-lo aqui.
            el.remove();
            updateKanbanCounts();
            return false;
        }
        targetList.prepend(el);
    }

    updateKanbanCounts();
    return true;
}

// Mostra o campo da segunda branch e esconde o botão "+ segunda branch".
function showSecondBranch() {
    const wrap = document.getElementById('detail-branch-2-wrapper');
    const toggle = document.getElementById('detail-branch-2-toggle-wrapper');
    if (wrap) wrap.style.display = '';
    if (toggle) toggle.style.display = 'none';
}
// Colapsa a segunda branch (usado ao abrir um card que não tem branch 2).
function hideSecondBranch() {
    const wrap = document.getElementById('detail-branch-2-wrapper');
    const toggle = document.getElementById('detail-branch-2-toggle-wrapper');
    if (wrap) wrap.style.display = 'none';
    if (toggle) toggle.style.display = '';
}

// Copia o link individual do card para a área de transferência.
function copyCardLink() {
    const input = document.getElementById('detail-card-link');
    if (!input || !input.value) return;
    const icon = document.getElementById('detail-card-link-icon');
    const done = () => {
        if (icon) {
            icon.classList.remove('bi-clipboard');
            icon.classList.add('bi-clipboard-check');
            setTimeout(() => { icon.classList.remove('bi-clipboard-check'); icon.classList.add('bi-clipboard'); }, 1500);
        }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(input.value).then(done).catch(() => { input.select(); document.execCommand('copy'); done(); });
    } else {
        input.select();
        document.execCommand('copy');
        done();
    }
}

// Abre automaticamente o card indicado na URL (?card=ID), permitindo que o
// link compartilhado abra direto o card em um modal.
document.addEventListener('DOMContentLoaded', function () {
    const cardId = new URLSearchParams(window.location.search).get('card');
    if (cardId && /^\d+$/.test(cardId)) {
        openCardModal(parseInt(cardId, 10));
    }
});

// Helpers JS da tag de categoria (espelham os helpers PHP / cores da tela da demanda).
function categoryLabelJs(cat) {
    const map = { suporte: 'Suporte', desenvolvimento: 'Desenvolvimento', design: 'Design', marketing: 'Marketing', outro: 'Outro' };
    const c = String(cat || '').toLowerCase().trim();
    return map[c] || (c ? c.charAt(0).toUpperCase() + c.slice(1) : '');
}
function categoryBadgeClassJs(cat) {
    switch (String(cat || '').toLowerCase().trim()) {
        case 'suporte': return 'bg-danger';
        case 'desenvolvimento': return 'bg-primary';
        case 'design': return 'text-white';
        case 'marketing': return 'bg-warning text-dark';
        default: return 'bg-secondary';
    }
}
function categoryBadgeStyleJs(cat) {
    return String(cat || '').toLowerCase().trim() === 'design' ? 'background-color:#6f42c1;' : '';
}
function categoryBadgeHtml(cat) {
    if (!cat) return '';
    return '<span class="badge ' + categoryBadgeClassJs(cat) + '" style="font-size:0.62rem;' + categoryBadgeStyleJs(cat) + '">' + esc(categoryLabelJs(cat)) + '</span>';
}

// Série do card aberto (planning/get → series), para o Excluir perguntar o escopo.
let currentCardSeries = null;

// Bloco "Recorrente" no card: ritmo, quantas feitas e a lista das ocorrências.
function seriesHtml(series, cardId, statusLabels) {
    if (!series || !Array.isArray(series.items) || !series.items.length) return '';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    const done = ['completed', 'denied', 'archived'];
    const fmt = (d) => d ? String(d).slice(0, 10).split('-').reverse().join('/') : 'sem data';
    const items = series.items.map((it, i) => {
        const isHere = Number(it.id) === Number(cardId);
        const isDone = done.includes(it.status);
        const isCurrent = Number(it.id) === Number(series.current_id);
        const icon = isDone ? 'bi-check-circle-fill text-success' : (isCurrent ? 'bi-arrow-right-circle-fill text-primary' : 'bi-circle text-muted');
        const st = isDone ? (statusLabels[it.status] || it.status) + (it.updated_at ? ' em ' + fmt(it.updated_at) : '')
                          : (isCurrent ? 'atual' : (it.status === 'open' ? 'prevista' : (statusLabels[it.status] || it.status)));
        return '<div class="pl-series-item' + (isHere ? ' is-here' : '') + (isDone ? ' is-done' : '') + '"' +
            (isHere ? '' : ' onclick="openSeriesOccurrence(' + Number(it.id) + ')" title="Abrir a ocorrência #' + Number(it.id) + '"') + '>' +
            '<i class="bi ' + icon + '"></i><span class="pl-s-date">' + esc(fmt(it.date)) + '</span>' +
            '<span class="text-muted">#' + Number(it.id) + (isHere ? ' (esta)' : '') + '</span>' +
            '<span class="pl-s-st">' + esc(st) + '</span></div>';
    }).join('');
    return '<div class="pl-series" id="detail-series">' +
        '<div class="pl-series-head"><i class="bi bi-arrow-repeat"></i> Recorrente · ' + esc(series.label) +
        '<span class="ms-auto fw-normal text-muted">' + Number(series.done) + ' de ' + Number(series.total) + ' feitas</span></div>' +
        '<div class="pl-series-list">' + items + '</div></div>';
}

function openSeriesOccurrence(id) {
    openCardModal(id);
}

function openCardModal(id) {
    currentCardId = id;
    fetch(BASE + 'planning/get/' + id).then(r => r.json()).then(data => {
        const c = data.card;
        const priorityLabelsMap = {low:'Baixa',medium:'Média',high:'Alta',urgent:'Urgente'};
        const statusLabelsMap = <?= json_encode(array_map(fn($i) => $i[0], $statusLabels)) ?>;
        const statusColorsMap = <?= json_encode(array_map(fn($i) => $i[1], $statusLabels)) ?>;

        // Header badges
        document.getElementById('detail-id-badge').textContent = '#' + c.id;
        document.getElementById('detail-title').textContent = c.title;
        const prBadge = document.getElementById('detail-priority-badge');
        prBadge.textContent = priorityLabelsMap[c.priority] || c.priority;
        prBadge.style.background = priorityColors[c.priority] || '#666';
        prBadge.style.color = '#fff';
        const stBadge = document.getElementById('detail-status-badge');
        stBadge.textContent = statusLabelsMap[c.status] || c.status;
        stBadge.style.background = statusColorsMap[c.status] || '#666';
        stBadge.style.color = '#fff';

        // Tag de categoria (vem do ticket vinculado, via JOIN em findById).
        const catBadge = document.getElementById('detail-category-badge');
        if (catBadge) {
            const cat = c.category || (data.ticket && data.ticket.category) || '';
            if (cat) {
                catBadge.textContent = categoryLabelJs(cat);
                catBadge.className = 'badge ' + categoryBadgeClassJs(cat);
                catBadge.style.cssText = categoryBadgeStyleJs(cat);
                catBadge.style.display = '';
            } else {
                catBadge.style.display = 'none';
                catBadge.textContent = '';
            }
        }

        // Propriedades (painel direito)
        document.getElementById('detail-title-input').value = c.title;
        document.getElementById('detail-assigned').value = c.assigned_to || '';
        document.getElementById('detail-technical').value = c.technical_responsible_id || '';
        document.getElementById('detail-analyst').value = c.analyst_id || '';
        document.getElementById('detail-company').value = c.company_id || '';
        document.getElementById('detail-priority').value = c.priority;
        document.getElementById('detail-status').value = c.status;
        document.getElementById('detail-due-date').value = c.due_date ? c.due_date.slice(0,16) : '';
        document.getElementById('detail-start-date').value = c.start_date ? c.start_date.slice(0,16) : '';
        document.getElementById('detail-end-date').value = c.end_date ? c.end_date.slice(0,16) : '';
        document.getElementById('detail-client-start-date').value = c.client_start_date ? c.client_start_date.slice(0,10) : '';
        document.getElementById('detail-client-end-date').value = c.client_end_date ? c.client_end_date.slice(0,10) : '';

        // Atividade predecessora (autocomplete): preenche o hidden com o id e o
        // campo de busca com o título do predecessor atual. O card em edição é
        // excluído dos resultados (não pode depender de si mesmo).
        const predId = document.getElementById('detail-predecessor');
        const predSearch = document.getElementById('detail-predecessor-search');
        if (predId && predSearch) {
            predId.value = c.predecessor_id ? String(c.predecessor_id) : '';
            predSearch.value = c.predecessor_id
                ? ('#' + c.predecessor_id + ' — ' + (c.predecessor_title || 'Card'))
                : '';
            // Guarda o id do próprio card para excluir da busca de predecessor.
            const root = predId.closest('[data-pred-root]');
            if (root) root.dataset.excludeId = String(c.id);
        }
        const predLag = document.getElementById('detail-predecessor-lag');
        if (predLag) predLag.value = (c.predecessor_lag_days != null ? c.predecessor_lag_days : 0);
        const predHint = document.getElementById('detail-predecessor-hint');
        if (predHint) predHint.style.display = c.predecessor_id ? '' : 'none';

        // Campos CX Hub
        document.getElementById('detail-cx-hub-number').value = c.cx_hub_number || '';
        document.getElementById('detail-cx-hub-name').value = c.cx_hub_name || '';
        document.getElementById('detail-branch-name').value = c.branch_name || '';
        document.getElementById('detail-branch-name-2').value = c.branch_name_2 || '';
        // Mostra a segunda branch já expandida se o card tiver valor; senão, colapsada.
        if (c.branch_name_2) { showSecondBranch(); } else { hideSecondBranch(); }
        document.getElementById('detail-pr-number').value = c.pr_number || '';

        // Link individual do card (para compartilhamento)
        const cardLink = BASE + 'planning?card=' + c.id;
        document.getElementById('detail-card-link').value = cardLink;
        document.getElementById('detail-card-link-open').href = cardLink;

        // Meta info
        let metaHtml = '<i class="bi bi-person-fill"></i> Criado por <strong>' + (c.created_by_name || 'Desconhecido') + '</strong>';
        metaHtml += '<br><i class="bi bi-calendar3"></i> ' + new Date(c.created_at).toLocaleString('pt-BR');
        if (c.ticket_id) {
            metaHtml += '<br><i class="bi bi-link-45deg"></i> Vinculado à demanda <a href="'+BASE+'tickets/show/'+c.ticket_id+'" target="_blank" class="text-decoration-none fw-medium" style="color:var(--primary);">#'+c.ticket_id+' <i class="bi bi-box-arrow-up-right" style="font-size:0.65rem;"></i></a>';
        }
        // Série recorrente: todas as ocorrências, com data e status.
        currentCardSeries = data.series || null;
        metaHtml += seriesHtml(data.series, c.id, statusLabelsMap);
        document.getElementById('detail-meta').innerHTML = metaHtml;

        // Attachments do card (aba Anexos)
        renderAttachments(data.attachments);
        document.getElementById('tab-anexos-badge').textContent = data.attachments.length;

        // Comments do card (aba Comentários)
        renderComments(data.comments);
        document.getElementById('tab-comentarios-badge').textContent = data.comments.length;

        // Histórico de alterações (aba Histórico)
        renderHistory(data.history);
        const histBadge = document.getElementById('tab-historico-badge');
        if (histBadge) histBadge.textContent = (data.history || []).length;

        // Demanda vinculada (aba Demanda)
        renderTicketData(data);

        // Tasks internas (aba Tasks)
        renderTasks(data.tasks || []);

        // Guardar description para setar após o Quill estar pronto
        window._pendingDescription = c.description || '';

        // Reset para aba de descrição
        const firstTab = document.getElementById('tab-descricao');
        if (firstTab) {
            const tabInstance = bootstrap.Tab.getOrCreateInstance(firstTab);
            tabInstance.show();
        }

        // Botões de Status/Prioridade do celular refletem o card aberto.
        document.querySelectorAll('#cardDetailModal .pm-seg[data-target]').forEach(syncSegFromSelect);

        // Volta a rolagem ao topo (o corpo/colunas guardam a posição do card anterior).
        document.querySelectorAll('#cardDetailModal .card-detail-body, #cardDetailModal .card-detail-main, #cardDetailModal .card-detail-side')
            .forEach(el => { el.scrollTop = 0; });

        const modal = new bootstrap.Modal(document.getElementById('cardDetailModal'));
        modal.show();
    });
}

// === RENDERIZAR DADOS DA DEMANDA VINCULADA ===
function renderTicketData(data) {
    const noTicketMsg = document.getElementById('no-ticket-msg');
    const ticketSection = document.getElementById('ticket-data-section');
    const demandaBadge = document.getElementById('tab-demanda-badge');

    // Guarda a demanda vinculada (ou null) para a aba Escopo/Previsão/Suporte.
    currentTicket = data.ticket || null;
    // Preenche (ou limpa) a aba Escopo com os dados da demanda.
    fillScopeTab();

    if (!data.ticket) {
        noTicketMsg.style.display = '';
        ticketSection.style.display = 'none';
        demandaBadge.style.display = 'none';
        return;
    }

    noTicketMsg.style.display = 'none';
    ticketSection.style.display = '';
    demandaBadge.style.display = '';
    demandaBadge.textContent = '#' + data.ticket.id;

    // Info do ticket
    document.getElementById('ticket-link').href = BASE + 'tickets/show/' + data.ticket.id;
    document.getElementById('ticket-link').textContent = '#' + data.ticket.id;
    document.getElementById('ticket-title-text').textContent = data.ticket.title || '';
    document.getElementById('ticket-client-name').textContent = data.ticket.client_name || 'N/A';
    document.getElementById('ticket-created-at').textContent = data.ticket.created_at ? new Date(data.ticket.created_at).toLocaleString('pt-BR') : '';

    const statusBadge = document.getElementById('ticket-status-badge');
    const sLabels = {open:'Aberto',in_progress:'Em andamento',waiting_client:'Aguardando',completed:'Concluído',denied:'Negado'};
    statusBadge.textContent = sLabels[data.ticket.status] || data.ticket.status;

    // Anexos da demanda
    const attachGrid = document.getElementById('ticket-attachments-grid');
    const noAttachMsg = document.getElementById('no-ticket-attachments');
    const ticketAttachments = data.ticket_attachments || [];

    if (!ticketAttachments.length) {
        attachGrid.innerHTML = '';
        noAttachMsg.style.display = '';
    } else {
        noAttachMsg.style.display = 'none';
        attachGrid.innerHTML = ticketAttachments.map(a => {
            const isImage = /\.(jpg|jpeg|png|gif|webp|svg)$/i.test(a.file_name) || (a.file_type && a.file_type.startsWith('image/'));
            const isVideo = /\.(mp4|webm|ogg|mov|avi)$/i.test(a.file_name) || (a.file_type && a.file_type.startsWith('video/'));

            if (isImage) {
                return `<div class="col-6 col-md-4">
                    <div class="border rounded overflow-hidden">
                        <img src="${BASE}${a.file_path}" class="ticket-attachment-thumb" onclick="window.open('${BASE}${a.file_path}','_blank')" alt="${a.file_name}" loading="lazy">
                        <div class="px-2 py-1 bg-light">
                            <small class="text-truncate d-block" style="font-size:0.7rem;" title="${a.file_name}">${a.file_name}</small>
                            <small class="text-muted" style="font-size:0.6rem;">${a.user_name || ''}</small>
                        </div>
                    </div>
                </div>`;
            } else if (isVideo) {
                return `<div class="col-6 col-md-4">
                    <div class="border rounded overflow-hidden">
                        <video class="ticket-attachment-video" controls preload="metadata">
                            <source src="${BASE}${a.file_path}" type="${a.file_type || 'video/mp4'}">
                            Seu navegador não suporta vídeo.
                        </video>
                        <div class="px-2 py-1 bg-light">
                            <small class="text-truncate d-block" style="font-size:0.7rem;" title="${a.file_name}">${a.file_name}</small>
                            <small class="text-muted" style="font-size:0.6rem;">${a.user_name || ''}</small>
                        </div>
                    </div>
                </div>`;
            } else {
                return `<div class="col-6 col-md-4">
                    <div class="border rounded p-2 text-center">
                        <i class="bi bi-file-earmark fs-4 text-muted"></i>
                        <a href="${BASE}${a.file_path}" target="_blank" class="d-block text-truncate small text-decoration-none" title="${a.file_name}">${a.file_name}</a>
                        <small class="text-muted" style="font-size:0.6rem;">${a.user_name || ''}</small>
                    </div>
                </div>`;
            }
        }).join('');
    }

    // Mensagens da demanda
    const msgList = document.getElementById('ticket-messages-list');
    const noMsgEl = document.getElementById('no-ticket-messages');
    const ticketMessages = data.ticket_messages || [];

    if (!ticketMessages.length) {
        msgList.innerHTML = '';
        noMsgEl.style.display = '';
    } else {
        noMsgEl.style.display = 'none';
        msgList.innerHTML = ticketMessages.map(m => {
            const isClient = m.user_role === 'client' || m.user_role === 'sub_client';
            const bubbleClass = isClient ? 'ticket-msg-client' : 'ticket-msg-attendant';
            const align = isClient ? 'align-items-start' : 'align-items-end';
            return `<div class="d-flex flex-column ${align} mb-2">
                <div class="ticket-msg-bubble ${bubbleClass}">
                    <div style="font-size:0.7rem;color:#555;margin-bottom:2px;"><strong>${m.user_name}</strong> &middot; ${new Date(m.created_at).toLocaleString('pt-BR')}</div>
                    <div>${m.message}</div>
                </div>
            </div>`;
        }).join('');
        msgList.scrollTop = msgList.scrollHeight;
    }

    // Notas internas
    const notesList = document.getElementById('ticket-internal-notes-list');
    const noNotesEl = document.getElementById('no-ticket-notes');
    const internalNotes = data.ticket_internal_notes || [];

    if (!internalNotes.length) {
        notesList.innerHTML = '';
        noNotesEl.style.display = '';
    } else {
        noNotesEl.style.display = 'none';
        notesList.innerHTML = internalNotes.map(n => {
            const escapeHtml = (str) => (str||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            const noteText = escapeHtml(n.note).replace(/\n/g, '<br>');
            return `
            <div class="internal-note-card">
                <div class="note-meta"><i class="bi bi-person-fill"></i> <strong>${escapeHtml(n.user_name) || 'Sistema'}</strong> &middot; ${new Date(n.created_at).toLocaleString('pt-BR')}</div>
                <div class="note-text">${noteText}</div>
            </div>
        `}).join('');
    }
}

// Celular: botões de Status/Prioridade (.pm-seg) espelham os selects do painel
// (o saveCard lê só os selects). Clicar no botão muda o select; abrir o card
// (ou mudar o select) atualiza o botão marcado.
function syncSegFromSelect(seg) {
    const sel = document.getElementById(seg.dataset.target);
    if (!sel) return;
    seg.querySelectorAll('button[data-v]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.v === sel.value)));
}
document.querySelectorAll('.pm-seg[data-target]').forEach(seg => {
    const sel = document.getElementById(seg.dataset.target);
    if (!sel) return;
    seg.addEventListener('click', e => {
        const b = e.target.closest('button[data-v]');
        if (!b) return;
        sel.value = b.dataset.v;
        sel.dispatchEvent(new Event('change', { bubbles: true }));
    });
    sel.addEventListener('change', () => syncSegFromSelect(seg));
});

function saveCard() {
    const description = quill ? quill.root.innerHTML : '';

    // Verificar se ainda existem imagens base64 grandes (proteção extra)
    const base64Pattern = /src="data:image\/[^;]+;base64,[^"]{50000,}"/;
    if (base64Pattern.test(description)) {
        if (!confirm('A descrição contém imagens coladas muito grandes que podem causar perda de dados. Deseja tentar salvar assim mesmo?\n\nRecomendação: remova as imagens e cole novamente (elas serão enviadas para o servidor automaticamente).')) {
            return;
        }
    }

    const formData = new FormData();
    formData.append('title', document.getElementById('detail-title-input').value);
    formData.append('assigned_to', document.getElementById('detail-assigned').value);
    formData.append('technical_responsible_id', document.getElementById('detail-technical').value);
    formData.append('analyst_id', document.getElementById('detail-analyst').value);
    formData.append('company_id', document.getElementById('detail-company').value);
    formData.append('priority', document.getElementById('detail-priority').value);
    formData.append('status', document.getElementById('detail-status').value);
    formData.append('due_date', document.getElementById('detail-due-date').value);
    formData.append('start_date', document.getElementById('detail-start-date').value);
    formData.append('end_date', document.getElementById('detail-end-date').value);
    formData.append('client_start_date', document.getElementById('detail-client-start-date').value);
    formData.append('client_end_date', document.getElementById('detail-client-end-date').value);
    // Atividade predecessora
    formData.append('predecessor_id', document.getElementById('detail-predecessor').value);
    formData.append('predecessor_lag_days', document.getElementById('detail-predecessor-lag').value || '0');
    // Campos CX Hub
    formData.append('cx_hub_number', document.getElementById('detail-cx-hub-number').value);
    formData.append('cx_hub_name', document.getElementById('detail-cx-hub-name').value);
    formData.append('branch_name', document.getElementById('detail-branch-name').value);
    formData.append('branch_name_2', document.getElementById('detail-branch-name-2').value);
    formData.append('pr_number', document.getElementById('detail-pr-number').value);

    // Enviar descrição como arquivo Blob para contornar limite do ModSecurity
    // (SecRequestBodyNoFilesLimit não se aplica a file parts)
    const descBlob = new Blob([description], { type: 'text/html' });
    formData.append('description_file', descBlob, 'description.html');

    fetch(BASE + 'planning/update/' + currentCardId, { method: 'POST', body: formData, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(async r => {
            // Em erro (ex.: 400 por dependência circular) o backend devolve JSON
            // com a mensagem — mostramos ao usuário em vez de um alerta genérico.
            if (!r.ok) {
                const errData = await r.json().catch(() => ({}));
                throw new Error(errData.error || ('HTTP ' + r.status));
            }
            return r.json();
        })
        .then(data => {
            if (data.success) {
                // Fecha o modal de detalhe (se estiver aberto).
                const modalEl = document.getElementById('cardDetailModal');
                if (modalEl) {
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                }

                // Se o usuário está na visão de CALENDÁRIO, permanece nela: apenas
                // recarrega os eventos do calendário em vez de dar reload (que
                // voltaria para o Kanban, a view padrão). Assim o usuário continua
                // exatamente onde estava.
                const calView = document.getElementById('calendar-view');
                const isCalendar = calView && calView.style.display !== 'none';
                if (isCalendar) {
                    loadCalendar();
                    if (typeof showToast === 'function') showToast('Card salvo com sucesso!');
                    return;
                }

                // Celular: a lista do Planejamento mobile reflete o card salvo
                // (e os dependentes reagendados) sem recarregar a página.
                if (window.PM && PM.isActive()) {
                    // Série finalizada: recarrega para a próxima ocorrência entrar na lista.
                    if (data.series_done) { location.reload(); return; }
                    PM.onCardSaved(data.card, data.affected_cards || []);
                    return;
                }

                // Visão Kanban: reflete a mudança apenas no card afetado no board,
                // sem recarregar a página. Se o card não está no DOM (filtro/escondido
                // ou paginado), cai no reload como garantia.
                const reflected = data.card ? updateCardOnBoard(data.card) : false;
                if (!reflected) {
                    location.reload();
                    return;
                }
                // Card de série finalizado: entra a próxima ocorrência no lugar.
                if (data.series_done && data.card) advanceSeriesOnBoard(data.card.id, data.next_card);
                // Cascata da atividade predecessora: o backend pode ter reagendado
                // cards dependentes. Reflete cada um no board; se algum não estiver
                // visível, recarrega para garantir consistência.
                if (Array.isArray(data.affected_cards) && data.affected_cards.length) {
                    let allReflected = true;
                    data.affected_cards.forEach(ac => {
                        if (!updateCardOnBoard(ac)) allReflected = false;
                    });
                    if (!allReflected) { location.reload(); return; }
                    if (typeof showToast === 'function') showToast(data.affected_cards.length + ' card(s) dependente(s) reagendado(s).');
                }
                if (typeof showToast === 'function') showToast('Card salvo com sucesso!');
            } else {
                alert('Erro ao salvar: ' + (data.error || 'Erro desconhecido'));
            }
        }).catch(err => {
            // Mostra a mensagem específica do backend (ex.: dependência circular)
            // quando houver; senão, cai no aviso genérico de requisição.
            const msg = (err && err.message && !/^HTTP \d+$/.test(err.message))
                ? err.message
                : 'Erro na requisição. Verifique se o conteúdo não é muito grande.';
            alert(msg);
            console.error(err);
        });
}

async function deleteCard() {
    // Card de série: pergunta se é só este, este e os próximos, ou a série inteira.
    let scope = 'this';
    if (currentCardSeries && currentCardSeries.total > 1 && window.askRecurrenceScope) {
        scope = await window.askRecurrenceScope({ noun: 'card' });
        if (!scope) return;
    } else if (!confirm('Tem certeza que deseja excluir este card?')) {
        return;
    }
    const formData = new FormData();
    formData.append('scope', scope);
    fetch(BASE + 'planning/delete/' + currentCardId, { method: 'POST', body: formData, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.success) location.reload();
            else alert(data.error || 'Erro ao excluir.');
        });
}

function deleteCardPermanent() {
    if (!confirm('ATENÇÃO: isto irá excluir PERMANENTEMENTE este card e a demanda vinculada (mensagens, anexos e notas). Esta ação não pode ser desfeita.\n\nDeseja continuar?')) return;
    const formData = new FormData();
    fetch(BASE + 'planning/deletePermanent/' + currentCardId, { method: 'POST', body: formData, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.success) location.reload();
            else alert(data.error || 'Erro ao excluir permanentemente.');
        });
}

function prDone() {
    const prNumber = document.getElementById('detail-pr-number').value.trim();
    if (!prNumber) {
        alert('Informe o número do PR antes de marcar como feito.');
        document.getElementById('detail-pr-number').focus();
        return;
    }
    if (!confirm('Confirmar PR #' + prNumber + ' como feito?\n\nO card será movido para "Em Revisão Interna" e o analista será notificado.')) return;

    const formData = new FormData();
    formData.append('pr_number', prNumber);
    formData.append('cx_hub_number', document.getElementById('detail-cx-hub-number').value);
    formData.append('cx_hub_name', document.getElementById('detail-cx-hub-name').value);
    formData.append('branch_name', document.getElementById('detail-branch-name').value);
    formData.append('branch_name_2', document.getElementById('detail-branch-name-2').value);

    fetch(BASE + 'planning/prDone/' + currentCardId, {
        method: 'POST',
        body: formData,
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    }).then(r => r.json()).then(data => {
        if (data.success) {
            alert('PR registrado! Card movido para Revisão Interna. Analista notificado.');
            location.reload();
        } else {
            alert(data.error || 'Erro ao registrar PR.');
        }
    }).catch(err => {
        alert('Erro na requisição.');
        console.error(err);
    });
}

// === TASKS ===
function renderTasks(tasks) {
    const container = document.getElementById('tasks-list');
    const badge = document.getElementById('tab-tasks-badge');
    const progressContainer = document.getElementById('tasks-progress-container');

    if (!tasks || !tasks.length) {
        container.innerHTML = '<p class="text-muted small text-center py-3"><i class="bi bi-check2-square"></i> Nenhuma task criada ainda.</p>';
        badge.textContent = '0';
        progressContainer.style.display = 'none';
        return;
    }

    const total = tasks.length;
    const completed = tasks.filter(t => t.is_completed == 1).length;
    badge.textContent = completed + '/' + total;
    progressContainer.style.display = '';
    document.getElementById('tasks-progress-text').textContent = completed + '/' + total + ' concluídas';
    document.getElementById('tasks-progress-bar').style.width = (total > 0 ? (completed / total * 100) : 0) + '%';

    container.innerHTML = tasks.map(task => {
        const isCompleted = task.is_completed == 1;
        const images = task.images || [];
        return `
            <div class="task-item ${isCompleted ? 'task-completed' : ''}" data-task-id="${task.id}">
                <div class="d-flex align-items-start gap-2">
                    <input type="checkbox" class="task-checkbox mt-1" ${isCompleted ? 'checked' : ''} onchange="toggleTaskComplete(${task.id})">
                    <div class="flex-grow-1">
                        <p class="task-title">${escapeHtml(task.title)}</p>
                        ${task.description ? '<div class="task-description">' + escapeHtml(task.description) + '</div>' : ''}
                        ${images.length ? renderTaskImages(images) : ''}
                        <div class="task-meta">
                            <i class="bi bi-person"></i> ${task.created_by_name || 'Sistema'}
                            &middot; ${new Date(task.created_at).toLocaleString('pt-BR')}
                            ${isCompleted ? ' &middot; <span class="text-success"><i class="bi bi-check-circle-fill"></i> ' + (task.completed_by_name || '') + '</span>' : ''}
                        </div>
                        <!-- Upload de imagens na task -->
                        <div class="mt-2">
                            <div class="d-flex gap-2 align-items-center">
                                <input type="file" class="form-control form-control-sm task-image-input" data-task-id="${task.id}" accept="image/*" multiple style="max-width:200px;font-size:0.72rem;">
                                <button class="btn btn-outline-secondary btn-sm" onclick="uploadTaskImages(${task.id})" style="font-size:0.7rem;padding:2px 8px;">
                                    <i class="bi bi-image"></i> Enviar
                                </button>
                            </div>
                        </div>
                    </div>
                    <button class="btn btn-sm btn-outline-danger p-0 px-1 flex-shrink-0" onclick="deleteTask(${task.id})" title="Excluir task">
                        <i class="bi bi-trash" style="font-size:0.75rem;"></i>
                    </button>
                </div>
            </div>
        `;
    }).join('');
}

function renderTaskImages(images) {
    return `<div class="task-images-grid">${images.map(img => `
        <div class="position-relative d-inline-block">
            <img src="${BASE}${img.file_path}" class="task-image-thumb" onclick="window.open('${BASE}${img.file_path}','_blank')" alt="${img.file_name}" title="${img.file_name}" loading="lazy">
            <button class="btn btn-danger position-absolute top-0 end-0 p-0" style="width:16px;height:16px;font-size:0.55rem;line-height:1;border-radius:50%;" onclick="event.stopPropagation();deleteTaskImage(${img.id})" title="Remover">
                <i class="bi bi-x"></i>
            </button>
        </div>
    `).join('')}</div>`;
}

function createTask() {
    const titleInput = document.getElementById('new-task-title');
    const descInput = document.getElementById('new-task-description');
    const title = titleInput.value.trim();
    if (!title) { titleInput.focus(); return; }

    const formData = new FormData();
    formData.append('title', title);
    formData.append('description', descInput.value.trim());

    fetch(BASE + 'planning/createTask/' + currentCardId, {
        method: 'POST',
        body: formData,
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    }).then(r => r.json()).then(data => {
        if (data.success) {
            titleInput.value = '';
            descInput.value = '';
            // Recarregar tasks
            reloadTasks();
        } else {
            alert(data.error || 'Erro ao criar task');
        }
    });
}

function toggleTaskComplete(taskId) {
    fetch(BASE + 'planning/toggleTask/' + taskId, {
        method: 'POST',
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    }).then(r => r.json()).then(data => {
        if (data.success) {
            reloadTasks();
        }
    });
}

function deleteTask(taskId) {
    if (!confirm('Excluir esta task?')) return;
    fetch(BASE + 'planning/deleteTask/' + taskId, {
        method: 'POST',
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    }).then(r => r.json()).then(data => {
        if (data.success) {
            reloadTasks();
        }
    });
}

function uploadTaskImages(taskId) {
    const input = document.querySelector(`.task-image-input[data-task-id="${taskId}"]`);
    if (!input || !input.files.length) return;

    const files = input.files;
    let uploads = [];
    for (let i = 0; i < files.length; i++) {
        const formData = new FormData();
        formData.append('image', files[i]);
        uploads.push(
            fetch(BASE + 'planning/uploadTaskImage/' + taskId, {
                method: 'POST',
                body: formData,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            }).then(r => r.json())
        );
    }

    Promise.all(uploads).then(results => {
        const errors = results.filter(r => !r.success);
        if (errors.length) {
            alert('Alguns uploads falharam: ' + errors.map(e => e.error).join(', '));
        }
        reloadTasks();
    });
}

function deleteTaskImage(imageId) {
    if (!confirm('Remover esta imagem?')) return;
    fetch(BASE + 'planning/deleteTaskImage/' + imageId, {
        method: 'POST',
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    }).then(r => r.json()).then(data => {
        if (data.success) {
            reloadTasks();
        }
    });
}

function reloadTasks() {
    fetch(BASE + 'planning/tasks/' + currentCardId)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                renderTasks(data.tasks);
            }
        });
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// === COMMENTS ===
function renderComments(comments) {
    const container = document.getElementById('detail-comments');
    if (!comments.length) { container.innerHTML = '<p class="text-muted small">Nenhum comentário.</p>'; return; }
    const escapeHtml = (str) => (str||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    container.innerHTML = comments.map(c => `
        <div class="d-flex gap-2 mb-2">
            <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center flex-shrink-0" style="width:28px;height:28px;">
                <i class="bi bi-person text-white" style="font-size:0.7rem;"></i>
            </div>
            <div class="flex-grow-1">
                <div class="small"><strong>${escapeHtml(c.user_name)}</strong> <span class="text-muted" style="font-size:0.7rem;">${new Date(c.created_at).toLocaleString('pt-BR')}</span></div>
                <div class="small">${escapeHtml(c.message).replace(/\n/g, '<br>')}</div>
            </div>
        </div>
    `).join('');
    container.scrollTop = container.scrollHeight;
}

// Renderiza a aba Histórico: lista de alterações (campo: antes → depois), com
// quem alterou, quando, e se foi edição manual ou recálculo automático.
function renderHistory(history) {
    const container = document.getElementById('detail-history');
    if (!container) return;
    history = history || [];
    if (!history.length) {
        container.innerHTML = '<p class="text-muted small">Nenhuma alteração registrada ainda. As mudanças de agora em diante aparecerão aqui.</p>';
        return;
    }
    const esc = (str) => (str == null ? '' : String(str)).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    container.innerHTML = history.map(h => {
        const when = h.created_at ? new Date(h.created_at.replace(' ', 'T')).toLocaleString('pt-BR') : '';
        const who = h.user_name ? esc(h.user_name) : 'Sistema';
        const auto = (h.source === 'cascade');
        const tag = auto
            ? '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.6rem;">automático</span>'
            : (h.source === 'claude'
                ? '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:0.6rem;">via Claude</span>'
                : '');
        return '<div class="d-flex gap-2 mb-2 pb-2 border-bottom">' +
            '<div class="flex-shrink-0 text-muted"><i class="bi ' + (auto ? 'bi-arrow-repeat' : 'bi-pencil-square') + '"></i></div>' +
            '<div class="flex-grow-1 min-w-0">' +
                '<div class="small"><strong>' + esc(h.field) + '</strong> ' + tag + '</div>' +
                '<div class="small">' +
                    '<span class="text-muted text-decoration-line-through">' + esc(h.old_value || 'Não definido') + '</span>' +
                    ' <i class="bi bi-arrow-right"></i> ' +
                    '<span class="fw-medium">' + esc(h.new_value || 'Não definido') + '</span>' +
                '</div>' +
                '<div class="text-muted" style="font-size:0.7rem;">' + who + ' · ' + when + '</div>' +
            '</div>' +
        '</div>';
    }).join('');
}

// ====== ABA ESCOPO: escopo técnico / previsão / suporte (equipe) ======
// Preenche a aba Escopo a partir da demanda vinculada ao card. Chamada ao abrir
// o card (dentro de renderTicketData). Sem demanda vinculada, mostra o aviso.
function fillScopeTab() {
    const noMsg = document.getElementById('scope-no-ticket-msg');
    const fields = document.getElementById('scope-fields-section');
    if (!noMsg || !fields) return;

    if (!currentTicket || !currentTicket.id) {
        noMsg.style.display = '';
        fields.style.display = 'none';
        return;
    }
    noMsg.style.display = 'none';
    fields.style.display = '';

    const t = currentTicket;
    document.getElementById('scope-ticket-ref').textContent = '#' + t.id + (t.title ? ' — ' + t.title : '');

    // Escopo
    document.getElementById('scope-incluido').value = t.escopo_incluido || '';
    document.getElementById('scope-excluido').value = t.escopo_excluido || '';
    document.getElementById('scope-execucao').value = t.escopo_execucao || '';
    document.getElementById('scope-estimativa').value = (t.estimativa_dias != null ? t.estimativa_dias : '');

    // Previsão (campo date espera YYYY-MM-DD)
    document.getElementById('scope-previsao').value = t.previsao_publicacao ? String(t.previsao_publicacao).slice(0, 10) : '';
}

// Helper: POST via fetch para as rotas tickets/* que agora respondem JSON em AJAX.
function scopePost(url, formData) {
    return fetch(BASE + url, {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(r => r.json().catch(() => ({ error: 'Resposta inválida do servidor.' })).then(data => ({ ok: r.ok, data })));
}

function saveScopeAjax(sendToClient) {
    if (!currentTicket || !currentTicket.id) return;
    const fd = new FormData();
    fd.append('escopo_incluido', document.getElementById('scope-incluido').value);
    fd.append('escopo_excluido', document.getElementById('scope-excluido').value);
    fd.append('escopo_execucao', document.getElementById('scope-execucao').value);
    fd.append('estimativa_dias', document.getElementById('scope-estimativa').value);
    if (sendToClient) fd.append('send_to_client', '1');

    scopePost('tickets/saveScope/' + currentTicket.id, fd).then(res => {
        if (res.ok && res.data.success) {
            alert(sendToClient ? 'Escopo enviado ao cliente para aprovação.' : 'Escopo salvo.');
            location.reload();
        } else {
            alert('Erro: ' + (res.data.error || 'Não foi possível salvar o escopo.'));
        }
    }).catch(() => alert('Erro na requisição.'));
}

function savePrevisaoAjax() {
    if (!currentTicket || !currentTicket.id) return;
    const fd = new FormData();
    fd.append('previsao_publicacao', document.getElementById('scope-previsao').value);
    scopePost('tickets/savePrevisao/' + currentTicket.id, fd).then(res => {
        if (res.ok && res.data.success) {
            alert('Previsão de publicação atualizada.');
            location.reload();
        } else {
            alert('Erro: ' + (res.data.error || 'Não foi possível salvar a previsão.'));
        }
    }).catch(() => alert('Erro na requisição.'));
}

function addComment() {
    const input = document.getElementById('comment-input');
    const msg = input.value.trim();
    if (!msg) return;
    const formData = new FormData();
    formData.append('message', msg);
    fetch(BASE + 'planning/comment/' + currentCardId, { method: 'POST', body: formData, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.success) {
                input.value = '';
                const container = document.getElementById('detail-comments');
                if (container.querySelector('.text-muted')) container.innerHTML = '';
                const escapeHtml = (str) => (str||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
                const msgHtml = escapeHtml(data.comment.message).replace(/\n/g, '<br>');
                container.innerHTML += `
                    <div class="d-flex gap-2 mb-2">
                        <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center flex-shrink-0" style="width:28px;height:28px;">
                            <i class="bi bi-person text-white" style="font-size:0.7rem;"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="small"><strong>${escapeHtml(data.comment.user_name)}</strong> <span class="text-muted" style="font-size:0.7rem;">agora</span></div>
                            <div class="small">${msgHtml}</div>
                        </div>
                    </div>`;
                container.scrollTop = container.scrollHeight;
            }
        });
}

// === ATTACHMENTS ===
function renderAttachments(attachments) {
    const container = document.getElementById('detail-attachments');
    if (!attachments.length) { container.innerHTML = '<p class="text-muted small">Nenhum anexo.</p>'; return; }
    container.innerHTML = attachments.map(a => `
        <div class="d-flex justify-content-between align-items-center p-2 border rounded mb-1" style="font-size:0.8rem;">
            <a href="${BASE}${a.file_path}" target="_blank" class="text-decoration-none text-truncate">${a.file_name}</a>
            <button class="btn btn-sm btn-outline-danger p-0 px-1" onclick="deleteAttachment(${a.id})"><i class="bi bi-x"></i></button>
        </div>
    `).join('');
}

function uploadCardFile() {
    const input = document.getElementById('detail-file-input');
    if (!input.files[0]) return;
    const formData = new FormData();
    formData.append('file', input.files[0]);
    fetch(BASE + 'planning/upload/' + currentCardId, { method: 'POST', body: formData })
        .then(r => r.json()).then(data => {
            if (data.success) { input.value = ''; openCardModal(currentCardId); }
            else alert(data.error || 'Erro no upload');
        });
}

function deleteAttachment(attId) {
    if (!confirm('Remover anexo?')) return;
    fetch(BASE + 'planning/deleteAttachment/' + attId, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => { if (data.success) openCardModal(currentCardId); });
}

// === CALENDAR ===
document.getElementById('cal-prev').addEventListener('click', () => { navCalendar(-1); });
document.getElementById('cal-next').addEventListener('click', () => { navCalendar(1); });
document.getElementById('cal-today').addEventListener('click', () => { calDate = new Date(); tgScrollPending = true; loadCalendar(); });
document.querySelectorAll('#cal-mode-toggle button').forEach(btn => {
    btn.addEventListener('click', function() {
        setCalMode(this.dataset.mode);
    });
});

// Troca Mês/Semana/Dia (marca o botão e recarrega).
function setCalMode(mode) {
    calMode = ['month', 'week', 'day'].indexOf(mode) !== -1 ? mode : 'month';
    document.querySelectorAll('#cal-mode-toggle button').forEach(b => b.classList.toggle('active', b.dataset.mode === calMode));
    tgScrollPending = true;
    loadCalendar();
}

// Abre a visão Dia numa data 'YYYY-MM-DD' (clique no número do dia ou no cabeçalho da semana).
function goToDay(ymd) {
    const p = String(ymd).split('-').map(Number);
    if (p.length !== 3 || p.some(isNaN)) return;
    calDate = new Date(p[0], p[1] - 1, p[2]);
    setCalMode('day');
}

// Mostrar/ocultar os eventos do Google (preferência guardada neste navegador).
(function () {
    const t = document.getElementById('google-toggle');
    if (!t) return;
    try { if (localStorage.getItem('planningGoogle') === '0') t.checked = false; } catch (e) {}
    t.addEventListener('change', function () {
        try { localStorage.setItem('planningGoogle', t.checked ? '1' : '0'); } catch (e) {}
        loadCalendar();
    });
})();

function navCalendar(dir) {
    if (calMode === 'month') {
        // Mantém o dia (ou o último dia do mês destino): evita pular um mês a partir do dia 31.
        const y = calDate.getFullYear(), m = calDate.getMonth() + dir;
        const last = new Date(y, m + 1, 0).getDate();
        calDate = new Date(y, m, Math.min(calDate.getDate(), last));
    }
    else if (calMode === 'week') calDate.setDate(calDate.getDate() + (7 * dir));
    else calDate.setDate(calDate.getDate() + dir);
    loadCalendar();
}

// Retorna o período de recesso que cobre a data 'YYYY-MM-DD', ou null.
// Comparação por string de data (as faixas vêm como DATE do servidor).
function recessForYmd(ymd) {
    for (const r of recessPeriods) {
        const s = (r.start_date || '').slice(0, 10);
        const e = (r.end_date || '').slice(0, 10);
        if (s && e && ymd >= s && ymd <= e) return r;
    }
    return null;
}

function loadCalendar() {
    let start, end;
    if (calMode === 'month') {
        start = new Date(calDate.getFullYear(), calDate.getMonth(), 1);
        end = new Date(calDate.getFullYear(), calDate.getMonth() + 1, 0, 23, 59, 59);
    } else if (calMode === 'week') {
        const d = new Date(calDate); d.setDate(d.getDate() - d.getDay());
        start = new Date(d); end = new Date(d); end.setDate(end.getDate() + 6); end.setHours(23,59,59);
    } else {
        start = new Date(calDate); start.setHours(0,0,0);
        end = new Date(calDate); end.setHours(23,59,59);
    }
    // Usa os filtros EFETIVOS (mesmo recorte do Kanban), não só a query string.
    const params = calendarFilterParams();
    params.set('start', fmt(start)); params.set('end', fmt(end));
    fetch(BASE + 'planning/calendar?' + params.toString())
        .then(r => r.json()).then(resp => {
            // A resposta agora é { events, undated_count }. Mantém retrocompat
            // caso venha um array puro (versões antigas).
            const events = Array.isArray(resp) ? resp : (resp.events || []);
            const undatedCount = Array.isArray(resp) ? 0 : (resp.undated_count || 0);
            calendarEvents = events;
            calendarMeetings = Array.isArray(resp) ? [] : (resp.meetings || []);
            calendarUnavail = Array.isArray(resp) ? [] : (resp.unavailabilities || []);
            const gToggle = document.getElementById('google-toggle');
            googleEvents = (!Array.isArray(resp) && (!gToggle || gToggle.checked)) ? (resp.google_events || []) : [];
            const gErr = document.getElementById('cal-google-error');
            if (gErr) {
                const msg = Array.isArray(resp) ? '' : (resp.google_error || '');
                gErr.textContent = msg ? ('Google Agenda: ' + msg) : '';
                gErr.style.display = msg ? '' : 'none';
            }
            recessPeriods = Array.isArray(resp) ? [] : (resp.recess || []);
            updateUndatedBanner(undatedCount);
            renderCalendar(start, end);
        });
}

// Mostra/oculta o aviso de demandas sem data acima do calendário.
function updateUndatedBanner(count) {
    const banner = document.getElementById('cal-undated-banner');
    if (!banner) return;
    if (count > 0) {
        document.getElementById('cal-undated-count').textContent = count;
        document.getElementById('cal-undated-text').textContent =
            count === 1 ? 'demanda sem data definida' : 'demandas sem data definida';
        banner.style.display = '';
    } else {
        banner.style.display = 'none';
    }
}

// Abre o modal de revisão e carrega a lista de demandas sem data (mesmo
// escopo/filtros do calendário atual, via query string da página).
function openUndatedModal() {
    const modal = new bootstrap.Modal(document.getElementById('undatedModal'));
    const list = document.getElementById('undated-list');
    list.innerHTML = '<div class="text-center py-4 text-muted small"><span class="spinner-border spinner-border-sm"></span> Carregando...</div>';
    modal.show();

    const params = calendarFilterParams();
    fetch(BASE + 'planning/calendarUndated?' + params.toString())
        .then(r => r.json())
        .then(data => {
            const cards = (data && data.cards) ? data.cards : [];
            if (!cards.length) {
                list.innerHTML = '<div class="text-center py-4 text-muted small"><i class="bi bi-check2-circle text-success"></i> Nenhuma demanda sem data. Tudo agendado!</div>';
                return;
            }
            const prLabels = {low:'Baixa',medium:'Média',high:'Alta',urgent:'Urgente'};
            list.innerHTML = cards.map(c => {
                const pr = prLabels[c.priority] || c.priority || '';
                const company = c.company_name ? '<span class="text-muted"><i class="bi bi-building"></i> ' + escHtml(c.company_name) + '</span>' : '';
                const who = c.assigned_name ? '<span class="text-muted"><i class="bi bi-person"></i> ' + escHtml(c.assigned_name) + '</span>' : '';
                const meta = [company, who].filter(Boolean).join(' · ');
                return '<button type="button" class="undated-item" onclick="reviewUndated(' + c.id + ')">' +
                    '<div class="undated-item-main">' +
                        '<span class="undated-item-title">#' + c.id + ' — ' + escHtml(c.title) + '</span>' +
                        (meta ? '<span class="undated-item-meta">' + meta + '</span>' : '') +
                    '</div>' +
                    '<span class="undated-item-pr priority-' + escAttr(c.priority) + '">' + escHtml(pr) + '</span>' +
                    '<i class="bi bi-chevron-right text-muted"></i>' +
                '</button>';
            }).join('');
        })
        .catch(() => {
            list.innerHTML = '<div class="text-center py-4 text-danger small">Falha ao carregar.</div>';
        });
}

// Abre o card para o usuário definir a data; fecha o modal de revisão antes.
// === RECESSOS (gestão pelo super_admin) ===
function openRecessModal() {
    const modal = new bootstrap.Modal(document.getElementById('recessModal'));
    modal.show();
    loadRecessList();
}

function loadRecessList() {
    const list = document.getElementById('recess-list');
    list.innerHTML = '<div class="text-center py-3 text-muted small"><span class="spinner-border spinner-border-sm"></span> Carregando...</div>';
    fetch(BASE + 'planning/recessPeriods')
        .then(r => r.json())
        .then(data => {
            const items = (data && data.recess) ? data.recess : [];
            if (!items.length) {
                list.innerHTML = '<div class="text-center py-3 text-muted small">Nenhum recesso cadastrado.</div>';
                return;
            }
            list.innerHTML = items.map(r => {
                const s = (r.start_date || '').slice(0, 10).split('-').reverse().join('/');
                const e = (r.end_date || '').slice(0, 10).split('-').reverse().join('/');
                const company = r.company_name ? (' · ' + escHtml(r.company_name)) : ' · Global';
                return '<div class="d-flex align-items-center gap-2 border rounded px-2 py-1 mb-1">' +
                    '<div class="flex-grow-1 min-w-0">' +
                        '<div class="small fw-semibold text-truncate">' + escHtml(r.title) + '</div>' +
                        '<div class="text-muted" style="font-size:0.72rem;">' + s + ' → ' + e + company + '</div>' +
                    '</div>' +
                    '<button type="button" class="btn btn-sm btn-outline-danger" title="Excluir" onclick="deleteRecess(' + Number(r.id) + ')"><i class="bi bi-trash"></i></button>' +
                '</div>';
            }).join('');
        })
        .catch(() => {
            list.innerHTML = '<div class="text-center py-3 text-danger small">Falha ao carregar.</div>';
        });
}

function submitRecessForm(ev) {
    ev.preventDefault();
    const form = ev.target;
    const err = document.getElementById('recess-form-error');
    err.style.display = 'none';
    const fd = new FormData(form);
    // Validação simples no cliente: fim não pode ser antes do início.
    const s = fd.get('start_date'), e = fd.get('end_date');
    if (s && e && e < s) {
        err.textContent = 'O fim do recesso não pode ser antes do início.';
        err.style.display = '';
        return;
    }
    fetch(BASE + 'planning/recessPeriods', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data && data.error) {
                err.textContent = data.error;
                err.style.display = '';
                return;
            }
            form.reset();
            loadRecessList();
            loadCalendar(); // repinta as faixas no calendário
        })
        .catch(() => {
            err.textContent = 'Falha ao salvar.';
            err.style.display = '';
        });
}

function deleteRecess(id) {
    if (!confirm('Excluir este período de recesso? Os cards já agendados não serão recalculados.')) return;
    fetch(BASE + 'planning/deleteRecess/' + id, { method: 'POST' })
        .then(r => r.json())
        .then(() => { loadRecessList(); loadCalendar(); })
        .catch(() => alert('Falha ao excluir.'));
}

document.addEventListener('DOMContentLoaded', function () {
    const rf = document.getElementById('recessForm');
    if (rf) rf.addEventListener('submit', submitRecessForm);
});

// ===== Indisponibilidade =====
// Registrou algo novo? Ao fechar o modal a página recarrega, para o mural do topo atualizar.
let unavailChanged = false;

function isCalendarVisible() {
    const cv = document.getElementById('calendar-view');
    return !!cv && cv.style.display !== 'none';
}

function dmyFromDt(s) { return String(s).slice(0, 10).split('-').reverse().join('/'); }

// "08/12/2026 · 16:30–20:00", "08/12/2026 · dia todo" ou "08/12 a 11/12" (vários dias).
function unavailWhenLabel(u) {
    if (u.is_recurring) {
        // "seg a sex · 16:30–17:30 · desde 02/12/2026 · até 31/12/2026"
        return u.repeat_label + ' · ' + u.range_label + ' · desde ' + dmyFromDt(u.raw_start_at)
            + (u.repeat_until ? ' · até ' + dmyFromDt(u.repeat_until) : '');
    }
    return /\sa\s/.test(u.range_label) ? u.range_label : dmyFromDt(u.start_at) + ' · ' + u.range_label;
}

function syncUnavailAllDay() {
    const allDay = document.getElementById('unavail-allday').checked;
    document.querySelectorAll('#unavailForm .unavail-time').forEach(c => { c.style.display = allDay ? 'none' : ''; });
    ['unavail-start-time', 'unavail-end-time'].forEach(id => { document.getElementById(id).disabled = allDay; });
}

// Repetição: mostra os dias da semana (modo "escolher"), a data final e esconde a data de fim
// (quando repete, cada dia é de um único período).
function syncUnavailRepeat() {
    const mode = document.getElementById('unavail-repeat').value;
    const rep = mode !== '';
    document.getElementById('unavail-repeat-days').style.display = mode === 'custom' ? '' : 'none';
    document.getElementById('unavail-repeat-until-col').style.display = rep ? '' : 'none';
    document.getElementById('unavail-enddate-col').style.display = rep ? 'none' : '';
    const endDate = document.getElementById('unavail-end-date');
    endDate.disabled = rep;
    if (rep) endDate.value = '';
    document.getElementById('unavail-start-label').textContent = rep ? 'A partir de' : 'Data de início';
    const col = document.getElementById('unavail-endtime-col');
    col.classList.toggle('col-5', !rep);
    col.classList.toggle('col-12', rep);
    document.getElementById('unavail-endtime-label').textContent = rep ? 'Hora do fim' : 'Hora';
}

// Dias salvos ("1,2,3,4,5") -> opção do select e caixas marcadas.
function fillUnavailRepeat(daysCsv, until) {
    const days = String(daysCsv || '').split(',').filter(Boolean);
    const sel = document.getElementById('unavail-repeat');
    document.querySelectorAll('#unavailForm input[name="repeat_days[]"]').forEach(c => { c.checked = days.includes(c.value); });
    if (!days.length) sel.value = '';
    else if (days.length === 7) sel.value = 'daily';
    else if (days.join(',') === '1,2,3,4,5') sel.value = 'weekdays';
    else sel.value = 'custom';
    document.getElementById('unavail-repeat-until').value = until || '';
    syncUnavailRepeat();
}

// Id da indisponibilidade em edição (null = criando uma nova) e os itens da lista carregada.
let unavailEditingId = null;
let unavailListItems = [];

function setUnavailFormMode(editing) {
    document.getElementById('unavail-form-title').textContent = editing ? 'Editando indisponibilidade' : 'Nova indisponibilidade';
    document.getElementById('unavail-submit').innerHTML = editing
        ? '<i class="bi bi-check-lg"></i> Salvar alterações'
        : '<i class="bi bi-plus-lg"></i> Registrar indisponibilidade';
    document.getElementById('unavail-cancel-edit').style.display = editing ? '' : 'none';
    document.getElementById('unavailForm').classList.toggle('border-primary', !!editing);
}

function resetUnavailForm() {
    const form = document.getElementById('unavailForm');
    form.reset();
    unavailEditingId = null;
    document.getElementById('unavail-start-date').value = calYmd(new Date());
    document.getElementById('unavail-form-error').style.display = 'none';
    setUnavailFormMode(false);
    syncUnavailAllDay();
    syncUnavailRepeat();
}

function openUnavailModal() {
    resetUnavailForm();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('unavailModal')).show();
    loadUnavailList();
}

// Abre o modal já preenchido com uma indisponibilidade existente, para editar.
function editUnavail(id) {
    const find = () => unavailListItems.find(x => String(x.id) === String(id)) || calendarUnavail.find(x => String(x.id) === String(id));
    if (find()) { openUnavailEdit(find()); return; }
    // Veio do mural do topo: ainda não temos os dados completos, busca a lista.
    fetch(BASE + 'planning/unavailabilities')
        .then(r => r.json())
        .then(data => {
            unavailListItems = (data && data.unavailabilities) ? data.unavailabilities : [];
            if (find()) openUnavailEdit(find());
        });
}

function openUnavailEdit(u) {
    if (!u || !u.can_manage) return;
    const infoEl = document.getElementById('calInfoModal');
    if (infoEl && infoEl.classList.contains('show')) bootstrap.Modal.getOrCreateInstance(infoEl).hide();

    const form = document.getElementById('unavailForm');
    form.reset();
    document.getElementById('unavail-form-error').style.display = 'none';
    unavailEditingId = Number(u.id);
    const userSel = document.getElementById('unavail-user');
    if (userSel) {
        // A pessoa pode não estar na lista (ex.: perfil comercial): inclui para não trocar o dono sem querer.
        if (!Array.from(userSel.options).some(o => o.value === String(u.user_id))) {
            userSel.appendChild(new Option(u.user_name, String(u.user_id)));
        }
        userSel.value = String(u.user_id);
    }
    // Para quem repete, o formulário usa a PRIMEIRA ocorrência (raw_*), não a do dia clicado.
    const rawStart = String(u.raw_start_at || u.start_at);
    const rawEnd = String(u.raw_end_at || u.end_at);
    document.getElementById('unavail-allday').checked = !!u.all_day;
    document.getElementById('unavail-start-date').value = rawStart.slice(0, 10);
    document.getElementById('unavail-end-date').value = rawEnd.slice(0, 10);
    document.getElementById('unavail-start-time').value = u.all_day ? '' : rawStart.slice(11, 16);
    document.getElementById('unavail-end-time').value = u.all_day ? '' : rawEnd.slice(11, 16);
    document.getElementById('unavail-reason').value = u.reason || '';
    setUnavailFormMode(true);
    syncUnavailAllDay();
    fillUnavailRepeat(u.repeat_days, u.repeat_until);

    const modalEl = document.getElementById('unavailModal');
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
    loadUnavailList();
}

function loadUnavailList() {
    const list = document.getElementById('unavail-list');
    list.innerHTML = '<div class="text-center py-3 text-muted small"><span class="spinner-border spinner-border-sm"></span> Carregando...</div>';
    fetch(BASE + 'planning/unavailabilities')
        .then(r => r.json())
        .then(data => {
            const items = (data && data.unavailabilities) ? data.unavailabilities : [];
            unavailListItems = items;
            if (!items.length) {
                list.innerHTML = '<div class="text-center py-3 text-muted small">Nenhuma indisponibilidade registrada.</div>';
                return;
            }
            list.innerHTML = items.map(u =>
                '<div class="unavail-row" data-unavail-row="' + Number(u.id) + '">' +
                    '<div class="flex-grow-1 min-w-0">' +
                        '<div class="small fw-semibold text-truncate">' + escHtml(u.user_name) + '</div>' +
                        '<div class="text-muted" style="font-size:0.72rem;">' + escHtml(unavailWhenLabel(u)) + (u.reason ? ' · ' + escHtml(u.reason) : '') + '</div>' +
                    '</div>' +
                    (u.can_manage ? '<button type="button" class="btn btn-sm btn-outline-primary unavail-edit" title="Editar" onclick="editUnavail(' + Number(u.id) + ')"><i class="bi bi-pencil"></i></button>' : '') +
                    (u.can_manage ? '<button type="button" class="btn btn-sm btn-outline-danger unavail-del" title="Excluir" onclick="deleteUnavail(' + Number(u.id) + ')"><i class="bi bi-trash"></i></button>' : '') +
                '</div>'
            ).join('');
        })
        .catch(() => { list.innerHTML = '<div class="text-center py-3 text-danger small">Falha ao carregar.</div>'; });
}

function submitUnavailForm(ev) {
    ev.preventDefault();
    const form = ev.target;
    const err = document.getElementById('unavail-form-error');
    const btn = document.getElementById('unavail-submit');
    err.style.display = 'none';
    btn.disabled = true;
    const url = unavailEditingId
        ? BASE + 'planning/updateUnavailability/' + unavailEditingId
        : BASE + 'planning/unavailabilities';
    fetch(url, { method: 'POST', body: new FormData(form) })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (data && data.error) {
                err.textContent = data.error;
                err.style.display = '';
                return;
            }
            unavailChanged = true;
            resetUnavailForm();
            loadUnavailList();
            if (isCalendarVisible()) loadCalendar();
        })
        .catch(() => {
            btn.disabled = false;
            err.textContent = 'Falha ao salvar.';
            err.style.display = '';
        });
}

function deleteUnavail(id) {
    const item = unavailListItems.find(x => String(x.id) === String(id)) || calendarUnavail.find(x => String(x.id) === String(id));
    const msg = item && item.is_recurring
        ? 'Excluir esta indisponibilidade que se repete? Todas as ocorrências (' + item.repeat_label + ') serão removidas.'
        : 'Excluir esta indisponibilidade?';
    if (!confirm(msg)) return;
    fetch(BASE + 'planning/deleteUnavailability/' + id, { method: 'POST' })
        .then(r => r.json())
        .then(data => {
            if (data && data.error) { alert(data.error); return; }
            if (unavailEditingId === Number(id)) resetUnavailForm();
            // Mural do topo: tira o item (e o próprio mural quando esvazia).
            document.querySelectorAll('#unavail-board [data-unavail-id="' + id + '"]').forEach(el => el.remove());
            const board = document.getElementById('unavail-board');
            if (board && !board.querySelector('.ub-item')) board.remove();
            const infoEl = document.getElementById('calInfoModal');
            if (infoEl && infoEl.classList.contains('show')) bootstrap.Modal.getOrCreateInstance(infoEl).hide();
            if (document.getElementById('unavailModal').classList.contains('show')) loadUnavailList();
            if (isCalendarVisible()) loadCalendar();
        })
        .catch(() => alert('Falha ao excluir.'));
}

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('unavailForm');
    if (form) form.addEventListener('submit', submitUnavailForm);
    const allDay = document.getElementById('unavail-allday');
    if (allDay) allDay.addEventListener('change', syncUnavailAllDay);
    const repeatSel = document.getElementById('unavail-repeat');
    if (repeatSel) repeatSel.addEventListener('change', syncUnavailRepeat);
    const cancelEdit = document.getElementById('unavail-cancel-edit');
    if (cancelEdit) cancelEdit.addEventListener('click', resetUnavailForm);
    const modalEl = document.getElementById('unavailModal');
    if (modalEl) modalEl.addEventListener('hidden.bs.modal', function () {
        if (!unavailChanged) return;
        unavailChanged = false;
        const url = new URL(location.href);
        url.searchParams.set('view', isCalendarVisible() ? 'calendar' : 'kanban');
        location.href = url.toString();
    });
});

function reviewUndated(id) {
    const modalEl = document.getElementById('undatedModal');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();
    openCardModal(id);
}

function fmt(d) { return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0')+' '+String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0')+':00'; }

const statusLabelsJs = {open:'Aberto',in_progress:'Em andamento',em_revisao_interna:'Em Revisão Interna',waiting_client:'Aguardando',em_homologacao:'Em Homologação',aprovado_producao:'Aprov. Produção',completed:'Concluído',denied:'Negado',archived:'Arquivado'};
const priorityLabelsJs = {low:'Baixa',medium:'Média',high:'Alta',urgent:'Urgente'};

// Status que encerram o fluxo ativo (espelha PlanningRules::INACTIVE_STATUSES).
const INACTIVE_STATUSES = ['completed', 'denied', 'archived'];
// Card concluído = status "completed" (não existe flag booleana separada no card).
function isCompletedStatus(status) { return status === 'completed'; }

// Paleta de cores do calendário por prazo/status (regras da demanda).
// Cada entrada define: fundo (bg), borda (border), cor do texto (text) e rótulo.
const DEADLINE_COLORS = {
    overdue:     { key:'overdue',     bg:'#fde8e8', border:'#dc2626', text:'#991b1b', label:'Passado e não concluído' },
    done:        { key:'done',        bg:'rgba(129,199,132,0.5)', border:'rgba(76,175,80,0.6)', text:'#2e5b31', label:'Passado e concluído' },
    on_track:    { key:'on_track',    bg:'#e7effd', border:'#2563eb', text:'#1e3a8a', label:'Dentro do prazo' },
    near_due:    { key:'near_due',    bg:'#fef7d6', border:'#f59e0b', text:'#7a5900', label:'Próximo do vencimento' },
    due_today:   { key:'due_today',   bg:'#fde8e8', border:'#dc2626', text:'#991b1b', label:'Na data de vencimento' },
    // Em andamento / desenvolvimento (dentro do prazo): roxo para separar do "aberto".
    in_progress: { key:'in_progress', bg:'#ede9fe', border:'#7c3aed', text:'#5b21b6', label:'Em andamento' },
    // Em revisão interna: laranja queimado — distinto do vermelho (atrasado),
    // do amarelo claro (vai atrasar) e dos roxos (andamento/aguardando).
    revisao:     { key:'revisao',     bg:'#ffedd5', border:'#ea580c', text:'#9a3412', label:'Em revisão interna' },
    // Aguardando cliente: roxo (combina com a cor do status no Kanban).
    waiting:     { key:'waiting',     bg:'#f3e5f5', border:'#7b1fa2', text:'#5a1773', label:'Aguardando cliente' },
    // Em homologação: ciano/turquesa (combina com a cor do status no Kanban).
    homolog:     { key:'homolog',     bg:'#d7f3f7', border:'#0097a7', text:'#065a67', label:'Em homologação' },
    // Negada: cinza neutro — não é atraso, saiu do fluxo sem conclusão.
    denied:      { key:'denied',      bg:'#f1f1f3', border:'#9ca3af', text:'#4b5563', label:'Negada' },
    none:        { key:'none',        bg:'#eef1f4', border:'#94a3b8', text:'#475569', label:'Sem prazo definido' },
};

// Status de "em homologação" (inclui aprovado p/ produção, etapa final) — cor própria.
const HOMOLOG_STATUSES = ['em_homologacao', 'aprovado_producao'];
// Status de ETAPA avançada do fluxo: já saíram do desenvolvimento e aguardam
// outra pessoa/etapa. Mostram a cor do status MESMO vencidos (um "atraso" aqui
// não é atraso de desenvolvimento, então não deve virar o vermelho de overdue).
const REVISAO_STATUSES = ['em_revisao_interna'];
const WAITING_STATUSES = ['waiting_client'];
// "Em desenvolvimento" de fato: aberto e em andamento. SÓ estes viram vermelho
// quando vencem — é onde o prazo realmente cobra ação.
const IN_PROGRESS_STATUSES = ['in_progress'];

// Janela (em dias) que caracteriza "próximo do vencimento".
const NEAR_DUE_DAYS = 2;

// Início do dia (00:00) para comparações estáveis por data.
function startOfDay(d) { const x = new Date(d); x.setHours(0,0,0,0); return x; }

// Decide a categoria de cor de um evento a partir de status e due_date.
// Não inventa campos: usa apenas status (conclusão) e due_date (prazo).
function deadlineCategory(ev, todayRef) {
    const today = startOfDay(todayRef || new Date());
    const completed = isCompletedStatus(ev.status);
    const denied = ev.status === 'denied';
    const homolog = HOMOLOG_STATUSES.indexOf(ev.status) !== -1;
    const revisao = REVISAO_STATUSES.indexOf(ev.status) !== -1;
    const waiting = WAITING_STATUSES.indexOf(ev.status) !== -1;
    const inProgress = IN_PROGRESS_STATUSES.indexOf(ev.status) !== -1;

    // Status com COR PRÓPRIA que prevalece sobre o prazo (não viram vermelho de
    // atraso): concluída (verde), negada (cinza), e as etapas avançadas do fluxo
    // — revisão interna, aguardando cliente e homologação. Nessas etapas o card
    // já saiu do desenvolvimento, então "vencido" não deve parecer atraso de dev.
    if (completed) return DEADLINE_COLORS.done;
    if (denied)    return DEADLINE_COLORS.denied;
    if (revisao)   return DEADLINE_COLORS.revisao;
    if (waiting)   return DEADLINE_COLORS.waiting;
    if (homolog)   return DEADLINE_COLORS.homolog;

    // A partir daqui: open / in_progress (em desenvolvimento). O prazo cobra ação.
    if (!ev.due_date) {
        return inProgress ? DEADLINE_COLORS.in_progress : DEADLINE_COLORS.none;
    }

    const due = startOfDay(ev.due_date);
    const isPast = due < today;
    const isToday = due.getTime() === today.getTime();

    // Vencido/vence-hoje em desenvolvimento → vermelho (alerta de prazo real).
    if (isPast) return DEADLINE_COLORS.overdue;
    if (isToday) return DEADLINE_COLORS.due_today;

    // Futuro e dentro do prazo: em andamento (roxo) tem prioridade sobre "aberto".
    if (inProgress) return DEADLINE_COLORS.in_progress;
    const diffDays = Math.round((due - today) / 86400000);
    if (diffDays <= NEAR_DUE_DAYS) return DEADLINE_COLORS.near_due;
    return DEADLINE_COLORS.on_track;
}

// Escapa HTML para uso seguro em conteúdo (evita quebra/XSS com títulos).
function escHtml(s) { const d = document.createElement('div'); d.textContent = (s == null ? '' : String(s)); return d.innerHTML; }
// Escapa para uso em atributos (title="...").
function escAttr(s) { return (s == null ? '' : String(s)).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

// Helper: check if a date falls within the card's range or is its due_date
function getEventsForDay(cellDate) {
    const results = [];
    const cellStr = cellDate.toISOString().slice(0,10);
    calendarEvents.forEach(e => {
        let type = null;
        if (e.start_date && e.end_date) {
            const sd = new Date(e.start_date); sd.setHours(0,0,0,0);
            const ed = new Date(e.end_date); ed.setHours(0,0,0,0);
            if (cellDate >= sd && cellDate <= ed) type = 'dev';
        } else if (e.start_date && !e.end_date) {
            const sd = new Date(e.start_date);
            if (sd.toISOString().slice(0,10) === cellStr) type = 'dev';
        }
        if (e.due_date) {
            const dd = new Date(e.due_date);
            if (dd.toISOString().slice(0,10) === cellStr) type = type || 'due';
        }
        if (type) results.push({...e, type});
    });
    const map = {};
    results.forEach(r => { if (!map[r.id] || r.type === 'due') map[r.id] = r; });
    return Object.values(map);
}

// ---- Helpers compartilhados de "span" multi-dia (usados por Mês e por
//      Semana/Dia, para que o comportamento seja idêntico nas duas visões). ----

// Normaliza uma data para 00:00 local.
function spanStartOfDay(d) { const x = new Date(d); x.setHours(0,0,0,0); return x; }

// Gera os segmentos de eventos (barras contínuas estilo Google Agenda) que
// tocam o intervalo [rangeStart..rangeEnd] (ambos no mesmo "row" de dias
// contíguos: uma semana no Mês, ou a faixa all-day na Semana/Dia).
// numCols = quantidade de colunas (dias) do intervalo.
// Mesma regra do Mês: um card com start_date+end_date vira uma barra; o
// due_date vira um marcador de 1 dia (só quando fora do intervalo dev).
function buildSpanSegments(rangeDays) {
    const first = rangeDays[0];
    const last = rangeDays[rangeDays.length - 1];
    const lastIdx = rangeDays.length - 1;
    const segments = [];

    calendarEvents.forEach(ev => {
        let evStart = null, evEnd = null;
        if (ev.start_date && ev.end_date) {
            evStart = spanStartOfDay(ev.start_date);
            evEnd = spanStartOfDay(ev.end_date);
        } else if (ev.start_date && !ev.end_date) {
            evStart = spanStartOfDay(ev.start_date);
            evEnd = new Date(evStart);
        }

        // Segmento do intervalo de desenvolvimento (start→end).
        if (evStart && evEnd) {
            const segStart = new Date(Math.max(evStart.getTime(), first.getTime()));
            const segEnd = new Date(Math.min(evEnd.getTime(), last.getTime()));
            if (segStart <= last && segEnd >= first) {
                const colStart = Math.round((segStart - first) / 86400000);
                const colEnd = Math.round((segEnd - first) / 86400000);
                const isStart = evStart.getTime() === segStart.getTime();
                const isEnd = evEnd.getTime() === segEnd.getTime();
                segments.push({ ...ev, type: 'dev', colStart: Math.max(0, colStart), colEnd: Math.min(lastIdx, colEnd), isStart, isEnd });
            }
        }

        // Marcador de prazo (due_date) de 1 dia, só se não cair dentro do dev.
        if (ev.due_date) {
            const dd = spanStartOfDay(ev.due_date);
            if (dd >= first && dd <= last) {
                const col = Math.round((dd - first) / 86400000);
                const alreadyHasDev = evStart && evEnd && dd.getTime() >= evStart.getTime() && dd.getTime() <= evEnd.getTime();
                if (!alreadyHasDev) {
                    segments.push({ ...ev, type: 'due', colStart: Math.max(0, col), colEnd: Math.max(0, col), isStart: true, isEnd: true });
                }
            }
        }
    });

    // Reuniões da Agenda: um chip por reunião, no dia dela (com o horário no texto).
    calendarMeetings.forEach(m => {
        const d = spanStartOfDay(parseLocalDt(m.meeting_at));
        if (d >= first && d <= last) {
            const col = Math.round((d - first) / 86400000);
            segments.push({ kind: 'meeting', id: m.id, title: m.title, timeLabel: hhmm(parseLocalDt(m.meeting_at)),
                            colStart: col, colEnd: col, isStart: true, isEnd: true });
        }
    });

    // Indisponibilidades: uma barra/chip por registro, do primeiro ao último dia.
    calendarUnavail.forEach(u => {
        const s = spanStartOfDay(parseLocalDt(u.start_at));
        const e = unavailLastDay(u);
        if (e < first || s > last) return;
        const segStart = new Date(Math.max(s.getTime(), first.getTime()));
        const segEnd = new Date(Math.min(e.getTime(), last.getTime()));
        const sameDay = s.getTime() === e.getTime();
        segments.push({ kind: 'unavail', id: u.id, all_day: !!u.all_day,
                        title: u.user_name + ' indisponível' + (u.reason ? ': ' + u.reason : ''),
                        timeLabel: (sameDay && !u.all_day) ? u.range_label : '',
                        colStart: Math.round((segStart - first) / 86400000), colEnd: Math.round((segEnd - first) / 86400000),
                        isStart: s.getTime() === segStart.getTime(), isEnd: e.getTime() === segEnd.getTime() });
    });

    // Google Agenda do usuário: dia inteiro vira barra pelos dias; com horário vira chip.
    googleEvents.forEach(g => {
        const s = spanStartOfDay(parseLocalDt(g.start));
        const e = g.all_day ? spanStartOfDay(parseLocalDt(g.end)) : new Date(s);
        if (e < first || s > last) return;
        const segStart = new Date(Math.max(s.getTime(), first.getTime()));
        const segEnd = new Date(Math.min(e.getTime(), last.getTime()));
        segments.push({ kind: 'google', id: g.id, title: g.title, all_day: g.all_day,
                        timeLabel: g.all_day ? '' : hhmm(parseLocalDt(g.start)),
                        colStart: Math.round((segStart - first) / 86400000), colEnd: Math.round((segEnd - first) / 86400000),
                        isStart: s.getTime() === segStart.getTime(), isEnd: e.getTime() === segEnd.getTime() });
    });

    return segments;
}

// Último dia (00:00) coberto por uma indisponibilidade. Um fim exatamente à
// meia-noite (sem ser "dia inteiro") pertence ao dia anterior.
function unavailLastDay(u) {
    const e = parseLocalDt(u.end_at);
    if (!u.all_day && e.getHours() === 0 && e.getMinutes() === 0 && e.getSeconds() === 0) e.setSeconds(-1);
    return spanStartOfDay(e);
}

// 'YYYY-MM-DD HH:MM:SS' -> Date local (compatível com Safari).
function parseLocalDt(s) { return new Date(String(s).replace(' ', 'T')); }
function hhmm(d) { return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); }
// A data/hora tem horário de verdade (diferente de 00:00)? 00:00 = "dia inteiro".
function hasTimePart(s) {
    if (!s) return false;
    const m = String(s).match(/[ T](\d{2}):(\d{2})/);
    return !!m && !(m[1] === '00' && m[2] === '00');
}

// Chip de reunião (Agenda) ou de evento do Google dentro do calendário em mês/semana.
function extEventHtml(seg, numCols) {
    const left = (seg.colStart / numCols * 100).toFixed(2);
    const width = ((seg.colEnd - seg.colStart + 1) / numCols * 100).toFixed(2);
    const top = seg.lane * 26 + 2;
    const icon = { meeting: 'bi-camera-video', unavail: 'bi-slash-circle' }[seg.kind] || 'bi-google';
    const cls = { meeting: 'cal-ext-meeting', unavail: 'cal-ext-unavail' }[seg.kind] || 'cal-ext-google';
    const time = seg.timeLabel ? '<span>' + escHtml(seg.timeLabel) + '</span>' : '';
    return `<div class="cal-ext-chip ${cls}" style="left:${left}%;width:${width}%;top:${top}px;"
        onclick="showCalEventInfo('${seg.kind}','${escAttr(String(seg.id))}')" title="${escAttr((seg.timeLabel ? seg.timeLabel + ' ' : '') + seg.title)}">
        <i class="bi ${icon}"></i>${time}<span class="t">${escHtml(seg.title)}</span>
    </div>`;
}

// Aloca "lanes" (linhas) para os segmentos evitando sobreposição horizontal.
// Retorna o número de lanes usadas (cada seg recebe seg.lane).
function allocateSpanLanes(segments) {
    segments.sort((a, b) => a.colStart - b.colStart || (b.colEnd - b.colStart) - (a.colEnd - a.colStart));
    const lanes = [];
    segments.forEach(seg => {
        let placed = false;
        for (let i = 0; i < lanes.length; i++) {
            const lastInLane = lanes[i][lanes[i].length - 1];
            if (lastInLane.colEnd < seg.colStart) {
                lanes[i].push(seg);
                seg.lane = i;
                placed = true;
                break;
            }
        }
        if (!placed) { seg.lane = lanes.length; lanes.push([seg]); }
    });
    return lanes.length;
}

// Monta o HTML de uma barra de span (reaproveitado por Mês e faixa all-day).
// numCols = número de colunas do intervalo (7 na semana, 1 no dia, 7 no mês).
function spanEventHtml(seg, numCols, today) {
    if (seg.kind === 'meeting' || seg.kind === 'google' || seg.kind === 'unavail') return extEventHtml(seg, numCols);
    const cat = deadlineCategory(seg, today);
    const left = (seg.colStart / numCols * 100).toFixed(2);
    const width = ((seg.colEnd - seg.colStart + 1) / numCols * 100).toFixed(2);
    const top = seg.lane * 26 + 2;
    const pLabel = priorityLabelsJs[seg.priority] || seg.priority;
    const brL = seg.isStart ? '5px' : '0';
    const brR = seg.isEnd ? '5px' : '0';
    const titleAttr = escAttr(seg.title);
    return `<div class="cal-span-event cat-${cat.key}" onclick="openCardModal(${seg.id})"
        style="left:${left}%;width:${width}%;top:${top}px;
        background:${cat.bg};border-left:3px solid ${cat.border};color:${cat.text};
        border-radius:${brL} ${brR} ${brR} ${brL};"
        title="${titleAttr}">
        <span class="cal-span-title">${escHtml(seg.title)}</span>
        ${seg.isStart ? `<span class="cal-span-info">
            ${seg.company_name ? '<i class="bi bi-building"></i> ' + escHtml(seg.company_name) + ' ' : ''}
            <i class="bi bi-person"></i> ${escHtml(seg.assigned_name || '—')}
        </span>
        <span class="cal-span-badges">
            <span class="cal-span-tag">${escHtml(pLabel)}</span>
        </span>` : ''}
    </div>`;
}

// Helper for time grid (week/day views)
function getEventsForHour(dayDate, hour) {
    const results = [];
    const dayStr = dayDate.toISOString().slice(0,10);
    calendarEvents.forEach(e => {
        let type = null;
        if (e.start_date && e.end_date) {
            const sd = new Date(e.start_date); sd.setHours(0,0,0,0);
            const ed = new Date(e.end_date); ed.setHours(0,0,0,0);
            const checkDate = new Date(dayDate); checkDate.setHours(0,0,0,0);
            if (checkDate >= sd && checkDate <= ed && hour === 8) type = 'dev';
        } else if (e.start_date && !e.end_date) {
            const sd = new Date(e.start_date);
            if (sd.toISOString().slice(0,10) === dayStr && sd.getHours() === hour) type = 'dev';
        }
        if (e.due_date) {
            const dd = new Date(e.due_date);
            if (dd.toISOString().slice(0,10) === dayStr && dd.getHours() === hour) type = type || 'due';
        }
        if (type) results.push({...e, type});
    });
    return results;
}

function renderCalendar(start, end) {
    const container = document.getElementById('calendar-container');
    const title = document.getElementById('cal-title');
    const months = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
    const days = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
    const today = new Date(); today.setHours(0,0,0,0);

    if (calMode === 'month') {
        title.textContent = months[calDate.getMonth()] + ' ' + calDate.getFullYear();

        // Build grid of weeks
        const first = new Date(calDate.getFullYear(), calDate.getMonth(), 1);
        const startDay = first.getDay();
        const totalDays = new Date(calDate.getFullYear(), calDate.getMonth()+1, 0).getDate();

        // Generate all dates in the grid
        const weeks = [];
        let day = 1 - startDay;
        for (let w = 0; w < 6; w++) {
            const week = [];
            for (let d = 0; d < 7; d++, day++) {
                week.push(new Date(calDate.getFullYear(), calDate.getMonth(), day));
            }
            weeks.push(week);
            if (day > totalDays) break;
        }

        // Cores dos eventos vêm de deadlineCategory() (prazo/status), aplicadas
        // por segmento na renderização — sem paleta arbitrária por id.

        // For each event, compute its start/end as day indices relative to grid
        function dateToStr(d) { return d.toISOString().slice(0,10); }
        const gridStart = weeks[0][0];
        const gridEnd = weeks[weeks.length-1][6];

        // Segmentos por semana usam os helpers compartilhados (mesma lógica
        // reaproveitada pela faixa all-day da Semana/Dia).
        function getEventSegments(weekDates) {
            return buildSpanSegments(weekDates);
        }
        function allocateLanes(segments) {
            return allocateSpanLanes(segments);
        }

        // Build HTML
        let html = '<div class="cal-month-grid">';
        // Header
        html += '<div class="cal-month-header">';
        days.forEach(d => html += `<div class="cal-month-header-cell">${d}</div>`);
        html += '</div>';

        weeks.forEach(weekDates => {
            const segments = getEventSegments(weekDates);
            const laneCount = allocateLanes(segments);

            html += '<div class="cal-month-week">';
            // Day numbers row
            html += '<div class="cal-month-days-row">';
            weekDates.forEach((d, i) => {
                const isOther = d.getMonth() !== calDate.getMonth();
                const isToday = d.getTime() === today.getTime();
                const ymd = calYmd(d);
                // Recesso: pinta o dia e mostra o nome do período no title.
                const rec = recessForYmd(ymd);
                const recClass = rec ? 'is-recess' : '';
                const recTitle = rec ? ('title="Recesso: ' + escAttr(rec.title) + '"') : '';
                // Botão "+" (aparece no hover do dia): cria um card já com o prazo
                // de entrega preenchido com este dia. Igual ao atalho da agenda.
                html += `<div class="cal-month-day-num ${isOther?'other-month':''} ${isToday?'today':''} ${recClass}" ${recTitle}>
                    <span class="day-number" onclick="goToDay('${ymd}')" title="Ver o dia ${d.getDate()}">${d.getDate()}</span>
                    <button type="button" class="cal-day-add" title="Novo card com prazo ${d.getDate()}" onclick="openCreateForDate('${ymd}')" aria-label="Criar card neste dia">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                </div>`;
            });
            html += '</div>';

            // Event lanes
            const eventsHeight = laneCount > 0 ? laneCount * 26 + 4 : 4;
            html += `<div class="cal-month-events" style="min-height:${eventsHeight}px;">`;
            segments.forEach(seg => {
                // Barra multi-dia renderizada pelo helper compartilhado (mesma
                // aparência na Semana/Dia). 7 colunas = dias da semana.
                html += spanEventHtml(seg, 7, today);
            });
            html += '</div>';
            html += '</div>'; // end week
        });
        html += '</div>';
        container.innerHTML = html;

    } else if (calMode === 'week') {
        const weekStart = new Date(calDate); weekStart.setDate(weekStart.getDate() - weekStart.getDay());
        title.textContent = `${weekStart.getDate()}/${weekStart.getMonth()+1} - ${new Date(weekStart.getTime()+6*86400000).getDate()}/${new Date(weekStart.getTime()+6*86400000).getMonth()+1}/${weekStart.getFullYear()}`;
        renderTimeGrid(container, weekStart, 7);
    } else {
        title.textContent = `${calDate.getDate()}/${calDate.getMonth()+1}/${calDate.getFullYear()} (${days[calDate.getDay()]})`;
        renderTimeGrid(container, calDate, 1);
    }
}

// ---- Visão Dia/Semana: grade de horas ----
// Itens com horário ficam na posição exata (altura = duração, lado a lado quando
// se sobrepõem). Itens de "dia inteiro" e barras de vários dias ficam na faixa do
// topo. Reuniões da Agenda e eventos do Google entram no horário certo.
const TG_HOUR_PX = 48;

function tgPad(n) { return String(n).padStart(2, '0'); }
function tgMinutes(d) { return d.getHours() * 60 + d.getMinutes(); }
function tgRange(startMin, endMin) {
    const f = m => tgPad(Math.floor(m / 60) % 24) + ':' + tgPad(m % 60);
    return f(startMin) + '–' + (endMin >= 1440 ? '24:00' : f(endMin));
}

// Distribui itens sobrepostos em colunas lado a lado (por grupo de sobreposição).
function tgLayoutDay(items) {
    items.sort((a, b) => a.startMin - b.startMin || b.endMin - a.endMin);
    const clusters = [];
    let cur = null;
    items.forEach(it => {
        if (!cur || it.startMin >= cur.end) { cur = { items: [], end: it.endMin }; clusters.push(cur); }
        cur.items.push(it);
        cur.end = Math.max(cur.end, it.endMin);
    });
    clusters.forEach(cl => {
        const colEnds = [];
        cl.items.forEach(it => {
            let c = colEnds.findIndex(end => end <= it.startMin);
            if (c < 0) { c = colEnds.length; colEnds.push(0); }
            colEnds[c] = it.endMin;
            it.col = c;
        });
        cl.items.forEach(it => { it.cols = colEnds.length; });
    });
    return items;
}

// Clique num espaço vazio da grade: cria um card com prazo naquele dia/horário (de 30 em 30 min).
function tgSlotClick(ev, ymd, minHour) {
    if (ev.target !== ev.currentTarget) return;
    const mins = minHour * 60 + Math.floor((ev.offsetY / TG_HOUR_PX) * 2) * 30;
    openCreateForDate(ymd, tgPad(Math.min(23, Math.floor(mins / 60))) + ':' + tgPad(mins % 60));
}

function tgEventHtml(it, minHour, today) {
    const top = (it.startMin - minHour * 60) * TG_HOUR_PX / 60;
    const height = Math.max(22, (it.endMin - it.startMin) * TG_HOUR_PX / 60 - 2);
    const left = (it.col / it.cols * 100).toFixed(2);
    const width = (100 / it.cols).toFixed(2);
    let pos = `top:${top}px;height:${height}px;left:calc(${left}% + 1px);width:calc(${width}% - 3px);`;
    const short = height < 40 ? 'is-short' : '';
    const time = escHtml(tgRange(it.startMin, it.endMin));

    if (it.kind === 'meeting') {
        const m = it.m;
        const sub = [m.client, (m.participants || []).join(', ')].filter(Boolean).join(' · ');
        return `<div class="tg-ev ev-meeting ${short}" style="${pos}" onclick="showCalEventInfo('meeting','${escAttr(String(m.id))}')" title="${escAttr(m.title)}">
            <span class="tg-ev-time"><i class="bi bi-camera-video"></i> ${time}</span>
            <span class="tg-ev-title">${escHtml(m.title)}</span>
            ${sub ? `<span class="tg-ev-sub">${escHtml(sub)}</span>` : ''}
        </div>`;
    }
    if (it.kind === 'unavail') {
        const u = it.u;
        return `<div class="tg-ev ev-unavail ${short}" style="${pos}" onclick="showCalEventInfo('unavail','${escAttr(String(u.id))}')" title="${escAttr(u.user_name + ' indisponível' + (u.reason ? ': ' + u.reason : ''))}">
            <span class="tg-ev-time"><i class="bi bi-slash-circle"></i> ${time}</span>
            <span class="tg-ev-title">${escHtml(u.user_name)} · indisponível</span>
            ${u.reason ? `<span class="tg-ev-sub">${escHtml(u.reason)}</span>` : ''}
        </div>`;
    }
    if (it.kind === 'google') {
        const g = it.g;
        return `<div class="tg-ev ev-google ${short}" style="${pos}" onclick="showCalEventInfo('google','${escAttr(String(g.id))}')" title="${escAttr(g.title)}">
            <span class="tg-ev-time"><i class="bi bi-google"></i> ${time}</span>
            <span class="tg-ev-title">${escHtml(g.title)}</span>
            ${g.location ? `<span class="tg-ev-sub">${escHtml(g.location)}</span>` : ''}
        </div>`;
    }
    // card do Planejamento (desenvolvimento no mesmo dia ou prazo com horário)
    const e = it.ev;
    const cat = deadlineCategory(e, today);
    const sub = [e.company_name, e.assigned_name].filter(Boolean).join(' · ');
    const label = it.kind === 'due' ? 'Prazo · ' : '';
    return `<div class="tg-ev cat-${cat.key} ${it.kind === 'due' ? 'is-due' : ''} ${short}"
        style="${pos}background:${cat.bg};border-left-color:${cat.border};color:${cat.text};" onclick="openCardModal(${e.id})" title="${escAttr(label + e.title)}">
        <span class="tg-ev-time">${time}</span>
        <span class="tg-ev-title">${escHtml(label + e.title)}</span>
        ${sub ? `<span class="tg-ev-sub">${escHtml(sub)}</span>` : ''}
    </div>`;
}

function renderTimeGrid(container, startDate, numDays) {
    const days = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
    const today = startOfDay(new Date());
    const todayYmd = calYmd(today);

    const gridDays = [];
    for (let d = 0; d < numDays; d++) {
        const dd = spanStartOfDay(startDate); dd.setDate(dd.getDate() + d);
        gridDays.push(dd);
    }
    const ymds = gridDays.map(calYmd);

    // 1) Itens com horário, agrupados por dia (minutos desde 00:00).
    const timed = {};
    ymds.forEach(y => { timed[y] = []; });
    const addTimed = (ymd, item) => { if (timed[ymd]) timed[ymd].push(item); };
    const timedCardIds = new Set();

    calendarEvents.forEach(e => {
        // Desenvolvimento com horário no MESMO dia (ou sem fim): bloco no horário.
        if (e.start_date && hasTimePart(e.start_date)) {
            const s = parseLocalDt(e.start_date);
            const en = e.end_date ? parseLocalDt(e.end_date) : null;
            if (!en || calYmd(en) === calYmd(s)) {
                const sMin = tgMinutes(s);
                const eMin = (en && tgMinutes(en) > sMin) ? tgMinutes(en) : sMin + 60;
                addTimed(calYmd(s), { kind: 'card', ev: e, startMin: sMin, endMin: Math.min(eMin, 1440) });
                timedCardIds.add(e.id);
            }
        }
        // Prazo com horário: marcador de 30 min no horário do prazo.
        if (e.due_date && hasTimePart(e.due_date)) {
            const dd = parseLocalDt(e.due_date);
            const sMin = tgMinutes(dd);
            addTimed(calYmd(dd), { kind: 'due', ev: e, startMin: sMin, endMin: Math.min(sMin + 30, 1440) });
        }
    });

    calendarMeetings.forEach(m => {
        const s = parseLocalDt(m.meeting_at), en = parseLocalDt(m.end_at);
        const sMin = tgMinutes(s);
        const eMin = calYmd(en) === calYmd(s) ? tgMinutes(en) : 1440;
        addTimed(calYmd(s), { kind: 'meeting', m: m, startMin: sMin, endMin: Math.max(eMin, sMin + 15) });
    });

    googleEvents.forEach(g => {
        if (g.all_day) return;
        const s = parseLocalDt(g.start), en = parseLocalDt(g.end);
        const sMin = tgMinutes(s);
        const eMin = calYmd(en) === calYmd(s) ? tgMinutes(en) : 1440;
        addTimed(calYmd(s), { kind: 'google', g: g, startMin: sMin, endMin: Math.max(eMin, sMin + 15) });
    });

    // Indisponibilidade com horário: um bloco por dia coberto (recortado ao dia).
    // As de dia inteiro vão para a faixa "dia todo".
    calendarUnavail.forEach(u => {
        if (u.all_day) return;
        const us = parseLocalDt(u.start_at).getTime(), ue = parseLocalDt(u.end_at).getTime();
        ymds.forEach((y, i) => {
            const dayStart = gridDays[i].getTime(), dayEnd = dayStart + 86400000;
            const s = Math.max(us, dayStart), e = Math.min(ue, dayEnd);
            if (e <= s) return;
            addTimed(y, { kind: 'unavail', u: u, startMin: Math.round((s - dayStart) / 60000), endMin: Math.min(Math.round((e - dayStart) / 60000), 1440) });
        });
    });

    // 2) Faixa "dia todo": barras de vários dias, prazos sem horário, eventos de dia inteiro do Google.
    const bandSegs = buildSpanSegments(gridDays).filter(s => {
        if (s.kind === 'google') return s.all_day;
        if (s.kind === 'unavail') return !!s.all_day;
        if (s.kind === 'meeting') return false;
        if (s.type === 'dev') return !timedCardIds.has(s.id);
        if (s.type === 'due') return !hasTimePart(s.due_date);
        return false;
    });
    const laneCount = allocateSpanLanes(bandSegs);

    // 3) Faixa de horas: padrão 06–22h, estendida se houver algo fora dela.
    let minHour = 6, maxHour = 22;
    ymds.forEach(y => timed[y].forEach(it => {
        minHour = Math.min(minHour, Math.floor(it.startMin / 60));
        maxHour = Math.max(maxHour, Math.ceil(it.endMin / 60) - 1);
    }));
    minHour = Math.max(0, minHour);
    maxHour = Math.min(23, maxHour);
    const bodyHeight = (maxHour - minHour + 1) * TG_HOUR_PX;

    const prevScroll = (document.getElementById('tg-body') || {}).scrollTop;

    let html = `<div class="tg-scroll"><div class="tg-wrap ${numDays > 1 ? 'is-week' : ''}" style="--tg-days:${numDays};--tg-hour:${TG_HOUR_PX}px;">`;

    html += '<div class="tg-row tg-head"><div class="tg-corner"></div>';
    gridDays.forEach((dd, i) => {
        html += `<div class="tg-dayhead ${ymds[i] === todayYmd ? 'is-today' : ''}" onclick="goToDay('${ymds[i]}')" title="Ver só este dia">${days[dd.getDay()]} <b>${dd.getDate()}</b>/${dd.getMonth() + 1}</div>`;
    });
    html += '</div>';

    html += `<div class="tg-row tg-allday"><div class="tg-allday-label">dia todo</div>
        <div class="tg-allday-band" style="min-height:${bandSegs.length ? laneCount * 26 + 6 : 24}px;">`;
    bandSegs.forEach(seg => { html += spanEventHtml(seg, numDays, today); });
    html += '</div></div>';

    html += '<div class="tg-body" id="tg-body">';
    html += `<div class="tg-row" style="height:${bodyHeight}px;margin-top:8px;"><div class="tg-gutter">`;
    for (let h = minHour; h <= maxHour; h++) html += `<div class="tg-hour-label">${tgPad(h)}:00</div>`;
    html += '</div>';
    gridDays.forEach((dd, i) => {
        const ymd = ymds[i];
        const rec = recessForYmd(ymd);
        html += `<div class="tg-col ${ymd === todayYmd ? 'is-today' : ''} ${rec ? 'is-recess' : ''}"
            onclick="tgSlotClick(event,'${ymd}',${minHour})" ${rec ? `title="Recesso: ${escAttr(rec.title)}"` : ''}>`;
        tgLayoutDay(timed[ymd]).forEach(it => { html += tgEventHtml(it, minHour, today); });
        if (ymd === todayYmd) {
            const nowMin = tgMinutes(new Date());
            if (nowMin >= minHour * 60 && nowMin < (maxHour + 1) * 60) {
                html += `<div class="tg-now" style="top:${(nowMin - minHour * 60) * TG_HOUR_PX / 60}px;"></div>`;
            }
        }
        html += '</div>';
    });
    html += '</div></div></div></div>';
    container.innerHTML = html;

    // Rolagem: na troca de visão/Hoje vai para a hora atual (ou 08:00); ao navegar mantém onde estava.
    const body = document.getElementById('tg-body');
    if (body) {
        if (tgScrollPending || prevScroll == null) {
            const focusMin = ymds.indexOf(todayYmd) !== -1 ? Math.max(tgMinutes(new Date()) - 90, 0) : 8 * 60 - 30;
            body.scrollTop = Math.max(0, (Math.max(focusMin, minHour * 60) - minHour * 60) * TG_HOUR_PX / 60);
            tgScrollPending = false;
        } else {
            body.scrollTop = prevScroll;
        }
    }
}

// Reunião da Agenda pelo Planejamento: fecha o detalhe e abre o formulário da Agenda.
function editMeetingFromPlanning(id) {
    const info = document.getElementById('calInfoModal');
    const open = () => openMeetingModal(id);
    if (info && info.classList.contains('show')) {
        info.addEventListener('hidden.bs.modal', open, { once: true });
        bootstrap.Modal.getOrCreateInstance(info).hide();
    } else {
        open();
    }
}

// Exclui a reunião (ou parte da série) sem abrir o formulário.
function deleteMeetingFromPlanning(id) {
    fetch(BASE + 'agenda/get/' + id, { headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            if (!d || !d.meeting) { alert((d && d.error) || 'Reunião não encontrada.'); return; }
            const m = d.meeting;
            deleteMeetingById(id, {
                hasGoogleEvent: !!m.google_event_id,
                seriesHasGoogle: !!m.series_has_google,
                recurrenceGroup: m.recurrence_group || null,
            });
        })
        .catch(() => alert('Não foi possível carregar a reunião.'));
}

// Detalhes de uma reunião da Agenda ou de um evento do Google.
function showCalEventInfo(kind, id) {
    const titleEl = document.getElementById('calInfoTitle');
    const bodyEl = document.getElementById('calInfoBody');
    const footEl = document.getElementById('calInfoFooter');
    const row = (icon, text) => text ? `<div class="mb-2"><i class="bi ${icon} text-muted me-2"></i>${text}</div>` : '';
    const fmtRange = (a, b) => {
        const da = parseLocalDt(a), db = parseLocalDt(b);
        const day = da.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
        return day + ' · ' + hhmm(da) + '–' + hhmm(db);
    };
    let btns = '';

    if (kind === 'meeting') {
        const m = calendarMeetings.find(x => String(x.id) === String(id));
        if (!m) return;
        titleEl.innerHTML = '<i class="bi bi-camera-video text-primary"></i> ' + escHtml(m.title);
        bodyEl.innerHTML =
            row('bi-clock', escHtml(fmtRange(m.meeting_at, m.end_at))) +
            row('bi-tag', escHtml(m.type_label) + ' · ' + escHtml(m.status_label)) +
            row('bi-person-badge', m.client ? 'Cliente: ' + escHtml(m.client) : '') +
            row('bi-person', m.assigned_name ? 'Responsável: ' + escHtml(m.assigned_name) : '') +
            row('bi-people', (m.participants || []).length ? 'Participantes: ' + escHtml(m.participants.join(', ')) : '');
        if (m.recurrence_group) bodyEl.innerHTML += row('bi-arrow-repeat', 'Reunião recorrente (faz parte de uma série)');
        if (m.meet_link) btns += `<a class="btn btn-sm btn-primary" href="${escAttr(m.meet_link)}" target="_blank" rel="noopener"><i class="bi bi-camera-video"></i> Entrar na reunião</a>`;
        // Editar e excluir pelo Planejamento: mesmo formulário da Agenda.
        if (CAN_OPEN_AGENDA && typeof openMeetingModal === 'function') {
            btns += `<button type="button" class="btn btn-sm btn-outline-primary" onclick="editMeetingFromPlanning(${Number(m.id)})"><i class="bi bi-pencil"></i> Editar</button>`
                + `<button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteMeetingFromPlanning(${Number(m.id)})"><i class="bi bi-trash"></i> Excluir</button>`;
        } else if (CAN_OPEN_AGENDA) {
            btns += `<a class="btn btn-sm btn-outline-secondary" href="${BASE}agenda"><i class="bi bi-calendar-event"></i> Abrir na Agenda</a>`;
        }
    } else if (kind === 'unavail') {
        const u = calendarUnavail.find(x => String(x.id) === String(id));
        if (!u) return;
        titleEl.innerHTML = '<i class="bi bi-slash-circle text-secondary"></i> ' + escHtml(u.user_name) + ' · indisponível';
        bodyEl.innerHTML =
            row('bi-clock', escHtml(unavailWhenLabel(u))) +
            (u.is_recurring ? row('bi-arrow-repeat', 'Ocorrência de ' + escHtml(dmyFromDt(u.start_at)) + ' (editar ou excluir vale para a série toda)') : '') +
            row('bi-chat-left-text', escHtml(u.reason));
        if (u.can_manage) btns += `<button type="button" class="btn btn-sm btn-outline-primary" onclick="editUnavail(${Number(u.id)})"><i class="bi bi-pencil"></i> Editar</button>`
            + `<button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteUnavail(${Number(u.id)})"><i class="bi bi-trash"></i> Excluir</button>`;
    } else {
        const g = googleEvents.find(x => String(x.id) === String(id));
        if (!g) return;
        titleEl.innerHTML = '<i class="bi bi-google"></i> ' + escHtml(g.title);
        bodyEl.innerHTML = (g.all_day
            ? row('bi-clock', 'Dia inteiro · ' + escHtml(g.start_date.split('-').reverse().join('/')) + (g.end_date !== g.start_date ? ' a ' + escHtml(g.end_date.split('-').reverse().join('/')) : ''))
            : row('bi-clock', escHtml(fmtRange(g.start, g.end)))) +
            row('bi-geo-alt', escHtml(g.location)) +
            '<div class="text-muted small mt-2">Evento do seu Google Agenda (somente leitura).</div>';
        if (g.meet_link) btns += `<a class="btn btn-sm btn-primary" href="${escAttr(g.meet_link)}" target="_blank" rel="noopener"><i class="bi bi-camera-video"></i> Entrar (Meet)</a>`;
        if (g.html_link) btns += `<a class="btn btn-sm btn-outline-secondary" href="${escAttr(g.html_link)}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Abrir no Google</a>`;
    }
    footEl.innerHTML = btns + '<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('calInfoModal')).show();
}

// === INIT QUILL ===
function quillImageHandler() {
    const input = document.createElement('input');
    input.setAttribute('type', 'file');
    input.setAttribute('accept', 'image/*');
    input.click();
    input.onchange = () => {
        const file = input.files[0];
        if (file) uploadImageToServer(file);
    };
}

function uploadImageToServer(file) {
    const formData = new FormData();
    formData.append('image', file);
    fetch(BASE + 'planning/uploadImage/' + (currentCardId || 0), {
        method: 'POST',
        body: formData,
        headers: {'X-Requested-With': 'XMLHttpRequest'}
    })
    .then(r => r.json())
    .then(data => {
        if (data.success && data.url) {
            const range = quill.getSelection(true);
            quill.insertEmbed(range.index, 'image', data.url);
            quill.setSelection(range.index + 1);
        } else {
            alert('Erro ao enviar imagem: ' + (data.error || 'Erro desconhecido'));
        }
    })
    .catch(err => {
        console.error('Erro upload imagem:', err);
        alert('Erro ao enviar imagem para o servidor.');
    });
}

document.getElementById('cardDetailModal').addEventListener('shown.bs.modal', function() {
    if (!quill) {
        quill = new Quill('#quill-editor', {
            theme: 'snow',
            modules: {
                toolbar: {
                    container: [
                        [{'header':[1,2,3,false]}],
                        ['bold','italic','underline','strike'],
                        [{'list':'ordered'},{'list':'bullet'}],
                        ['blockquote','code-block'],
                        ['link','image'],
                        [{'color':[]},{'background':[]}],
                        ['clean']
                    ],
                    handlers: {
                        image: quillImageHandler
                    }
                },
                clipboard: {
                    matchVisual: false
                }
            },
            placeholder: 'Escreva aqui... (texto, imagens, tabelas, listas...)'
        });

        // Interceptar imagens coladas (paste) e arrastadas (drop)
        quill.root.addEventListener('paste', function(e) {
            const clipboardData = e.clipboardData || window.clipboardData;
            if (!clipboardData) return;
            const items = clipboardData.items;
            for (let i = 0; i < items.length; i++) {
                if (items[i].type.indexOf('image') !== -1) {
                    e.preventDefault();
                    e.stopPropagation();
                    const file = items[i].getAsFile();
                    if (file) uploadImageToServer(file);
                    return;
                }
            }
        });

        quill.root.addEventListener('drop', function(e) {
            const files = e.dataTransfer ? e.dataTransfer.files : [];
            for (let i = 0; i < files.length; i++) {
                if (files[i].type.indexOf('image') !== -1) {
                    e.preventDefault();
                    e.stopPropagation();
                    uploadImageToServer(files[i]);
                    return;
                }
            }
        });
    }
    // Setar conteúdo após Quill estar pronto
    if (window._pendingDescription !== undefined) {
        quill.root.innerHTML = window._pendingDescription;
        delete window._pendingDescription;
    }
});
</script>

<!-- Filtros de múltipla escolha -->
<style>
.multi-filter .dropdown-toggle { min-width: 160px; }
.multi-filter .dropdown-item:active { background: #e9ecef; color: inherit; }
.multi-filter .dropdown-menu label:hover { background: #f5f7fa; border-radius: 4px; }
/* Celular estreito (ex.: 320px): o min-width de 160px estourava a coluna col-6 e
   a página ganhava rolagem lateral (o navegador reduzia o zoom e o modal do card
   ficava maior que a tela). O rótulo encolhe com reticências. */
@media (max-width: 767.98px) {
    .multi-filter .dropdown-toggle { min-width: 0; }
    .multi-filter .dropdown-toggle > span { display: inline-block; max-width: calc(100% - 14px); overflow: hidden; text-overflow: ellipsis; vertical-align: middle; }
}
</style>
<script>
(function () {
    // Atualiza o texto do botão de cada filtro de múltipla escolha.
    function updateLabel(dropdown) {
        var span = dropdown.querySelector('.dropdown-toggle span');
        var checks = dropdown.querySelectorAll('.mf-check');
        var selected = Array.prototype.filter.call(checks, function (c) { return c.checked; });
        // Opção especial "Sem responsável" (mf-none) conta junto no rótulo.
        var noneEl = dropdown.querySelector('.mf-none');
        var noneOn = !!(noneEl && noneEl.checked);
        var count = selected.length + (noneOn ? 1 : 0);
        if (count === 0) {
            span.textContent = span.getAttribute('data-ph');
        } else if (count === 1) {
            // Mostra o próprio nome quando só há um selecionado
            var only = noneOn ? noneEl : selected[0];
            var lbl = only.parentElement.querySelector('span');
            span.textContent = lbl ? lbl.textContent.trim() : ('1 ' + span.getAttribute('data-single'));
        } else {
            span.textContent = count + ' ' + span.getAttribute('data-plural');
        }
    }

    // Sincroniza o estado do "Selecionar todos" com os itens do filtro.
    function syncMaster(dropdown) {
        var master = dropdown.querySelector('.mf-all');
        if (!master) return;
        var checks = dropdown.querySelectorAll('.mf-check');
        var total = checks.length;
        var selected = Array.prototype.filter.call(checks, function (c) { return c.checked; }).length;
        master.checked = (total > 0 && selected === total);
        master.indeterminate = (selected > 0 && selected < total);
    }

    document.querySelectorAll('.multi-filter').forEach(function (dropdown) {
        updateLabel(dropdown);
        syncMaster(dropdown);

        // "Selecionar todos": marca/desmarca todos os itens de uma vez.
        var master = dropdown.querySelector('.mf-all');
        if (master) {
            master.addEventListener('change', function () {
                dropdown.querySelectorAll('.mf-check').forEach(function (chk) { chk.checked = master.checked; });
                master.indeterminate = false;
                updateLabel(dropdown);
            });
        }

        // Item individual: atualiza rótulo e o estado do "Selecionar todos".
        dropdown.querySelectorAll('.mf-check').forEach(function (chk) {
            chk.addEventListener('change', function () {
                updateLabel(dropdown);
                syncMaster(dropdown);
            });
        });

        // Opção "Sem responsável": só atualiza o rótulo (não entra no "selecionar todos").
        var noneEl = dropdown.querySelector('.mf-none');
        if (noneEl) {
            noneEl.addEventListener('change', function () { updateLabel(dropdown); });
        }
    });
})();
</script>

<?php require __DIR__ . '/_mobile_script.php'; ?>
<script src="<?= baseUrl('assets/js/recurrence-scope.js') ?>?v=<?= @filemtime(PUBLIC_PATH . '/assets/js/recurrence-scope.js') ?: 1 ?>"></script>
<?php
// Formulário de reunião da Agenda (o mesmo arquivo), para editar e excluir
// reuniões pelo calendário e pela faixa "Suas próximas reuniões".
if (!empty($meetingModal)) {
    $team = $meetingModal['team'];
    $leads = $meetingModal['leads'];
    $companies = $meetingModal['companies'];
    $participants = $meetingModal['participants'];
    require APP_PATH . '/views/agenda/_modal.php';
?>
<script>
// Salvou ou excluiu uma reunião pelo Planejamento: atualiza o que mostra reuniões.
window.onMeetingSaved = function () {
    const info = document.getElementById('calInfoModal');
    if (info) bootstrap.Modal.getOrCreateInstance(info).hide();
    const calView = document.getElementById('calendar-view');
    if (calView && calView.style.display !== 'none' && typeof loadCalendar === 'function') {
        loadCalendar();
        if (typeof showToast === 'function') showToast('Reunião atualizada.');
        return;
    }
    location.reload();
};
</script>
<?php } ?>
<?php require APP_PATH . '/views/layouts/footer.php'; ?>
