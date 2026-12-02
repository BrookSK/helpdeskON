<?php
/**
 * Mural "Quem está indisponível": hoje + próximos dias, de todas as pessoas, no
 * topo do Planejamento (logo abaixo das próximas reuniões). Só aparece quando há
 * alguém indisponível no período.
 * Espera: $unavailBoard (itens de UnavailabilityRules::boardItems).
 */
$ub = $unavailBoard ?? [];
if (empty($ub)) return;
?>
<div class="unavail-board" id="unavail-board">
    <div class="ub-head">
        <i class="bi bi-slash-circle"></i> <strong>Quem está indisponível</strong>
        <span class="ub-sub">hoje e próximos dias</span>
        <button type="button" class="ub-link" onclick="openUnavailModal()">Registrar indisponibilidade</button>
    </div>
    <div class="ub-list">
        <?php foreach ($ub as $it): ?>
        <div class="ub-item <?= $it['is_now'] ? 'is-now' : '' ?>" data-unavail-id="<?= (int) $it['id'] ?>">
            <div class="ub-when">
                <span class="ub-day"><?= escape($it['is_now'] ? 'Agora' : $it['day_label']) ?></span>
                <span class="ub-range"><?= escape($it['range_label']) ?></span>
            </div>
            <div class="ub-body">
                <div class="ub-name" title="<?= escape($it['user_name']) ?>"><?= escape($it['user_name']) ?></div>
                <?php if (!empty($it['repeat_label'])): ?>
                <div class="ub-rep"><i class="bi bi-arrow-repeat"></i> <?= escape($it['repeat_label']) ?></div>
                <?php endif; ?>
                <?php if ($it['reason'] !== ''): ?>
                <div class="ub-reason" title="<?= escape($it['reason']) ?>"><?= escape($it['reason']) ?></div>
                <?php endif; ?>
            </div>
            <?php if (!empty($it['can_manage'])): ?>
            <button type="button" class="ub-edit" title="Editar" aria-label="Editar indisponibilidade" onclick="editUnavail(<?= (int) $it['id'] ?>)"><i class="bi bi-pencil"></i></button>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<style>
.unavail-board { background:#f8fafc; border:1px solid #cbd5e1; border-left:5px solid #475569; border-radius:8px; padding:10px 14px; margin-bottom:16px; }
.ub-head { font-size:.88rem; color:#334155; margin-bottom:8px; display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.ub-sub { font-size:.72rem; color:#64748b; }
.ub-link { margin-left:auto; font-size:.75rem; background:none; border:0; padding:0; color:#2563eb; cursor:pointer; }
.ub-link:hover { text-decoration:underline; }
.ub-list { display:flex; flex-wrap:wrap; gap:8px; }
.ub-item { display:flex; align-items:center; gap:10px; background:#fff; border:1px solid #e2e8f0; border-radius:6px; padding:8px 10px; flex:1 1 240px; max-width:360px; min-width:0; }
.ub-item.is-now { border-color:#dc2626; background:#fef2f2; }
.ub-when { text-align:center; min-width:76px; line-height:1.15; }
.ub-day { display:block; font-size:.66rem; color:#555; text-transform:capitalize; }
.ub-item.is-now .ub-day { color:#b91c1c; font-weight:700; text-transform:uppercase; }
.ub-range { display:block; font-size:.86rem; font-weight:700; color:#334155; white-space:nowrap; }
.ub-body { min-width:0; flex:1; }
.ub-edit { flex-shrink:0; border:1px solid #cbd5e1; background:#fff; color:#334155; border-radius:6px; width:30px; height:30px; display:flex; align-items:center; justify-content:center; cursor:pointer; }
.ub-edit:hover { background:#f1f5f9; }
.ub-name { font-size:.84rem; font-weight:600; color:#333; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.ub-rep { font-size:.7rem; color:#475569; }
.ub-reason { font-size:.72rem; color:#777; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
@media (max-width: 576px) {
    .ub-item { flex-basis:100%; max-width:none; }
}
</style>
