<?php
// Métricas das contas conectadas via Zernio (últimos 30 dias vs. 30 dias anteriores).
// Variáveis: $zernioAccounts (ZernioAccount::all), $isAdmin.
$zernioAccounts = $zernioAccounts ?? [];
$znum = fn($v) => ($v !== null && $v !== '') ? number_format((float)$v, 0, ',', '.') : '—';
$zicons = ['instagram' => ['bi-instagram', '#E1306C'], 'linkedin' => ['bi-linkedin', '#0A66C2'], 'facebook' => ['bi-facebook', '#1877F2'],
    'tiktok' => ['bi-tiktok', '#111'], 'youtube' => ['bi-youtube', '#FF0000'], 'twitter' => ['bi-twitter-x', '#111']];
$zlabels = ['impressions' => 'Impressões', 'reach' => 'Alcance', 'views' => 'Visualizações', 'likes' => 'Curtidas',
    'comments' => 'Comentários', 'shares' => 'Compart.', 'saves' => 'Salvos', 'clicks' => 'Cliques'];
?>
<div class="mb-2 mt-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <h6 class="fw-semibold mb-0" style="font-size:0.9rem;"><i class="bi bi-plug"></i> Contas conectadas via Zernio</h6>
        <small class="text-muted">Seguidores e métricas dos últimos 30 dias, comparados ao período anterior</small>
    </div>
    <button class="btn btn-sm btn-outline-primary" id="zernio-sync-btn" onclick="syncZernioMetrics(this)"><i class="bi bi-arrow-repeat"></i> Atualizar métricas Zernio</button>
</div>

<?php if (empty($zernioAccounts)): ?>
<div class="alert alert-light border small">
    Nenhuma conta Zernio conectada.
    <?php if (!empty($isAdmin)): ?>Cadastre em <a href="<?= baseUrl('marketing') ?>">Marketing &gt; Contas Zernio</a>.<?php endif; ?>
</div>
<?php else: ?>
<div class="row g-3 mb-3">
<?php foreach ($zernioAccounts as $za):
    $m = $za['metrics_json'] ? (json_decode($za['metrics_json'], true) ?: []) : [];
    $tot = $m['totals'] ?? [];
    $prev = $m['previousTotals'] ?? [];
    [$zi, $zc] = $zicons[$za['platform']] ?? ['bi-globe', '#607d8b'];
?>
    <div class="col-12 col-lg-6">
        <div class="card h-100"><div class="card-body">
            <div class="d-flex align-items-center gap-2 mb-3">
                <div style="width:42px;height:42px;border-radius:50%;background:<?= $zc ?>1a;color:<?= $zc ?>;display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0;">
                    <?php if (!empty($za['avatar'])): ?><img src="<?= escape($za['avatar']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;"><?php else: ?><i class="bi <?= $zi ?>"></i><?php endif; ?>
                </div>
                <div class="flex-grow-1" style="min-width:0;">
                    <div class="fw-semibold text-truncate"><?= escape($za['display_name'] ?: $za['username'] ?: ucfirst($za['platform'])) ?></div>
                    <div class="small text-muted"><?= escape(ucfirst($za['platform'])) ?> · <?= escape($za['connection_name']) ?></div>
                </div>
                <div class="text-end">
                    <div class="fw-bold" style="font-size:1.2rem;"><?= $znum($za['followers']) ?></div>
                    <div class="small text-muted">seguidores
                        <?php if (isset($m['followers_gained']) && $m['followers_gained'] !== null): ?>
                        <span class="<?= $m['followers_gained'] >= 0 ? 'text-success' : 'text-danger' ?>">(<?= $m['followers_gained'] >= 0 ? '+' : '' ?><?= $znum($m['followers_gained']) ?>)</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if (!$m): ?>
                <div class="small text-muted">Sem métricas ainda. Clique em "Atualizar métricas Zernio".</div>
            <?php else: ?>
            <div class="row g-2 text-center">
                <?php foreach ($zlabels as $k => $label):
                    $cur = $tot[$k] ?? null; $old = $prev[$k] ?? null;
                    $delta = ($cur !== null && $old) ? round(($cur - $old) / $old * 100) : null;
                ?>
                <div class="col-6 col-sm-3"><div class="border rounded py-1 px-1">
                    <div class="fw-semibold"><?= $znum($cur) ?></div>
                    <div class="text-muted" style="font-size:0.68rem;"><?= $label ?></div>
                    <?php if ($delta !== null): ?><div style="font-size:0.66rem;" class="<?= $delta >= 0 ? 'text-success' : 'text-danger' ?>"><?= $delta >= 0 ? '▲' : '▼' ?> <?= abs($delta) ?>%</div><?php endif; ?>
                </div></div>
                <?php endforeach; ?>
            </div>
            <?php if (isset($tot['engagementRate'])): ?>
            <div class="small mt-2">Engajamento: <strong><?= number_format((float)$tot['engagementRate'], 2, ',', '.') ?>%</strong></div>
            <?php endif; ?>
            <?php if (!empty($m['shared_profile'])): ?>
            <div class="small text-muted mt-1"><i class="bi bi-info-circle"></i> Há mais de uma conta deste perfil: totais podem somar contas da mesma rede.</div>
            <?php endif; ?>
            <?php if (!empty($m['topPosts'])): ?>
            <div class="small fw-medium mt-3 mb-1">Melhores publicações</div>
            <?php foreach (array_slice($m['topPosts'], 0, 3) as $tp): $pm = $tp['metrics'] ?? []; ?>
                <div class="d-flex justify-content-between small border-top py-1">
                    <span><?= !empty($tp['publishedAt']) ? date('d/m/Y', strtotime($tp['publishedAt'])) : '' ?> · <?= escape($tp['platform'] ?? '') ?></span>
                    <span><?= $znum($pm['likes'] ?? 0) ?> curtidas · <?= $znum($pm['comments'] ?? 0) ?> coment. · <?= $znum($pm['reach'] ?? $pm['impressions'] ?? 0) ?> alcance</span>
                </div>
            <?php endforeach; endif; ?>
            <div class="text-muted mt-2" style="font-size:0.68rem;">Atualizado em <?= $za['metrics_updated_at'] ? date('d/m/Y H:i', strtotime($za['metrics_updated_at'])) : '—' ?></div>
            <?php endif; ?>
        </div></div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<script>
function syncZernioMetrics(btn) {
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Atualizando...';
    fetch('<?= baseUrl('zernio/syncMetrics') ?>', { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(d => {
            if (d.error) { alert(d.error); btn.disabled = false; btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Atualizar métricas Zernio'; return; }
            if (d.errors && d.errors.length) alert('Algumas contas falharam:\n' + d.errors.join('\n'));
            location.reload();
        });
}
</script>
