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
    <?php
    // Cabeçalho: período e quem está sendo visto (igual ao filtro).
    $who = 'Equipe comercial';
    foreach (($comerciais ?? []) as $c) if ((string) $filterUserId !== '' && (int) $filterUserId === (int) $c['id']) $who = $c['name'];
    if ($who === 'Equipe comercial' && !empty($includeTeam)) $who = 'Equipe comercial + administradores';
    $fmtDate = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
    $presets = $periodPresets ?? [];
    $activePreset = CommercialDashboardRules::activePreset($presets, (string) $startDate, (string) $endDate);
    $bar = fn($v, $base) => CommercialDashboardRules::barPercent($v, $base);
    $waRate = CommercialDashboardRules::replyRate($totals['contacts_replied'], $totals['contacts_no_reply']);
    $pctTxt = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',') . '%';
    // Visual e linha padrão dos painéis (compartilhado com o Dashboard CRM).
    require_once APP_PATH . '/views/layouts/_dashboard_panels.php';
    ?>

    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="cd-title mb-0">Dashboard Comercial</h4>
            <div class="cd-subtitle" id="cd-subtitle"><?= escape($fmtDate($startDate) . ' a ' . $fmtDate($endDate)) ?> · <?= escape($who) ?></div>
        </div>
        <a href="<?= baseUrl('agenda') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-arrow-left"></i> Agenda</a>
    </div>

    <!-- Filtros -->
    <form method="GET" class="cd-filters mb-3" id="cd-filters">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="cd-seg" role="group" aria-label="Período">
                <?php foreach ($presets as $label => $range): ?>
                <a class="<?= $activePreset === $label ? 'active' : '' ?>" data-preset="<?= escape($label) ?>"
                   href="?<?= escape(http_build_query(array_filter(['start' => $range[0], 'end' => $range[1], 'user_id' => $filterUserId ?: null, 'incluir_equipe' => !empty($includeTeam) ? 1 : null]))) ?>"><?= escape($label) ?></a>
                <?php endforeach; ?>
            </div>
            <input type="date" name="start" class="form-control form-control-sm cd-input" value="<?= escape($startDate) ?>" aria-label="Início">
            <input type="date" name="end" class="form-control form-control-sm cd-input" value="<?= escape($endDate) ?>" aria-label="Fim">
            <?php if ($isAdmin): ?>
            <select name="user_id" class="form-select form-select-sm cd-input" aria-label="Pessoa" id="cd-user">
                <option value="">Equipe comercial</option>
                <?php foreach (CommercialDashboardRules::groupForFilter($comerciais) as $roleKey => $people): ?>
                <optgroup label="<?= escape(roleLabel($roleKey)) ?>">
                    <?php foreach ($people as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $filterUserId == $c['id'] ? 'selected' : '' ?>><?= escape($c['name']) ?></option>
                    <?php endforeach; ?>
                </optgroup>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
            <?php if ($isAdmin): ?>
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" name="incluir_equipe" value="1" id="incEquipe" <?= !empty($includeTeam) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="incEquipe">Incluir administradores</label>
            </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">Filtrar</button>
        </div>
    </form>

    <!-- Painéis -->
    <div class="row g-3 mb-3">
        <!-- Reuniões -->
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-meetings">
                <header class="cd-head">
                    <div><h6 class="cd-h">Reuniões</h6><div class="cd-src">Fonte: Agenda</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-meetings-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-meetings-body">
                    <div class="cd-hero"><span class="cd-hero-v" data-metric="total_meetings"><?= $fmt($totals['total_meetings']) ?></span><span class="cd-hero-u">reuniões</span></div>
                    <?php
                    $base = $totals['total_meetings'];
                    cdRow('Realizadas', $fmt($totals['realizada']), $bar($totals['realizada'], $base), null, 'realizada');
                    cdRow('Convertidas', $fmt($totals['convertida']), $bar($totals['convertida'], $base), null, 'convertida');
                    cdRow('Taxa de conversão', $pctTxt($conversionRate), null, null, 'conversion_rate');
                    cdRow('Remarcadas', $fmt($totals['remarcada']), $bar($totals['remarcada'], $base), null, 'remarcada');
                    cdRow('Canceladas', $fmt($totals['cancelada']), $bar($totals['cancelada'], $base), null, 'cancelada');
                    cdRow('Contatos alcançados', $fmt($totals['contacts_contacted']), $bar($totals['contacts_contacted'], $base), null, 'contacts_contacted');
                    cdRow('Contatos únicos', $fmt($totals['unique_contacts']), $bar($totals['unique_contacts'], $base), null, 'unique_contacts');
                    ?>
                </div>
            </section>
        </div>

        <!-- Prospecção e e-mails: mesmos números do Dashboard CRM, Sequências e Prospecção automática -->
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-prospecting">
                <header class="cd-head">
                    <div><h6 class="cd-h">Prospecção e e-mails</h6><div class="cd-src">A fonte de cada número está abaixo dele</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-prospecting-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-prospecting-body">
                    <div id="prosp-totals">
                        <div class="cd-hero"><span class="cd-hero-v" data-metric="leads_captured"><?= $fmt($totals['leads_captured']) ?></span><span class="cd-hero-u">leads captados</span><span class="cd-hero-n">· Pela Prospecção automática</span></div>
                        <?php
                        cdRow('Entraram em sequência', $fmt($totals['seq_enrolled']), null, 'Inscrições nas Sequências', 'seq_enrolled');
                        cdRow('Leads adicionados', $fmt($totals['leads_new']), null, 'Todas as origens', 'leads_new');
                        $breakdown = '<span data-metric="emails_breakdown">' . escape($fmt($totals['emails_sent_sequence']) . ' por sequência · ' . $fmt($totals['emails_sent_manual']) . ' manuais'
                            . ($totals['emails_untracked'] ? ' · +' . $fmt($totals['emails_untracked']) . ' sem rastreio' : '')) . '</span>';
                        cdRow('E-mails enviados', $fmt($totals['emails_sent']), null, $breakdown, 'emails_sent');
                        cdRow('E-mails respondidos', $fmt($totals['emails_replied']), null, escape($fmt($totals['emails_failed']) . ' falharam no envio'), 'emails_replied', $totals['emails_failed'] ? 'text-danger' : '');
                        ?>
                    </div>
                    <a href="#crm-section" class="cd-link" id="crm-check-link">Ver e-mails e WhatsApp em detalhe nesta tela <i class="bi bi-arrow-down"></i></a>
                    <details class="small text-muted mt-2" id="prosp-help">
                        <summary>De onde vêm estes números</summary>
                        <ul class="mb-0 ps-3 mt-1">
                            <li><strong>Leads captados</strong>: leads diferentes que as campanhas da Prospecção automática colocaram numa sequência no período. Com "Todo o período" é a soma do "Campanha: N no total" das campanhas.</li>
                            <li><strong>Entraram em sequência</strong>: inscrições de leads nas sequências no período. Com "Todo o período" é a soma do "N leads" dos cartões da tela Sequências. É o mesmo "entraram em sequência" do painel E-mails, mais abaixo.</li>
                            <li><strong>Leads adicionados</strong> e <strong>E-mails enviados/respondidos</strong>: mesmos números do painel E-mails, mais abaixo. "Por sequência" é o que a Prospecção automática mostra em "E-mails enviados" para os mesmos dias.</li>
                            <li>Quem recebe cada número é o responsável do lead. Administradores e leads sem responsável ficam na linha "Outros" da tabela, para a soma fechar com as outras telas.</li>
                            <li>O relatório de e-mails e WhatsApp mais abaixo vai até hoje e até 366 dias. Com um período maior (ex.: "Todo o período"), ele mostra só os últimos 366 dias e avisa no título.</li>
                        </ul>
                    </details>
                </div>
            </section>
        </div>

        <!-- Mensagens (WhatsApp) -->
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-messages">
                <header class="cd-head">
                    <div><h6 class="cd-h">Mensagens</h6><div class="cd-src">Fonte: WhatsApp</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-messages-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-messages-body">
                    <div class="cd-hero"><span class="cd-hero-v" data-metric="messages_sent"><?= $fmt($totals['messages_sent']) ?></span><span class="cd-hero-u">enviadas</span></div>
                    <?php
                    $base = $totals['messages_sent'];
                    cdRow('Recebidas', $fmt($totals['messages_received']), $bar($totals['messages_received'], $base), null, 'messages_received');
                    cdRow('Responderam', $fmt($totals['contacts_replied']), $bar($totals['contacts_replied'], $base), null, 'contacts_replied');
                    cdRow('Sem resposta', $fmt($totals['contacts_no_reply']), $bar($totals['contacts_no_reply'], $base), null, 'contacts_no_reply');
                    cdRow('Taxa de resposta', $pctTxt($waRate), null,
                        escape('Calculado: ' . $fmt($totals['contacts_replied']) . ' ÷ (' . $fmt($totals['contacts_replied']) . ' + ' . $fmt($totals['contacts_no_reply']) . ')'), 'wa_reply_rate');
                    ?>
                </div>
            </section>
        </div>

        <!-- Fechamentos -->
        <div class="col-lg-6">
            <section class="cd-panel" id="panel-closings">
                <header class="cd-head">
                    <div><h6 class="cd-h">Fechamentos</h6><div class="cd-src">Fonte: Leads fechados</div></div>
                    <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#panel-closings-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
                </header>
                <div class="collapse show" id="panel-closings-body">
                    <div class="cd-hero"><span class="cd-hero-v<?= (int) $totals['closed_self'] === 0 ? ' is-zero' : '' ?>" data-metric="closed_self"><?= $fmt($totals['closed_self']) ?></span><span class="cd-hero-u">fechou próprio</span><span class="cd-hero-n">· Trouxe o lead e fechou</span></div>
                    <?php
                    cdRow('Outro fechou', $fmt($totals['closed_by_others']), null, 'Trouxe o lead, outro fechou', 'closed_by_others');
                    cdRow('Fechou por outros', $fmt($totals['closed_for_others']), null, 'Fechou leads de outra pessoa', 'closed_for_others');
                    ?>
                </div>
            </section>
        </div>
    </div>

    <!-- Tabela comparativa -->
    <?php if (count($tableRows) > 0): ?>
    <div class="card cd-card mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h6 class="cd-h"><i class="bi bi-people"></i> Comparativo por pessoa</h6>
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
            <div class="card cd-card h-100">
                <div class="card-header py-3"><h6 class="cd-h">Evolução mensal de reuniões</h6></div>
                <div class="card-body">
                    <canvas id="meetingTrendChart" style="max-height:300px;"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card cd-card h-100">
                <div class="card-header py-3"><h6 class="cd-h">Distribuição de status</h6></div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <canvas id="meetingPieChart" style="max-height:280px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

    <!-- Blocos do Dashboard CRM (mesma pessoa; e-mails e WhatsApp no período do filtro) -->
    <?php $crmPeriod = $crm['period']; ?>
    <div class="mt-4 mb-3" id="crm-section">
        <h5 class="cd-title mb-0">Leads, e-mails e WhatsApp</h5>
        <div class="cd-subtitle" id="crm-section-note">Dados do CRM · e-mails e WhatsApp de <?= escape($crmPeriod['label']) ?> · Leads e Valores de todo o período<?php if (!empty($crmPeriod['clipped'])): ?> · <span class="text-warning-emphasis">O relatório de e-mails vai até <?= EmailReportRules::MAX_DAYS ?> dias: mostrando os últimos <?= EmailReportRules::MAX_DAYS ?> do período.</span><?php endif; ?></div>
    </div>
    <?php
    // Escopo próprio: os blocos usam $trend, $stats etc. com o sentido do Dashboard CRM.
    (function (array $crm) {
        extract($crm);
        require APP_PATH . '/views/crm/_dashboard_body.php';
    })($crm);
    ?>
</div>

<script>
const trendData = <?= json_encode($trend) ?>;

// Gráfico temporal
new Chart(document.getElementById('meetingTrendChart'), {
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
new Chart(document.getElementById('meetingPieChart'), {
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
