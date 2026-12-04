<?php $pageTitle = 'Teste de envio - WhatsApp'; $currentPage = 'whatsapp_send_tests'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<div class="main-content">
    <div class="top-bar d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0"><i class="bi bi-send-check text-success"></i> Teste de envio</h5>
            <small class="text-muted">Manda uma mensagem a cada X minutos para um número, pelas conexões que você escolher</small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" id="st-new" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i> Novo teste</button>
            <a href="<?= baseUrl('whatsapp/chat') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Voltar ao chat</a>
        </div>
    </div>

    <div id="st-not-installed" class="alert alert-warning small d-none">
        As tabelas do teste de envio ainda não existem neste banco. Rode a migration <code>181_whatsapp_send_tests.sql</code>.
    </div>

    <details class="alert alert-light border small" id="st-help">
        <summary class="fw-medium"><i class="bi bi-info-circle text-primary"></i> Como funciona</summary>
        <div class="mt-2">
        Cada teste tem o <strong>número de destino</strong>, o <strong>intervalo</strong> (em minutos) e as <strong>conexões</strong>.
        Com <strong>Alternar</strong>, cada envio sai por uma conexão diferente, em rodízio. Com <strong>Todas</strong>,
        cada conexão envia uma mensagem a cada intervalo. O envio é feito pelo cron do servidor
        (<code>/cron/runSendTests</code>; também roda de carona no <code>/cron/runProspecting</code> e no
        <code>/cron/runSequences</code>), então o horário real pode atrasar até o intervalo do cron. Todo envio (e falha, com o motivo) fica no <strong>Histórico</strong>.
        Os testes nascem <span class="badge bg-secondary">desligados</span>.
        </div>
    </details>

    <style>
        #st-table .st-conn { white-space: normal; text-align: left; word-break: break-word; }
        @media (max-width: 767.98px) {
            #st-table thead { display: none; }
            #st-table, #st-table tbody, #st-table tr, #st-table td { display: block; width: 100%; }
            #st-table tr[data-test-id] { border-bottom: 1px solid #dee2e6; padding: .5rem .25rem; }
            #st-table td { border: 0; padding: .25rem .75rem; min-width: 0 !important; }
            #st-table td.text-end { text-align: left !important; white-space: normal; }
        }
    </style>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="st-table">
                <thead class="table-light">
                    <tr>
                        <th>Teste</th>
                        <th>Envio</th>
                        <th>Situação</th>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody id="st-body"><tr><td colspan="4" class="text-center text-muted py-4">Carregando...</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Formulário -->
<div class="modal fade" id="stModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="st-modal-title">Novo teste de envio</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="st-id">
                <div class="mb-2">
                    <label class="form-label small mb-1" for="st-name">Nome</label>
                    <input type="text" id="st-name" class="form-control form-control-sm" maxlength="120" placeholder="Teste de envio">
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-7">
                        <label class="form-label small mb-1" for="st-phone">Número de destino *</label>
                        <input type="text" id="st-phone" class="form-control form-control-sm" inputmode="tel" placeholder="5551999991234">
                    </div>
                    <div class="col-5">
                        <label class="form-label small mb-1" for="st-interval">A cada (min) *</label>
                        <input type="number" id="st-interval" class="form-control form-control-sm" min="1" max="1440" step="1" value="15">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small mb-1">Conexões que enviam *</label>
                    <div id="st-instances" class="border rounded p-2" style="max-height:170px;overflow:auto;"></div>
                </div>
                <div class="mb-2">
                    <label class="form-label small mb-1 d-block">Quando houver mais de uma conexão</label>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="st-mode" id="st-mode-alt" value="alternate" checked>
                        <label class="form-check-label small" for="st-mode-alt">Alternar: um envio por vez, trocando de conexão a cada mensagem</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="st-mode" id="st-mode-all" value="all">
                        <label class="form-check-label small" for="st-mode-all">Todas: cada conexão envia uma mensagem a cada intervalo</label>
                    </div>
                </div>
                <div class="mb-1">
                    <label class="form-label small mb-1" for="st-message">Mensagem</label>
                    <textarea id="st-message" class="form-control form-control-sm" rows="3" maxlength="1000"></textarea>
                    <small class="text-muted" style="font-size:0.7rem;">Variáveis: <code>{data_hora}</code> <code>{conexao}</code> <code>{numero}</code> (contador de envios do teste).</small>
                </div>
                <div id="st-form-error" class="alert alert-danger py-1 px-2 small mt-2 mb-0 d-none"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="st-save" class="btn btn-sm btn-success"><i class="bi bi-check-lg"></i> Salvar</button>
            </div>
        </div>
    </div>
</div>

<!-- Histórico -->
<div class="modal fade" id="stLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="st-log-title">Histórico</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Quando</th><th>Conexão</th><th>Resultado</th></tr></thead>
                        <tbody id="st-log-body"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const BASE = '<?= baseUrl("") ?>';
const CSRF = '<?= csrf_token() ?>';
const HDR = {'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF};

let stTests = [];
let stInstances = [];
let stDefaults = {interval: 15, message: ''};

function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function fmtDate(s) {
    if (!s) return '-';
    const m = String(s).match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/);
    return m ? `${m[3]}/${m[2]} ${m[4]}:${m[5]}` : s;
}
function modal(id) { return bootstrap.Modal.getOrCreateInstance(document.getElementById(id)); }

function post(url, fd) {
    fd = fd || new FormData();
    return fetch(BASE + url, {method: 'POST', body: fd, headers: HDR}).then(r => r.json().then(d => ({ok: r.ok, d})));
}

function load() {
    return fetch(BASE + 'whatsapp/sendTestsData', {headers: {'X-Requested-With': 'XMLHttpRequest'}})
        .then(r => r.json())
        .then(d => {
            document.getElementById('st-not-installed').classList.toggle('d-none', d.installed !== false);
            stTests = d.tests || [];
            stInstances = d.instances || [];
            if (d.defaults) stDefaults = d.defaults;
            render();
        })
        .catch(() => {
            document.getElementById('st-body').innerHTML = '<tr><td colspan="4" class="text-center text-danger py-4">Falha ao carregar.</td></tr>';
        });
}

function render() {
    const body = document.getElementById('st-body');
    if (!stTests.length) {
        body.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4" id="st-empty">Nenhum teste. Clique em "Novo teste".</td></tr>';
        return;
    }
    body.innerHTML = stTests.map(t => {
        const on = Number(t.is_active) === 1;
        const modeTxt = t.instance_ids.length > 1 ? (t.mode === 'all' ? 'todas juntas' : 'alternando') : '';
        const conns = t.instance_labels.map(l => `<span class="badge bg-light text-dark border me-1 mb-1 st-conn">${esc(l)}</span>`).join('');
        return `<tr data-test-id="${t.id}">
            <td style="min-width:150px;">
                <div class="fw-medium small">${esc(t.name)}</div>
                <div class="text-muted" style="font-size:0.72rem;">${esc(t.phone)}</div>
            </td>
            <td style="min-width:170px;">
                <div class="small">${esc(t.interval_label)} ${modeTxt ? '<span class="text-muted">(' + modeTxt + ')</span>' : ''}</div>
                <div class="mt-1">${conns}</div>
            </td>
            <td style="min-width:150px;">
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input st-toggle" type="checkbox" role="switch" id="st-sw-${t.id}" ${on ? 'checked' : ''} aria-label="Ligar ou desligar">
                    <label class="form-check-label small st-state" for="st-sw-${t.id}">${on ? 'Ligado' : 'Desligado'}</label>
                </div>
                <div class="text-muted" style="font-size:0.72rem;">${on ? 'Próximo: ' + fmtDate(t.next_run_at) : 'Último: ' + fmtDate(t.last_run_at)}</div>
                <div style="font-size:0.72rem;"><span class="text-success st-sent">${t.sent_count} enviadas</span> · <span class="${t.fail_count ? 'text-danger' : 'text-muted'} st-fail">${t.fail_count} falhas</span></div>
            </td>
            <td class="text-end text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-success st-now" title="Enviar agora"><i class="bi bi-send"></i></button>
                <button type="button" class="btn btn-sm btn-outline-secondary st-log" title="Histórico"><i class="bi bi-clock-history"></i></button>
                <button type="button" class="btn btn-sm btn-outline-primary st-edit" title="Editar"><i class="bi bi-pencil"></i></button>
                <button type="button" class="btn btn-sm btn-outline-danger st-del" title="Excluir"><i class="bi bi-trash3"></i></button>
            </td>
        </tr>`;
    }).join('');
}

function instanceBadge(i) {
    const open = ['open', 'connected'].includes(i.status);
    return `<span class="badge ${open ? 'bg-success' : 'bg-secondary'}" style="font-size:0.6rem;">${open ? 'conectado' : 'desconectado'}</span>`;
}

function openForm(t) {
    document.getElementById('st-modal-title').textContent = t ? 'Editar teste de envio' : 'Novo teste de envio';
    document.getElementById('st-id').value = t ? t.id : '';
    document.getElementById('st-name').value = t ? t.name : '';
    document.getElementById('st-phone').value = t ? t.phone : '';
    document.getElementById('st-interval').value = t ? t.interval_minutes : stDefaults.interval;
    document.getElementById('st-message').value = t ? t.message : stDefaults.message;
    document.getElementById(t && t.mode === 'all' ? 'st-mode-all' : 'st-mode-alt').checked = true;
    const chosen = t ? t.instance_ids : [];
    const box = document.getElementById('st-instances');
    box.innerHTML = stInstances.length ? stInstances.map(i => `
        <div class="form-check">
            <input class="form-check-input st-inst" type="checkbox" value="${i.id}" id="st-inst-${i.id}" ${chosen.includes(i.id) ? 'checked' : ''}>
            <label class="form-check-label small" for="st-inst-${i.id}">${esc(i.label)} ${i.phone ? '<span class="text-muted">(' + esc(i.phone) + ')</span>' : ''} ${instanceBadge(i)}</label>
        </div>`).join('') : '<span class="text-muted small">Nenhuma conexão cadastrada. Crie uma em Conexões.</span>';
    const err = document.getElementById('st-form-error');
    err.classList.add('d-none'); err.textContent = '';
    modal('stModal').show();
}

function saveForm() {
    const fd = new FormData();
    const id = document.getElementById('st-id').value;
    if (id) fd.append('id', id);
    fd.append('name', document.getElementById('st-name').value);
    fd.append('phone', document.getElementById('st-phone').value);
    fd.append('interval_minutes', document.getElementById('st-interval').value);
    fd.append('message', document.getElementById('st-message').value);
    fd.append('mode', document.querySelector('input[name="st-mode"]:checked').value);
    document.querySelectorAll('.st-inst:checked').forEach(c => fd.append('instance_ids[]', c.value));
    const btn = document.getElementById('st-save');
    btn.disabled = true;
    post('whatsapp/saveSendTest', fd).then(({ok, d}) => {
        btn.disabled = false;
        if (!ok || d.error) {
            const err = document.getElementById('st-form-error');
            err.textContent = d.error || 'Erro ao salvar.';
            err.classList.remove('d-none');
            return;
        }
        modal('stModal').hide();
        load();
    }).catch(() => { btn.disabled = false; alert('Falha ao salvar.'); });
}

function findTest(el) {
    const tr = el.closest('tr[data-test-id]');
    return tr ? stTests.find(t => t.id === Number(tr.dataset.testId)) : null;
}

function openLogs(t) {
    document.getElementById('st-log-title').textContent = 'Histórico: ' + t.name;
    const body = document.getElementById('st-log-body');
    body.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">Carregando...</td></tr>';
    modal('stLogModal').show();
    fetch(BASE + 'whatsapp/sendTestLogs/' + t.id, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
        .then(r => r.json())
        .then(d => {
            const logs = d.logs || [];
            body.innerHTML = logs.length ? logs.map(l => `<tr>
                <td class="small text-nowrap">${fmtDate(l.at)}<div class="text-muted" style="font-size:0.68rem;">${l.source === 'manual' ? 'manual' : 'automático'}</div></td>
                <td class="small">${esc(l.instance || '-')}</td>
                <td class="small">${l.ok ? '<span class="text-success"><i class="bi bi-check-circle"></i> enviada</span>' : '<span class="text-danger"><i class="bi bi-x-circle"></i> falhou</span>'}
                    <div class="text-muted" style="font-size:0.72rem;word-break:break-word;">${esc(l.ok ? l.message : l.error)}</div></td>
            </tr>`).join('') : '<tr><td colspan="3" class="text-center text-muted py-3">Nenhum envio ainda.</td></tr>';
        })
        .catch(() => { body.innerHTML = '<tr><td colspan="3" class="text-center text-danger py-3">Falha ao carregar.</td></tr>'; });
}

document.getElementById('st-new').addEventListener('click', () => openForm(null));
document.getElementById('st-save').addEventListener('click', saveForm);

document.getElementById('st-body').addEventListener('click', (e) => {
    const t = findTest(e.target);
    if (!t) return;
    if (e.target.closest('.st-edit')) { openForm(t); return; }
    if (e.target.closest('.st-log')) { openLogs(t); return; }
    if (e.target.closest('.st-del')) {
        if (!confirm('Excluir o teste "' + t.name + '" e o histórico dele?')) return;
        post('whatsapp/deleteSendTest/' + t.id).then(() => load());
        return;
    }
    if (e.target.closest('.st-now')) {
        const btn = e.target.closest('.st-now');
        btn.disabled = true;
        post('whatsapp/runSendTestNow/' + t.id).then(({d}) => {
            btn.disabled = false;
            if (d.error) { alert(d.error); return; }
            const fails = (d.results || []).filter(r => !r.ok).map(r => r.label + ': ' + r.error);
            alert(fails.length ? 'Falhou:\n' + fails.join('\n') : 'Mensagem enviada (' + d.sent + ').');
            load();
        }).catch(() => { btn.disabled = false; alert('Falha ao enviar.'); });
    }
});

document.getElementById('st-body').addEventListener('change', (e) => {
    if (!e.target.classList.contains('st-toggle')) return;
    const t = findTest(e.target);
    if (!t) return;
    e.target.disabled = true;
    post('whatsapp/toggleSendTest/' + t.id).then(() => load());
});

load();
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
