<?php $pageTitle = 'Atividades do dia'; $currentPage = 'crm_activities'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>
<?php
$isAdmin = ($user['role'] ?? '') === 'super_admin';
$isToday = $day === $today;
$prevDay = date('Y-m-d', strtotime($day . ' -1 day'));
$nextDay = date('Y-m-d', strtotime($day . ' +1 day'));
$userParam = $isAdmin ? ($scope === null ? 'all' : (string) $scope) : '';
$link = function ($d) use ($userParam) {
    return baseUrl('activities?date=' . $d . ($userParam !== '' ? '&user=' . rawurlencode($userParam) : ''));
};
$weekdays = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$dayLabel = ($isToday ? 'Hoje, ' : '') . $weekdays[(int) date('w', strtotime($day))] . ', ' . date('d/m/Y', strtotime($day));

$groups = ['overdue' => [], 'today' => [], 'done' => []];
foreach ($activities as $a) {
    $b = $a['bucket'];
    if ($b === 'overdue') $groups['overdue'][] = $a;
    elseif ($b === 'done') $groups['done'][] = $a;
    else $groups['today'][] = $a;
}
$showOwner = $isAdmin && $scope === null;
?>

<div class="main-content">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="mb-0 fw-semibold"><i class="bi bi-list-check"></i> Atividades do dia</h5>
            <small class="text-muted">O que está marcado para você: responder clientes, ligações, follow-ups e reuniões.</small>
        </div>
        <button type="button" class="btn btn-sm btn-primary" id="btn-new-activity" onclick="openNewActivity()" <?= $available ? '' : 'disabled' ?>><i class="bi bi-plus-lg"></i> Nova atividade</button>
    </div>

    <?php if (!$available): ?>
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> As atividades ainda não estão disponíveis neste servidor: falta rodar a migration <strong>176_sales_activities.sql</strong>.</div>
    <?php endif; ?>

    <!-- Dia + responsável -->
    <div class="card mb-3">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center gap-2" id="act-day-bar">
            <div class="btn-group btn-group-sm" role="group" aria-label="Navegar entre os dias">
                <a class="btn btn-outline-secondary" href="<?= $link($prevDay) ?>" title="Dia anterior" aria-label="Dia anterior"><i class="bi bi-chevron-left"></i></a>
                <a class="btn btn-outline-secondary <?= $isToday ? 'active' : '' ?>" href="<?= $link($today) ?>">Hoje</a>
                <a class="btn btn-outline-secondary" href="<?= $link($nextDay) ?>" title="Próximo dia" aria-label="Próximo dia"><i class="bi bi-chevron-right"></i></a>
            </div>
            <input type="date" class="form-control form-control-sm" id="act-date" value="<?= escape($day) ?>" style="max-width:160px;" onchange="goDay(this.value)" aria-label="Escolher dia">
            <span class="fw-medium small" id="act-day-label"><?= escape($dayLabel) ?></span>
            <?php if ($isAdmin): ?>
            <select class="form-select form-select-sm ms-md-auto" id="act-user" style="max-width:220px;" onchange="goUser(this.value)" aria-label="Responsável">
                <option value="all" <?= $scope === null ? 'selected' : '' ?>>Todos os responsáveis</option>
                <?php foreach ($team as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= $scope === (int) $m['id'] ? 'selected' : '' ?>><?= escape($m['name']) ?><?= (int) $m['id'] === (int) $user['id'] ? ' (você)' : '' ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
        </div>
    </div>

    <!-- Resumo -->
    <div class="d-flex flex-wrap gap-2 mb-3" id="act-summary">
        <?php if ($isToday): ?>
        <span class="badge rounded-pill <?= count($groups['overdue']) ? 'bg-danger' : 'bg-light text-dark border' ?>" data-count="overdue"><i class="bi bi-exclamation-triangle"></i> <?= count($groups['overdue']) ?> atrasada<?= count($groups['overdue']) !== 1 ? 's' : '' ?></span>
        <?php endif; ?>
        <span class="badge rounded-pill bg-primary" data-count="today"><i class="bi bi-calendar-check"></i> <?= count($groups['today']) ?> para <?= $isToday ? 'hoje' : 'o dia' ?></span>
        <span class="badge rounded-pill bg-success" data-count="done"><i class="bi bi-check2"></i> <?= count($groups['done']) ?> concluída<?= count($groups['done']) !== 1 ? 's' : '' ?></span>
        <?php if (!empty($meetings)): ?>
        <span class="badge rounded-pill bg-info text-dark" data-count="meetings"><i class="bi bi-people"></i> <?= count($meetings) ?> reunião<?= count($meetings) !== 1 ? 'ões' : '' ?></span>
        <?php endif; ?>
        <?php if ($isToday && $linkedinToday > 0): ?>
        <a class="badge rounded-pill bg-light text-primary border text-decoration-none" href="<?= baseUrl('linkedin/queue') ?>" data-count="linkedin"><i class="bi bi-linkedin"></i> <?= $linkedinToday ?> ação<?= $linkedinToday !== 1 ? 'ões' : '' ?> do LinkedIn em Minhas Ações</a>
        <?php endif; ?>
    </div>

    <?php if (!empty($meetings)): ?>
    <h6 class="small text-uppercase text-muted fw-semibold mb-2">Reuniões da Agenda</h6>
    <div class="list-group mb-3" id="act-meetings">
        <?php foreach ($meetings as $m): ?>
        <a class="list-group-item list-group-item-action d-flex gap-2 align-items-start" href="<?= baseUrl('agenda') ?>">
            <span class="fw-semibold text-nowrap small"><?= $m['meeting_at'] ? date('H:i', strtotime($m['meeting_at'])) : '--:--' ?></span>
            <span class="flex-grow-1" style="min-width:0;">
                <span class="d-block text-truncate small fw-medium"><i class="bi bi-people text-info"></i> <?= escape($m['title']) ?></span>
                <span class="d-block text-muted text-truncate" style="font-size:0.75rem;"><?= escape($m['crm_contact_name'] ?: ($m['client_name'] ?: '')) ?><?= $showOwner && $m['assigned_name'] ? ' · ' . escape($m['assigned_name']) : '' ?></span>
            </span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php
    $renderActivity = function ($a) use ($showOwner, $isToday) {
        $type = SalesActivityRules::normalizeType($a['activity_type']);
        $icon = SalesActivityRules::ICONS[$type];
        $done = $a['status'] === SalesActivityRules::STATUS_DONE;
        $late = in_array($a['bucket'], ['overdue', 'late_today'], true);
        $when = $a['bucket'] === 'overdue' ? date('d/m H:i', strtotime($a['due_at'])) : date('H:i', strtotime($a['due_at']));
        $lead = $a['contact_name'] ?: ($a['push_name'] ?: '');
        $openUrl = null;
        $openLabel = '';
        if (!empty($a['contact_id'])) {
            if ($a['channel'] === 'email') { $openUrl = baseUrl('prospection/inbox'); $openLabel = 'Abrir Caixa de Entrada'; }
            elseif (!empty($a['phone']) || $a['channel'] === 'whatsapp') { $openUrl = baseUrl('whatsapp/chat/' . (int) $a['contact_id']); $openLabel = 'Abrir conversa'; }
        }
        ob_start(); ?>
        <div class="list-group-item act-item <?= $done ? 'act-done' : '' ?>" data-id="<?= (int) $a['id'] ?>" data-bucket="<?= escape($a['bucket']) ?>">
            <div class="d-flex gap-2 align-items-start">
                <span class="act-icon <?= $done ? 'text-success' : ($late ? 'text-danger' : 'text-primary') ?>"><i class="bi <?= $done ? 'bi-check-circle-fill' : $icon ?>"></i></span>
                <div class="flex-grow-1" style="min-width:0;">
                    <div class="d-flex flex-wrap align-items-center gap-1">
                        <span class="small fw-semibold <?= $late && !$done ? 'text-danger' : 'text-muted' ?>" title="Horário marcado"><?= $when ?></span>
                        <span class="act-title fw-medium small <?= $done ? 'text-decoration-line-through text-muted' : '' ?>"><?= escape($a['title']) ?></span>
                        <span class="badge bg-light text-dark border fw-normal" style="font-size:0.65rem;"><?= escape(SalesActivityRules::typeLabel($type)) ?></span>
                        <?php if ($a['source'] === SalesActivityRules::SOURCE_REPLY): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border fw-normal" style="font-size:0.65rem;" title="Criada sozinha porque o lead respondeu">automática</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($lead !== '' || $showOwner): ?>
                    <div class="text-muted text-truncate" style="font-size:0.75rem;">
                        <?php if ($lead !== ''): ?><i class="bi bi-person"></i> <?= escape($lead) ?><?php endif; ?>
                        <?php if (!empty($a['phone']) && $a['channel'] !== 'email'): ?> · <?= escape($a['phone']) ?><?php endif; ?>
                        <?php if (!empty($a['lead_email']) && $a['channel'] === 'email'): ?> · <?= escape($a['lead_email']) ?><?php endif; ?>
                        <?php if ($showOwner): ?> · <i class="bi bi-person-badge"></i> <?= escape($a['assigned_name'] ?: 'sem responsável') ?><?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($a['notes'])): ?>
                    <div class="act-notes small text-body-secondary mt-1"><?= nl2br(escape($a['notes'])) ?></div>
                    <?php endif; ?>
                    <div class="d-flex flex-wrap gap-1 mt-2">
                        <?php if ($openUrl && !$done): ?>
                        <a class="btn btn-sm btn-outline-primary py-0" href="<?= $openUrl ?>"><i class="bi <?= $a['channel'] === 'email' ? 'bi-envelope-open' : 'bi-whatsapp' ?>"></i> <?= $openLabel ?></a>
                        <?php endif; ?>
                        <?php if ($done): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0" onclick="actAction('reopen', <?= (int) $a['id'] ?>, this)"><i class="bi bi-arrow-counterclockwise"></i> Reabrir</button>
                        <?php else: ?>
                        <button type="button" class="btn btn-sm btn-success py-0" onclick="actAction('done', <?= (int) $a['id'] ?>, this)"><i class="bi bi-check2"></i> Concluir</button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0" onclick="actDelete(<?= (int) $a['id'] ?>, this)" title="Excluir atividade" aria-label="Excluir atividade"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
            </div>
        </div>
        <?php return ob_get_clean();
    };
    ?>

    <?php if ($available && empty($activities)): ?>
    <div class="card" id="act-empty">
        <div class="card-body text-center text-muted py-5">
            <i class="bi bi-check2-all" style="font-size:2.5rem;color:#ccc;"></i>
            <p class="mt-2 mb-0">Nenhuma atividade marcada para <?= $isToday ? 'hoje' : 'este dia' ?>.</p>
            <small>Quando um lead responder um e-mail ou WhatsApp da sequência, a atividade de responder aparece aqui.</small>
        </div>
    </div>
    <?php endif; ?>

    <?php foreach (['overdue' => 'Atrasadas', 'today' => ($isToday ? 'Para hoje' : 'Marcadas para o dia'), 'done' => 'Concluídas'] as $key => $label): ?>
    <?php if (!empty($groups[$key])): ?>
    <h6 class="small text-uppercase fw-semibold mb-2 <?= $key === 'overdue' ? 'text-danger' : 'text-muted' ?>"><?= $label ?></h6>
    <div class="list-group mb-3" id="act-group-<?= $key ?>">
        <?php foreach ($groups[$key] as $a) echo $renderActivity($a); ?>
    </div>
    <?php endif; ?>
    <?php endforeach; ?>
</div>

<!-- Modal: nova atividade -->
<div class="modal fade" id="activityModal" tabindex="-1" aria-labelledby="activity-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="activity-modal-title"><i class="bi bi-plus-lg"></i> Nova atividade</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small mb-1" for="act-title">O que precisa ser feito *</label>
                    <input type="text" id="act-title" class="form-control form-control-sm" maxlength="255" placeholder="Ex.: Ligar para confirmar a proposta">
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-12 col-sm-4">
                        <label class="form-label small mb-1" for="act-type">Tipo</label>
                        <select id="act-type" class="form-select form-select-sm">
                            <?php foreach (SalesActivityRules::TYPES as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= $k === 'task' ? 'selected' : '' ?>><?= escape($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-7 col-sm-4">
                        <label class="form-label small mb-1" for="act-new-date">Dia</label>
                        <input type="date" id="act-new-date" class="form-control form-control-sm" value="<?= escape($day) ?>">
                    </div>
                    <div class="col-5 col-sm-4">
                        <label class="form-label small mb-1" for="act-new-time">Horário</label>
                        <input type="time" id="act-new-time" class="form-control form-control-sm" value="09:00">
                    </div>
                </div>
                <div class="mb-2 position-relative">
                    <label class="form-label small mb-1" for="act-lead-search">Lead (opcional)</label>
                    <input type="hidden" id="act-lead-id" value="">
                    <div class="input-group input-group-sm">
                        <input type="text" id="act-lead-search" class="form-control" placeholder="Buscar por nome, e-mail ou telefone" autocomplete="off" oninput="searchLeads(this.value)">
                        <button class="btn btn-outline-secondary" type="button" id="act-lead-clear" onclick="clearLead()" title="Tirar o lead" aria-label="Tirar o lead" style="display:none;"><i class="bi bi-x"></i></button>
                    </div>
                    <div class="list-group position-absolute w-100 shadow-sm" id="act-lead-results" style="z-index:1060;display:none;max-height:220px;overflow-y:auto;"></div>
                </div>
                <?php if ($isAdmin): ?>
                <div class="mb-2">
                    <label class="form-label small mb-1" for="act-assigned">Responsável</label>
                    <select id="act-assigned" class="form-select form-select-sm">
                        <?php foreach ($team as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === (int) ($scope ?? $user['id']) ? 'selected' : '' ?>><?= escape($m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div>
                    <label class="form-label small mb-1" for="act-notes">Observações</label>
                    <textarea id="act-notes" class="form-control form-control-sm" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm btn-primary" id="act-save" onclick="saveActivity(this)"><i class="bi bi-check-lg"></i> Salvar</button>
            </div>
        </div>
    </div>
</div>

<style>
.act-item .act-icon { font-size: 1.1rem; line-height: 1.2; }
.act-item.act-done { background: #f8f9fa; }
.act-notes { white-space: normal; overflow-wrap: anywhere; }
.act-title { overflow-wrap: anywhere; }
</style>

<script>
const ACT_BASE = '<?= baseUrl('') ?>';
const ACT_USER_PARAM = <?= json_encode($userParam) ?>;

function goDay(d) {
    if (!d) return;
    location.href = ACT_BASE + 'activities?date=' + encodeURIComponent(d) + (ACT_USER_PARAM ? '&user=' + encodeURIComponent(ACT_USER_PARAM) : '');
}
function goUser(u) {
    location.href = ACT_BASE + 'activities?date=' + encodeURIComponent(document.getElementById('act-date').value) + '&user=' + encodeURIComponent(u);
}

function actPost(url, data) {
    const fd = new FormData();
    Object.keys(data || {}).forEach(k => fd.append(k, data[k]));
    return fetch(ACT_BASE + url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json().catch(() => ({ error: 'Erro ao falar com o servidor.' })));
}

function actAction(action, id, btn) {
    btn.disabled = true;
    actPost('activities/' + action + '/' + id).then(d => {
        if (d.error) { btn.disabled = false; alert(d.error); return; }
        location.reload();
    });
}

function actDelete(id, btn) {
    if (!confirm('Excluir esta atividade?')) return;
    actAction('delete', id, btn);
}

let activityModal = null;
function openNewActivity() {
    document.getElementById('act-title').value = '';
    document.getElementById('act-type').value = 'task';
    document.getElementById('act-notes').value = '';
    clearLead();
    if (!activityModal) activityModal = new bootstrap.Modal(document.getElementById('activityModal'));
    activityModal.show();
    setTimeout(() => document.getElementById('act-title').focus(), 300);
}

function saveActivity(btn) {
    const title = document.getElementById('act-title').value.trim();
    if (!title) { alert('Informe o que precisa ser feito.'); return; }
    const data = {
        title: title,
        activity_type: document.getElementById('act-type').value,
        date: document.getElementById('act-new-date').value,
        time: document.getElementById('act-new-time').value,
        contact_id: document.getElementById('act-lead-id').value,
        notes: document.getElementById('act-notes').value,
    };
    const assigned = document.getElementById('act-assigned');
    if (assigned) data.assigned_to = assigned.value;
    btn.disabled = true;
    actPost('activities/save', data).then(d => {
        btn.disabled = false;
        if (d.error) { alert(d.error); return; }
        goDay(data.date);
    });
}

let leadTimer = null;
function searchLeads(q) {
    const box = document.getElementById('act-lead-results');
    document.getElementById('act-lead-id').value = '';
    clearTimeout(leadTimer);
    if (q.trim().length < 2) { box.style.display = 'none'; box.innerHTML = ''; return; }
    leadTimer = setTimeout(() => {
        fetch(ACT_BASE + 'activities/leads?q=' + encodeURIComponent(q.trim()), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json()).then(d => {
                const leads = d.leads || [];
                box.innerHTML = '';
                if (!leads.length) {
                    box.innerHTML = '<div class="list-group-item small text-muted">Nenhum lead encontrado.</div>';
                } else {
                    leads.forEach(l => {
                        const b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'list-group-item list-group-item-action small py-1';
                        b.innerHTML = '<span class="fw-medium"></span><br><span class="text-muted" style="font-size:0.72rem;"></span>';
                        b.querySelector('.fw-medium').textContent = l.name;
                        b.querySelector('.text-muted').textContent = l.detail || '';
                        b.onclick = () => pickLead(l);
                        box.appendChild(b);
                    });
                }
                box.style.display = 'block';
            });
    }, 250);
}
function pickLead(l) {
    document.getElementById('act-lead-id').value = l.id;
    document.getElementById('act-lead-search').value = l.name;
    document.getElementById('act-lead-results').style.display = 'none';
    document.getElementById('act-lead-clear').style.display = '';
}
function clearLead() {
    document.getElementById('act-lead-id').value = '';
    document.getElementById('act-lead-search').value = '';
    document.getElementById('act-lead-results').style.display = 'none';
    document.getElementById('act-lead-clear').style.display = 'none';
}
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
