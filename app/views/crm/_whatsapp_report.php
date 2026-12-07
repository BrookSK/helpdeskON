<?php
/**
 * Dashboard CRM → números de WhatsApp do mesmo período do relatório de e-mails.
 * Espera: $period (EmailReportRules::period) e $whatsappReport (WhatsappReport::build) ou null.
 */
$wa = $whatsappReport ?? null;
$waNum = fn($v) => number_format((int) $v, 0, ',', '.');
$waPct = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',') . '%';
?>
<div id="whatsapp-report" class="mb-3">
    <h6 class="mb-2 mt-2"><i class="bi bi-whatsapp"></i> WhatsApp <small class="text-muted fw-normal">· <?= escape($period['label']) ?> (mesmo período dos e-mails)</small></h6>
    <?php if (!$wa): ?>
    <div class="alert alert-danger small mb-0"><i class="bi bi-exclamation-triangle"></i> Não foi possível montar os números de WhatsApp agora. Tente de novo; se continuar, veja o log do servidor (whatsappDashboard).</div>
    <?php else: ?>
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-2" id="whatsapp-totals">
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#25d366">
            <div class="stat-label">WhatsApp enviados</div>
            <div class="stat-value" style="color:#128c4a" data-metric="sent"><?= $waNum($wa['sent']) ?></div>
            <small class="text-muted"><?= $waNum($wa['seq_sent']) ?> pela sequência · <?= $waNum($wa['team_sent']) ?> pela equipe</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#1565c0">
            <div class="stat-label">Leads alcançados</div>
            <div class="stat-value" style="color:#1565c0" data-metric="reached"><?= $waNum($wa['reached']) ?></div>
            <small class="text-muted">receberam WhatsApp</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#2e7d32">
            <div class="stat-label">Responderam</div>
            <div class="stat-value" style="color:#2e7d32" data-metric="replied"><?= $waNum($wa['replied']) ?></div>
            <small class="text-muted"><?= $waPct($wa['reply_rate']) ?> de resposta</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#00897b">
            <div class="stat-label">Mensagens recebidas</div>
            <div class="stat-value" style="color:#00897b" data-metric="received"><?= $waNum($wa['received']) ?></div>
            <small class="text-muted">dos leads</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#c62828">
            <div class="stat-label">Falhas no envio</div>
            <div class="stat-value" style="color:#c62828" data-metric="failed"><?= $waNum($wa['failed']) ?></div>
            <small class="text-muted">WhatsApp da sequência que não saiu</small>
        </div></div>
        <div class="col"><div class="card stat-card h-100" style="border-left-color:#455a64">
            <div class="stat-label">Total de mensagens</div>
            <div class="stat-value" style="color:#455a64" data-metric="all_sent"><?= $waNum($wa['all_sent']) ?></div>
            <small class="text-muted"><?= $waNum($wa['emails_sent']) ?> e-mails + <?= $waNum($wa['sent']) ?> WhatsApp</small>
        </div></div>
    </div>
    <?php endif; ?>
</div>
