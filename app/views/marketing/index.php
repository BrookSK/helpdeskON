<?php $pageTitle = 'Marketing - ON Solutions Helpdesk'; $currentPage = 'marketing'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<?php
$statusMeta = [
    'rascunho' => ['Rascunho', '#9e9e9e'],
    'ideia' => ['Ideia', '#607d8b'],
    'em_producao' => ['Em produção', '#e65100'],
    'aguardando_aprovacao' => ['Aguardando aprovação', '#7b1fa2'],
    'aprovado' => ['Aprovado', '#2e7d32'],
    'agendado' => ['Agendado', '#1565c0'],
    'publicado' => ['Publicado', '#00897b'],
    'rejeitado' => ['Rejeitado', '#d32f2f'],
    'falhou' => ['Falha ao publicar', '#b71c1c'],
    'arquivado' => ['Arquivado', '#78909c'],
];
$socialNetworks = ['Instagram', 'Facebook', 'LinkedIn', 'TikTok', 'YouTube', 'X (Twitter)', 'WhatsApp', 'Blog', 'Outro'];
?>

<div class="main-content">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="mb-0 fw-semibold"><i class="bi bi-megaphone"></i> Marketing</h5>
            <small class="text-muted">Calendário editorial e produção de conteúdo</small>
        </div>
        <div class="d-flex gap-2">
            <?php if ($isAdmin): ?>
            <button class="btn btn-outline-secondary btn-sm" onclick="openZernioModal()" title="Contas Zernio e regras de aprovação"><i class="bi bi-plug"></i> Contas Zernio</button>
            <button class="btn btn-outline-secondary btn-sm" onclick="openAlertsModal()" title="Quem recebe WhatsApp quando um post espera aprovação"><i class="bi bi-bell"></i> Avisos de aprovação</button>
            <button class="btn btn-outline-secondary btn-sm" onclick="openHolidaysModal()" title="Buscar datas comemorativas com IA"><i class="bi bi-stars"></i> Datas com IA</button>
            <?php endif; ?>
            <button class="btn btn-outline-primary btn-sm" onclick="openItemModal()" title="Demanda interna, sem publicar numa rede"><i class="bi bi-plus-lg"></i> Nova demanda</button>
            <?php if (!empty($zernioAccounts)): ?>
            <a class="btn btn-primary btn-sm" href="<?= baseUrl('marketing/compose') ?>"><i class="bi bi-send-plus"></i> Nova publicação</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Abas principais -->
    <ul class="nav nav-pills mkt-tabs mb-3 flex-wrap" id="mkt-tabs">
        <li class="nav-item"><button class="nav-link active" data-tab="calendario" onclick="switchMktTab('calendario')"><i class="bi bi-calendar3"></i> Calendário</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="painel" onclick="switchMktTab('painel')"><i class="bi bi-kanban"></i> Painel</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="pendencias" onclick="switchMktTab('pendencias')"><i class="bi bi-list-check"></i> Pendências</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="em_producao" onclick="switchMktTab('em_producao')"><i class="bi bi-pencil-square"></i> Em produção</button></li>
        <?php if ($isAdmin): ?>
        <li class="nav-item"><button class="nav-link" data-tab="aprovacoes" onclick="switchMktTab('aprovacoes')"><i class="bi bi-check2-circle"></i> Aprovações <span class="badge bg-danger ms-1" id="approval-count" style="display:none;">0</span></button></li>
        <?php endif; ?>
        <li class="nav-item"><button class="nav-link" data-tab="aprovado" onclick="switchMktTab('aprovado')"><i class="bi bi-patch-check"></i> Aprovado</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="agendado" onclick="switchMktTab('agendado')"><i class="bi bi-calendar-check"></i> Agendado</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="publicado" onclick="switchMktTab('publicado')"><i class="bi bi-send-check"></i> Publicado</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="rejeitado" onclick="switchMktTab('rejeitado')"><i class="bi bi-x-circle"></i> Rejeitado</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="falhou" onclick="switchMktTab('falhou')"><i class="bi bi-exclamation-octagon"></i> Falhas</button></li>
        <?php if ($isAdmin): ?>
        <li class="nav-item"><button class="nav-link" data-tab="relatorio" onclick="switchMktTab('relatorio')"><i class="bi bi-graph-up"></i> Relatórios</button></li>
        <?php endif; ?>
    </ul>

    <!-- ===== CALENDÁRIO ===== -->
    <div id="tab-calendario" class="mkt-tab-panel">
        <div class="card">
            <div class="card-body p-2 p-md-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <button class="btn btn-sm btn-outline-secondary" id="cal-prev"><i class="bi bi-chevron-left"></i></button>
                        <button class="btn btn-sm btn-outline-secondary" id="cal-today">Hoje</button>
                        <button class="btn btn-sm btn-outline-secondary" id="cal-next"><i class="bi bi-chevron-right"></i></button>
                        <h6 class="mb-0 ms-2 fw-semibold" id="cal-title" style="min-width:170px;"></h6>
                    </div>
                    <div class="btn-group btn-group-sm" id="cal-mode-toggle">
                        <button type="button" class="btn btn-outline-primary active" data-mode="month">Mês</button>
                        <button type="button" class="btn btn-outline-primary" data-mode="week">Semana</button>
                    </div>
                </div>
                <div id="calendar-container"></div>
            </div>
        </div>
    </div>

    <!-- ===== PAINEL (kanban por situação) ===== -->
    <div id="tab-painel" class="mkt-tab-panel" style="display:none;">
        <div id="painel-list"><div class="text-muted small py-4 text-center">Carregando...</div></div>
    </div>

    <!-- ===== RELATÓRIOS (admin) ===== -->
    <?php if ($isAdmin): ?>
    <div id="tab-relatorio" class="mkt-tab-panel" style="display:none;">
        <div class="card"><div class="card-body">
            <div class="row g-2 align-items-end mb-3">
                <div class="col-6 col-md-2"><label class="form-label small mb-0">De</label><input type="date" id="rep-start" class="form-control form-control-sm" value="<?= date('Y-m-01') ?>"></div>
                <div class="col-6 col-md-2"><label class="form-label small mb-0">Até</label><input type="date" id="rep-end" class="form-control form-control-sm" value="<?= date('Y-m-t') ?>"></div>
                <div class="col-12 col-md-4"><label class="form-label small mb-0">Conta</label>
                    <select id="rep-account" class="form-select form-select-sm"><option value="">Todas</option>
                        <?php foreach ($zernioAccounts as $za): ?><option value="<?= $za['id'] ?>"><?= escape(ucfirst($za['platform'])) ?> — <?= escape($za['display_name'] ?: $za['username']) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="col-12 col-md-4 d-flex gap-2">
                    <button class="btn btn-sm btn-primary" onclick="loadReport()"><i class="bi bi-search"></i> Gerar</button>
                    <button class="btn btn-sm btn-outline-secondary" onclick="downloadReportCsv()"><i class="bi bi-download"></i> Exportar CSV</button>
                </div>
            </div>
            <div id="rep-summary" class="d-flex flex-wrap gap-2 mb-3"></div>
            <div class="table-responsive"><table class="table table-sm align-middle" style="font-size:0.8rem;">
                <thead><tr><th>Título</th><th>Conta</th><th>Data</th><th>Situação</th><th>Por quem</th><th>Obs.</th></tr></thead>
                <tbody id="rep-body"><tr><td colspan="6" class="text-muted text-center py-3">Clique em Gerar.</td></tr></tbody>
            </table></div>
        </div></div>
    </div>
    <?php endif; ?>

    <!-- ===== LISTA (Pendências / Aprovações / Status específicos) ===== -->
    <div id="tab-lista" class="mkt-tab-panel" style="display:none;">
        <!-- Seleção em massa: marcar vários (ou todos da aba) e excluir de uma vez -->
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2" id="mkt-bulk-bar">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="mkt-sel-all">
                <label class="form-check-label small" for="mkt-sel-all">Selecionar todos</label>
            </div>
            <span class="small text-muted" id="mkt-sel-count">0 selecionado(s)</span>
            <button type="button" class="btn btn-sm btn-outline-danger d-none" id="mkt-bulk-delete"><i class="bi bi-trash"></i> Excluir selecionados</button>
            <button type="button" class="btn btn-sm btn-link p-0 text-muted d-none" id="mkt-sel-clear">Limpar seleção</button>
            <span class="small ms-2" id="mkt-bulk-msg"></span>
        </div>
        <div id="lista-list">
            <div class="text-muted small py-4 text-center">Carregando...</div>
        </div>
    </div>
</div>

<?php require APP_PATH . '/views/marketing/_modals.php'; ?>

<style>
.mkt-tabs .nav-link { color: #555; font-size: 0.85rem; border-radius: 8px; }
.mkt-tabs .nav-link.active { background: var(--primary); color: #fff; }
.mkt-cards-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; }
.mkt-status-group { margin-bottom: 22px; }
.mkt-status-head { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; padding-bottom: 6px; border-bottom: 1px solid #eef0f2; }
.mkt-status-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
.mkt-status-title { font-size: 0.82rem; font-weight: 600; color: #445; text-transform: uppercase; letter-spacing: .4px; }
.mkt-status-count { font-size: 0.68rem; font-weight: 600; background: #eef0f2; color: #667; border-radius: 20px; padding: 1px 8px; }
.mkt-btn-warning { background: #f5a623; border: 1px solid #f5a623; color: #fff; }
.mkt-btn-warning:hover, .mkt-btn-warning:focus { background: #e0951a; border-color: #e0951a; color: #fff; }
.mkt-btn-danger { background: #d32f2f; border: 1px solid #d32f2f; color: #fff; }
.mkt-btn-danger:hover, .mkt-btn-danger:focus { background: #b71c1c; border-color: #b71c1c; color: #fff; }

/* Kanban */
.mkt-kanban { display: flex; gap: 14px; align-items: flex-start; overflow-x: auto; padding-bottom: 8px; }
.mkt-kanban-col { flex: 1 1 0; min-width: 280px; background: #f4f6f8; border-radius: 12px; display: flex; flex-direction: column; max-height: calc(100vh - 230px); }
.mkt-kanban-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 12px; background: #fff; border-radius: 12px 12px 0 0; }
.mkt-kanban-head .mkt-status-title { font-size: 0.76rem; }
.mkt-kanban-body { padding: 10px; display: flex; flex-direction: column; gap: 10px; overflow-y: auto; flex: 1; }
.mkt-kanban-body .mkt-card { margin: 0; }
.mkt-kanban-empty { font-size: 0.78rem; color: #9aa4ae; text-align: center; padding: 16px 8px; }
.mkt-card { background: #fff; border: 1px solid #eef0f2; border-radius: 12px; padding: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); cursor: pointer; transition: box-shadow .15s, transform .15s; }
.mkt-card:hover { box-shadow: 0 4px 14px rgba(0,0,0,0.1); transform: translateY(-1px); }
.mkt-card h6 { font-size: 0.9rem; margin-bottom: 6px; }
.mkt-badge { font-size: 0.66rem; font-weight: 600; padding: 2px 9px; border-radius: 20px; color: #fff; display: inline-block; }
.mkt-note { font-size: 0.72rem; border-radius: 6px; padding: 4px 8px; margin-top: 8px; word-break: break-word; }
.mkt-bulkbar { background: #fff; border: 1px solid #eef0f2; border-radius: 10px; padding: 8px 12px; position: sticky; top: 0; z-index: 5; }
.mkt-meta { font-size: 0.72rem; color: #888; margin-top: 6px; display: flex; flex-wrap: wrap; gap: 4px 10px; }

/* Calendário */
.cal-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
.cal-grid th { background: #f8f9fa; text-align: center; font-weight: 600; font-size: 0.72rem; padding: 6px 4px; border: 1px solid #eef0f2; color: #667; text-transform: uppercase; letter-spacing: .3px; }
.cal-grid td { border: 1px solid #eef0f2; vertical-align: top; height: 110px; padding: 4px; position: relative; }
.cal-grid td.other-month { background: #fafbfc; }
.cal-grid td.today { background: #f0faf8; }
.cal-daynum { font-size: 0.72rem; font-weight: 600; color: #556; display: inline-block; margin-bottom: 2px; }
.cal-cell-add { position: absolute; top: 3px; right: 4px; opacity: 0; font-size: 0.7rem; color: var(--primary); cursor: pointer; transition: opacity .15s; }
.cal-grid td:hover .cal-cell-add { opacity: 1; }
.cal-event { font-size: 0.68rem; padding: 2px 6px; border-radius: 5px; margin-bottom: 2px; color: #fff; cursor: pointer; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cal-holiday { font-size: 0.66rem; padding: 1px 6px; border-radius: 5px; margin-bottom: 2px; background: #fff3e0; color: #e65100; border: 1px dashed #ffb74d; cursor: pointer; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cal-holiday:hover { background: #ffe0b2; }
.cal-week td { height: 300px; }
</style>

<script>
const BASE = '<?= baseUrl("") ?>';
const HAS_ZERNIO = <?= !empty($zernioAccounts) ? 'true' : 'false' ?>;
// "+" do calendário: com contas Zernio abre a tela de nova publicação; sem, o pop-up.
function newPost(dayStr) {
    if (HAS_ZERNIO) { location.href = BASE + 'marketing/compose' + (dayStr ? '?date=' + dayStr : ''); return; }
    openItemModal(null, dayStr);
}
// Abre a tela de revisão (prévia + decisão) e lembra a aba para voltar a ela.
function openReview(id) { location.href = `${BASE}marketing/review/${id}?from=${currentTab}`; }
const IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
const CURRENT_USER_ID = <?= intval($user['id']) ?>;
const STATUS_META = <?= json_encode($statusMeta) ?>;
let calDate = new Date();
let calMode = 'month';
let calData = { events: [], holidays: [] };

// ===== Tabs =====
// Abas que representam um status específico
const STATUS_TABS = ['em_producao','aprovado','agendado','publicado','rejeitado','falhou'];
let currentTab = 'calendario';
const selectedIds = new Set();
// Status em que o item aceita seleção em massa (aprovar/arquivar)
const SELECTABLE = ['rascunho','ideia','em_producao','aguardando_aprovacao','rejeitado'];

function switchMktTab(tab) {
    currentTab = tab;
    selectedIds.clear();
    document.querySelectorAll('#mkt-tabs .nav-link').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
    document.querySelectorAll('.mkt-tab-panel').forEach(p => p.style.display = 'none');

    if (tab === 'calendario') {
        document.getElementById('tab-calendario').style.display = '';
        loadCalendar();
    } else if (tab === 'painel') {
        document.getElementById('tab-painel').style.display = '';
        loadBoard();
    } else if (tab === 'relatorio') {
        document.getElementById('tab-relatorio').style.display = '';
        loadReport();
    } else {
        document.getElementById('tab-lista').style.display = '';
        loadItems(tab);
    }
}

// ===== Calendário =====
document.getElementById('cal-prev').addEventListener('click', () => navCal(-1));
document.getElementById('cal-next').addEventListener('click', () => navCal(1));
document.getElementById('cal-today').addEventListener('click', () => { calDate = new Date(); loadCalendar(); });
document.querySelectorAll('#cal-mode-toggle button').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('#cal-mode-toggle button').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        calMode = this.dataset.mode;
        loadCalendar();
    });
});

function navCal(dir) {
    if (calMode === 'month') calDate.setMonth(calDate.getMonth() + dir);
    else calDate.setDate(calDate.getDate() + 7 * dir);
    loadCalendar();
}

function fmtDate(d) { return d.toISOString().slice(0, 10); }

function loadCalendar() {
    let start, end;
    if (calMode === 'month') {
        start = new Date(calDate.getFullYear(), calDate.getMonth(), 1);
        end = new Date(calDate.getFullYear(), calDate.getMonth() + 1, 0);
    } else {
        start = new Date(calDate);
        start.setDate(start.getDate() - start.getDay());
        end = new Date(start);
        end.setDate(end.getDate() + 6);
    }
    // Amplia a janela para pegar dias visíveis de outros meses
    const qStart = new Date(start); qStart.setDate(qStart.getDate() - 7);
    const qEnd = new Date(end); qEnd.setDate(qEnd.getDate() + 7);

    fetch(`${BASE}marketing/calendar?start=${fmtDate(qStart)}&end=${fmtDate(qEnd)}`)
        .then(r => r.json())
        .then(data => { calData = data; renderCalendar(start, end); });
}

const MONTHS = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
const WEEKDAYS = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];

function eventsForDay(dayStr) {
    return calData.events.filter(e => (e.scheduled_at || '').slice(0, 10) === dayStr);
}
function holidaysForDay(dayStr) {
    return calData.holidays.filter(h => (h.holiday_date || '').slice(0, 10) === dayStr);
}

function renderCalendar(start, end) {
    const container = document.getElementById('calendar-container');
    const title = document.getElementById('cal-title');

    if (calMode === 'month') {
        title.textContent = MONTHS[calDate.getMonth()] + ' ' + calDate.getFullYear();
        const first = new Date(calDate.getFullYear(), calDate.getMonth(), 1);
        const gridStart = new Date(first);
        gridStart.setDate(gridStart.getDate() - first.getDay());
        const todayStr = fmtDate(new Date());

        let html = '<table class="cal-grid"><thead><tr>' + WEEKDAYS.map(d => `<th>${d}</th>`).join('') + '</tr></thead><tbody>';
        let cur = new Date(gridStart);
        for (let w = 0; w < 6; w++) {
            html += '<tr>';
            for (let d = 0; d < 7; d++) {
                const dayStr = fmtDate(cur);
                const isOther = cur.getMonth() !== calDate.getMonth();
                const isToday = dayStr === todayStr;
                html += `<td class="${isOther ? 'other-month' : ''} ${isToday ? 'today' : ''}">
                    <span class="cal-daynum">${cur.getDate()}</span>
                    <i class="bi bi-plus-circle-fill cal-cell-add" onclick="newPost('${dayStr}')" title="Criar publicação"></i>
                    <div class="cal-cell-body">${renderDayContent(dayStr)}</div>
                </td>`;
                cur.setDate(cur.getDate() + 1);
            }
            html += '</tr>';
            if (cur > end && cur.getDay() === 0) break;
        }
        html += '</tbody></table>';
        container.innerHTML = html;
    } else {
        const ws = new Date(calDate); ws.setDate(ws.getDate() - ws.getDay());
        const we = new Date(ws); we.setDate(we.getDate() + 6);
        title.textContent = `${ws.getDate()} ${MONTHS[ws.getMonth()].slice(0,3)} - ${we.getDate()} ${MONTHS[we.getMonth()].slice(0,3)}`;
        const todayStr = fmtDate(new Date());
        let html = '<table class="cal-grid cal-week"><thead><tr>';
        let cur = new Date(ws);
        for (let d = 0; d < 7; d++) { html += `<th>${WEEKDAYS[d]} ${cur.getDate()}</th>`; cur.setDate(cur.getDate() + 1); }
        html += '</tr></thead><tbody><tr>';
        cur = new Date(ws);
        for (let d = 0; d < 7; d++) {
            const dayStr = fmtDate(cur);
            const isToday = dayStr === todayStr;
            html += `<td class="${isToday ? 'today' : ''}">
                <i class="bi bi-plus-circle-fill cal-cell-add" onclick="newPost('${dayStr}')" title="Criar publicação"></i>
                <div class="cal-cell-body">${renderDayContent(dayStr)}</div>
            </td>`;
            cur.setDate(cur.getDate() + 1);
        }
        html += '</tr></tbody></table>';
        container.innerHTML = html;
    }
}

function renderDayContent(dayStr) {
    let out = '';
    holidaysForDay(dayStr).forEach(h => {
        out += `<div class="cal-holiday" onclick="event.stopPropagation();openHolidayCreate(${h.id}, '${escapeAttr(h.title)}', '${dayStr}')" title="${escapeAttr(h.title)} — clique para criar conteúdo"><i class="bi bi-star-fill"></i> ${escapeHtml(h.title)}</div>`;
    });
    eventsForDay(dayStr).forEach(e => {
        // Ajustes solicitados: destaque amarelo (texto escuro) até ser reenviado
        const color = e.has_changes ? '#f5a623' : (STATUS_META[e.status] || ['', '#888'])[1];
        const txt = e.has_changes ? 'color:#3d2c00;' : '';
        out += `<div class="cal-event" style="background:${color};${txt}" onclick="event.stopPropagation();openReview(${e.id})" title="${escapeAttr(e.title)}${e.has_changes ? ' — Ajustes solicitados' : ''}">${e.has_changes ? '⚠️ ' : ''}${escapeHtml(e.title)}</div>`;
    });
    return out;
}

// ===== Listas (Pendências / Aprovações / Status específicos) =====
// ===== Seleção em massa (abas de lista) =====
let mktSection = null;
const mktBoxes = () => Array.from(document.querySelectorAll('#lista-list .mkt-sel'));
function refreshMktBulk() {
    const boxes = mktBoxes();
    const n = boxes.filter(b => b.checked).length;
    const all = document.getElementById('mkt-sel-all');
    all.checked = boxes.length > 0 && n === boxes.length;
    all.indeterminate = n > 0 && n < boxes.length;
    all.disabled = boxes.length === 0;
    document.getElementById('mkt-sel-count').textContent = n + ' selecionado(s)';
    document.getElementById('mkt-bulk-delete').classList.toggle('d-none', n === 0);
    document.getElementById('mkt-sel-clear').classList.toggle('d-none', n === 0);
}
document.addEventListener('change', e => { if (e.target.classList && e.target.classList.contains('mkt-sel')) refreshMktBulk(); });
document.getElementById('mkt-sel-all').addEventListener('change', function () {
    mktBoxes().forEach(b => { b.checked = this.checked; });
    refreshMktBulk();
});
document.getElementById('mkt-sel-clear').addEventListener('click', () => { mktBoxes().forEach(b => { b.checked = false; }); refreshMktBulk(); });
document.getElementById('mkt-bulk-delete').addEventListener('click', function () {
    const ids = mktBoxes().filter(b => b.checked).map(b => b.value);
    if (!ids.length || !confirm('Excluir ' + ids.length + ' item(ns) de marketing? Os anexos também são apagados. Esta ação não pode ser desfeita.')) return;
    const msg = document.getElementById('mkt-bulk-msg');
    const fd = new FormData();
    ids.forEach(id => fd.append('ids[]', id));
    this.disabled = true;
    msg.className = 'small ms-2 text-muted'; msg.textContent = 'Excluindo...';
    fetch(`${BASE}marketing/bulkDelete`, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json().then(d => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
            this.disabled = false;
            msg.className = 'small ms-2 ' + (ok && !d.error ? 'text-success' : 'text-danger');
            msg.textContent = d.error || d.message || 'Pronto.';
            if (ok && !d.error) { loadItems(mktSection); refreshApprovalCount(); }
        })
        .catch(() => { this.disabled = false; msg.className = 'small ms-2 text-danger'; msg.textContent = 'Erro de conexão. Tente de novo.'; });
});

function loadItems(section) {
    mktSection = section;
    const list = document.getElementById('lista-list');
    list.innerHTML = '<div class="text-muted small py-4 text-center">Carregando...</div>';
    refreshMktBulk();

    // Monta a query: aba de status específico envia ?status=...
    let url = `${BASE}marketing/items?section=${section}`;
    if (STATUS_TABS.includes(section)) url += `&status=${section}`;

    fetch(url)
        .then(r => r.json())
        .then(data => {
            if (section === 'pendencias') {
                list.innerHTML = renderPendencias(data);
            } else {
                const items = data.items || [];
                list.innerHTML = items.length
                    ? bulkToolbar(items) + `<div class="mkt-cards-grid">${items.map(renderCardHtml).join('')}</div>`
                    : '<div class="text-muted small py-4 text-center">Nenhum item.</div>';
                updateBulkBar();
            }
            refreshMktBulk();
        });
}

// ===== Seleção em massa (admin) =====
function bulkToolbar(items) {
    if (!IS_ADMIN || !items.some(i => SELECTABLE.includes(i.status))) return '';
    return `<div class="mkt-bulkbar d-flex flex-wrap align-items-center gap-2 mb-3">
        <button class="btn btn-sm btn-outline-secondary" onclick="selectAllVisible()"><i class="bi bi-check2-square"></i> Selecionar todos</button>
        <span class="small text-muted" id="bulk-count">Nenhum selecionado</span>
        <button class="btn btn-sm btn-success" id="bulk-approve-btn" onclick="bulkAction('bulkApprove')" disabled><i class="bi bi-check-lg"></i> Aprovar selecionados</button>
        <button class="btn btn-sm btn-outline-danger" id="bulk-archive-btn" onclick="bulkAction('bulkArchive')" disabled><i class="bi bi-archive"></i> Arquivar selecionados</button>
    </div>`;
}
// Ações de aprovar/arquivar usam o mesmo checkbox .mkt-sel da exclusão em massa,
// e só valem para itens ainda não aprovados.
function selectedBoxes() {
    return Array.from(document.querySelectorAll('.mkt-tab-panel:not([style*="display: none"]) .mkt-sel:checked'));
}
function selectAllVisible() {
    const boxes = Array.from(document.querySelectorAll('.mkt-tab-panel:not([style*="display: none"]) .mkt-sel'));
    const all = boxes.length && boxes.every(b => b.checked);
    boxes.forEach(b => { b.checked = !all; });
    updateBulkBar();
}
function updateBulkBar() {
    const n = selectedBoxes().filter(b => SELECTABLE.includes(b.dataset.status)).length;
    const c = document.getElementById('bulk-count');
    if (c) c.textContent = n ? `${n} selecionado(s)` : 'Nenhum selecionado';
    ['bulk-approve-btn', 'bulk-archive-btn'].forEach(i => { const b = document.getElementById(i); if (b) b.disabled = n === 0; });
}
document.addEventListener('change', e => { if (e.target.classList && e.target.classList.contains('mkt-sel')) updateBulkBar(); });
function bulkAction(endpoint) {
    const ids = selectedBoxes().filter(b => SELECTABLE.includes(b.dataset.status)).map(b => b.value);
    if (!ids.length) return;
    const msg = endpoint === 'bulkApprove' ? `Aprovar ${ids.length} item(ns)? Itens com conta Zernio serão agendados para publicação.` : `Arquivar ${ids.length} item(ns)?`;
    if (!confirm(msg)) return;
    const fd = new FormData();
    ids.forEach(i => fd.append('ids[]', i));
    fetch(`${BASE}marketing/${endpoint}`, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(d => {
            if (d.error) { alert(d.error); return; }
            let t = endpoint === 'bulkApprove' ? `${d.approved} aprovado(s)` : `${d.archived} arquivado(s)`;
            if (d.skipped) t += `, ${d.skipped} ignorado(s) (status não permite)`;
            if (d.publishing) t += `\n\n${d.publishing} em envio para as redes. Se alguma recusar, o post aparece em "Falhas".`;
            alert(t);
            afterItemChange();
        });
}

// ===== Painel (kanban por situação) =====
const BOARD_COLS = [
    { key: 'rascunho', title: 'Rascunhos', color: '#9e9e9e', test: i => ['rascunho','ideia'].includes(i.status) },
    { key: 'aguardando', title: 'Aguardando aprovação', color: '#7b1fa2', test: i => i.status === 'aguardando_aprovacao' },
    { key: 'ajustes', title: 'Precisa de ajuste', color: '#f5a623', test: i => i.status === 'em_producao' },
    { key: 'rejeitado', title: 'Rejeitados', color: '#d32f2f', test: i => i.status === 'rejeitado' },
    { key: 'aprovado', title: 'Aprovados', color: '#2e7d32', test: i => i.status === 'aprovado' },
    { key: 'agendado', title: 'Programados (Zernio)', color: '#1565c0', test: i => i.status === 'agendado' },
    { key: 'publicado', title: 'Publicados', color: '#00897b', test: i => i.status === 'publicado' },
    { key: 'falhou', title: 'Falhas', color: '#b71c1c', test: i => i.status === 'falhou' },
];
function loadBoard() {
    const box = document.getElementById('painel-list');
    box.innerHTML = '<div class="text-muted small py-4 text-center">Carregando...</div>';
    fetch(`${BASE}marketing/items?section=painel`).then(r => r.json()).then(data => {
        const items = data.items || [];
        const cols = BOARD_COLS.map(c => {
            const list = items.filter(c.test);
            return { title: c.title, color: c.color, count: list.length, body: kanbanBody(list) };
        });
        box.innerHTML = bulkToolbar(items) + `<div class="mkt-kanban">${cols.map(renderKanbanColumn).join('')}</div>`;
        updateBulkBar();
    });
}

// ===== Relatórios (admin) =====
function reportQuery() {
    const q = new URLSearchParams({
        start: document.getElementById('rep-start').value,
        end: document.getElementById('rep-end').value,
        account_id: document.getElementById('rep-account').value,
    });
    return q;
}
function loadReport() {
    fetch(`${BASE}marketing/report?` + reportQuery()).then(r => r.json()).then(d => {
        if (d.error) { alert(d.error); return; }
        const labels = {aprovado_manual:['Aprovados manualmente','#2e7d32'], aprovado_massa:['Aprovados em massa','#388e3c'], dispensada:['Sem aprovação (conta dispensada)','#0277bd'], rejeitado:['Rejeitados','#d32f2f'], ajustes:['Precisam de ajuste','#f5a623'], pendente:['Aguardando aprovação','#7b1fa2'], outro:['Em andamento','#607d8b']};
        document.getElementById('rep-summary').innerHTML = Object.keys(labels).map(k =>
            `<div class="border rounded px-3 py-2" style="border-left:4px solid ${labels[k][1]} !important;min-width:150px;"><div class="fw-semibold" style="font-size:1.2rem;">${(d.summary || {})[k] || 0}</div><div class="small text-muted">${labels[k][0]}</div></div>`).join('');
        const rows = d.rows || [];
        document.getElementById('rep-body').innerHTML = rows.length ? rows.map(r => {
            const who = r.approved_by_name || (r.approval_type === 'dispensada' ? 'Automático' : (r.reviewed_by_name || '—'));
            const when = r.scheduled_at ? new Date(r.scheduled_at.replace(' ', 'T')).toLocaleString('pt-BR', {day:'2-digit',month:'2-digit',year:'2-digit',hour:'2-digit',minute:'2-digit'}) : '—';
            return `<tr style="cursor:pointer" onclick="openReview(${r.id})"><td>${escapeHtml(r.title)}</td><td>${escapeHtml(r.zernio_account_name || '')}</td><td>${when}</td><td>${escapeHtml(r.bucket_label)}</td><td>${escapeHtml(who)}</td><td>${escapeHtml(r.review_notes || r.zernio_error || '')}</td></tr>`;
        }).join('') : '<tr><td colspan="6" class="text-muted text-center py-3">Nenhum item no período.</td></tr>';
    });
}
function downloadReportCsv() {
    const q = reportQuery(); q.set('format', 'csv');
    window.location = `${BASE}marketing/report?` + q;
}

// Recarrega a aba atual depois de uma ação
function reloadCurrentTab() { switchMktTab(currentTab); }

// Pendências em formato Kanban: colunas lado a lado
function renderPendencias(data) {
    const holidays = data.holidays || [];
    const items = data.items || [];
    const ideias = items.filter(i => i.status === 'ideia');
    const ajustes = items.filter(i => i.status !== 'ideia'); // em produção com ajuste solicitado

    const holidayCards = holidays.map(renderHolidayCard).join('');
    const emptyHoliday = `<div class="mkt-kanban-empty">Nenhuma data comemorativa neste mês.${IS_ADMIN ? ' Use "Datas com IA" para gerar.' : ''}</div>`;

    const columns = [
        { title: 'Datas comemorativas do mês', color: '#e65100', count: holidays.length, body: holidays.length ? holidayCards : emptyHoliday },
        { title: 'Ideias', color: (STATUS_META.ideia || ['','#888'])[1], count: ideias.length, body: kanbanBody(ideias) },
        { title: 'Ajustes solicitados', color: '#f5a623', count: ajustes.length, body: kanbanBody(ajustes) },
    ];

    return bulkToolbar(items) + `<div class="mkt-kanban">${columns.map(renderKanbanColumn).join('')}</div>`;
}

function renderKanbanColumn(col) {
    return `<div class="mkt-kanban-col">
        <div class="mkt-kanban-head" style="border-top:3px solid ${col.color}">
            <span class="mkt-status-title">${col.title}</span>
            <span class="mkt-status-count">${col.count}</span>
        </div>
        <div class="mkt-kanban-body">${col.body}</div>
    </div>`;
}

function kanbanBody(list) {
    return list.length ? list.map(renderCardHtml).join('') : `<div class="mkt-kanban-empty">Nenhum item.</div>`;
}

function renderHolidayCard(h) {
    const d = new Date(h.holiday_date.replace(' ', 'T') + 'T00:00:00');
    const when = d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
    return `<div class="mkt-card" style="border-left:3px solid #e65100;" onclick="openHolidayCreate(${h.id}, '${escapeAttr(h.title)}', '${h.holiday_date.slice(0,10)}')">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <h6 class="fw-semibold mb-0"><i class="bi bi-star-fill text-warning"></i> ${escapeHtml(h.title)}</h6>
            <span class="mkt-badge" style="background:#e65100">${when}</span>
        </div>
        <div class="mkt-meta">
            ${h.category ? `<span><i class="bi bi-tag"></i> ${escapeHtml(h.category)}</span>` : ''}
            <span class="text-primary"><i class="bi bi-plus-circle"></i> Criar conteúdo</span>
        </div>
    </div>`;
}

function renderCardHtml(it) {
    const meta = STATUS_META[it.status] || ['', '#888'];
    const hasChanges = (it.status === 'em_producao' && it.review_notes && String(it.review_notes).trim() !== '');
    const badgeColor = hasChanges ? '#f5a623' : meta[1];
    const badgeText = hasChanges ? 'Ajustes solicitados' : meta[0];
    const badgeStyle = hasChanges ? `background:${badgeColor};color:#3d2c00;` : `background:${badgeColor}`;
    const cardStyle = hasChanges ? 'style="border-left:4px solid #f5a623;background:#fffbea;"' : '';
    const when = it.scheduled_at ? new Date(it.scheduled_at.replace(' ', 'T')).toLocaleString('pt-BR', {day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}) : 'Sem data';
    const typeIcon = { image: 'bi-image', carousel: 'bi-collection', video: 'bi-camera-video' }[it.post_type] || 'bi-image';
    const netIcon = { instagram: 'bi-instagram', linkedin: 'bi-linkedin', facebook: 'bi-facebook', tiktok: 'bi-tiktok', youtube: 'bi-youtube', twitter: 'bi-twitter-x' }[it.zernio_platform] || 'bi-share';
    const account = it.zernio_account_name ? `<span><i class="bi ${netIcon}"></i> ${escapeHtml(it.zernio_account_name)}</span>` : (it.social_network ? `<span><i class="bi bi-share"></i> ${escapeHtml(it.social_network)}</span>` : '');
    let note = '';
    if (hasChanges) note = `<div class="mkt-note" style="background:#fff3cd;color:#664d03;">Ajuste: ${escapeHtml(it.review_notes)}</div>`;
    else if (it.status === 'rejeitado') note = `<div class="mkt-note" style="background:#fde8e8;color:#8a1c1c;">Negado${it.review_notes ? ': ' + escapeHtml(it.review_notes) : ''}</div>`;
    else if (it.status === 'falhou') note = `<div class="mkt-note" style="background:#fde8e8;color:#8a1c1c;">Falhou: ${escapeHtml(it.zernio_error || 'erro ao publicar')}</div>`;
    else if (it.status === 'agendado') note = `<div class="mkt-note" style="background:#e3f0ff;color:#0d47a1;"><i class="bi bi-robot"></i> Programado para publicação automática via Zernio</div>`;
    return `<div class="mkt-card" ${cardStyle} onclick="openReview(${it.id})">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <input type="checkbox" class="form-check-input mt-1 flex-shrink-0 mkt-sel" value="${it.id}" data-status="${it.status}" onclick="event.stopPropagation()" onchange="updateBulkBar()" aria-label="Selecionar">
            <h6 class="fw-semibold mb-0 flex-grow-1">${hasChanges ? '⚠️ ' : ''}${escapeHtml(it.title)}</h6>
            <span class="mkt-badge" style="${badgeStyle}">${badgeText}</span>
        </div>
        <div class="mkt-meta">
            <span><i class="bi bi-calendar-event"></i> ${when}</span>
            ${account}
            <span><i class="bi ${typeIcon}"></i></span>
            <span><i class="bi bi-person"></i> ${escapeHtml(it.assigned_name || 'Sem responsável')}</span>
        </div>
        ${note}
    </div>`;
}

// ===== Contador de aprovações pendentes =====
function refreshApprovalCount() {
    if (!IS_ADMIN) return;
    fetch(`${BASE}marketing/items?section=aprovacoes`).then(r => r.json()).then(data => {
        const n = (data.items || []).length;
        const badge = document.getElementById('approval-count');
        if (badge) { badge.textContent = n; badge.style.display = n > 0 ? 'inline-block' : 'none'; }
    });
}

// ===== Utils =====
function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }
function escapeAttr(s) { return (s || '').replace(/'/g, "\\'").replace(/"/g, '&quot;'); }

document.addEventListener('DOMContentLoaded', () => {
    const q = new URLSearchParams(location.search);
    const tab = q.get('tab');
    switchMktTab(tab && document.querySelector(`#mkt-tabs [data-tab="${CSS.escape(tab)}"]`) ? tab : 'calendario');
    refreshApprovalCount();
    if (/^\d+$/.test(q.get('item') || '')) openItemModal(q.get('item'));
});
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
