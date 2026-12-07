<?php
/**
 * Dashboard CRM → relatório de e-mails de prospecção do período.
 * Espera: $period (EmailReportRules::period) e $emailReport (EmailReport::build) ou null.
 */
$rep = $emailReport ?? null;
$t = $rep['totals'] ?? null;
$pct = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',') . '%';
$num = fn($v) => number_format((int) $v, 0, ',', '.');
// "1 resposta" / "2 respostas"
$qty = fn($v, $one, $many) => $num($v) . ' ' . ((int) $v === 1 ? $one : $many);
$wd = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
$dayLabel = function ($d) use ($wd) {
    $ts = strtotime($d);
    $lbl = $wd[(int) date('w', $ts)] . ', ' . date('d/m', $ts);
    if ($d === date('Y-m-d')) $lbl = 'Hoje · ' . $lbl;
    elseif ($d === date('Y-m-d', strtotime('-1 day'))) $lbl = 'Ontem · ' . $lbl;
    return $lbl;
};
$leader = $rep['leaders'] ?? [];
$periodUrl = fn($key) => baseUrl('crm/dashboard?period=' . $key) . '#email-report';
?>
<div id="email-report">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 mt-2">
        <h6 class="mb-0"><i class="bi bi-envelope"></i> E-mails de Prospecção & Follow-up <small class="text-muted fw-normal">· <?= escape($period['label']) ?></small></h6>
        <form method="GET" action="<?= baseUrl('crm/dashboard') ?>#email-report" class="d-flex flex-wrap align-items-center gap-1" id="email-period-form">
            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Período">
                <?php foreach (['today', 'yesterday', '7d', '30d', 'month'] as $k): ?>
                <a class="btn btn-outline-secondary <?= $period['key'] === $k ? 'active' : '' ?>" href="<?= $periodUrl($k) ?>" data-period="<?= $k ?>"><?= escape(EmailReportRules::PERIODS[$k]) ?></a>
                <?php endforeach; ?>
            </div>
            <input type="hidden" name="period" value="custom">
            <input type="date" name="start" class="form-control form-control-sm" style="width:auto;" value="<?= escape($period['start']) ?>" aria-label="De">
            <input type="date" name="end" class="form-control form-control-sm" style="width:auto;" value="<?= escape($period['end']) ?>" aria-label="Até">
            <button type="submit" class="btn btn-sm btn-primary">Aplicar</button>
        </form>
    </div>

    <?php if (empty($emailModuleReady)): ?>
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> O módulo de follow-up ainda não foi ativado no banco. Rode a migration <code>065_followup_sequences_module.sql</code> para começar a registrar métricas de e-mail.</div>
    <?php require APP_PATH . '/views/crm/_whatsapp_report.php'; ?>
    <?php elseif (!$rep): ?>
    <div class="alert alert-danger small"><i class="bi bi-exclamation-triangle"></i> Não foi possível montar o relatório de e-mails agora. Tente de novo; se continuar, veja o log do servidor (emailDashboard).</div>
    <?php require APP_PATH . '/views/crm/_whatsapp_report.php'; ?>
    <?php else: ?>

    <!-- Totais do período -->
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-2 mb-2" id="email-totals">
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#1565c0">
            <div class="stat-label">Enviados</div>
            <div class="stat-value" style="color:#1565c0" data-metric="sent"><?= $num($t['sent']) ?></div>
            <small class="text-muted"><?= $num($t['first']) ?> 1º contato · <?= $num($t['followups']) ?> follow-ups<?= $t['auto'] ? ' · ' . $num($t['auto']) . ' respostas automáticas' : '' ?><?= $t['manual'] ? ' · ' . $num($t['manual']) . ' manuais' : '' ?><?= $t['untracked'] ? ' · +' . $num($t['untracked']) . ' sem rastreio' : '' ?></small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#00897b">
            <div class="stat-label">Abertos</div>
            <div class="stat-value" style="color:#00897b" data-metric="opened"><?= $num($t['opened']) ?></div>
            <small class="text-muted"><?= $pct($t['open_rate']) ?> de abertura</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#7b1fa2">
            <div class="stat-label">Clicados</div>
            <div class="stat-value" style="color:#7b1fa2" data-metric="clicked"><?= $num($t['clicked']) ?></div>
            <small class="text-muted"><?= $pct($t['click_rate']) ?> de clique</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#2e7d32">
            <div class="stat-label">Respondidos</div>
            <div class="stat-value" style="color:#2e7d32" data-metric="replied"><?= $num($t['replied']) ?></div>
            <small class="text-muted"><?= $pct($t['reply_rate']) ?> de resposta</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#c62828">
            <div class="stat-label">Inválidos</div>
            <div class="stat-value" style="color:#c62828" data-metric="invalid"><?= $num($t['invalid']) ?></div>
            <small class="text-muted"><?= $qty($t['bounced'], 'devolvido', 'devolvidos') ?> · <?= $qty($t['failed'], 'recusado', 'recusados') ?> no envio</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#ef6c00">
            <div class="stat-label">Leads adicionados</div>
            <div class="stat-value" style="color:#ef6c00" data-metric="leads_new"><?= $num($t['leads_new']) ?></div>
            <small class="text-muted"><?= $qty($t['seq_started'], 'entrou', 'entraram') ?> em sequência</small>
        </div></div>
    </div>

    <!-- WhatsApp no mesmo período, logo abaixo dos cards de e-mail -->
    <?php require APP_PATH . '/views/crm/_whatsapp_report.php'; ?>

    <!-- Destaques -->
    <div class="row row-cols-1 row-cols-md-3 g-2 mb-3" id="email-leaders">
        <?php foreach ([
            ['most_opened', 'Mais aberto', 'bi-eye', '#00897b', fn($r) => $pct($r['open_rate']) . ' abriram · ' . $qty($r['sent'], 'envio', 'envios')],
            ['most_replied', 'Mais respondido', 'bi-reply', '#2e7d32', fn($r) => $qty($r['replied'], 'resposta', 'respostas') . ' (' . $pct($r['reply_rate']) . ') · ' . $qty($r['sent'], 'envio', 'envios')],
            ['best_campaign', 'Campanha com mais resposta', 'bi-trophy', '#f9a825', fn($r) => $qty($r['replied'], 'resposta', 'respostas') . ' (' . $pct($r['reply_rate']) . ') · ' . $qty($r['sent'], 'e-mail', 'e-mails')],
        ] as [$key, $label, $icon, $color, $sub]): $r = $leader[$key] ?? null; ?>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:<?= $color ?>" data-leader="<?= $key ?>">
            <div class="stat-label"><i class="bi <?= $icon ?>"></i> <?= $label ?></div>
            <?php if ($r): $title = $key === 'best_campaign' ? $r['name'] : $r['subject']; ?>
            <div class="fw-semibold text-truncate" style="font-size:0.85rem;" title="<?= escape($title) ?>"><?= escape($title) ?></div>
            <?php if ($key !== 'best_campaign'): ?>
            <small class="text-muted d-block text-truncate"><?= escape($r['sequence_name'] . ($r['step'] ? ' · E-mail ' . $r['step'] : '') . ($r['variant'] ? ' · variante ' . $r['variant'] : '')) ?></small>
            <?php endif; ?>
            <small class="text-muted"><?= $sub($r) ?></small>
            <?php else: ?>
            <div class="text-muted small mt-1">Ainda sem dados no período.</div>
            <?php endif; ?>
        </div></div>
        <?php endforeach; ?>
    </div>

    <!-- Dia a dia -->
    <div class="card mb-3">
        <div class="card-header bg-white py-2"><h6 class="mb-0 small fw-semibold"><i class="bi bi-calendar3"></i> Dia a dia</h6></div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:380px;">
                <table class="table table-sm table-hover align-middle mb-0 text-nowrap" style="font-size:0.8rem;" id="email-daily">
                    <thead class="table-light" style="position:sticky;top:0;z-index:1;">
                        <tr><th>Dia</th><th class="text-end">Enviados</th><th class="text-end">1º contato</th><th class="text-end">Follow-ups</th>
                            <th class="text-end">Abertos</th><th class="text-end">Clicados</th><th class="text-end">Respondidos</th>
                            <th class="text-end">Inválidos</th><th class="text-end">Leads adicionados</th><th class="text-end">Em sequência</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rep['daily'] as $d): ?>
                        <tr data-day="<?= escape($d['day']) ?>" class="<?= $d['sent'] || $d['leads_new'] || $d['failed'] ? '' : 'text-muted' ?>">
                            <td><?= escape($dayLabel($d['day'])) ?></td>
                            <td class="text-end fw-semibold" data-col="sent"><?= $num($d['sent']) ?></td>
                            <td class="text-end"><?= $num($d['first']) ?></td>
                            <td class="text-end"><?= $num($d['followups']) ?></td>
                            <td class="text-end" data-col="opened"><?= $num($d['opened']) ?><?= $d['sent'] ? ' <span class="text-muted">(' . $pct($d['open_rate']) . ')</span>' : '' ?></td>
                            <td class="text-end"><?= $num($d['clicked']) ?></td>
                            <td class="text-end" data-col="replied"><?= $num($d['replied']) ?><?= $d['sent'] ? ' <span class="text-muted">(' . $pct($d['reply_rate']) . ')</span>' : '' ?></td>
                            <td class="text-end <?= $d['bounced'] + $d['failed'] ? 'text-danger' : '' ?>" data-col="invalid"><?= $num($d['bounced'] + $d['failed']) ?></td>
                            <td class="text-end" data-col="leads_new"><?= $num($d['leads_new']) ?></td>
                            <td class="text-end"><?= $num($d['seq_started']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light fw-semibold">
                        <tr><td>Total</td><td class="text-end"><?= $num($t['sent']) ?></td><td class="text-end"><?= $num($t['first']) ?></td><td class="text-end"><?= $num($t['followups']) ?></td>
                            <td class="text-end"><?= $num($t['opened']) ?></td><td class="text-end"><?= $num($t['clicked']) ?></td><td class="text-end"><?= $num($t['replied']) ?></td>
                            <td class="text-end"><?= $num($t['invalid']) ?></td><td class="text-end"><?= $num($t['leads_new']) ?></td><td class="text-end"><?= $num($t['seq_started']) ?></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <!-- Por etapa -->
        <div class="col-12">
            <div class="card h-100">
                <div class="card-header bg-white py-2"><h6 class="mb-0 small fw-semibold"><i class="bi bi-list-ol"></i> Por etapa: primeiro contato e follow-ups</h6></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 text-nowrap" style="font-size:0.8rem;" id="email-steps">
                            <thead class="table-light"><tr><th>Etapa</th><th class="text-end">Enviados</th><th class="text-end">Abertura</th><th class="text-end">Resposta</th><th class="text-end">Devolvidos</th></tr></thead>
                            <tbody>
                                <?php if (empty($rep['steps'])): ?>
                                <tr><td colspan="5" class="text-center text-muted py-3">Nenhum e-mail enviado no período.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($rep['steps'] as $s): ?>
                                <tr data-step="<?= escape((string) $s['step']) ?>">
                                    <td><?= escape($s['label']) ?></td>
                                    <td class="text-end fw-semibold"><?= $num($s['sent']) ?></td>
                                    <td class="text-end"><?= $num($s['opened']) ?> <span class="text-muted">(<?= $pct($s['open_rate']) ?>)</span></td>
                                    <td class="text-end"><?= $num($s['replied']) ?> <span class="text-muted">(<?= $pct($s['reply_rate']) ?>)</span></td>
                                    <td class="text-end"><?= $num($s['bounced']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Por campanha -->
        <div class="col-12">
            <div class="card h-100">
                <div class="card-header bg-white py-2"><h6 class="mb-0 small fw-semibold"><i class="bi bi-robot"></i> Por campanha (Prospecção Automática)</h6></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 text-nowrap" style="font-size:0.8rem;" id="email-campaigns">
                            <thead class="table-light"><tr><th>Campanha</th><th class="text-end" title="Leads que a campanha colocou na sequência no período">Leads captados</th><th class="text-end">E-mails</th><th class="text-end">Abertura</th><th class="text-end">Resposta</th><th class="text-end" title="Leads diferentes que responderam">Leads que responderam</th><th class="text-end">Devolvidos</th></tr></thead>
                            <tbody>
                                <?php if (empty($rep['campaigns'])): ?>
                                <tr><td colspan="7" class="text-center text-muted py-3">Nenhum dado no período.</td></tr>
                                <?php endif; ?>
                                <?php $bestId = $leader['best_campaign']['campaign_id'] ?? null; ?>
                                <?php foreach ($rep['campaigns'] as $c): ?>
                                <tr data-campaign="<?= (int) $c['campaign_id'] ?>" class="<?= $bestId && $bestId === $c['campaign_id'] ? 'table-success' : '' ?>">
                                    <td class="text-truncate" style="max-width:240px;" title="<?= escape($c['name']) ?>"><?= $bestId && $bestId === $c['campaign_id'] ? '<i class="bi bi-trophy-fill text-warning"></i> ' : '' ?><?= escape($c['name']) ?></td>
                                    <td class="text-end"><?= $c['campaign_id'] ? $num($c['leads_captured']) : '—' ?></td>
                                    <td class="text-end fw-semibold"><?= $num($c['sent']) ?></td>
                                    <td class="text-end"><?= $c['sent'] ? $pct($c['open_rate']) : '—' ?></td>
                                    <td class="text-end"><?= $c['sent'] ? $num($c['replied']) . ' <span class="text-muted">(' . $pct($c['reply_rate']) . ')</span>' : '—' ?></td>
                                    <td class="text-end"><?= $num($c['leads_replied']) ?><?= $c['leads_emailed'] ? ' <span class="text-muted">de ' . $num($c['leads_emailed']) . '</span>' : '' ?></td>
                                    <td class="text-end"><?= $num($c['bounced']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Por e-mail -->
    <div class="card mb-3">
        <div class="card-header bg-white py-2"><h6 class="mb-0 small fw-semibold"><i class="bi bi-envelope-paper"></i> Por e-mail: qual é mais aberto e qual tem mais resposta</h6></div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height:420px;">
                <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.8rem;" id="email-ranking">
                    <thead class="table-light" style="position:sticky;top:0;z-index:1;">
                        <tr><th>E-mail</th><th class="text-nowrap">Etapa</th><th class="text-end">Enviados</th><th class="text-end">Abertura</th><th class="text-end">Cliques</th><th class="text-end">Resposta</th><th class="text-end">Devolvidos</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rep['emails'])): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Nenhum e-mail enviado no período.</td></tr>
                        <?php endif; ?>
                        <?php $mo = $leader['most_opened']['key'] ?? null; $mr = $leader['most_replied']['key'] ?? null; ?>
                        <?php foreach ($rep['emails'] as $e): ?>
                        <tr data-email="<?= escape($e['key']) ?>">
                            <td style="min-width:220px;">
                                <?php if ($e['sequence_id']): ?>
                                <a href="<?= baseUrl('sequences/edit/' . (int) $e['sequence_id']) ?>" class="fw-medium"><?= escape($e['subject']) ?></a>
                                <?php else: ?>
                                <span class="fw-medium"><?= escape($e['subject']) ?></span>
                                <?php endif; ?>
                                <?php if ($e['key'] === $mo): ?><span class="badge bg-success-subtle text-success-emphasis border ms-1">mais aberto</span><?php endif; ?>
                                <?php if ($e['key'] === $mr): ?><span class="badge bg-primary-subtle text-primary-emphasis border ms-1">mais respondido</span><?php endif; ?>
                                <div class="text-muted" style="font-size:0.72rem;"><?= escape($e['sequence_name']) ?><?= $e['variant'] ? ' · variante ' . escape($e['variant']) : '' ?></div>
                            </td>
                            <td class="text-nowrap"><?= $e['step'] ? 'E-mail ' . (int) $e['step'] : ($e['kind'] === 'auto' ? 'Resposta auto.' : ($e['kind'] === 'manual' ? 'Manual' : '—')) ?></td>
                            <td class="text-end fw-semibold"><?= $num($e['sent']) ?></td>
                            <td class="text-end text-nowrap"><?= $num($e['opened']) ?> <span class="text-muted">(<?= $pct($e['open_rate']) ?>)</span></td>
                            <td class="text-end"><?= $num($e['clicked']) ?></td>
                            <td class="text-end text-nowrap"><?= $num($e['replied']) ?> <span class="text-muted">(<?= $pct($e['reply_rate']) ?>)</span></td>
                            <td class="text-end"><?= $num($e['bounced']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Como os números são contados -->
    <details class="small text-muted mb-4" id="email-how">
        <summary>Como estes números são contados</summary>
        <ul class="mb-0 mt-1">
            <li>Cada e-mail que saiu de todas as contas de prospecção conta uma vez, no dia em que foi enviado (sequências e envios manuais). Na tabela dia a dia, "1º contato" + "Follow-ups" não incluem os manuais nem as respostas automáticas da IA ao lead.</li>
            <li>Abertos, clicados, respondidos e inválidos são dos e-mails enviados naquele dia, mesmo que a abertura ou a resposta tenha chegado depois. Por isso a taxa nunca passa de 100%.</li>
            <li>Abertura depende de imagens carregadas: alguns provedores bloqueiam (abertura fica menor que a real) e outros abrem sozinhos (fica maior).</li>
            <li>Inválidos: e-mails devolvidos pelo servidor do lead (endereço não existe) mais os recusados na hora do envio.</li>
            <li>"Qual e-mail" junta todos os envios do mesmo bloco da sequência, mesmo com o nome do lead no assunto. Só disputa "mais aberto/respondido" o e-mail com pelo menos <?= EmailReportRules::MIN_SAMPLE ?> envios.</li>
            <li>Campanha: a campanha da Prospecção Automática que colocou o lead na sequência.</li>
            <li>Leads adicionados: leads novos criados no CRM no dia (Apollo, importação ou manual).</li>
            <li>WhatsApp: mensagens para leads em conversas individuais (grupos e avisos internos do sistema não contam). "Pela sequência" é o envio automático; "pela equipe" é o chat ou o celular. "Responderam" são os leads que mandaram mensagem depois de receber uma no período. "Total de mensagens" soma e-mails e WhatsApp enviados.</li>
            <li>Desde o início: <strong data-metric="all_time"><?= $num($rep['all_time']['sent'] ?? 0) ?></strong> e-mails registrados<?= !empty($rep['all_time']['first_at']) ? ' (o primeiro em ' . date('d/m/Y', strtotime($rep['all_time']['first_at'])) . ')' : '' ?>.<?php if (!empty($t['untracked'])): ?> Neste período houve também <strong data-metric="untracked"><?= $num($t['untracked']) ?></strong> envios sem rastreio (respostas digitadas na Caixa de Entrada), que aparecem em Enviados mas não entram nas taxas nem no total.<?php endif; ?></li>
        </ul>
    </details>
    <?php endif; ?>
</div>
