<?php
/**
 * Dashboard CRM → painel de WhatsApp do mesmo período do relatório de e-mails.
 * Espera: $period (EmailReportRules::period) e $whatsappReport (WhatsappReport::build) ou null.
 * Usa o visual de layouts/_dashboard_panels.php (cdRow).
 */
require_once APP_PATH . '/views/layouts/_dashboard_panels.php';
$wa = $whatsappReport ?? null;
$waNum = fn($v) => number_format((int) $v, 0, ',', '.');
$waPct = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',') . '%';
?>
<section class="cd-panel" id="whatsapp-report">
    <header class="cd-head">
        <div><h6 class="cd-h"><i class="bi bi-whatsapp"></i> WhatsApp</h6><div class="cd-src">Fonte: conversas com leads · <?= escape($period['label']) ?></div></div>
        <button type="button" class="cd-toggle" data-bs-toggle="collapse" data-bs-target="#whatsapp-report-body" aria-expanded="true" aria-label="Recolher"><i class="bi bi-chevron-down"></i></button>
    </header>
    <div class="collapse show" id="whatsapp-report-body">
    <?php if (!$wa): ?>
        <div class="alert alert-danger small mt-3 mb-0"><i class="bi bi-exclamation-triangle"></i> Não foi possível montar os números de WhatsApp agora. Tente de novo; se continuar, veja o log do servidor (whatsappDashboard).</div>
    <?php else: ?>
        <div id="whatsapp-totals">
            <div class="cd-hero">
                <span class="cd-hero-v<?= (int) $wa['sent'] === 0 ? ' is-zero' : '' ?>" data-metric="sent"><?= $waNum($wa['sent']) ?></span><span class="cd-hero-u">enviados</span>
                <span class="cd-hero-sub"><?= $waNum($wa['seq_sent']) ?> pela sequência · <?= $waNum($wa['team_sent']) ?> pela equipe</span>
            </div>
            <?php
            $base = (int) $wa['sent'];
            cdRow('Leads alcançados', $waNum($wa['reached']), CommercialDashboardRules::barPercent($wa['reached'], $base), 'Receberam WhatsApp', 'reached');
            cdRow('Responderam', $waNum($wa['replied']), CommercialDashboardRules::barPercent($wa['replied'], $base), escape($waPct($wa['reply_rate']) . ' de resposta'), 'replied');
            cdRow('Mensagens recebidas', $waNum($wa['received']), CommercialDashboardRules::barPercent($wa['received'], $base), 'Dos leads', 'received');
            cdRow('Falhas no envio', $waNum($wa['failed']), null, 'WhatsApp da sequência que não saiu', 'failed', '', (int) $wa['failed'] > 0 ? 'text-danger' : '');
            cdRow('Total de mensagens', $waNum($wa['all_sent']), null, escape($waNum($wa['emails_sent']) . ' e-mails + ' . $waNum($wa['sent']) . ' WhatsApp'), 'all_sent');
            ?>
        </div>
    <?php endif; ?>
    </div>
</section>
