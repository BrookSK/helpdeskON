<?php
/** Dashboard CRM → destaques do período (mais aberto, mais respondido, campanha). Requer _email_report_vars.php. */
require_once APP_PATH . '/views/crm/_email_report_vars.php';
if (!empty($emailModuleReady) && $rep): ?>
    <!-- Destaques -->
    <div class="row row-cols-1 row-cols-md-3 g-3 mb-3" id="email-leaders">
        <?php foreach ([
            ['most_opened', 'Mais aberto', 'bi-eye', fn($r) => $pct($r['open_rate']) . ' abriram · ' . $qty($r['sent'], 'envio', 'envios')],
            ['most_replied', 'Mais respondido', 'bi-reply', fn($r) => $qty($r['replied'], 'resposta', 'respostas') . ' (' . $pct($r['reply_rate']) . ') · ' . $qty($r['sent'], 'envio', 'envios')],
            ['best_campaign', 'Campanha com mais resposta', 'bi-trophy', fn($r) => $qty($r['replied'], 'resposta', 'respostas') . ' (' . $pct($r['reply_rate']) . ') · ' . $qty($r['sent'], 'e-mail', 'e-mails')],
        ] as [$key, $label, $icon, $sub]): $r = $leader[$key] ?? null; ?>
        <div class="col"><section class="cd-panel cd-highlight" data-leader="<?= $key ?>">
            <div class="cd-src mb-1"><i class="bi <?= $icon ?>"></i> <?= $label ?></div>
            <?php if ($r): $title = $key === 'best_campaign' ? $r['name'] : $r['subject']; ?>
            <div class="cd-hl-title text-truncate" title="<?= escape($title) ?>"><?= escape($title) ?></div>
            <?php if ($key !== 'best_campaign'): ?>
            <div class="cd-row-s text-truncate"><?= escape($r['sequence_name'] . ($r['step'] ? ' · E-mail ' . $r['step'] : '') . ($r['variant'] ? ' · variante ' . $r['variant'] : '')) ?></div>
            <?php endif; ?>
            <div class="cd-row-s mt-1"><?= $sub($r) ?></div>
            <?php else: ?>
            <div class="text-muted small mt-1">Ainda sem dados no período.</div>
            <?php endif; ?>
        </section></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
