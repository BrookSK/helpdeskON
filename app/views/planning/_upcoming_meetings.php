<?php
/**
 * Próximas reuniões da Agenda do usuário (hoje + 7 dias), no topo do Planejamento.
 * Espera: $upcomingMeetings (eventos de PlanningMeetingRules::toEvent), $canOpenAgenda.
 */
$um = $upcomingMeetings ?? [];
if (empty($um)) return;
?>
<div class="upcoming-meetings" id="upcoming-meetings">
    <div class="um-head">
        <i class="bi bi-camera-video"></i> <strong>Suas próximas reuniões</strong>
        <?php if (!empty($canOpenAgenda)): ?>
        <a href="<?= baseUrl('agenda') ?>" class="um-link">Abrir Agenda</a>
        <?php endif; ?>
    </div>
    <div class="um-list">
        <?php foreach ($um as $m): ?>
        <?php $day = PlanningMeetingRules::dayLabel($m['meeting_at']); ?>
        <div class="um-item <?= $day === 'Hoje' ? 'is-today' : '' ?><?= !empty($canOpenAgenda) ? ' is-editable' : '' ?>"<?php if (!empty($canOpenAgenda)): ?> role="button" tabindex="0" title="Abrir a reunião para editar" onclick="if (typeof openMeetingModal === 'function') openMeetingModal(<?= (int) $m['id'] ?>)"<?php endif; ?>>
            <div class="um-when">
                <span class="um-day"><?= escape($day) ?></span>
                <span class="um-time"><?= escape(PlanningMeetingRules::timeLabel($m['meeting_at'])) ?></span>
            </div>
            <div class="um-body">
                <div class="um-title" title="<?= escape($m['title']) ?>"><?= escape($m['title']) ?></div>
                <div class="um-meta">
                    <span class="um-type"><?= escape($m['type_label']) ?></span>
                    <?php if ($m['client'] !== ''): ?><span><i class="bi bi-person-badge"></i> <?= escape($m['client']) ?></span><?php endif; ?>
                    <?php if ($m['participants']): ?><span title="<?= escape(implode(', ', $m['participants'])) ?>"><i class="bi bi-people"></i> <?= escape(implode(', ', array_slice($m['participants'], 0, 3))) ?><?= count($m['participants']) > 3 ? ' +' . (count($m['participants']) - 3) : '' ?></span><?php endif; ?>
                </div>
            </div>
            <?php if ($m['meet_link'] !== ''): ?>
            <a class="btn btn-sm btn-outline-primary um-join" href="<?= escape($m['meet_link']) ?>" target="_blank" rel="noopener" onclick="event.stopPropagation()">Entrar</a>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<style>
.upcoming-meetings { background:#f0f7ff; border:1px solid #bfdbfe; border-left:5px solid #2563eb; border-radius:8px; padding:10px 14px; margin-bottom:16px; }
.um-head { font-size:.88rem; color:#1e3a8a; margin-bottom:8px; display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.um-link { margin-left:auto; font-size:.75rem; }
.um-list { display:flex; flex-wrap:wrap; gap:8px; }
.um-item { display:flex; align-items:center; gap:10px; background:#fff; border:1px solid #dbeafe; border-radius:6px; padding:8px 10px; flex:1 1 280px; max-width:420px; min-width:0; }
.um-item.is-today { border-color:#2563eb; }
.um-item.is-editable { cursor:pointer; }
.um-item.is-editable:hover { border-color:#93c5fd; box-shadow:0 1px 4px rgba(37,99,235,.15); }
.um-when { text-align:center; min-width:56px; line-height:1.15; }
.um-day { display:block; font-size:.66rem; color:#555; text-transform:capitalize; }
.um-time { display:block; font-size:1.05rem; font-weight:700; color:#1e3a8a; }
.um-body { min-width:0; flex:1; }
.um-title { font-size:.84rem; font-weight:600; color:#333; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.um-meta { display:flex; flex-wrap:wrap; gap:2px 10px; font-size:.7rem; color:#777; }
.um-type { background:#dbeafe; color:#1e3a8a; border-radius:10px; padding:0 8px; font-weight:600; }
.um-join { flex-shrink:0; }
@media (max-width: 576px) {
    .um-item { flex-basis:100%; max-width:none; }
}
</style>
