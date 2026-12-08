<?php $pageTitle = 'Performance Operacional - ON Solutions Helpdesk'; $currentPage = 'performance_operacional'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<?php
$statusLabels = [
    'open' => 'Aberto',
    'in_progress' => 'Em andamento',
    'em_revisao_interna' => 'Em Revisão',
    'waiting_client' => 'Aguardando',
    'em_homologacao' => 'Homologação',
    'aprovado_producao' => 'Aprov. Produção',
    'completed' => 'Concluído',
    'denied' => 'Negado',
    'archived' => 'Arquivado',
];
$statusColors = [
    'open' => '#1565c0',
    'in_progress' => '#e65100',
    'em_revisao_interna' => '#5c6bc0',
    'waiting_client' => '#7b1fa2',
    'em_homologacao' => '#0097a7',
    'aprovado_producao' => '#8bc34a',
    'completed' => '#2e7d32',
    'denied' => '#d84315',
    'archived' => '#546e7a',
];

// Formata uma quantidade de horas como "Xh" ou "Yd" (dias) quando >= 24h.
// null = sem tickets elegíveis para o cálculo -> exibe "—" (não "0h").
$fmtDuration = function ($hours) {
    if ($hours === null) {
        return '—';
    }
    $hours = (float)$hours;
    if ($hours >= 24) {
        return rtrim(rtrim(number_format(round($hours / 24, 1), 1, '.', ''), '0'), '.') . 'd';
    }
    return rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.') . 'h';
};
// Taxa de conclusão: null = sem base de cálculo (sem admitidos) -> "—".
$fmtRate = function ($rate) {
    return $rate === null ? '—' : ($rate . '%');
};

// Cabeçalho e filtros no mesmo formato do Dashboard Comercial (Performance > Comercial).
$fmtDate = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
$who = 'Toda a equipe';
foreach (($attendants ?? []) as $att) if ((string) ($filterUserId ?? '') !== '' && (int) $filterUserId === (int) $att['id']) $who = $att['name'];
if (empty($isAdmin) && !empty($user['name'])) $who = $user['name'];
$presets = CommercialDashboardRules::periodPresets();
$activePreset = CommercialDashboardRules::activePreset($presets, (string) $startDate, (string) $endDate);
$bar = fn($v, $base) => CommercialDashboardRules::barPercent($v, $base);
$admitted = (int) $metrics['admitted'];
require_once APP_PATH . '/views/layouts/_dashboard_panels.php';
?>

<div class="main-content">
    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="cd-title mb-0">
                Performance Operacional
                <i class="bi bi-info-circle text-muted" style="font-size:0.8rem; cursor:help;"
                   title="Os indicadores de admissão, tratamento e taxa de conclusão consideram o momento em que cada demanda entra em trabalho (admissão). Demandas anteriores ao início da medição não têm esse marco e entram apenas onde há data registrada (ex.: Tempo Médio Total)."></i>
            </h4>
            <div class="cd-subtitle" id="cd-subtitle"><?= escape($fmtDate($startDate) . ' a ' . $fmtDate($endDate)) ?> · <?= escape($who) ?></div>
            <div class="cd-subtitle">Fluxo real: criação &rarr; admissão &rarr; tratamento &rarr; conclusão.</div>
        </div>
        <a href="<?= baseUrl('tickets') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-arrow-left"></i> Demandas</a>
    </div>

    <!-- Filtros -->
    <form method="GET" class="cd-filters mb-3" id="cd-filters">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="cd-seg" role="group" aria-label="Período">
                <?php foreach ($presets as $label => $range): ?>
                <a class="<?= $activePreset === $label ? 'active' : '' ?>" data-preset="<?= escape($label) ?>"
                   href="?<?= escape(http_build_query(array_filter(['start' => $range[0], 'end' => $range[1], 'user_id' => !empty($isAdmin) && $filterUserId ? $filterUserId : null]))) ?>"><?= escape($label) ?></a>
                <?php endforeach; ?>
            </div>
            <input type="date" name="start" class="form-control form-control-sm cd-input" value="<?= escape($startDate) ?>" aria-label="Início">
            <input type="date" name="end" class="form-control form-control-sm cd-input" value="<?= escape($endDate) ?>" aria-label="Fim">
            <?php if (!empty($isAdmin)): ?>
            <select name="user_id" class="form-select form-select-sm cd-input" aria-label="Atendente" id="cd-user">
                <option value="">Toda a equipe</option>
                <?php foreach ($attendants as $att): ?>
                <option value="<?= $att['id'] ?>" <?= ($filterUserId ?? '') == $att['id'] ? 'selected' : '' ?>><?= escape($att['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">Filtrar</button>
            <a href="<?= baseUrl('tickets/performance') ?>" class="btn btn-sm btn-outline-secondary bg-white">Limpar</a>
        </div>
    </form>

    <?php $legacyTotal = (int)($metrics['completed_legacy'] ?? 0); ?>
    <?php if ($legacyTotal > 0): ?>
    <!-- Aviso: concluídos sem data de admissão (legados/saltos) -->
    <div class="alert alert-warning d-flex align-items-start gap-2 py-2 px-3 mb-3" role="alert" style="font-size:0.85rem;border-radius:14px;">
        <i class="bi bi-info-circle-fill mt-1"></i>
        <div>
            <strong><?= $legacyTotal ?></strong> ticket<?= $legacyTotal > 1 ? 's' : '' ?> concluído<?= $legacyTotal > 1 ? 's' : '' ?> no período <strong>sem data de admissão registrada</strong>
            (demandas anteriores ao início da medição ou concluídas sem passar por "Em andamento").
            Esses tickets entram no <em>Tempo Médio Total</em>, mas ficam de fora dos indicadores de
            <em>admissão</em>, <em>tratamento</em> e da <em>taxa de conclusão</em> — por isso pode haver
            profissionais com "Concluídos" maior que "Admitidos". Os indicadores completos passam a valer
            para as demandas tratadas a partir do início da medição.
        </div>
    </div>
    <?php endif; ?>

    <!-- Painéis -->
    <div class="row g-3 mb-3">
        <!-- Demandas -->
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-tickets">
                <header class="cd-head">
                    <div><h6 class="cd-h">Demandas</h6><div class="cd-src">Fonte: Demandas (tickets) do período</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-tickets-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-tickets-body">
                    <div class="cd-hero"><span class="cd-hero-v<?= $admitted === 0 ? ' is-zero' : '' ?>" data-metric="admitted"><?= $admitted ?></span><span class="cd-hero-u">recebidos / admitidos</span></div>
                    <?php
                    cdRow('Concluídos', (string) (int) $metrics['completed'], $bar($metrics['completed'], $admitted), null, 'completed');
                    cdRow('Pendentes (acumulado)', (string) (int) $metrics['pending'], null, 'Em aberto, criados até o fim do período', 'pending');
                    cdRow('Taxa de conclusão', $fmtRate($metrics['completion_rate']), null, 'Concluídos (admitidos) ÷ recebidos/admitidos', 'completion_rate');
                    ?>
                </div>
            </section>
        </div>

        <!-- Tempos médios -->
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-times">
                <header class="cd-head">
                    <div><h6 class="cd-h">Tempos médios</h6><div class="cd-src">Fonte: datas de criação, admissão e conclusão</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-times-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-times-body">
                    <?php $totalTime = $fmtDuration($metrics['avg_total_hours']); ?>
                    <div class="cd-hero"><span class="cd-hero-v<?= $totalTime === '—' ? ' is-zero' : '' ?>" data-metric="avg_total"><?= escape($totalTime) ?></span><span class="cd-hero-u">tempo médio total</span><span class="cd-hero-n">· Criação → conclusão</span></div>
                    <?php
                    cdRow('Tempo médio de admissão', $fmtDuration($metrics['avg_admission_hours']), null, 'Criação → admissão', 'avg_admission');
                    cdRow('Tempo médio de tratamento', $fmtDuration($metrics['avg_treatment_hours']), null, 'Admissão → conclusão', 'avg_treatment');
                    ?>
                </div>
            </section>
        </div>
    </div>

    <div class="row g-3">
        <!-- Distribuição por Status -->
        <div class="col-lg-4">
            <section class="cd-panel" id="panel-status">
                <header class="cd-head">
                    <div><h6 class="cd-h" title="Tickets criados dentro do período selecionado, agrupados por status">Distribuição por status</h6><div class="cd-src">Fonte: tickets criados no período</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-status-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-status-body">
                    <?php if (empty($statusDist)): ?>
                    <p class="text-muted text-center small py-3 mb-0">Nenhum ticket no período.</p>
                    <?php else: $totalDist = array_sum(array_column($statusDist, 'total')); ?>
                    <div class="cd-hero"><span class="cd-hero-v" data-metric="status_total"><?= (int) $totalDist ?></span><span class="cd-hero-u">tickets no período</span></div>
                    <?php foreach ($statusDist as $sd):
                        $pct = $totalDist > 0 ? round($sd['total'] / $totalDist * 100, 1) : 0;
                        $color = $statusColors[$sd['status']] ?? '#666';
                        $label = $statusLabels[$sd['status']] ?? $sd['status'];
                    ?>
                    <div class="cd-row" data-status="<?= escape($sd['status']) ?>">
                        <div class="cd-row-l">
                            <div class="cd-row-t"><span class="d-inline-block rounded-circle me-1" style="width:8px;height:8px;background:<?= $color ?>;"></span><?= escape($label) ?></div>
                            <div class="cd-row-s"><?= str_replace('.', ',', (string) $pct) ?>% do período</div>
                        </div>
                        <div class="cd-bar" aria-hidden="true"><span style="width:<?= max(0, min(100, $pct)) ?>%;background:<?= $color ?>"></span></div>
                        <div class="cd-row-v"><?= (int) $sd['total'] ?></div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- Tabela por Profissional -->
        <div class="col-lg-8">
            <div class="card cd-card h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                    <h6 class="cd-h"><i class="bi bi-people"></i> Comparativo por profissional</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0 align-middle" style="font-size:0.8rem;" id="perf-op-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Profissional</th>
                                    <th class="text-center" title="Recebidos / Admitidos">Admitidos</th>
                                    <th class="text-center" style="color:#2e7d32">Concluídos</th>
                                    <th class="text-center" style="color:#b7791f">Pendentes</th>
                                    <th class="text-center" style="color:#c62828">Atrasados</th>
                                    <th class="text-center" title="Taxa de conclusão">Conclusão</th>
                                    <th class="text-center" title="Criação &rarr; Admissão">T. Admissão</th>
                                    <th class="text-center" title="Admissão &rarr; Conclusão">T. Tratamento</th>
                                    <th class="text-center" title="Criação &rarr; Conclusão">T. Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($byAttendant)): ?>
                                <tr><td colspan="9" class="text-center text-muted py-3">Nenhum dado no período.</td></tr>
                                <?php else: ?>
                                <?php foreach ($byAttendant as $att): $rate = $att['completion_rate']; ?>
                                <tr>
                                    <td class="fw-medium"><?= escape($att['user_name']) ?></td>
                                    <td class="text-center"><?= (int)$att['admitted'] ?></td>
                                    <td class="text-center fw-medium" style="color:#2e7d32"><?= (int)$att['completed'] ?></td>
                                    <td class="text-center" style="color:#b7791f"><?= (int)$att['pending'] ?></td>
                                    <td class="text-center">
                                        <?php if ((int)$att['overdue'] > 0): ?>
                                        <span class="fw-bold" style="color:#c62828"><?= (int)$att['overdue'] ?></span>
                                        <?php else: ?>
                                        <span class="text-muted">0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($rate === null): ?><span class="text-muted">—</span>
                                        <?php else: ?><span class="badge <?= $rate >= 50 ? 'bg-success' : ($rate >= 25 ? 'bg-warning text-dark' : 'bg-secondary') ?>"><?= $fmtRate($rate) ?></span><?php endif; ?>
                                    </td>
                                    <td class="text-center"><?= $fmtDuration($att['avg_admission_hours']) ?></td>
                                    <td class="text-center"><?= $fmtDuration($att['avg_treatment_hours']) ?></td>
                                    <td class="text-center"><?= $fmtDuration($att['avg_total_hours']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
