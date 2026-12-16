/*
 * Tela de revisão de um post (marketing/review/{id}): edição com pré-visualização
 * ao vivo e decisão do administrador. As regras valem no servidor; aqui só se
 * mostra o que cada pessoa pode fazer.
 */
(function () {
    'use strict';
    const CFG = window.REVIEW_CFG;
    if (!CFG) return;
    const P = window.MktPreview, esc = P.esc;
    const $ = (id) => document.getElementById(id);
    const it = CFG.item;

    const LOCKED = ['aprovado', 'agendado', 'publicado', 'arquivado'];
    const canEdit = CFG.canManage && !LOCKED.includes(it.status);
    let atts = CFG.attachments;
    let slide = 0;
    let dirty = false;
    let busy = false;

    // ------------------------------------------------------------ dados da tela

    const account = () => CFG.accounts.find((a) => a.id === +$('rev-account').value) || null;
    const previewAccount = () => account() || { platform: CFG.fallbackPlatform, name: it.social_network || 'Conta não definida', username: '', avatar: '' };

    function kindOf(a) {
        const t = a.file_type || '', n = a.file_name || '';
        if (t.startsWith('image/') || /\.(jpe?g|png|gif|webp|bmp)$/i.test(n)) return 'image';
        if (t.startsWith('video/') || /\.(mp4|mov|m4v|webm|avi|mpe?g)$/i.test(n)) return 'video';
        return 'document';
    }

    /** Formatos da rede da conta: [{post_type, label, aspects, ...}]. */
    function formats() {
        const f = (CFG.formats[previewAccount().platform] || {}).formats || {};
        return Object.values(f);
    }

    function currentFormat() {
        const t = $('rev-type').value;
        return formats().find((f) => f.post_type === t) || null;
    }

    function renderTypes() {
        const sel = $('rev-type'), keep = sel.value || it.post_type;
        const seen = new Set();
        const opts = formats().filter((f) => !seen.has(f.post_type) && seen.add(f.post_type)).map((f) => [f.post_type, f.label]);
        if (!seen.has(keep)) opts.push([keep, CFG.typeLabels[keep] || keep]);
        sel.innerHTML = opts.map(([v, l]) => `<option value="${v}">${esc(l)}</option>`).join('');
        sel.value = keep;
    }

    /** Só a mídia que o formato publica, na ordem dos anexos (igual ao envio). */
    function media() {
        const t = $('rev-type').value;
        const want = { image: ['image'], carousel: ['image', 'video'], story: ['image', 'video'], document: ['document'] }[t] || ['video'];
        const list = atts.filter((a) => want.includes(a.kind));
        return t === 'carousel' ? list : list.slice(0, 1);
    }

    // ------------------------------------------------------------ pré-visualização

    function mediaHtml(a, fill) {
        const fit = fill ? (a.w && a.h && !nearRatio(a, 9 / 16) && $('rev-stage').dataset.phone === '1' ? 'contain' : 'cover') : 'contain';
        const src = esc(CFG.base + a.file_path);
        if (a.kind === 'image') return `<img src="${src}" alt="" data-att="${a.id}" style="object-fit:${fit}">`;
        if (a.kind === 'video') return `<video src="${src}" data-att="${a.id}" muted loop autoplay playsinline controls style="object-fit:${fit}"></video>`;
        return P.docHtml($('rev-title').value, a.file_name);
    }

    const nearRatio = (a, r) => Math.abs(a.w / a.h - r) / r <= 0.03;

    function renderPreview() {
        const list = media(), acc = previewAccount(), type = $('rev-type').value;
        if (slide >= list.length) slide = 0;
        const meta = CFG.formats[acc.platform] || {};
        const stage = $('rev-stage');
        stage.dataset.phone = ['story', 'reel', 'short'].includes(type) || acc.platform === 'tiktok' ? '1' : '0';
        stage.innerHTML = P.mock({
            acc, postType: type, media: list, slide, mediaHtml, fixed: false,
            caption: $('rev-copy').value, fold: meta.caption_fold || 150, title: $('rev-title').value,
            ratio: (a) => (a && a.w && a.h ? `aspect-ratio:${a.w}/${a.h};` : (a && a.kind === 'document' ? '' : 'aspect-ratio:1/1;')),
        });
        $('rev-net').innerHTML = `<i class="bi ${P.netIcon(acc.platform)} cmp-net cmp-net-${esc(acc.platform)}"></i> ${esc(P.netLabel(acc.platform))} · ${esc((currentFormat() || {}).label || CFG.typeLabels[type] || type)}`;
        measure(stage);
        renderMessages(list, meta);
    }

    /** O tamanho real só é conhecido quando a mídia carrega: aí ajusta o quadro. */
    function measure(stage) {
        stage.querySelectorAll('[data-att]').forEach((el) => {
            const a = atts.find((x) => x.id === +el.dataset.att);
            if (!a || a.w) return;
            const got = () => {
                a.w = el.naturalWidth || el.videoWidth; a.h = el.naturalHeight || el.videoHeight;
                if (a.w && a.h) renderPreview();
            };
            if (el.tagName === 'IMG' && el.complete && el.naturalWidth) got();
            else el.addEventListener(el.tagName === 'IMG' ? 'load' : 'loadedmetadata', got, { once: true });
        });
    }

    function renderMessages(list, meta) {
        const f = currentFormat(), out = [];
        const cap = $('rev-copy').value.length;
        if (!account()) out.push(['warn', 'Sem conta escolhida: o post não é publicado automaticamente.']);
        if (f && list.length < f.min_count) out.push(['err', f.min_count === 1 ? `${f.label} precisa de uma mídia.` : `${f.label} precisa de pelo menos ${f.min_count} mídias.`]);
        if (meta.caption_limit && cap > meta.caption_limit) out.push(['err', `Legenda com ${cap} caracteres; a rede aceita ${meta.caption_limit}.`]);
        if (f && f.shows_caption === false && cap) out.push(['warn', `${f.label} não mostra legenda.`]);
        const a = list[slide];
        if (f && (f.aspects || []).length && a && a.w && !f.aspects.some((x) => nearRatio(a, x.w / x.h))) {
            out.push(['warn', `A mídia tem ${a.w}×${a.h}; o formato pede ${f.aspects.map((x) => `${x.w}×${x.h}`).join(' ou ')}.`]);
        }
        $('rev-msgs').innerHTML = out.map(([c, t]) => `<div class="${c}"><i class="bi ${c === 'err' ? 'bi-x-circle' : 'bi-exclamation-triangle'}"></i> ${esc(t)}</div>`).join('');
        $('rev-count').textContent = meta.caption_limit ? `${cap}/${meta.caption_limit}` : `${cap}`;
        $('rev-count').className = 'small ' + (meta.caption_limit && cap > meta.caption_limit ? 'text-danger fw-semibold' : 'text-muted');
    }

    function renderAttachments() {
        $('rev-atts').innerHTML = atts.length ? atts.map((a) => {
            const src = esc(CFG.base + a.file_path);
            const body = a.kind === 'image' ? `<img src="${src}" alt="">` : `<i class="bi ${a.kind === 'video' ? 'bi-camera-video' : 'bi-file-earmark-text'} fs-4"></i>`;
            return `<div class="cmp-thumb"><a class="box" href="${src}" target="_blank" rel="noopener">${body}</a>
                ${canEdit ? `<div class="acts"><button type="button" data-del="${a.id}" title="Remover"><i class="bi bi-x-lg"></i></button></div>` : ''}
                <div class="meta">${esc(a.file_name)}</div></div>`;
        }).join('') : '<span class="text-muted small">Nenhum anexo.</span>';
    }

    // ------------------------------------------------------------ servidor

    async function post(url, fd) {
        let r;
        try { r = await fetch(CFG.base + url, { method: 'POST', body: fd || new FormData(), headers: { 'X-Requested-With': 'XMLHttpRequest' } }); }
        catch (e) { throw new Error('Sem conexão com o servidor.'); }
        let d;
        try { d = await r.json(); } catch (e) { throw new Error('Resposta inválida do servidor (HTTP ' + r.status + ').'); }
        if (!r.ok || d.error) throw new Error(d.error || 'Erro HTTP ' + r.status);
        return d;
    }

    const form = (o) => { const fd = new FormData(); Object.keys(o).forEach((k) => fd.append(k, o[k])); return fd; };

    function msg(text, cls) {
        $('rev-msg').className = 'small ' + (cls || 'text-muted');
        $('rev-msg').textContent = text;
    }

    /** Executa uma ação com os botões travados e mostra o erro no rodapé. */
    async function run(label, fn) {
        if (busy) return;
        busy = true;
        document.querySelectorAll('#rev-actions button').forEach((b) => { b.disabled = true; });
        msg(label);
        try { await fn(); }
        catch (e) { msg(e.message, 'text-danger'); }
        finally {
            busy = false;
            document.querySelectorAll('#rev-actions button').forEach((b) => { b.disabled = false; });
        }
    }

    async function saveContent() {
        if (!canEdit || !dirty) return;
        if (!$('rev-title').value.trim()) throw new Error('Informe o título.');
        await post('marketing/update/' + it.id, form({
            title: $('rev-title').value.trim(),
            scheduled_at: $('rev-when').value ? $('rev-when').value.replace('T', ' ') : '',
            zernio_account_id: $('rev-account').value,
            post_type: $('rev-type').value,
            copy: $('rev-copy').value,
        }));
        dirty = false;
    }

    const leave = (url) => { dirty = false; location.href = url; };
    const reload = () => leave(location.href);
    /** Depois da decisão: próximo da fila, quando veio dela; senão volta para a aba de origem. */
    const goOn = () => leave(CFG.nextUrl || CFG.backUrl);

    const ACTIONS = {
        save: () => run('Salvando…', async () => { await saveContent(); reload(); }),
        submit: () => run('Enviando…', async () => {
            await saveContent();
            const d = await post('marketing/submit/' + it.id);
            if (d.publish_error) alert('Aprovado automaticamente, mas a publicação falhou: ' + d.publish_error);
            reload();
        }),
        approve: () => run('Aprovando…', async () => { await saveContent(); await post('marketing/approve/' + it.id); goOn(); }),
        changes: () => askNotes('requestChanges', 'Solicitar ajustes', 'Descreva os ajustes necessários', true),
        reject: () => askNotes('reject', 'Rejeitar post', 'Motivo da rejeição (opcional)', false),
        back: () => confirm('Devolver este post para a fila de aprovações? Se estiver programado, o agendamento é cancelado.')
            && run('Devolvendo…', async () => { await post('marketing/returnToApproval/' + it.id); reload(); }),
        retry: () => run('Enviando à rede…', async () => { await post('marketing/retryPublish/' + it.id); reload(); }),
        notify: () => run('Avisando…', async () => { await post('marketing/notifyResponsible/' + it.id); msg('Responsável avisado.', 'text-success'); }),
        remove: () => confirm('Excluir este post? Os anexos também são apagados.')
            && run('Excluindo…', async () => { await post('marketing/delete/' + it.id); leave(CFG.backUrl); }),
    };

    let notes = null;
    function askNotes(endpoint, title, label, required) {
        notes = { endpoint, required };
        $('rev-notes-title').textContent = title;
        $('rev-notes-label').textContent = label;
        $('rev-notes').value = '';
        $('rev-notes').classList.remove('is-invalid');
        $('rev-notes-ok').className = 'btn btn-sm ' + (required ? 'btn-warning' : 'btn-danger');
        $('rev-notes-ok').textContent = required ? 'Enviar solicitação' : 'Rejeitar';
        bootstrap.Modal.getOrCreateInstance($('rev-notes-modal')).show();
    }

    // ------------------------------------------------------------ eventos

    $('rev-actions').addEventListener('click', (e) => {
        const b = e.target.closest('[data-act]');
        if (b && ACTIONS[b.dataset.act]) ACTIONS[b.dataset.act]();
    });
    if ($('rev-notes-ok')) $('rev-notes-ok').addEventListener('click', () => {
        const text = $('rev-notes').value.trim();
        if (notes.required && !text) { $('rev-notes').classList.add('is-invalid'); $('rev-notes').focus(); return; }
        bootstrap.Modal.getOrCreateInstance($('rev-notes-modal')).hide();
        run('Enviando…', async () => { await post(`marketing/${notes.endpoint}/${it.id}`, form({ review_notes: text })); goOn(); });
    });
    $('rev-stage').addEventListener('click', (e) => {
        const b = e.target.closest('[data-slide]');
        if (!b) return;
        const n = media().length;
        slide = (slide + +b.dataset.slide + n) % n;
        renderPreview();
    });
    ['rev-title', 'rev-when', 'rev-copy', 'rev-type', 'rev-account'].forEach((id) => {
        $(id).disabled = !canEdit;
        $(id).addEventListener('input', () => {
            dirty = true;
            if (id === 'rev-account') renderTypes();
            if (id !== 'rev-when') renderPreview();
        });
    });
    if ($('rev-file')) $('rev-file').addEventListener('change', (e) => {
        const files = Array.from(e.target.files);
        run('Enviando anexo…', async () => {
            for (const f of files) {
                const d = await post('marketing/upload/' + it.id, form({ file: f }));
                const a = d.attachment;
                atts.push({ id: +a.id, file_name: a.file_name, file_path: a.file_path, file_type: a.file_type, kind: kindOf(a) });
            }
            msg('Anexo enviado.', 'text-success');
        }).then(() => { e.target.value = ''; renderAttachments(); renderPreview(); });
    });
    $('rev-atts').addEventListener('click', (e) => {
        const b = e.target.closest('[data-del]');
        if (!b || !confirm('Remover este anexo?')) return;
        run('Removendo…', async () => {
            await post('marketing/deleteAttachment/' + b.dataset.del);
            atts = atts.filter((a) => a.id !== +b.dataset.del);
            renderAttachments(); renderPreview(); msg('');
        });
    });
    window.addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });

    atts.forEach((a) => { a.kind = kindOf(a); });
    renderTypes();
    renderAttachments();
    renderPreview();
})();
