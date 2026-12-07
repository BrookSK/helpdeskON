<?php $pageTitle = 'Dashboard CRM'; $currentPage = 'crm_dashboard'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<div class="main-content">
    <?php
    require_once APP_PATH . '/views/layouts/_dashboard_panels.php';
    $n = fn($v) => number_format((int) $v, 0, ',', '.');
    $money = fn($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $ticket = $stats['converted'] > 0 ? $stats['converted_value'] / $stats['converted'] : 0;
    $lb = fn($v) => CommercialDashboardRules::barPercent($v, $stats['total']);
    ?>

    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="cd-title mb-0">Dashboard CRM</h4>
            <div class="cd-subtitle" id="cd-subtitle">Visão geral dos leads · e-mails e WhatsApp de <?= escape($period['label']) ?></div>
        </div>
        <a href="<?= baseUrl('crm') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-arrow-left"></i> Boards</a>
    </div>

    <!-- Leads e valores (todos os leads do CRM, sem filtro de período) -->
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-leads">
                <header class="cd-head">
                    <div><h6 class="cd-h">Leads</h6><div class="cd-src">Fonte: cards do CRM · todo o período</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-leads-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-leads-body">
                    <div class="cd-hero"><span class="cd-hero-v<?= (int) $stats['total'] === 0 ? ' is-zero' : '' ?>" data-metric="total"><?= $n($stats['total']) ?></span><span class="cd-hero-u">leads no CRM</span></div>
                    <?php
                    cdRow('Em aberto', $n($stats['open']), $lb($stats['open']), null, 'open');
                    cdRow('Convertidos', $n($stats['converted']), $lb($stats['converted']), null, 'converted');
                    cdRow('Perdidos', $n($stats['lost']), $lb($stats['lost']), null, 'lost');
                    cdRow('Com etiqueta', $n($stats['with_label']), $lb($stats['with_label']), null, 'with_label');
                    ?>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-values">
                <header class="cd-head">
                    <div><h6 class="cd-h">Valores</h6><div class="cd-src">Fonte: valor dos cards do CRM · todo o período</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-values-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-values-body">
                    <div class="cd-hero"><span class="cd-hero-v is-money<?= (float) $stats['quoted_value'] == 0 ? ' is-zero' : '' ?>" data-metric="quoted_value"><?= escape($money($stats['quoted_value'])) ?></span><span class="cd-hero-u">cotado</span><span class="cd-hero-n">· Soma de todos os cards</span></div>
                    <?php
                    cdRow('Valor convertido', $money($stats['converted_value']), null, null, 'converted_value');
                    cdRow('Valor perdido', $money($stats['lost_value']), null, null, 'lost_value');
                    cdRow('Valor recuperação/agendado', $money($stats['recovery_value']), null, null, 'recovery_value');
                    cdRow('Ticket médio', $money($ticket), null, 'Valor convertido ÷ leads convertidos', 'ticket');
                    ?>
                </div>
            </section>
        </div>
    </div>

    <!-- Métricas de E-mail (prospecção + sequências): relatório do período -->
    <?php require APP_PATH . '/views/crm/_email_report.php'; ?>

    <?php if (true): ?>

    <?php if (!empty($emailModuleReady)): ?>
    <div class="card cd-card mb-4">
        <div class="card-header"><h6 class="cd-h">E-mails: enviados x abertos x respondidos (6 meses)</h6></div>
        <div class="card-body"><canvas id="emailTrendChart" style="max-height:260px;"></canvas></div>
    </div>

    <?php if (!empty($abResults)): ?>
    <div class="card cd-card mb-4">
        <div class="card-header"><h6 class="cd-h"><i class="bi bi-shuffle"></i> Testes A/B — qual mensagem converte mais</h6></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" style="font-size:0.82rem;">
                    <thead class="table-light">
                        <tr><th>Sequência</th><th>Variante</th><th class="text-center">Enviados</th><th class="text-center">Abertura</th><th class="text-center">Resposta</th><th class="text-center">Vencedora</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($abResults as $test): ?>
                            <?php foreach (['A','B'] as $v): if (empty($test['variants'][$v])) continue; $d = $test['variants'][$v]; $isWin = ($test['winner'] === $v); ?>
                            <tr class="<?= $isWin ? 'table-success' : '' ?>">
                                <?php if ($v === 'A'): ?>
                                <td rowspan="<?= count($test['variants']) ?>"><strong><?= escape($test['sequence_name']) ?></strong><br><small class="text-muted">bloco <?= escape($test['node_id']) ?></small></td>
                                <?php endif; ?>
                                <td><span class="badge bg-<?= $v==='A'?'primary':'info' ?>">Variante <?= $v ?></span></td>
                                <td class="text-center"><?= (int)$d['sent'] ?></td>
                                <td class="text-center"><?= $d['open_rate'] ?>%</td>
                                <td class="text-center"><strong><?= $d['reply_rate'] ?>%</strong></td>
                                <td class="text-center"><?= $isWin ? '<i class="bi bi-trophy-fill text-warning"></i>' : '' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
    <?php endif; ?>

    <!-- Gráficos -->
    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card cd-card h-100">
                <div class="card-header"><h6 class="cd-h">Distribuição dos Leads</h6></div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <canvas id="pieChart" style="max-height:280px;"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card cd-card h-100">
                <div class="card-header"><h6 class="cd-h">Evolução (últimos 6 meses)</h6></div>
                <div class="card-body">
                    <canvas id="trendChart" style="max-height:280px;"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const trendData = <?= json_encode($trend) ?>;

// Gráfico de pizza: distribuição dos leads
new Chart(document.getElementById('pieChart'), {
    type: 'pie',
    data: {
        labels: ['Em Aberto', 'Convertidos', 'Perdidos'],
        datasets: [{
            data: [<?= $stats['open'] ?>, <?= $stats['converted'] ?>, <?= $stats['lost'] ?>],
            backgroundColor: ['#ff9800', '#2e7d32', '#c62828'],
            borderWidth: 1,
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { position: 'bottom' } }
    }
});

// Gráfico temporal: leads convertidos x perdidos por mês
new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
        labels: trendData.map(d => d.label),
        datasets: [
            {
                label: 'Convertidos',
                data: trendData.map(d => d.converted),
                borderColor: '#2e7d32',
                backgroundColor: 'rgba(46,125,50,0.1)',
                tension: 0.3,
                fill: true,
            },
            {
                label: 'Perdidos',
                data: trendData.map(d => d.lost),
                borderColor: '#c62828',
                backgroundColor: 'rgba(198,40,40,0.08)',
                tension: 0.3,
                fill: true,
            }
        ]
    },
    options: {
        responsive: true,
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
});

<?php if (!empty($emailModuleReady)): ?>
// Gráfico temporal de e-mails
const emailTrend = <?= json_encode($emailTrend) ?>;
new Chart(document.getElementById('emailTrendChart'), {
    type: 'bar',
    data: {
        labels: emailTrend.map(d => d.label),
        datasets: [
            { label: 'Enviados', data: emailTrend.map(d => d.sent), backgroundColor: '#1565c0' },
            { label: 'Abertos', data: emailTrend.map(d => d.opened), backgroundColor: '#00897b' },
            { label: 'Respondidos', data: emailTrend.map(d => d.replied), backgroundColor: '#2e7d32' },
        ]
    },
    options: {
        responsive: true,
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
});
<?php endif; ?>
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
