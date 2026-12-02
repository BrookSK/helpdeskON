<?php
/**
 * Destaque dos cards criados por clientes que ainda precisam de triagem
 * (sem responsável e/ou sem data). Usado no Dashboard e no Planejamento.
 *
 * Espera: $pendingClient = ['cards' => [...], 'total' => N]
 * Opcional: $pendingClientInPlanning (true no Planejamento: abre o modal do card na hora).
 */
$pc = $pendingClient ?? ['cards' => [], 'total' => 0];
if (empty($pc['cards'])) return;
$inPlanning = !empty($pendingClientInPlanning);
$shown = count($pc['cards']);
$total = (int) $pc['total'];
?>
<div class="pending-client-banner" id="pending-client-banner" role="alert">
    <div class="pcb-head">
        <div class="pcb-title">
            <i class="bi bi-bell-fill"></i>
            <strong><?= $total ?></strong> <?= $total === 1 ? 'card criado por cliente aguarda triagem' : 'cards criados por clientes aguardam triagem' ?>
        </div>
        <small class="pcb-sub">Defina o responsável e coloque no cronograma.</small>
    </div>
    <div class="pcb-list">
        <?php foreach (array_values($pc['cards']) as $i => $c): ?>
        <?php
            $reasons = PlanningTriageRules::pendingReasons($c);
            $stale = PlanningTriageRules::isStale($c['created_at'] ?? null);
            $href = baseUrl('planning?card=' . (int) $c['id']);
        ?>
        <div class="pcb-item <?= $stale ? 'is-stale' : '' ?> <?= $i >= 3 ? 'pcb-extra' : '' ?>">
            <div class="pcb-main">
                <div class="pcb-card-title"><?= escape($c['title']) ?></div>
                <div class="pcb-meta">
                    <?php if (!empty($c['company_name'])): ?><span><i class="bi bi-building"></i> <?= escape($c['company_name']) ?></span><?php endif; ?>
                    <span><i class="bi bi-person"></i> <?= escape($c['created_by_name'] ?? 'Cliente') ?></span>
                    <span class="<?= $stale ? 'text-danger fw-semibold' : '' ?>"><i class="bi bi-clock"></i> <?= escape(PlanningTriageRules::ageLabel($c['created_at'] ?? null)) ?></span>
                    <?php foreach ($reasons as $r): ?><span class="pcb-reason"><?= escape($r) ?></span><?php endforeach; ?>
                </div>
            </div>
            <?php if ($inPlanning): ?>
            <button type="button" class="btn btn-sm btn-warning pcb-btn" onclick="openCardModal(<?= (int) $c['id'] ?>)">Revisar</button>
            <?php else: ?>
            <a class="btn btn-sm btn-warning pcb-btn" href="<?= escape($href) ?>">Revisar</a>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if ($total > $shown): ?>
        <div class="pcb-more pcb-extra">e mais <?= $total - $shown ?> aguardando triagem.</div>
        <?php endif; ?>
    </div>
    <?php if ($shown > 3): ?>
    <button type="button" class="btn btn-sm btn-link pcb-toggle" id="pcb-toggle" aria-expanded="false"
            onclick="var b=document.getElementById('pending-client-banner');var o=b.classList.toggle('is-open');this.setAttribute('aria-expanded',o);this.textContent=o?'Mostrar menos':'Ver mais <?= $total - 3 ?>';">Ver mais <?= $total - 3 ?></button>
    <?php endif; ?>
</div>
<style>
.pending-client-banner { background:#fff8e6; border:1px solid #fcd34d; border-left:5px solid #f59e0b; border-radius:8px; padding:12px 14px; margin-bottom:16px; }
.pcb-head { display:flex; flex-wrap:wrap; align-items:baseline; gap:4px 12px; margin-bottom:8px; }
.pcb-title { font-size:.92rem; color:#7a5900; }
.pcb-title .bi { color:#f59e0b; margin-right:4px; }
.pcb-sub { color:#9a7b2e; }
.pcb-list { display:flex; flex-direction:column; gap:6px; }
.pcb-item { display:flex; align-items:center; justify-content:space-between; gap:10px; background:#fff; border:1px solid #f3e3b0; border-radius:6px; padding:8px 10px; }
.pcb-item.is-stale { border-color:#f5b5b5; background:#fff7f7; }
.pcb-main { min-width:0; flex:1; }
.pcb-card-title { font-size:.84rem; font-weight:600; color:#333; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pcb-meta { display:flex; flex-wrap:wrap; gap:2px 12px; font-size:.7rem; color:#777; }
.pcb-reason { background:#fde68a; color:#7a5900; border-radius:10px; padding:0 8px; font-weight:600; }
.pcb-btn { flex-shrink:0; }
.pcb-more { font-size:.72rem; color:#9a7b2e; text-align:center; }
.pending-client-banner:not(.is-open) .pcb-extra { display:none; }
.pcb-toggle { display:block; margin:6px auto 0; font-size:.78rem; color:#7a5900; padding:0; }
@media (max-width: 576px) {
    .pcb-item { flex-direction:column; align-items:stretch; }
    .pcb-btn { width:100%; }
    .pcb-card-title { white-space:normal; }
}
</style>
