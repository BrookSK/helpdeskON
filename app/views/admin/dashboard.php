<?php $pageTitle = 'Admin Dashboard - ON Solutions Helpdesk'; $currentPage = 'dashboard'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>
<?php
// Layout em painéis, igual ao Dashboard Comercial (Performance > Comercial).
require_once APP_PATH . '/views/layouts/_dashboard_panels.php';
$bar = fn($v, $base) => CommercialDashboardRules::barPercent($v, $base);
$active = [
    'open' => ['Abertas', $counts['open'] ?? 0],
    'in_progress' => ['Em andamento', $counts['in_progress'] ?? 0],
    'em_revisao_interna' => ['Em revisão interna', $counts['em_revisao_interna'] ?? 0],
    'em_homologacao' => ['Em homologação', $counts['em_homologacao'] ?? 0],
    'aprovado_producao' => ['Aprovadas para produção', $counts['aprovado_producao'] ?? 0],
];
$activeTotal = array_sum(array_map(fn($a) => (int) $a[1], $active));

// Configuração visual por status. Em aberto/andamento = urgência de desenvolvimento
// (vermelho). Em homologação = já finalizado, apenas aguardando validação (azul).
$overdueGroups = $overdueByStatus ?? [];
$overdueTotal = 0;
foreach ($overdueGroups as $groupCards) $overdueTotal += count($groupCards);
$overdueStatusMeta = [
    'open' => ['color' => '#dc3545', 'badge' => 'bg-danger-subtle text-danger', 'icon' => 'bi-inbox'],
    'in_progress' => ['color' => '#fd7e14', 'badge' => 'bg-warning-subtle text-warning', 'icon' => 'bi-gear'],
    'em_revisao_interna' => ['color' => '#6f42c1', 'badge' => 'bg-secondary-subtle text-secondary', 'icon' => 'bi-search'],
    'waiting_client' => ['color' => '#20c997', 'badge' => 'bg-success-subtle text-success', 'icon' => 'bi-hourglass-split'],
    'em_homologacao' => ['color' => '#0d6efd', 'badge' => 'bg-primary-subtle text-primary', 'icon' => 'bi-clipboard-check'],
];
?>

<div class="main-content">
    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="cd-title mb-0">Painel Administrativo</h4>
            <div class="cd-subtitle" id="cd-subtitle">Visão geral do sistema · <?= escape(date('d/m/Y')) ?></div>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= baseUrl('tickets/kanban') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-kanban"></i> Kanban</a>
            <a href="<?= baseUrl('tickets') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-list"></i> Demandas</a>
        </div>
    </div>

    <?php if ($msg = flash('success')): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= escape($msg) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <?php require APP_PATH . '/views/planning/_pending_client_banner.php'; ?>

    <!-- Painéis -->
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-active">
                <header class="cd-head">
                    <div><h6 class="cd-h">Demandas em aberto</h6><div class="cd-src">Fonte: Demandas (todas as empresas)</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-active-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-active-body">
                    <div class="cd-hero"><span class="cd-hero-v<?= $activeTotal === 0 ? ' is-zero' : '' ?>" data-metric="active_total"><?= $activeTotal ?></span><span class="cd-hero-u">demandas em aberto</span><span class="cd-hero-n">· Ainda não concluídas</span></div>
                    <?php foreach ($active as $key => [$label, $n]) cdRow($label, (string) (int) $n, $bar($n, $activeTotal), null, $key); ?>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-people">
                <header class="cd-head">
                    <div><h6 class="cd-h">Clientes, equipe e prazos</h6><div class="cd-src">Fonte: Usuários e Planejamento</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-people-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-people-body">
                    <div class="cd-hero"><span class="cd-hero-v<?= (int) $totalClients === 0 ? ' is-zero' : '' ?>" data-metric="clients"><?= (int) $totalClients ?></span><span class="cd-hero-u">clientes</span></div>
                    <?php
                    cdRow('Atendentes', (string) (int) $totalAttendants, null, null, 'attendants');
                    cdRow('Demandas em atraso', (string) $overdueTotal, null, 'Prazo vencido no Planejamento', 'overdue', '', $overdueTotal > 0 ? 'text-danger' : '');
                    ?>
                </div>
            </section>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <section class="cd-panel p-0 overflow-hidden" id="panel-overdue">
                <header class="cd-head px-3 pt-3 pb-2">
                    <div><h6 class="cd-h"><i class="bi bi-exclamation-triangle text-danger me-1"></i> Demandas em atraso</h6><div class="cd-src">Por status, com o prazo e o responsável</div></div>
                    <?php if ($overdueTotal > 0): ?><span class="badge bg-danger"><?= $overdueTotal ?></span><?php endif; ?>
                </header>
                <?php if ($overdueTotal > 0): ?>
                    <?php foreach ($overdueGroups as $status => $groupCards): ?>
                    <?php $meta = $overdueStatusMeta[$status] ?? ['color' => '#6c757d', 'badge' => 'bg-secondary-subtle text-secondary', 'icon' => 'bi-tag']; ?>
                    <div class="px-3 py-2 bg-light d-flex justify-content-between align-items-center border-top border-bottom">
                        <span class="fw-semibold text-dark" style="font-size:0.8rem">
                            <i class="bi <?= $meta['icon'] ?>" style="color:<?= $meta['color'] ?>"></i>
                            <?= statusLabel($status) ?>
                            <?php if ($status === 'em_homologacao'): ?>
                            <span class="text-muted fw-normal" style="font-size:0.7rem">(aguardando validação)</span>
                            <?php elseif ($status === 'waiting_client'): ?>
                            <span class="text-muted fw-normal" style="font-size:0.7rem">(aguardando cliente)</span>
                            <?php elseif ($status === 'em_revisao_interna'): ?>
                            <span class="text-muted fw-normal" style="font-size:0.7rem">(em revisão)</span>
                            <?php endif; ?>
                        </span>
                        <span class="badge <?= $meta['badge'] ?>" style="font-size:0.7rem"><?= count($groupCards) ?></span>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach ($groupCards as $card): ?>
                        <?php $link = !empty($card['ticket_ref']) ? baseUrl('tickets/show/' . $card['ticket_ref']) : baseUrl('planning'); ?>
                        <a href="<?= $link ?>" class="list-group-item list-group-item-action px-3 py-2" style="border-left:3px solid <?= $meta['color'] ?>;">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-truncate me-2">
                                    <span class="fw-medium text-dark"><?= escape($card['title']) ?></span>
                                    <?php if (!empty($card['company_name'])): ?>
                                    <div class="text-muted" style="font-size:0.72rem"><i class="bi bi-building"></i> <?= escape($card['company_name']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <span class="badge <?= $meta['badge'] ?> flex-shrink-0" style="font-size:0.7rem">
                                    <i class="bi bi-clock"></i> <?= date('d/m H:i', strtotime($card['due_date'])) ?>
                                </span>
                            </div>
                            <small class="text-muted"><i class="bi bi-person"></i> <?= escape($card['assigned_name'] ?? 'Não atribuído') ?></small>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                <div class="text-center text-muted py-5 border-top">
                    <i class="bi bi-check2-circle fs-2 text-success"></i>
                    <p class="mt-2 mb-0">Nenhuma demanda em atraso</p>
                </div>
                <?php endif; ?>
            </section>
        </div>
        <div class="col-lg-7">
            <section class="cd-panel p-0 overflow-hidden" id="panel-latest">
                <header class="cd-head px-3 pt-3 pb-2">
                    <div><h6 class="cd-h">Últimas demandas</h6><div class="cd-src">As 8 mais recentes</div></div>
                    <a href="<?= baseUrl('tickets') ?>" class="cd-link mt-0">Ver todas</a>
                </header>
                <div class="list-group list-group-flush border-top">
                    <?php foreach (array_slice($tickets, 0, 8) as $t): ?>
                    <a href="<?= baseUrl('tickets/show/' . $t['id']) ?>" class="list-group-item list-group-item-action px-3 py-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="text-truncate me-2">
                                <span class="fw-medium">#<?= $t['id'] ?></span>
                                <span class="text-dark"><?= escape($t['title']) ?></span>
                            </div>
                            <span class="badge-status badge-<?= $t['status'] ?>"><?= statusLabel($t['status']) ?></span>
                        </div>
                        <small class="text-muted"><?= escape($t['client_name']) ?> · <?= timeAgo($t['created_at']) ?></small>
                    </a>
                    <?php endforeach; ?>
                    <?php if (empty($tickets)): ?>
                    <div class="text-center text-muted py-4">Nenhuma demanda ainda</div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</div>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
