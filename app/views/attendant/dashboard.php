<?php $pageTitle = 'Dashboard - ON Solutions Helpdesk'; $currentPage = 'dashboard'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>
<?php
// Layout em painéis, igual ao Dashboard Comercial (Performance > Comercial).
require_once APP_PATH . '/views/layouts/_dashboard_panels.php';
$bar = fn($v, $base) => CommercialDashboardRules::barPercent($v, $base);
$active = [
    'open' => ['Abertas', $counts['open'] ?? 0],
    'in_progress' => ['Em andamento', $counts['in_progress'] ?? 0],
    'em_revisao_interna' => ['Em revisão', $counts['em_revisao_interna'] ?? 0],
    'waiting_client' => ['Aguardando cliente', $counts['waiting_client'] ?? 0],
    'em_homologacao' => ['Em homologação', $counts['em_homologacao'] ?? 0],
    'aprovado_producao' => ['Aprovadas para produção', $counts['aprovado_producao'] ?? 0],
];
$activeTotal = array_sum(array_map(fn($a) => (int) $a[1], $active));
$closedTotal = (int) ($counts['completed'] ?? 0) + (int) ($counts['denied'] ?? 0);
?>

<div class="main-content">
    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="cd-title mb-0">Olá, <?= escape($user['name']) ?>!</h4>
            <div class="cd-subtitle" id="cd-subtitle">Painel do Atendente · <?= escape(date('d/m/Y')) ?></div>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= baseUrl('tickets/kanban') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-kanban"></i> <span class="d-none d-sm-inline">Kanban</span></a>
            <a href="<?= baseUrl('tickets') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-list"></i> <span class="d-none d-sm-inline">Lista</span></a>
        </div>
    </div>

    <?php require APP_PATH . '/views/planning/_pending_client_banner.php'; ?>

    <!-- Painéis -->
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-active">
                <header class="cd-head">
                    <div><h6 class="cd-h">Minhas demandas em aberto</h6><div class="cd-src">Fonte: Demandas atribuídas a você</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-active-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-active-body">
                    <div class="cd-hero"><span class="cd-hero-v<?= $activeTotal === 0 ? ' is-zero' : '' ?>" data-metric="active_total"><?= $activeTotal ?></span><span class="cd-hero-u">demandas em aberto</span></div>
                    <?php foreach ($active as $key => [$label, $n]) cdRow($label, (string) (int) $n, $bar($n, $activeTotal), null, $key); ?>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-closed">
                <header class="cd-head">
                    <div><h6 class="cd-h">Encerradas e mensagens</h6><div class="cd-src">Fonte: Demandas e conversas das demandas</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-closed-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-closed-body">
                    <div class="cd-hero"><span class="cd-hero-v<?= (int) ($counts['completed'] ?? 0) === 0 ? ' is-zero' : '' ?>" data-metric="completed"><?= (int) ($counts['completed'] ?? 0) ?></span><span class="cd-hero-u">concluídas</span></div>
                    <?php
                    cdRow('Negadas', (string) (int) ($counts['denied'] ?? 0), $bar($counts['denied'] ?? 0, $closedTotal), null, 'denied');
                    cdRow('Mensagens não lidas', (string) (int) $unreadMessages, null, null, 'unread', '', (int) $unreadMessages > 0 ? 'text-danger' : '');
                    ?>
                </div>
            </section>
        </div>
    </div>

    <div class="card cd-card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h6 class="cd-h">Últimas demandas</h6>
            <a href="<?= baseUrl('tickets') ?>" class="cd-link mt-0">Ver todas</a>
        </div>
        <div class="card-body p-0">
            <!-- Desktop -->
            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover mb-0" style="font-size:0.85rem;">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Título</th>
                            <th>Cliente</th>
                            <th>Status</th>
                            <th>Prioridade</th>
                            <th>Atualizado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($tickets, 0, 15) as $t): ?>
                        <tr>
                            <td><?= $t['id'] ?></td>
                            <td class="text-truncate" style="max-width:180px"><?= escape($t['title']) ?></td>
                            <td><?= escape($t['client_name']) ?></td>
                            <td><span class="badge-status badge-<?= $t['status'] ?>"><?= statusLabel($t['status']) ?></span></td>
                            <td><span class="priority-<?= $t['priority'] ?>"><?= priorityLabel($t['priority']) ?></span></td>
                            <td><?= timeAgo($t['updated_at']) ?></td>
                            <td><a href="<?= baseUrl('tickets/show/' . $t['id']) ?>" class="btn btn-sm btn-outline-primary">Ver</a></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($tickets)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">Nenhuma demanda encontrada.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <!-- Mobile -->
            <div class="d-md-none p-3">
                <?php foreach (array_slice($tickets, 0, 15) as $t): ?>
                <a href="<?= baseUrl('tickets/show/' . $t['id']) ?>" class="d-block text-decoration-none mb-2 p-3 border rounded-3">
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <span class="fw-medium text-dark text-truncate">#<?= $t['id'] ?> <?= escape($t['title']) ?></span>
                    </div>
                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <span class="badge-status badge-<?= $t['status'] ?>"><?= statusLabel($t['status']) ?></span>
                        <span class="priority-<?= $t['priority'] ?>" style="font-size:0.75rem"><?= priorityLabel($t['priority']) ?></span>
                        <span class="text-muted" style="font-size:0.72rem"><?= escape($t['client_name']) ?></span>
                    </div>
                </a>
                <?php endforeach; ?>
                <?php if (empty($tickets)): ?>
                <p class="text-center text-muted py-4">Nenhuma demanda encontrada.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
