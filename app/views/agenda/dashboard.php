<?php $pageTitle = 'Dashboard Comercial'; $currentPage = 'agenda_dashboard'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<?php
// Totais: pessoas da tabela + linha "Outros" (administradores e sem responsável),
// calculados no controller (CommercialDashboardRules::totals). Assim o total é o
// mesmo das telas Dashboard CRM, Sequências e Prospecção automática.
$othersRow = $othersRow ?? null;
$totals = $totals ?? CommercialDashboardRules::totals($tableData, $othersRow);
$tableRows = $othersRow ? array_merge($tableData, [$othersRow]) : $tableData;
$fmt = fn($v) => number_format((int) $v, 0, ',', '.');
// Taxa de conversão: convertidas sobre o total que chegou a acontecer
// (realizadas + convertidas). Ao converter, a reunião sai de "realizada", então
// o denominador precisa incluir as convertidas — senão a taxa passa de 100%.
$conversionBase = $totals['realizada'] + $totals['convertida'];
$conversionRate = $conversionBase > 0 ? round(($totals['convertida'] / $conversionBase) * 100, 1) : 0;
?>

<div class="main-content">
    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="mb-0 fw-semibold"><i class="bi bi-bar-chart-line"></i> Dashboard Comercial</h5>
            <small class="text-muted">Performance de reuniões e contatos</small>
        </div>
        <a href="<?= baseUrl('agenda') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Agenda</a>
    </div>

    <!-- Filtros -->
    <div class="card mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" class="d-flex flex-wrap align-items-end gap-3">
                <div>
                    <label class="form-label small mb-0">Início</label>
                    <input type="date" name="start" class="form-control form-control-sm" value="<?= escape($startDate) ?>">
                </div>
                <div>
                    <label class="form-label small mb-0">Fim</label>
                    <input type="date" name="end" class="form-control form-control-sm" value="<?= escape($endDate) ?>">
                </div>
                <?php if ($isAdmin): ?>
                <div>
                    <label class="form-label small mb-0">Usuário</label>
                    <select name="user_id" class="form-select form-select-sm">
                        <option value="">Equipe comercial</option>
                        <?php foreach ($comerciais as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $filterUserId == $c['id'] ? 'selected' : '' ?>><?= escape($c['name']) ?> (<?= roleLabel($c['role']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-check mb-1">
                    <input class="form-check-input" type="checkbox" name="incluir_equipe" value="1" id="incEquipe" <?= !empty($includeTeam) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="incEquipe">Incluir administradores</label>
                </div>
                <?php endif; ?>
                <div>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel"></i> Filtrar</button>
                </div>
            </form>
            <div class="d-flex flex-wrap gap-1 mt-2">
                <?php foreach (($periodPresets ?? []) as $label => $range): ?>
                <a class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:.75rem"
                   href="?<?= escape(http_build_query(array_filter(['start' => $range[0], 'end' => $range[1], 'user_id' => $filterUserId ?: null, 'incluir_equipe' => !empty($includeTeam) ? 1 : null]))) ?>"><?= escape($label) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Métricas -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#1565c0"><span class="mc-v" style="color:#1565c0"><?= $totals['total_meetings'] ?></span><span class="mc-l">Reuniões</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#2e7d32"><span class="mc-v" style="color:#2e7d32"><?= $totals['realizada'] ?></span><span class="mc-l">Realizadas</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#6a1b9a"><span class="mc-v" style="color:#6a1b9a"><?= $totals['convertida'] ?></span><span class="mc-l">Convertidas</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#00897b"><span class="mc-v" style="color:#00897b"><?= $conversionRate ?>%</span><span class="mc-l">Taxa Conversão</span></div></div>
    </div>
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#e65100"><span class="mc-v" style="color:#e65100"><?= $totals['remarcada'] ?></span><span class="mc-l">Remarcadas</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#c62828"><span class="mc-v" style="color:#c62828"><?= $totals['cancelada'] ?></span><span class="mc-l">Canceladas</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#455a64"><span class="mc-v" style="color:#455a64"><?= $totals['contacts_contacted'] ?></span><span class="mc-l">Contatos Alcançados</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#455a64"><span class="mc-v" style="color:#455a64"><?= $totals['unique_contacts'] ?></span><span class="mc-l">Contatos Únicos</span></div></div>
    </div>

    <!-- Prospecção: mesmos números do Dashboard CRM, Sequências e Prospecção automática -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
        <h6 class="mb-0 small fw-semibold text-uppercase text-muted"><i class="bi bi-funnel"></i> Prospecção e e-mails</h6>
        <a href="<?= escape($crmCheckUrl ?? baseUrl('crm/dashboard')) ?>" class="small" id="crm-check-link"><i class="bi bi-box-arrow-up-right"></i> Conferir no Dashboard CRM (mesmo período)</a>
    </div>
    <div class="row g-2 mb-1" id="prosp-totals">
        <div class="col-6 col-md"><div class="mc" style="border-color:#ef6c00"><span class="mc-v" style="color:#ef6c00" data-metric="leads_captured"><?= $fmt($totals['leads_captured']) ?></span><span class="mc-l"><i class="bi bi-robot"></i> Leads captados</span><span class="mc-sub">Pela Prospecção automática</span></div></div>
        <div class="col-6 col-md"><div class="mc" style="border-color:#5e35b1"><span class="mc-v" style="color:#5e35b1" data-metric="seq_enrolled"><?= $fmt($totals['seq_enrolled']) ?></span><span class="mc-l"><i class="bi bi-diagram-3"></i> Entraram em sequência</span><span class="mc-sub">Inscrições nas Sequências</span></div></div>
        <div class="col-6 col-md"><div class="mc" style="border-color:#455a64"><span class="mc-v" style="color:#455a64" data-metric="leads_new"><?= $fmt($totals['leads_new']) ?></span><span class="mc-l"><i class="bi bi-person-plus"></i> Leads adicionados</span><span class="mc-sub">Todas as origens</span></div></div>
        <div class="col-6 col-md"><div class="mc" style="border-color:#e65100"><span class="mc-v" style="color:#e65100" data-metric="emails_sent"><?= $fmt($totals['emails_sent']) ?></span><span class="mc-l"><i class="bi bi-envelope"></i> E-mails enviados</span>
            <span class="mc-sub" data-metric="emails_breakdown"><?= $fmt($totals['emails_sent_sequence']) ?> por sequência · <?= $fmt($totals['emails_sent_manual']) ?> manuais<?= $totals['emails_untracked'] ? ' · +' . $fmt($totals['emails_untracked']) . ' sem rastreio' : '' ?></span></div></div>
        <div class="col-6 col-md"><div class="mc" style="border-color:#2e7d32"><span class="mc-v" style="color:#2e7d32" data-metric="emails_replied"><?= $fmt($totals['emails_replied']) ?></span><span class="mc-l"><i class="bi bi-reply"></i> E-mails respondidos</span><span class="mc-sub"><?= $fmt($totals['emails_failed']) ?> falharam no envio</span></div></div>
    </div>
    <details class="small text-muted mb-3" id="prosp-help">
        <summary class="text-primary" style="cursor:pointer;">De onde vêm estes números (e como conferir nas outras telas)</summary>
        <ul class="mb-0 ps-3 mt-1">
            <li><strong>Leads captados</strong>: leads diferentes que as campanhas da Prospecção automática colocaram numa sequência no período. Com "Todo o período" é a soma do "Campanha: N no total" das campanhas.</li>
            <li><strong>Entraram em sequência</strong>: inscrições de leads nas sequências no período. Com "Todo o período" é a soma do "N leads" dos cartões da tela Sequências. É o mesmo "entraram em sequência" do Dashboard CRM.</li>
            <li><strong>Leads adicionados</strong> e <strong>E-mails enviados/respondidos</strong>: mesmos números do relatório de e-mails do Dashboard CRM. "Por sequência" é o que a Prospecção automática mostra em "E-mails enviados" para os mesmos dias.</li>
            <li>Quem recebe cada número é o responsável do lead. Administradores e leads sem responsável ficam na linha "Outros" da tabela, para a soma fechar com as outras telas.</li>
            <li>Os totais só batem com o mesmo período nas duas telas. O relatório do Dashboard CRM vai até 366 dias.</li>
        </ul>
    </details>

    <!-- WhatsApp -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#1976d2"><span class="mc-v" style="color:#1976d2"><?= $fmt($totals['messages_sent']) ?></span><span class="mc-l"><i class="bi bi-whatsapp"></i> Mensagens Enviadas</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#7b1fa2"><span class="mc-v" style="color:#7b1fa2"><?= $fmt($totals['messages_received']) ?></span><span class="mc-l">Mensagens Recebidas</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#2e7d32"><span class="mc-v" style="color:#2e7d32"><?= $totals['contacts_replied'] ?></span><span class="mc-l">Responderam</span></div></div>
        <div class="col-6 col-md-3"><div class="mc" style="border-color:#c62828"><span class="mc-v" style="color:#c62828"><?= $totals['contacts_no_reply'] ?></span><span class="mc-l">Sem Resposta</span></div></div>
    </div>

    <!-- Fechamento -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-4"><div class="mc" style="border-color:#2e7d32"><span class="mc-v" style="color:#2e7d32"><?= $totals['closed_self'] ?></span><span class="mc-l"><i class="bi bi-trophy"></i> Fechou Próprio</span><span class="mc-sub">Trouxe o lead e fechou</span></div></div>
        <div class="col-6 col-md-4"><div class="mc" style="border-color:#1565c0"><span class="mc-v" style="color:#1565c0"><?= $totals['closed_by_others'] ?></span><span class="mc-l"><i class="bi bi-people"></i> Outro Fechou</span><span class="mc-sub">Trouxe o lead, outro fechou</span></div></div>
        <div class="col-6 col-md-4"><div class="mc" style="border-color:#7b1fa2"><span class="mc-v" style="color:#7b1fa2"><?= $totals['closed_for_others'] ?></span><span class="mc-l"><i class="bi bi-hand-thumbs-up"></i> Fechou por Outros</span><span class="mc-sub">Fechou leads de outra pessoa</span></div></div>
    </div>

    <!-- Tabela comparativa -->
    <?php if (count($tableRows) > 0): ?>
    <div class="card mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-semibold"><i class="bi bi-people"></i> Comparativo por Pessoa</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                    <thead class="table-light">
                        <tr>
                            <th>Pessoa</th>
                            <th class="text-center">Reuniões</th>
                            <th class="text-center">Realizadas</th>
                            <th class="text-center" style="color:#6a1b9a">Convertidas</th>
                            <th class="text-center" style="color:#2e7d32">Fechou</th>
                            <th class="text-center" style="color:#1565c0">Outro Fechou</th>
                            <th class="text-center">Remarcadas</th>
                            <th class="text-center">Canceladas</th>
                            <th class="text-center">Taxa Conv.</th>
                            <th class="text-center">Contatos</th>
                            <th class="text-center">Msg Env.</th>
                            <th class="text-center">Msg Rec.</th>
                            <th class="text-center">Responderam</th>
                            <th class="text-center">S/ Resposta</th>
                            <th class="text-center" style="color:#ef6c00">Captados</th>
                            <th class="text-center" style="color:#5e35b1">Em sequência</th>
                            <th class="text-center" style="color:#e65100">E-mails</th>
                            <th class="text-center" style="color:#2e7d32">E-mails resp.</th>
                        </tr>
                    </thead>
                    <tbody id="perf-table">
                        <?php foreach ($tableRows as $row): ?>
                        <?php $rateBase = $row['realizada'] + $row['convertida']; $rate = $rateBase > 0 ? round(($row['convertida'] / $rateBase) * 100, 1) : 0; $isOthers = !empty($row['is_others']); ?>
                        <tr data-user="<?= (int) $row['user_id'] ?>" class="<?= $isOthers ? 'table-light fst-italic' : '' ?>">
                            <td class="fw-medium"><?= escape($row['user_name']) ?><?php if ($isOthers): ?> <i class="bi bi-info-circle text-muted" title="Administradores, equipe técnica e leads/e-mails sem responsável. Entram aqui para o total bater com o Dashboard CRM, Sequências e Prospecção automática."></i><?php endif; ?></td>
                            <td class="text-center"><?= $row['total_meetings'] ?></td>
                            <td class="text-center"><?= $row['realizada'] ?></td>
                            <td class="text-center fw-bold" style="color:#6a1b9a"><?= $row['convertida'] ?></td>
                            <td class="text-center fw-medium" style="color:#2e7d32"><?= $row['closed_self'] ?? 0 ?></td>
                            <td class="text-center" style="color:#1565c0"><?= $row['closed_by_others'] ?? 0 ?></td>
                            <td class="text-center"><?= $row['remarcada'] ?></td>
                            <td class="text-center"><?= $row['cancelada'] ?></td>
                            <td class="text-center">
                                <span class="badge <?= $rate >= 50 ? 'bg-success' : ($rate >= 25 ? 'bg-warning text-dark' : 'bg-secondary') ?>"><?= $rate ?>%</span>
                            </td>
                            <td class="text-center"><?= $row['unique_contacts'] ?></td>
                            <td class="text-center"><?= number_format($row['messages_sent'], 0, ',', '.') ?></td>
                            <td class="text-center"><?= number_format($row['messages_received'], 0, ',', '.') ?></td>
                            <td class="text-center text-success"><?= $row['contacts_replied'] ?></td>
                            <td class="text-center text-danger"><?= $row['contacts_no_reply'] ?></td>
                            <td class="text-center" data-col="leads_captured"><?= $fmt($row['leads_captured'] ?? 0) ?></td>
                            <td class="text-center" data-col="seq_enrolled"><?= $fmt($row['seq_enrolled'] ?? 0) ?></td>
                            <td class="text-center fw-medium" style="color:#e65100" data-col="emails_sent"><?= $fmt($row['emails_sent'] ?? 0) ?></td>
                            <td class="text-center" data-col="emails_replied"><?= $fmt($row['emails_replied'] ?? 0) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-info">Nenhum dado encontrado para o período selecionado.</div>
    <?php endif; ?>

    <!-- Gráficos -->
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header bg-white"><h6 class="mb-0">Evolução Mensal de Reuniões</h6></div>
                <div class="card-body">
                    <canvas id="trendChart" style="max-height:300px;"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header bg-white"><h6 class="mb-0">Distribuição de Status</h6></div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <canvas id="pieChart" style="max-height:280px;"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.mc { background: #fff; border-left: 4px solid #ddd; border-radius: 6px; padding: 10px 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.04); height: 100%; }
.mc-v { display: block; font-size: 1.3rem; font-weight: 700; line-height: 1.2; }
.mc-l { display: block; font-size: 0.7rem; color: #555; font-weight: 600; text-transform: uppercase; letter-spacing: .2px; margin-top: 2px; }
.mc-sub { display: block; font-size: 0.6rem; color: #999; margin-top: 1px; }
.stat-card { border-left: 4px solid #ddd; padding: 12px 16px; }
.stat-label { font-size: 0.72rem; color: #667; font-weight: 600; text-transform: uppercase; letter-spacing: .3px; margin-bottom: 2px; }
.stat-value { font-size: 1.4rem; font-weight: 700; }
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
const trendData = <?= json_encode($trend) ?>;

// Gráfico temporal
new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
        labels: trendData.map(d => d.label),
        datasets: [
            {
                label: 'Realizadas',
                data: trendData.map(d => d.realizada),
                borderColor: '#2e7d32',
                backgroundColor: 'rgba(46,125,50,0.1)',
                tension: 0.3, fill: true,
            },
            {
                label: 'Convertidas',
                data: trendData.map(d => d.convertida),
                borderColor: '#6a1b9a',
                backgroundColor: 'rgba(106,27,154,0.1)',
                tension: 0.3, fill: true,
            },
            {
                label: 'Canceladas',
                data: trendData.map(d => d.cancelada),
                borderColor: '#c62828',
                backgroundColor: 'rgba(198,40,40,0.06)',
                tension: 0.3, fill: true,
            },
            {
                label: 'Remarcadas',
                data: trendData.map(d => d.remarcada),
                borderColor: '#e65100',
                backgroundColor: 'rgba(230,81,0,0.06)',
                tension: 0.3, fill: true,
            },
        ]
    },
    options: {
        responsive: true,
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
});

// Gráfico de pizza
new Chart(document.getElementById('pieChart'), {
    type: 'doughnut',
    data: {
        labels: ['Agendadas', 'Confirmadas', 'Realizadas', 'Convertidas', 'Remarcadas', 'Canceladas'],
        datasets: [{
            data: [
                <?= $totals['agendada'] ?>, <?= $totals['confirmada'] ?>,
                <?= $totals['realizada'] ?>, <?= $totals['convertida'] ?>,
                <?= $totals['remarcada'] ?>, <?= $totals['cancelada'] ?>
            ],
            backgroundColor: ['#1565c0', '#00897b', '#2e7d32', '#6a1b9a', '#e65100', '#c62828'],
            borderWidth: 1,
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { position: 'bottom', labels: { font: { size: 11 } } } }
    }
});
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
