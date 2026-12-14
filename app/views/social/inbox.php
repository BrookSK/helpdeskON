<?php $pageTitle = 'Comentários e DMs'; $currentPage = 'social_inbox'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<style>
.ci-wrap { padding: 24px 28px 40px; max-width: 1400px; }
.ci-wrap h1 { font-size:1.45rem; font-weight:700; margin:0; }
.ci-sub { font-size:.82rem; color:#6c757d; }
.ci-tabs .nav-link { font-size:.9rem; }
.ci-panel { background:#fff; border:1px solid var(--bs-border-color); border-radius:.6rem; }
.ci-accs { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:12px; }
.ci-acc { display:flex; align-items:center; gap:6px; border:1px solid var(--bs-border-color); background:#fff; border-radius:2rem; padding:3px 12px 3px 3px; font-size:.8rem; cursor:pointer; }
.ci-acc.on { border-color:#212529; box-shadow:0 0 0 1px #212529; }
.ci-avatar { width:28px; height:28px; border-radius:50%; background:#e9ecef; display:inline-flex; align-items:center; justify-content:center; font-weight:600; font-size:.75rem; color:#555; position:relative; overflow:hidden; flex-shrink:0; }
.ci-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
.ci-avatar.lg { width:34px; height:34px; }
.ci-posts { max-height:calc(100vh - 290px); overflow:auto; }
.ci-post { display:flex; gap:10px; padding:10px 12px; border-bottom:1px solid #f1f3f5; cursor:pointer; }
.ci-post:hover { background:#f8f9fa; }
.ci-post.on { background:#eef4ff; }
.ci-post .th { width:52px; height:52px; border-radius:.4rem; background:#f1f3f5 center/cover no-repeat; flex-shrink:0; display:flex; align-items:center; justify-content:center; color:#adb5bd; }
.ci-post .tx { font-size:.8rem; color:#212529; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.ci-post .mt { font-size:.72rem; color:#6c757d; margin-top:3px; }
.ci-thread { max-height:calc(100vh - 290px); overflow:auto; padding:12px 16px; }
.ci-postbar { display:flex; gap:10px; padding:12px 16px; border-bottom:1px solid var(--bs-border-color); align-items:center; }
.ci-postbar .th { width:44px; height:44px; border-radius:.4rem; background:#f1f3f5 center/cover no-repeat; flex-shrink:0; }
.ci-c { display:flex; gap:10px; padding:10px 0; border-bottom:1px solid #f4f5f6; }
.ci-c .who { font-size:.82rem; font-weight:600; }
.ci-c .who small { font-weight:400; color:#6c757d; }
.ci-c .msg { font-size:.88rem; white-space:pre-wrap; word-break:break-word; margin:2px 0 4px; }
.ci-c.hidden-c .msg { color:#adb5bd; text-decoration:line-through; }
.ci-c .acts button { font-size:.75rem; padding:.1rem .5rem; }
.ci-replies { margin-left:44px; border-left:2px solid #f1f3f5; padding-left:10px; }
.ci-badge { display:inline-flex; align-items:center; gap:3px; font-size:.7rem; border-radius:1rem; padding:1px 8px; margin-right:4px; }
.ci-badge.reply { background:#e8f5e9; color:#1b5e20; }
.ci-badge.auto { background:#ede7f6; color:#4527a0; }
.ci-badge.dm { background:#e3f2fd; color:#0d47a1; }
.ci-badge.owner { background:#f1f3f5; color:#495057; }
.ci-badge.hid { background:#fff3e0; color:#8a4b00; }
.ci-compose { margin-top:6px; }
.ci-compose textarea { font-size:.85rem; }
.ci-empty { text-align:center; color:#6c757d; padding:40px 10px; font-size:.88rem; }
.ci-rule { border:1px solid var(--bs-border-color); border-radius:.6rem; padding:12px 14px; margin-bottom:10px; background:#fff; }
.ci-rule.off { opacity:.6; }
.ci-kw { display:inline-block; background:#f1f3f5; border-radius:1rem; padding:1px 8px; font-size:.75rem; margin:0 3px 3px 0; }
.ci-rule .txt { font-size:.82rem; background:#f8f9fa; border-radius:.4rem; padding:6px 8px; white-space:pre-wrap; }
.ci-runs { font-size:.8rem; }
</style>

<main class="main-content">
<div class="ci-wrap">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <h1>Comentários e DMs</h1>
            <div class="ci-sub">Responda comentários das redes, mande mensagem direta para quem comentou e configure respostas automáticas. Dados da Zernio.</div>
        </div>
    </div>

    <?php if ($isAdmin && $connections): ?>
    <div class="ci-panel p-3 mb-3" id="ci-webhooks">
        <div class="small fw-semibold mb-1"><i class="bi bi-lightning-charge"></i> Avisos em tempo real (só administradores veem)</div>
        <div class="ci-sub mb-2">Com o aviso ligado, a Zernio avisa o sistema assim que alguém comenta e a resposta automática sai na hora. Sem ele, os comentários novos são buscados a cada 5 minutos.</div>
        <?php foreach ($connections as $c): ?>
            <div class="d-flex align-items-center gap-2 small mb-1">
                <span class="fw-semibold"><?= escape($c['name']) ?></span>
                <?php if (!empty($c['webhook_at'])): ?>
                    <span class="ci-badge reply"><i class="bi bi-check-circle"></i> ligado desde <?= date('d/m/Y H:i', strtotime($c['webhook_at'])) ?></span>
                    <button class="btn btn-sm btn-link p-0" data-webhook="<?= (int) $c['id'] ?>">ligar de novo</button>
                <?php else: ?>
                    <span class="ci-badge hid">desligado</span>
                    <button class="btn btn-sm btn-outline-primary py-0" data-webhook="<?= (int) $c['id'] ?>">Ligar avisos</button>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#ci-tab-comments" type="button"><i class="bi bi-chat-dots"></i> Comentários</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ci-tab-rules" type="button" id="ci-rules-tab"><i class="bi bi-robot"></i> Respostas automáticas</button></li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="ci-tab-comments">
            <?php if (!$accounts): ?>
                <div class="ci-panel ci-empty">Nenhuma conta da Zernio conectada. Conecte em <a href="<?= baseUrl('marketing') ?>">Marketing</a> (botão Zernio) e sincronize as contas.</div>
            <?php else: ?>
                <div class="ci-accs" id="ci-accs"></div>
                <div class="row g-3">
                    <div class="col-lg-4">
                        <div class="ci-panel">
                            <div class="px-3 py-2 border-bottom small fw-semibold">Publicações com comentários <span class="text-muted fw-normal">(últimos 90 dias)</span></div>
                            <div class="ci-posts" id="ci-posts"><div class="ci-empty">Escolha uma conta.</div></div>
                        </div>
                    </div>
                    <div class="col-lg-8">
                        <div class="ci-panel" id="ci-thread-panel">
                            <div class="ci-empty">Escolha uma publicação para ver os comentários.</div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="ci-tab-rules">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div class="ci-sub" style="max-width:760px">
                    Quando alguém comenta com uma das palavras da regra, o sistema responde no comentário e/ou manda uma mensagem direta, <b>uma vez por comentário</b>.
                    A regra só vale para comentários feitos <b>depois</b> que ela foi criada. Comentários da própria conta são ignorados.
                    A mensagem direta só funciona no Instagram e no Facebook, até 7 dias depois do comentário.
                </div>
                <button class="btn btn-primary btn-sm" id="ci-new-rule"><i class="bi bi-plus-lg"></i> Nova regra</button>
            </div>
            <div id="ci-rules"><div class="ci-empty">Carregando…</div></div>
            <h6 class="mt-4 mb-2">O que as regras fizeram <span class="ci-sub">(últimas 50)</span></h6>
            <div class="ci-panel table-responsive"><table class="table table-sm ci-runs mb-0" id="ci-runs"></table></div>
        </div>
    </div>
</div>
</main>

<div class="modal fade" id="ci-rule-modal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="ci-rule-form">
            <div class="modal-header"><h5 class="modal-title" id="ci-rule-title">Nova regra</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nome da regra</label>
                        <input class="form-control" name="name" maxlength="120" placeholder="Ex.: Quer o e-book">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Vale para</label>
                        <select class="form-select" name="account_id">
                            <option value="">Todas as contas</option>
                            <?php foreach ($accounts as $a): ?>
                                <option value="<?= (int) $a['id'] ?>"><?= escape($a['name']) ?> · <?= escape(ucfirst((string) $a['platform'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Palavras-chave</label>
                        <input class="form-control" name="keywords" maxlength="500" placeholder="quero, eu quero, link">
                        <div class="form-text">Separe por vírgula. Maiúsculas e acentos não importam.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Quando</label>
                        <select class="form-select" name="match_type">
                            <option value="contains">o comentário contém a palavra</option>
                            <option value="exact">o comentário é só a palavra</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Resposta pública no comentário</label>
                        <textarea class="form-control" name="reply_text" rows="2" placeholder="Oi {nome}! Te mandei no direct 😉"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Mensagem direta (DM) <span class="text-muted fw-normal">· Instagram e Facebook</span></label>
                        <textarea class="form-control" name="dm_text" rows="3" placeholder="Oi {nome}, aqui está o link: …"></textarea>
                        <div class="form-text">Use <code>{nome}</code> para o primeiro nome de quem comentou. Preencha a resposta, a mensagem ou as duas.</div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="ci-rule-active" checked><label class="form-check-label" for="ci-rule-active">Regra ligada</label></div>
                    </div>
                </div>
                <div class="alert alert-danger small mt-3 mb-0 d-none" id="ci-rule-error"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary" type="submit">Salvar regra</button></div>
        </form>
    </div>
</div>

<script>
(function () {
    const BASE = <?= json_encode(baseUrl('')) ?>;
    const ACCOUNTS = <?= json_encode($accounts, JSON_UNESCAPED_UNICODE) ?>;
    const DM_PLATFORMS = <?= json_encode($dmPlatforms) ?>;
    const NET = { instagram: 'bi-instagram', facebook: 'bi-facebook', linkedin: 'bi-linkedin', tiktok: 'bi-tiktok', youtube: 'bi-youtube', twitter: 'bi-twitter-x', x: 'bi-twitter-x', threads: 'bi-threads', bluesky: 'bi-cloud' };
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const icon = (p) => NET[String(p || '').toLowerCase()] || 'bi-globe';
    const when = (s) => { if (!s) return ''; const [d, t] = s.split(' '); return d.split('-').reverse().join('/').slice(0, 5) + (t ? ' ' + t.slice(0, 5) : ''); };
    const state = { account: null, post: null, posts: [], cursor: null };

    function avatar(name, pic, cls) {
        const initial = esc(((name || '?').replace('@', '').trim().charAt(0) || '?').toUpperCase());
        return `<span class="ci-avatar ${cls || ''}">${initial}${pic ? `<img src="${esc(pic)}" alt="" loading="lazy" onerror="this.remove()">` : ''}</span>`;
    }
    function get(url) {
        return fetch(BASE + url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json().catch(() => ({ error: 'Resposta inválida do servidor.' })));
    }
    function post(url, data) {
        const fd = new FormData(); Object.entries(data).forEach(([k, v]) => fd.append(k, v ?? ''));
        return fetch(BASE + url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json().catch(() => ({ error: 'Resposta inválida do servidor.' })));
    }

    // ================= Comentários =================
    function renderAccounts() {
        const box = $('ci-accs'); if (!box) return;
        box.innerHTML = ACCOUNTS.map(a => `<button type="button" class="ci-acc ${state.account === a.id ? 'on' : ''}" data-acc="${a.id}">${avatar(a.name, a.avatar)}<i class="bi ${icon(a.platform)}"></i>${esc(a.name)}</button>`).join('');
    }
    function selectAccount(id, more) {
        state.account = id; if (!more) { state.post = null; state.posts = []; state.cursor = null; }
        renderAccounts();
        if (!more) {
            $('ci-posts').innerHTML = '<div class="ci-empty">Carregando…</div>';
            $('ci-thread-panel').innerHTML = '<div class="ci-empty">Escolha uma publicação para ver os comentários.</div>';
        }
        get(`social/inboxPosts?account=${id}` + (more && state.cursor ? `&cursor=${encodeURIComponent(state.cursor)}` : '')).then(d => {
            if (state.account !== id) return;
            if (!d.ok) { $('ci-posts').innerHTML = `<div class="ci-empty text-danger">${esc(d.error || 'Erro ao buscar as publicações.')}</div>`; return; }
            state.posts = state.posts.concat(d.posts); state.cursor = d.next_cursor;
            renderPosts();
        });
    }
    function renderPosts() {
        if (!state.posts.length) { $('ci-posts').innerHTML = '<div class="ci-empty">Nenhuma publicação com comentários nos últimos 90 dias.</div>'; return; }
        $('ci-posts').innerHTML = state.posts.map(p => `<div class="ci-post ${state.post === p.id ? 'on' : ''}" data-post="${esc(p.id)}">
                <div class="th" ${p.picture ? `style="background-image:url('${esc(p.picture)}')"` : ''}>${p.picture ? '' : `<i class="bi ${icon(p.platform)}"></i>`}</div>
                <div class="flex-grow-1 min-w-0"><div class="tx">${esc(p.content || '(sem legenda)')}</div>
                <div class="mt">${p.like_count !== null && p.like_count !== undefined ? `<i class="bi bi-heart"></i> ${p.like_count} · ` : ''}<i class="bi bi-chat"></i> ${p.comment_count} ${p.comment_count === 1 ? 'comentário' : 'comentários'} · ${when(p.created_at)}</div></div></div>`).join('') +
            (state.cursor ? '<div class="p-2 text-center"><button class="btn btn-sm btn-link" id="ci-more">Carregar mais</button></div>' : '');
    }
    function openPost(id) {
        state.post = id; renderPosts();
        const p = state.posts.find(x => x.id === id) || {};
        const panel = $('ci-thread-panel');
        panel.innerHTML = '<div class="ci-empty">Carregando comentários…</div>';
        get(`social/inboxComments?account=${state.account}&post=${encodeURIComponent(id)}`).then(d => {
            if (state.post !== id) return;
            if (!d.ok) { panel.innerHTML = `<div class="ci-empty text-danger">${esc(d.error || 'Erro ao buscar os comentários.')}</div>`; return; }
            const pic = d.post.thumbnail || p.picture; const link = d.post.permalink || p.permalink;
            panel.innerHTML = `<div class="ci-postbar"><div class="th" ${pic ? `style="background-image:url('${esc(pic)}')"` : ''}></div>
                <div class="flex-grow-1 small" style="min-width:0"><div class="text-truncate">${esc(d.post.text || p.content || '(sem legenda)')}</div>
                ${link ? `<a href="${esc(link)}" target="_blank" rel="noopener">Abrir na rede <i class="bi bi-box-arrow-up-right"></i></a>` : ''}</div>
                <button class="btn btn-sm btn-outline-secondary" data-reload title="Buscar de novo"><i class="bi bi-arrow-clockwise"></i></button></div>
                <div class="ci-thread">${d.comments.length ? d.comments.map(c => commentHtml(c, false)).join('') : '<div class="ci-empty">Nenhum comentário.</div>'}</div>`;
        });
    }
    function commentHtml(c, isReply) {
        const acc = ACCOUNTS.find(a => a.id === state.account) || {};
        const name = c.author.name || (c.author.username ? '@' + c.author.username : 'Alguém');
        const badges = [];
        if (c.is_owner) badges.push('<span class="ci-badge owner">sua conta</span>');
        if (c.is_hidden) badges.push('<span class="ci-badge hid"><i class="bi bi-eye-slash"></i> oculto</span>');
        if (c.replied_at) badges.push(c.replied_by
            ? `<span class="ci-badge reply" title="${esc(c.reply_text || '')}"><i class="bi bi-reply"></i> respondido por ${esc(c.replied_by)} · ${when(c.replied_at)}</span>`
            : `<span class="ci-badge auto" title="${esc(c.reply_text || '')}"><i class="bi bi-robot"></i> resposta automática${c.rule_name ? ' · ' + esc(c.rule_name) : ''}</span>`);
        if (c.dm_sent_at) badges.push(`<span class="ci-badge dm"><i class="bi bi-send"></i> DM enviada${c.dm_by ? ' por ' + esc(c.dm_by) : ' (automática)'} · ${when(c.dm_sent_at)}</span>`);
        const acts = [];
        if (!c.is_owner && c.row_id) {
            if (c.can_reply && !isReply) acts.push(`<button class="btn btn-light" data-act="reply">Responder</button>`);
            if (c.dm_platform) {
                acts.push(c.can_dm ? `<button class="btn btn-light" data-act="dm"><i class="bi bi-send"></i> Mensagem direta</button>`
                    : `<button class="btn btn-light" disabled title="${c.dm_sent_at ? 'A rede só deixa uma mensagem por comentário' : 'Só até 7 dias depois do comentário'}"><i class="bi bi-send"></i> Mensagem direta</button>`);
            }
            if (c.can_hide) acts.push(`<button class="btn btn-light" data-act="hide" data-hidden="${c.is_hidden ? 0 : 1}">${c.is_hidden ? 'Mostrar' : 'Ocultar'}</button>`);
        }
        return `<div class="ci-c ${c.is_hidden ? 'hidden-c' : ''}" data-row="${c.row_id || ''}" data-name="${esc(name)}">
            ${avatar(name, c.author.picture, 'lg')}
            <div class="flex-grow-1" style="min-width:0">
                <div class="who">${esc(name)} ${c.author.username && c.author.name ? `<small>@${esc(c.author.username)}</small>` : ''} <small>· ${when(c.created_at)}</small></div>
                <div class="msg">${esc(c.message)}</div>
                <div>${badges.join('')}</div>
                ${acts.length ? `<div class="acts btn-group btn-group-sm mt-1">${acts.join('')}</div>` : ''}
                <div class="ci-compose-slot"></div>
            </div></div>` +
            (c.replies && c.replies.length ? `<div class="ci-replies">${c.replies.map(r => commentHtml(r, true)).join('')}</div>` : '');
    }
    function openCompose(el, kind) {
        const slot = el.querySelector('.ci-compose-slot');
        if (slot.dataset.kind === kind) { slot.innerHTML = ''; slot.dataset.kind = ''; return; }
        slot.dataset.kind = kind;
        const name = (el.dataset.name || '').replace('@', '').split(' ')[0];
        const ph = kind === 'dm' ? `Mensagem direta para ${name} (a rede só deixa enviar uma por comentário)` : `Resposta pública para ${name}`;
        slot.innerHTML = `<div class="ci-compose"><textarea class="form-control" rows="2" placeholder="${esc(ph)}"></textarea>
            <div class="d-flex gap-2 mt-1 align-items-center"><button class="btn btn-sm btn-primary" data-send="${kind}">${kind === 'dm' ? 'Enviar mensagem' : 'Responder'}</button>
            <button class="btn btn-sm btn-light" data-cancel>Cancelar</button><span class="small text-danger" data-err></span></div></div>`;
        slot.querySelector('textarea').focus();
    }

    if ($('ci-accs')) {
        $('ci-accs').addEventListener('click', e => { const b = e.target.closest('[data-acc]'); if (b) selectAccount(parseInt(b.dataset.acc, 10)); });
        $('ci-posts').addEventListener('click', e => {
            if (e.target.closest('#ci-more')) { selectAccount(state.account, true); return; }
            const p = e.target.closest('[data-post]'); if (p) openPost(p.dataset.post);
        });
        $('ci-thread-panel').addEventListener('click', e => {
            if (e.target.closest('[data-reload]')) { openPost(state.post); return; }
            const el = e.target.closest('.ci-c'); if (!el) return;
            const act = e.target.closest('[data-act]');
            if (act && act.dataset.act === 'hide') {
                act.disabled = true;
                post('social/commentHide', { row_id: el.dataset.row, hidden: act.dataset.hidden }).then(d => {
                    if (!d.ok) { alert(d.error || 'Não foi possível.'); act.disabled = false; return; }
                    openPost(state.post);
                });
                return;
            }
            if (act) { openCompose(el, act.dataset.act); return; }
            if (e.target.closest('[data-cancel]')) { const s = el.querySelector('.ci-compose-slot'); s.innerHTML = ''; s.dataset.kind = ''; return; }
            const send = e.target.closest('[data-send]');
            if (send) {
                const text = el.querySelector('.ci-compose-slot textarea').value.trim();
                const err = el.querySelector('[data-err]');
                if (!text) { err.textContent = 'Escreva o texto.'; return; }
                send.disabled = true; err.textContent = '';
                post(send.dataset.send === 'dm' ? 'social/commentDm' : 'social/commentReply', { row_id: el.dataset.row, text }).then(d => {
                    if (!d.ok) { err.textContent = d.error || 'Não foi possível enviar.'; send.disabled = false; return; }
                    openPost(state.post);
                });
            }
        });
        if (ACCOUNTS.length) selectAccount(ACCOUNTS[0].id);
    }

    // ================= Avisos (admin) =================
    document.querySelectorAll('[data-webhook]').forEach(b => b.addEventListener('click', () => {
        b.disabled = true;
        post('social/commentsWebhook', { connection_id: b.dataset.webhook }).then(d => {
            if (!d.ok) { alert(d.error || 'Não foi possível ligar os avisos.'); b.disabled = false; return; }
            location.reload();
        });
    }));

    // ================= Regras =================
    let RULES = [];
    const accName = (id) => { const a = ACCOUNTS.find(x => x.id === parseInt(id, 10)); return a ? `${a.name} (${a.platform})` : 'conta removida'; };
    function loadRules() {
        get('social/commentRules').then(d => {
            if (!d.success) { $('ci-rules').innerHTML = `<div class="ci-empty text-danger">${esc(d.error || 'Erro ao carregar as regras.')}</div>`; return; }
            RULES = d.rules;
            $('ci-rules').innerHTML = RULES.length ? RULES.map(r => `<div class="ci-rule ${r.is_active == 1 ? '' : 'off'}" data-rule="${r.id}">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div><b>${esc(r.name)}</b> <span class="ci-sub">· ${r.account_id ? esc(accName(r.account_id)) : 'todas as contas'} · ${r.match_type === 'exact' ? 'comentário é só a palavra' : 'comentário contém'} · usada ${r.runs_ok} ${r.runs_ok == 1 ? 'vez' : 'vezes'}</span></div>
                    <div class="d-flex gap-2 align-items-center">
                        <div class="form-check form-switch m-0" title="Ligar/desligar"><input class="form-check-input" type="checkbox" data-toggle ${r.is_active == 1 ? 'checked' : ''}></div>
                        <button class="btn btn-sm btn-light" data-edit>Editar</button><button class="btn btn-sm btn-light text-danger" data-del>Excluir</button>
                    </div></div>
                <div class="mt-1">${String(r.keywords).split(',').map(k => k.trim()).filter(Boolean).map(k => `<span class="ci-kw">${esc(k)}</span>`).join('')}</div>
                <div class="row g-2 mt-1">
                    ${r.reply_text ? `<div class="col-md-6"><div class="small text-muted mb-1"><i class="bi bi-reply"></i> Resposta pública</div><div class="txt">${esc(r.reply_text)}</div></div>` : ''}
                    ${r.dm_text ? `<div class="col-md-6"><div class="small text-muted mb-1"><i class="bi bi-send"></i> Mensagem direta</div><div class="txt">${esc(r.dm_text)}</div></div>` : ''}
                </div>
                <div class="ci-sub mt-1">Criada ${when(r.created_at)}${r.created_by_name ? ' por ' + esc(r.created_by_name) : ''} · vale para comentários feitos a partir daí</div></div>`).join('')
                : '<div class="ci-panel ci-empty">Nenhuma regra ainda. Crie uma para responder sozinho quem comentar uma palavra-chave.</div>';
            $('ci-runs').innerHTML = d.runs.length ? '<thead><tr><th>Quando</th><th>Regra</th><th>Ação</th><th>Quem comentou</th><th>Comentário</th><th>Resultado</th></tr></thead><tbody>' +
                d.runs.map(x => `<tr><td class="text-nowrap">${when(x.created_at)}</td><td>${esc(x.rule_name || '(regra excluída)')}</td><td>${x.action === 'dm' ? 'Mensagem direta' : 'Resposta'}</td>
                    <td>${esc(x.author_name || (x.author_username ? '@' + x.author_username : ''))}<div class="ci-sub">${esc(x.account_name || '')}</div></td><td style="max-width:280px" class="text-truncate">${esc(x.message)}</td>
                    <td>${x.status === 'ok' ? '<span class="ci-badge reply">enviado</span>' : (x.status === 'pending' ? '<span class="ci-badge owner">enviando</span>' : `<span class="ci-badge hid" title="${esc(x.error || '')}">erro: ${esc((x.error || '').slice(0, 60))}</span>`)}</td></tr>`).join('') + '</tbody>'
                : '<tbody><tr><td class="ci-empty">Nada ainda.</td></tr></tbody>';
        });
    }
    const modal = () => bootstrap.Modal.getOrCreateInstance($('ci-rule-modal'));
    function editRule(r) {
        const f = $('ci-rule-form'); f.reset();
        $('ci-rule-title').textContent = r ? 'Editar regra' : 'Nova regra';
        $('ci-rule-error').classList.add('d-none');
        f.id.value = r ? r.id : '';
        if (r) {
            ['name', 'keywords', 'match_type', 'reply_text', 'dm_text'].forEach(k => f[k].value = r[k] || '');
            f.account_id.value = r.account_id || '';
            f.is_active.checked = r.is_active == 1;
        } else { f.is_active.checked = true; }
        modal().show();
    }
    function ruleData(r, over) {
        return Object.assign({ name: r.name, keywords: r.keywords, match_type: r.match_type, reply_text: r.reply_text || '', dm_text: r.dm_text || '', account_id: r.account_id || '', is_active: r.is_active == 1 ? 1 : '' }, over);
    }
    $('ci-new-rule').addEventListener('click', () => editRule(null));
    $('ci-rules-tab').addEventListener('shown.bs.tab', loadRules);
    $('ci-rule-form').addEventListener('submit', e => {
        e.preventDefault();
        const f = e.target;
        const data = { name: f.name.value, keywords: f.keywords.value, match_type: f.match_type.value, reply_text: f.reply_text.value, dm_text: f.dm_text.value, account_id: f.account_id.value, is_active: f.is_active.checked ? 1 : '' };
        post('social/commentRuleSave' + (f.id.value ? '/' + f.id.value : ''), data).then(d => {
            if (!d.ok) { const el = $('ci-rule-error'); el.textContent = d.error || 'Não foi possível salvar.'; el.classList.remove('d-none'); return; }
            modal().hide(); loadRules();
        });
    });
    $('ci-rules').addEventListener('click', e => {
        const box = e.target.closest('[data-rule]'); if (!box) return;
        const r = RULES.find(x => String(x.id) === box.dataset.rule);
        if (e.target.closest('[data-edit]')) editRule(r);
        if (e.target.closest('[data-del]') && confirm(`Excluir a regra "${r.name}"? O histórico do que ela fez continua.`)) {
            post('social/commentRuleDelete/' + r.id, {}).then(loadRules);
        }
    });
    $('ci-rules').addEventListener('change', e => {
        if (!e.target.matches('[data-toggle]')) return;
        const box = e.target.closest('[data-rule]'); const r = RULES.find(x => String(x.id) === box.dataset.rule);
        post('social/commentRuleSave/' + r.id, ruleData(r, { is_active: e.target.checked ? 1 : '' })).then(d => { if (!d.ok) alert(d.error || 'Erro.'); loadRules(); });
    });
})();
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
