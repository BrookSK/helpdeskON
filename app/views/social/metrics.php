<?php $pageTitle = 'Métricas Sociais'; $currentPage = 'social_metrics'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<style>
.sm-wrap { padding: 24px 28px 40px; max-width: 1400px; }
.sm-head { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px; margin-bottom:14px; }
.sm-head h1 { font-size:1.45rem; font-weight:700; margin:0; }
.sm-source { font-size:.8rem; color:#6c757d; margin-top:3px; }
.sm-source .badge { font-weight:600; }
.sm-filters { display:flex; flex-wrap:wrap; align-items:center; gap:8px; background:#fff; border:1px solid var(--bs-border-color); border-radius:.6rem; padding:10px 12px; margin-bottom:16px; }
.sm-chips { display:flex; gap:4px; flex-wrap:wrap; }
.sm-chips button { border:1px solid var(--bs-border-color); background:#fff; border-radius:1rem; padding:.25rem .75rem; font-size:.8rem; }
.sm-chips button.on { background:#212529; color:#fff; border-color:#212529; }
.sm-custom { display:none; align-items:center; gap:6px; }
.sm-custom.show { display:flex; }
.sm-custom input { width:140px; }
.sm-period-text { font-size:.8rem; color:#495057; margin-left:auto; }
.sm-kpis { display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:12px; margin-bottom:16px; }
.sm-kpi { background:#fff; border:1px solid var(--bs-border-color); border-radius:.6rem; padding:14px 16px; }
.sm-kpi .lbl { font-size:.78rem; font-weight:600; color:#495057; text-transform:uppercase; letter-spacing:.3px; }
.sm-kpi .val { font-size:1.7rem; font-weight:700; line-height:1.15; margin-top:4px; color:#212529; }
.sm-kpi .delta { font-size:.78rem; margin-top:2px; color:#6c757d; }
.sm-kpi .delta.up { color:#1b7f3b; } .sm-kpi .delta.down { color:#b42318; }
.sm-kpi .help { font-size:.74rem; color:#6c757d; margin-top:6px; line-height:1.3; }
.sm-card { background:#fff; border:1px solid var(--bs-border-color); border-radius:.6rem; padding:16px; margin-bottom:16px; }
.sm-card h2 { font-size:1rem; font-weight:700; margin:0; }
.sm-card .sub { font-size:.78rem; color:#6c757d; }
.sm-card-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; margin-bottom:12px; }
.sm-chart-box { position:relative; height:280px; }
.sm-table { font-size:.85rem; }
.sm-table th { font-size:.72rem; text-transform:uppercase; color:#6c757d; font-weight:600; white-space:nowrap; }
.sm-table td { vertical-align:middle; white-space:nowrap; }
.sm-table tbody tr.clickable { cursor:pointer; }
.sm-table tbody tr.clickable:hover { background:#f8f9fa; }
.sm-avatar { width:30px; height:30px; border-radius:50%; background:#e9ecef; display:inline-flex; align-items:center; justify-content:center; font-weight:600; font-size:.8rem; color:#555; position:relative; overflow:hidden; flex-shrink:0; }
.sm-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
.sm-net { font-size:.75rem; color:#6c757d; }
.sm-net i { margin-right:3px; }
.sm-alert { border-radius:.6rem; padding:10px 14px; font-size:.85rem; margin-bottom:14px; }
.sm-alert.err { background:#fdecea; color:#8a1c14; }
.sm-alert.info { background:#eef4ff; color:#1d3d7a; }
.sm-break { display:grid; grid-template-columns:repeat(auto-fill, minmax(130px, 1fr)); gap:8px; }
.sm-break div { background:#f8f9fa; border-radius:.5rem; padding:8px 10px; }
.sm-break b { display:block; font-size:1.1rem; }
.sm-break span { font-size:.75rem; color:#6c757d; }
.sm-posts { display:grid; grid-template-columns:repeat(auto-fill, minmax(230px, 1fr)); gap:12px; }
.sm-post { border:1px solid var(--bs-border-color); border-radius:.6rem; overflow:hidden; display:flex; flex-direction:column; }
.sm-post .thumb { height:140px; background:#f1f3f5 center/cover no-repeat; display:flex; align-items:center; justify-content:center; color:#adb5bd; font-size:1.8rem; }
.sm-post .body { padding:10px 12px; font-size:.8rem; display:flex; flex-direction:column; gap:6px; flex:1; }
.sm-post .text { color:#212529; display:-webkit-box; -webkit-line-clamp:3; -webkit-box-orient:vertical; overflow:hidden; }
.sm-post .nums { display:flex; flex-wrap:wrap; gap:8px; color:#495057; }
.sm-loading { opacity:.45; pointer-events:none; transition:opacity .15s; }
.sm-empty { text-align:center; color:#6c757d; padding:40px 10px; }
.sm-metric-toggle button { font-size:.78rem; }
</style>

<main class="main-content">
<div class="sm-wrap">
    <div class="sm-head">
        <div>
            <h1>Métricas Sociais</h1>
            <div class="sm-source" id="sm-source"><span class="badge text-bg-light border">Fonte: Zernio</span> <span id="sm-source-text">carregando…</span></div>
        </div>
        <button class="btn btn-sm btn-outline-primary" id="sm-refresh" title="Busca de novo na Zernio, sem usar o cache de 15 minutos">
            <i class="bi bi-arrow-clockwise"></i> Atualizar agora
        </button>
    </div>

    <div class="sm-filters">
        <span class="small fw-semibold text-muted">Período</span>
        <div class="sm-chips" id="sm-chips">
            <?php foreach ($presets as $p): ?>
                <button type="button" data-days="<?= (int) $p ?>" class="<?= $p === $defaultDays ? 'on' : '' ?>"><?= (int) $p ?> dias</button>
            <?php endforeach; ?>
            <button type="button" data-days="custom">Personalizado</button>
        </div>
        <div class="sm-custom" id="sm-custom">
            <input type="date" class="form-control form-control-sm" id="sm-from" max="<?= date('Y-m-d') ?>">
            <span class="small">até</span>
            <input type="date" class="form-control form-control-sm" id="sm-to" max="<?= date('Y-m-d') ?>">
            <button class="btn btn-sm btn-dark" id="sm-apply">Aplicar</button>
        </div>
        <span class="small fw-semibold text-muted ms-2">Conta</span>
        <select class="form-select form-select-sm" id="sm-account" style="width:auto;min-width:200px">
            <option value="">Todas as contas</option>
        </select>
        <span class="sm-period-text" id="sm-period-text"></span>
    </div>

    <div id="sm-alerts"></div>

    <div id="sm-body">
        <div class="sm-kpis" id="sm-kpis"></div>

        <div class="sm-card">
            <div class="sm-card-head">
                <div>
                    <h2>Dia a dia</h2>
                    <div class="sub" id="sm-chart-sub">Escolha a métrica para ver como ela andou em cada dia do período.</div>
                </div>
                <div class="d-flex gap-2 align-items-center">
                    <div class="btn-group sm-metric-toggle" id="sm-metric-toggle" role="group">
                        <button class="btn btn-sm btn-outline-secondary active" data-metric="reach">Alcance</button>
                        <button class="btn btn-sm btn-outline-secondary" data-metric="impressions">Impressões</button>
                        <button class="btn btn-sm btn-outline-secondary" data-metric="views">Visualizações</button>
                        <button class="btn btn-sm btn-outline-secondary" data-metric="engagement">Interações</button>
                        <button class="btn btn-sm btn-outline-secondary" data-metric="followersGained">Novos seguidores</button>
                    </div>
                    <button class="btn btn-sm btn-link" id="sm-toggle-table">Ver em tabela</button>
                </div>
            </div>
            <div class="sm-chart-box" id="sm-chart-box"><canvas id="sm-chart" aria-label="Gráfico dia a dia"></canvas></div>
            <div id="sm-daily-table" style="display:none;max-height:300px;overflow:auto"></div>
        </div>

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="sm-card h-100">
                    <div class="sm-card-head">
                        <div>
                            <h2>Por conta</h2>
                            <div class="sub">Clique em uma conta para ver só os números dela.</div>
                        </div>
                    </div>
                    <div class="table-responsive"><table class="table sm-table mb-0" id="sm-accounts"></table></div>
                    <div class="sub mt-2" id="sm-shared-note" style="display:none">
                        * Contas da mesma rede no mesmo perfil da Zernio têm os números somados pela Zernio: o alcance e as interações aparecem iguais nelas. Os seguidores são de cada conta.
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="sm-card h-100">
                    <h2 class="mb-1">De onde vêm as interações</h2>
                    <div class="sub mb-3">Soma do período em todas as contas filtradas.</div>
                    <div class="sm-break" id="sm-break"></div>
                </div>
            </div>
        </div>

        <div class="sm-card mt-3">
            <div class="sm-card-head">
                <div>
                    <h2>Publicações em destaque</h2>
                    <div class="sub">As 5 publicações com mais interações (curtidas + comentários + compartilhamentos + salvos) no período.</div>
                </div>
            </div>
            <div class="sm-posts" id="sm-posts"></div>
        </div>
    </div>
</div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const BASE = <?= json_encode(baseUrl('')) ?>;
    const NET = {
        instagram: ['Instagram', 'bi-instagram'], facebook: ['Facebook', 'bi-facebook'], linkedin: ['LinkedIn', 'bi-linkedin'],
        tiktok: ['TikTok', 'bi-tiktok'], youtube: ['YouTube', 'bi-youtube'], twitter: ['X', 'bi-twitter-x'], x: ['X', 'bi-twitter-x'],
        threads: ['Threads', 'bi-threads'], pinterest: ['Pinterest', 'bi-pinterest'], bluesky: ['Bluesky', 'bi-cloud'], googlebusiness: ['Google', 'bi-google'],
    };
    const METRIC_LABEL = { reach: 'Alcance', impressions: 'Impressões', views: 'Visualizações', engagement: 'Interações', followersGained: 'Novos seguidores' };
    const KPIS = [
        { key: 'followers', label: 'Seguidores', help: 'Total de seguidores hoje, somando as contas.', fmt: 'n' },
        { key: 'reach', label: 'Alcance', help: 'Pessoas diferentes que viram suas publicações.', fmt: 'n' },
        { key: 'impressions', label: 'Impressões', help: 'Quantas vezes as publicações apareceram na tela (a mesma pessoa conta mais de uma vez).', fmt: 'n' },
        { key: 'views', label: 'Visualizações', help: 'Vezes que vídeos e reels foram assistidos.', fmt: 'n' },
        { key: 'interactions', label: 'Interações', help: 'Curtidas + comentários + compartilhamentos + salvos.', fmt: 'n' },
        { key: 'engagementRate', label: 'Taxa de engajamento', help: 'Interações divididas pelas impressões, calculada pela Zernio.', fmt: 'pct' },
    ];

    const state = { days: <?= (int) $defaultDays ?>, from: null, to: null, account: '', metric: 'reach', data: null, chart: null, accountsLoaded: false };
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const nf = new Intl.NumberFormat('pt-BR');
    const num = (v) => v === null || v === undefined ? '—' : nf.format(Math.round(v));
    const pct = (v) => v === null || v === undefined ? '—' : nf.format(Math.round(v * 100) / 100) + '%';
    const brDate = (d) => d ? d.slice(0, 10).split('-').reverse().join('/') : '';
    const net = (p) => NET[String(p || '').toLowerCase()] || [p ? p.charAt(0).toUpperCase() + p.slice(1) : 'Rede', 'bi-globe'];

    function avatar(a) {
        const initial = esc(((a.name || a.username || '?').trim().charAt(0) || '?').toUpperCase());
        const img = a.avatar ? `<img src="${esc(a.avatar)}" alt="" loading="lazy" onerror="this.remove()">` : '';
        return `<span class="sm-avatar">${initial}${img}</span>`;
    }

    function deltaHtml(d, label) {
        if (d === null || d === undefined) return `<div class="delta">sem base para comparar ${esc(label.replace('vs. ', 'com os '))}</div>`;
        const cls = d > 0 ? 'up' : (d < 0 ? 'down' : '');
        const arrow = d > 0 ? '▲' : (d < 0 ? '▼' : '•');
        return `<div class="delta ${cls}">${arrow} ${nf.format(Math.abs(d))}% ${esc(label)}</div>`;
    }

    function load(fresh) {
        const q = new URLSearchParams();
        if (state.days) q.set('days', state.days); else { q.set('from', state.from); q.set('to', state.to); }
        if (state.account) q.set('account', state.account);
        if (fresh) q.set('fresh', '1');
        $('sm-body').classList.add('sm-loading');
        $('sm-source-text').textContent = fresh ? 'buscando na Zernio…' : 'carregando…';
        fetch(BASE + 'social/metricsData?' + q.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(d => {
                if (!d.success) throw new Error(d.error || 'Erro ao carregar as métricas.');
                state.data = d;
                render(d);
            })
            .catch(e => {
                $('sm-alerts').innerHTML = `<div class="sm-alert err"><i class="bi bi-exclamation-triangle"></i> ${esc(e.message)}</div>`;
                $('sm-source-text').textContent = 'não foi possível falar com a Zernio';
            })
            .finally(() => $('sm-body').classList.remove('sm-loading'));
    }

    function render(d) {
        // Contas no filtro (uma vez).
        if (!state.accountsLoaded) {
            const sel = $('sm-account');
            d.accounts.forEach(a => {
                const o = document.createElement('option');
                o.value = a.id;
                o.textContent = `${a.name} · ${net(a.platform)[0]}`;
                sel.appendChild(o);
            });
            state.accountsLoaded = true;
        }
        $('sm-account').value = state.account;

        const p = d.period;
        $('sm-period-text').innerHTML = `<i class="bi bi-calendar3"></i> ${brDate(p.from)} a ${brDate(p.to)} (${p.days} ${p.days === 1 ? 'dia' : 'dias'})` +
            ` · comparando com ${brDate(p.prevFrom)} a ${brDate(p.prevTo)}`;
        const at = d.fetched_at ? d.fetched_at.slice(11, 16) : null;
        $('sm-source-text').textContent = at ? `consultado às ${at}` + (d.data_as_of ? ` · a Zernio tem dados até ${brDate(d.data_as_of)}` : '') : '';

        // Avisos.
        const alerts = [];
        if (!d.has_accounts) {
            alerts.push(`<div class="sm-alert info"><i class="bi bi-info-circle"></i> Nenhuma conta da Zernio conectada. Conecte em <a href="${BASE}marketing">Marketing</a> (botão Zernio) e sincronize as contas.</div>`);
        }
        if (p.clamped) alerts.push(`<div class="sm-alert info">A Zernio só mostra até 366 dias de uma vez: o período foi encurtado.</div>`);
        if (d.errors.length) {
            alerts.push(`<div class="sm-alert err"><b><i class="bi bi-exclamation-triangle"></i> Algumas contas não trouxeram números</b> — os totais abaixo não incluem essas contas:<ul class="mb-0 mt-1">` +
                d.errors.map(e => `<li>${esc(e.message)}</li>`).join('') + `</ul></div>`);
        }
        $('sm-alerts').innerHTML = alerts.join('');

        // Resumo.
        const s = d.summary;
        $('sm-kpis').innerHTML = KPIS.map(k => {
            const v = s[k.key];
            let extra;
            if (k.key === 'followers') {
                extra = s.followers_gained === null ? '<div class="delta">novos no período: —</div>'
                    : `<div class="delta ${s.followers_gained > 0 ? 'up' : (s.followers_gained < 0 ? 'down' : '')}">${s.followers_gained >= 0 ? '+' : ''}${num(s.followers_gained)} no período</div>`;
            } else {
                extra = deltaHtml(d.deltas[k.key], d.compare_label);
            }
            return `<div class="sm-kpi" data-kpi="${k.key}"><div class="lbl">${k.label}</div><div class="val">${k.fmt === 'pct' ? pct(v) : num(v)}</div>${extra}<div class="help">${k.help}</div></div>`;
        }).join('');

        renderChart();
        renderDailyTable();

        // Tabela por conta.
        const rows = d.rows;
        $('sm-shared-note').style.display = rows.some(r => r.shared) ? '' : 'none';
        $('sm-accounts').innerHTML = rows.length ? `<thead><tr><th>Conta</th><th class="text-end">Seguidores</th><th class="text-end">Novos</th><th class="text-end">Alcance</th><th class="text-end">Impressões</th><th class="text-end">Interações</th><th class="text-end">Engajamento</th></tr></thead><tbody>` +
            rows.map(r => {
                const [nName, nIcon] = net(r.platform);
                const star = r.shared ? ' *' : '';
                const cells = r.error
                    ? `<td colspan="6" class="text-danger small"><i class="bi bi-exclamation-triangle"></i> ${esc(r.error)}</td>`
                    : `<td class="text-end">${num(r.followers)}</td><td class="text-end">${r.followers_gained === null ? '—' : (r.followers_gained > 0 ? '+' : '') + num(r.followers_gained)}</td>` +
                      `<td class="text-end">${num(r.reach)}${star}</td><td class="text-end">${num(r.impressions)}${star}</td><td class="text-end">${num(r.interactions)}${star}</td><td class="text-end">${pct(r.engagementRate)}${star}</td>`;
                return `<tr class="clickable" data-account="${r.id}"><td><div class="d-flex align-items-center gap-2">${avatar(r)}<div><div class="fw-semibold">${esc(r.name)}</div>` +
                    `<div class="sm-net"><i class="bi ${nIcon}"></i>${nName}${r.username ? ' · @' + esc(r.username) : ''}</div></div></div></td>${cells}</tr>`;
            }).join('') + '</tbody>'
            : `<tbody><tr><td class="sm-empty">Nenhuma conta para mostrar.</td></tr></tbody>`;
        if (state.account) {
            $('sm-accounts').insertAdjacentHTML('beforeend', `<tfoot><tr><td colspan="7"><button class="btn btn-sm btn-link p-0" data-clear-account>← Ver todas as contas</button></td></tr></tfoot>`);
        }

        // Interações por tipo.
        const parts = [['likes', 'Curtidas'], ['comments', 'Comentários'], ['shares', 'Compartilhamentos'], ['saves', 'Salvos'], ['clicks', 'Cliques no link']];
        $('sm-break').innerHTML = parts.map(([k, l]) => {
            const dlt = d.deltas[k];
            const t = dlt === null || dlt === undefined ? '' : ` <small class="${dlt > 0 ? 'text-success' : (dlt < 0 ? 'text-danger' : 'text-muted')}">${dlt > 0 ? '▲' : (dlt < 0 ? '▼' : '')}${nf.format(Math.abs(dlt))}%</small>`;
            return `<div><b>${num(s[k])}${t}</b><span>${l}</span></div>`;
        }).join('');

        // Destaques.
        $('sm-posts').innerHTML = d.top_posts.length ? d.top_posts.map(tp => {
            const m = tp.metrics || {};
            const [nName, nIcon] = net(tp.platform);
            const text = tp.title || tp.content || '(sem legenda)';
            const thumb = tp.thumbnail ? `style="background-image:url('${esc(tp.thumbnail)}')"` : '';
            return `<div class="sm-post"><div class="thumb" ${thumb}>${tp.thumbnail ? '' : `<i class="bi ${nIcon}"></i>`}</div><div class="body">` +
                `<div class="sm-net"><i class="bi ${nIcon}"></i>${esc(tp.account?.name || nName)} · ${tp.published_at ? brDate(tp.published_at) : ''}</div>` +
                `<div class="text">${esc(text)}</div>` +
                `<div class="nums"><span title="Interações"><i class="bi bi-heart"></i> ${num(tp.interactions)}</span>` +
                `<span title="Alcance"><i class="bi bi-people"></i> ${num(m.reach)}</span><span title="Impressões"><i class="bi bi-eye"></i> ${num(m.impressions)}</span>` +
                `<span title="Comentários"><i class="bi bi-chat"></i> ${num(m.comments)}</span></div>` +
                (tp.url ? `<a href="${esc(tp.url)}" target="_blank" rel="noopener" class="small mt-auto">Abrir na rede <i class="bi bi-box-arrow-up-right"></i></a>` : '') +
                `</div></div>`;
        }).join('') : `<div class="sm-empty">Nenhuma publicação com números neste período.</div>`;
    }

    function renderChart() {
        const d = state.data; if (!d || !window.Chart) return;
        const labels = d.daily.map(x => brDate(x.date).slice(0, 5));
        const values = d.daily.map(x => x[state.metric] || 0);
        const label = METRIC_LABEL[state.metric];
        const color = '#2563eb';
        if (state.chart) state.chart.destroy();
        state.chart = new Chart($('sm-chart'), {
            type: values.length <= 14 ? 'bar' : 'line',
            data: { labels, datasets: [{ label, data: values, borderColor: color, backgroundColor: values.length <= 14 ? color : 'rgba(37,99,235,.08)',
                borderWidth: 2, fill: values.length > 14, tension: .25, pointRadius: 0, pointHoverRadius: 5, borderRadius: 4, maxBarThickness: 36 }] },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: { callbacks: { title: (it) => brDate(d.daily[it[0].dataIndex].date), label: (it) => `${label}: ${nf.format(it.raw)}` } } },
                scales: { x: { grid: { display: false }, ticks: { color: '#6c757d', maxRotation: 0, autoSkip: true } },
                          y: { beginAtZero: true, grid: { color: '#eef0f2' }, border: { display: false }, ticks: { color: '#6c757d', callback: v => nf.format(v) } } },
            },
        });
        const total = values.reduce((a, b) => a + b, 0);
        $('sm-chart-sub').textContent = `${label} em cada dia · total no período: ${nf.format(total)}`;
    }

    function renderDailyTable() {
        const d = state.data; if (!d) return;
        $('sm-daily-table').innerHTML = `<table class="table table-sm sm-table"><thead><tr><th>Dia</th>${Object.values(METRIC_LABEL).map(l => `<th class="text-end">${l}</th>`).join('')}</tr></thead><tbody>` +
            d.daily.slice().reverse().map(x => `<tr><td>${brDate(x.date)}</td>${Object.keys(METRIC_LABEL).map(k => `<td class="text-end">${num(x[k])}</td>`).join('')}</tr>`).join('') + '</tbody></table>';
    }

    // ---- eventos
    $('sm-chips').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-days]'); if (!b) return;
        document.querySelectorAll('#sm-chips button').forEach(x => x.classList.toggle('on', x === b));
        if (b.dataset.days === 'custom') {
            $('sm-custom').classList.add('show');
            if (state.data) { $('sm-from').value = state.data.period.from; $('sm-to').value = state.data.period.to; }
            return;
        }
        $('sm-custom').classList.remove('show');
        state.days = parseInt(b.dataset.days, 10); state.from = state.to = null;
        load(false);
    });
    $('sm-apply').addEventListener('click', () => {
        if (!$('sm-from').value || !$('sm-to').value) { alert('Escolha as duas datas.'); return; }
        state.days = null; state.from = $('sm-from').value; state.to = $('sm-to').value;
        load(false);
    });
    $('sm-account').addEventListener('change', (e) => { state.account = e.target.value; load(false); });
    $('sm-accounts').addEventListener('click', (e) => {
        if (e.target.closest('[data-clear-account]')) { state.account = ''; load(false); return; }
        const tr = e.target.closest('tr[data-account]'); if (!tr || state.account === tr.dataset.account) return;
        state.account = tr.dataset.account; load(false);
    });
    $('sm-refresh').addEventListener('click', () => load(true));
    $('sm-metric-toggle').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-metric]'); if (!b) return;
        document.querySelectorAll('#sm-metric-toggle button').forEach(x => x.classList.toggle('active', x === b));
        state.metric = b.dataset.metric; renderChart();
    });
    $('sm-toggle-table').addEventListener('click', () => {
        const showTable = $('sm-daily-table').style.display === 'none';
        $('sm-daily-table').style.display = showTable ? '' : 'none';
        $('sm-chart-box').style.display = showTable ? 'none' : '';
        $('sm-toggle-table').textContent = showTable ? 'Ver em gráfico' : 'Ver em tabela';
    });

    load(false);
})();
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
