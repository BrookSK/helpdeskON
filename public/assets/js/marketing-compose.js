/*
 * Tela "Nova publicação" do Marketing (marketing/compose).
 *
 * Cada conta+formato marcado é um "destino". A mídia sobe uma vez na tela e, por
 * destino, a imagem é recortada no navegador para o tamanho do formato (canvas) e
 * o vídeo é conferido (e ajustado no servidor com FFmpeg, se houver). Ao salvar,
 * cada destino vira um item de Marketing pelas rotas que já existem:
 * create → upload (→ reframeVideo) → submit.
 *
 * As regras de formato vêm do servidor (SocialFormatRules) em COMPOSE_CFG.formats.
 */
(function () {
    'use strict';
    const CFG = window.COMPOSE_CFG;
    if (!CFG || !CFG.accounts || !CFG.accounts.length) return;

    const NET = {
        instagram: ['Instagram', 'bi-instagram'], facebook: ['Facebook', 'bi-facebook'], linkedin: ['LinkedIn', 'bi-linkedin'],
        youtube: ['YouTube', 'bi-youtube'], tiktok: ['TikTok', 'bi-tiktok'], twitter: ['X', 'bi-twitter-x'], x: ['X', 'bi-twitter-x'],
        threads: ['Threads', 'bi-threads'], pinterest: ['Pinterest', 'bi-pinterest'], bluesky: ['Bluesky', 'bi-cloud'],
    };
    const netLabel = (p) => (NET[p] || [p.charAt(0).toUpperCase() + p.slice(1)])[0];
    const netIcon = (p) => (NET[p] || [null, 'bi-globe'])[1];
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const S = {
        selected: {},  // accountId -> Set(formatKey)
        media: [],     // {id, file, kind, name, size, url, w, h, duration, img}
        opts: {},      // targetKey -> {aspect, crops: {mediaId: {zoom,fx,fy,fit}}, video: fill|fit|asis, slide}
        active: null,
        ytTouched: false,
        seq: 0,
    };

    // ------------------------------------------------------------ regras

    const formatsOf = (platform) => (CFG.formats[platform] || {}).formats || {};
    const account = (id) => CFG.accounts.find((a) => a.id === id);

    function targets() {
        const out = [];
        CFG.accounts.forEach((acc) => {
            const set = S.selected[acc.id];
            if (!set) return;
            const fmts = formatsOf(acc.platform);
            Object.keys(fmts).forEach((k) => { if (set.has(k)) out.push({ key: acc.id + ':' + k, acc, fmtKey: k, fmt: fmts[k] }); });
        });
        return out;
    }

    function opt(t) {
        if (!S.opts[t.key]) S.opts[t.key] = { aspect: 0, crops: {}, video: 'fill', slide: 0 };
        return S.opts[t.key];
    }

    function aspectOf(t) {
        const a = t.fmt.aspects || [];
        return a.length ? a[Math.min(opt(t).aspect, a.length - 1)] : null;
    }

    function accepts(media, kind) {
        if (media === 'image') return kind === 'image';
        if (media === 'video') return kind === 'video';
        if (media === 'image_or_video') return kind === 'image' || kind === 'video';
        if (media === 'document') return kind === 'document';
        return false;
    }

    /** Mídia que o formato usa (documento só no formato documento; imagem/vídeo nos demais). */
    function mediaFor(t) {
        const wantsDoc = t.fmt.media === 'document';
        return S.media.filter((m) => (m.kind === 'document') === wantsDoc);
    }

    function aspectMatches(w, h, a) {
        if (!w || !h || !a) return true;
        const t = a.w / a.h;
        return Math.abs(w / h - t) / t <= 0.03;
    }

    function fmtDur(s) { return s < 120 ? Math.round(s) + ' s' : (s < 3600 ? Math.floor(s / 60) + ' min' : Math.floor(s / 3600) + ' h'); }

    /** Mesmas regras de SocialFormatRules::validate, mais legenda e vídeo a ajustar. */
    function validate(t) {
        const f = t.fmt, errors = [], warnings = [], reframe = [];
        const list = mediaFor(t);
        const n = list.length;
        if (n < f.min_count) errors.push(f.min_count === 1 ? `${f.label} precisa de uma mídia.` : `${f.label} precisa de pelo menos ${f.min_count} mídias.`);
        if (n > f.max_count) errors.push(f.max_count === 1 ? `${f.label} aceita só uma mídia${f.post_type === 'image' ? ' (para várias, use o formato com várias imagens/carrossel)' : ''}.` : `${f.label} aceita no máximo ${f.max_count} mídias.`);
        const a = aspectOf(t);
        list.forEach((m, i) => {
            const pos = n > 1 ? ` (mídia ${i + 1})` : '';
            if (!accepts(f.media, m.kind)) { errors.push(`${f.label} não aceita ${({ image: 'imagem', video: 'vídeo', document: 'documento' })[m.kind] || 'esse arquivo'}${pos}.`); return; }
            if (m.kind === 'document' && f.image_mb && m.size > f.image_mb * 1048576) errors.push(`Documento acima de ${f.image_mb} MB.`);
            if (m.kind === 'document' && m.size > 20 * 1048576) errors.push('O sistema aceita documento de até 20 MB.');
            if (m.kind === 'video' && f.video) {
                if (m.duration != null && m.duration < f.video.min) errors.push(`${f.label}: vídeo precisa ter pelo menos ${f.video.min} s${pos}.`);
                if (m.duration != null && m.duration > f.video.max) errors.push(`${f.label}: vídeo pode ter no máximo ${fmtDur(f.video.max)}${pos}.`);
                if (m.size > f.video.mb * 1048576) errors.push(`${f.label}: vídeo pode ter no máximo ${f.video.mb} MB${pos}.`);
                if (m.size > 200 * 1048576) errors.push(`O sistema aceita vídeo de até 200 MB${pos}.`);
                if (a && !aspectMatches(m.w, m.h, a)) reframe.push(m);
            }
            if (m.kind === 'image' && a && !aspectMatches(m.w, m.h, a)) warnings.push(`Imagem${pos} ajustada para ${a.label} (${a.w}×${a.h}). Use "Ajustar" para escolher o enquadramento.`);
        });
        if (reframe.length) {
            const mode = opt(t).video;
            if (!CFG.canReframe) warnings.push(`O vídeo não está em ${a.label} e o servidor não tem FFmpeg para ajustar: vai como está e a rede pode cortar.`);
            else if (mode === 'asis') warnings.push(`O vídeo não está em ${a.label}: vai como está e a rede pode cortar.`);
            else warnings.push(`O vídeo será ajustado para ${a.label} (${a.w}×${a.h}), ${mode === 'fit' ? 'com bordas' : 'cortando o excesso'}.`);
        }
        const cap = $('cmp-copy').value;
        const lim = (CFG.formats[t.acc.platform] || {}).caption_limit;
        if (!f.shows_caption && cap.trim()) warnings.push(`${f.label} não mostra legenda.`);
        else if (lim && cap.length > lim) errors.push(`Legenda com ${cap.length} caracteres: ${netLabel(t.acc.platform)} aceita até ${lim}.`);
        return { errors, warnings, reframe };
    }

    // ------------------------------------------------------------ contas e formatos

    function renderAccounts() {
        $('cmp-accounts').innerHTML = CFG.accounts.map((acc) => {
            const on = !!S.selected[acc.id];
            const fmts = formatsOf(acc.platform);
            const pills = on ? `<div class="cmp-fmt">${Object.keys(fmts).map((k) => `
                <label><input type="checkbox" data-acc="${acc.id}" data-fmt="${k}" ${S.selected[acc.id].has(k) ? 'checked' : ''}><span>${esc(fmts[k].label)}</span></label>`).join('')}</div>` : '';
            return `<div class="col-sm-6"><div class="cmp-acc ${on ? 'on' : ''}" data-acc-card="${acc.id}">
                <div class="d-flex align-items-center gap-2">
                    ${avatar(acc)}
                    <div class="flex-grow-1 small lh-sm">
                        <div class="fw-semibold"><i class="bi ${netIcon(acc.platform)} cmp-net cmp-net-${acc.platform}"></i> ${esc(acc.name)}</div>
                        <div class="text-muted">${acc.username ? '@' + esc(acc.username) + ' · ' : ''}${acc.requires_approval ? 'passa por aprovação' : 'publica sem aprovação'}</div>
                    </div>
                    <input class="form-check-input" type="checkbox" ${on ? 'checked' : ''} tabindex="-1">
                </div>${pills}</div></div>`;
        }).join('');
    }

    function avatar(acc, size) {
        const st = size ? ` style="width:${size}px;height:${size}px"` : '';
        // A inicial fica por baixo; a foto da rede (URL assinada, que expira) cobre
        // a inicial quando carrega e some se der erro, sem ícone de imagem quebrada.
        const initial = esc((acc.name || '?').replace(/[^\p{L}\p{N}]/gu, '').charAt(0).toUpperCase() || '?');
        const img = acc.avatar ? `<img src="${esc(acc.avatar)}" alt="" referrerpolicy="no-referrer" loading="lazy" onerror="this.remove()">` : '';
        return `<span class="cmp-avatar"${st}>${initial}${img}</span>`;
    }

    $('cmp-accounts').addEventListener('click', (e) => {
        const pill = e.target.closest('input[data-fmt]');
        if (pill) {
            const id = +pill.dataset.acc;
            pill.checked ? S.selected[id].add(pill.dataset.fmt) : S.selected[id].delete(pill.dataset.fmt);
            if (!S.selected[id].size) delete S.selected[id];
            if (pill.checked) S.active = id + ':' + pill.dataset.fmt;
            refresh();
            return;
        }
        if (e.target.closest('.cmp-fmt')) return;
        const card = e.target.closest('[data-acc-card]');
        if (!card) return;
        const id = +card.dataset.accCard;
        if (S.selected[id]) delete S.selected[id];
        else {
            const acc = account(id);
            const first = suggestFormat(acc);
            S.selected[id] = new Set([first]);
            S.active = id + ':' + first;
        }
        refresh();
    });

    /** Formato inicial: o que combina com a mídia já enviada; senão o padrão da rede. */
    function suggestFormat(acc) {
        const fmts = formatsOf(acc.platform);
        const keys = Object.keys(fmts);
        const vis = S.media.filter((m) => m.kind !== 'document');
        if (S.media.some((m) => m.kind === 'document')) { const d = keys.find((k) => fmts[k].media === 'document'); if (d) return d; }
        if (vis.length > 1) { const c = keys.find((k) => fmts[k].max_count > 1); if (c) return c; }
        if (vis.length === 1 && vis[0].kind === 'video') {
            const vertical = vis[0].h > vis[0].w;
            const byShape = keys.find((k) => fmts[k].media === 'video' && (fmts[k].aspects[0] ? (fmts[k].aspects[0].h > fmts[k].aspects[0].w) === vertical : true));
            if (byShape) return byShape;
        }
        return keys[0];
    }

    // ------------------------------------------------------------ mídia

    const drop = $('cmp-drop');
    drop.addEventListener('click', () => $('cmp-file').click());
    drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('over'); });
    drop.addEventListener('dragleave', () => drop.classList.remove('over'));
    drop.addEventListener('drop', (e) => { e.preventDefault(); drop.classList.remove('over'); addFiles(e.dataTransfer.files); });
    $('cmp-file').addEventListener('change', (e) => { addFiles(e.target.files); e.target.value = ''; });

    function kindOf(file) {
        const n = file.name.toLowerCase(), t = file.type || '';
        if (t.startsWith('image/') || /\.(jpe?g|png|gif|webp|bmp)$/.test(n)) return 'image';
        if (t.startsWith('video/') || /\.(mp4|mov|m4v|webm|avi|mpe?g)$/.test(n)) return 'video';
        if (/\.(pdf|pptx?|docx?)$/.test(n)) return 'document';
        return null;
    }

    async function addFiles(files) {
        const skipped = [];
        for (const file of Array.from(files || [])) {
            const kind = kindOf(file);
            if (!kind) { skipped.push(file.name); continue; }
            const m = { id: ++S.seq, file, kind, name: file.name, size: file.size, url: URL.createObjectURL(file), w: 0, h: 0, duration: null, img: null };
            try {
                if (kind === 'image') {
                    m.img = await loadImage(m.url);
                    m.w = m.img.naturalWidth; m.h = m.img.naturalHeight;
                } else if (kind === 'video') {
                    const meta = await loadVideoMeta(m.url);
                    Object.assign(m, meta);
                }
            } catch (err) { skipped.push(file.name + ' (não foi possível ler)'); URL.revokeObjectURL(m.url); continue; }
            S.media.push(m);
        }
        if (skipped.length) alert('Arquivos ignorados:\n' + skipped.join('\n') + '\n\nUse imagem, vídeo, PDF, PPT ou DOC.');
        refresh();
    }

    function loadImage(url) {
        return new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = url; });
    }

    function loadVideoMeta(url) {
        return new Promise((res, rej) => {
            const v = document.createElement('video');
            v.preload = 'metadata'; v.muted = true;
            v.onloadedmetadata = () => res({ w: v.videoWidth, h: v.videoHeight, duration: isFinite(v.duration) ? v.duration : null });
            v.onerror = rej;
            v.src = url;
        });
    }

    function renderMedia() {
        const box = $('cmp-media');
        box.innerHTML = S.media.map((m, i) => {
            const inner = m.kind === 'image' ? `<img src="${m.url}" alt="">`
                : m.kind === 'video' ? `<video src="${m.url}" muted preload="metadata"></video>`
                : `<i class="bi bi-file-earmark-pdf fs-2"></i>`;
            const dims = m.kind === 'document' ? '' : `${m.w}×${m.h}${m.duration != null ? ' · ' + fmtDur(m.duration) : ''} · `;
            return `<div class="cmp-thumb"><div class="box">${inner}</div><span class="idx">${i + 1}</span>
                <div class="acts">
                    ${i > 0 ? `<button title="Mover para a esquerda" data-mv="${i}" data-d="-1"><i class="bi bi-chevron-left"></i></button>` : ''}
                    ${i < S.media.length - 1 ? `<button title="Mover para a direita" data-mv="${i}" data-d="1"><i class="bi bi-chevron-right"></i></button>` : ''}
                    <button title="Remover" data-rm="${m.id}"><i class="bi bi-x"></i></button>
                </div>
                <div class="meta">${dims}${(m.size / 1048576).toFixed(1)} MB<br>${esc(m.name)}</div></div>`;
        }).join('');
    }

    $('cmp-media').addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.rm) {
            const i = S.media.findIndex((m) => m.id === +b.dataset.rm);
            if (i >= 0) { URL.revokeObjectURL(S.media[i].url); S.media.splice(i, 1); }
            Object.values(S.opts).forEach((o) => delete o.crops[+b.dataset.rm]);
        } else if (b.dataset.mv) {
            const i = +b.dataset.mv, j = i + +b.dataset.d;
            [S.media[i], S.media[j]] = [S.media[j], S.media[i]];
        }
        refresh();
    });

    // ------------------------------------------------------------ recorte de imagem

    function cropState(t, m) {
        const o = opt(t);
        if (!o.crops[m.id]) o.crops[m.id] = { zoom: 1, fx: 0.5, fy: 0.5, fit: false };
        return o.crops[m.id];
    }

    /** Desenha a imagem no quadro W×H: preencher (corta) ou encaixar (fundo desfocado). */
    function draw(ctx, img, W, H, st) {
        const iw = img.naturalWidth, ih = img.naturalHeight;
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, W, H);
        if (st.fit) {
            const c = Math.max(W / iw, H / ih);
            ctx.save();
            ctx.filter = `blur(${Math.round(Math.max(W, H) / 40)}px) brightness(0.9)`;
            ctx.drawImage(img, (W - iw * c) / 2, (H - ih * c) / 2, iw * c, ih * c);
            ctx.restore();
            ctx.filter = 'none';
        }
        const s = (st.fit ? Math.min(W / iw, H / ih) : Math.max(W / iw, H / ih)) * st.zoom;
        const dw = iw * s, dh = ih * s;
        ctx.drawImage(img, (W - dw) * st.fx, (H - dh) * st.fy, dw, dh);
    }

    /** Imagem do destino no tamanho final (ou reduzida, para a prévia). */
    function renderImage(t, m, maxW) {
        const a = aspectOf(t);
        let W = a ? a.w : m.w, H = a ? a.h : m.h;
        if (maxW && W > maxW) { H = Math.round(H * maxW / W); W = maxW; }
        const cv = document.createElement('canvas');
        cv.width = W; cv.height = H;
        draw(cv.getContext('2d'), m.img, W, H, a ? cropState(t, m) : { zoom: 1, fx: 0.5, fy: 0.5, fit: false });
        return cv;
    }

    const crop = { t: null, m: null, drag: null };
    const cropModalEl = document.getElementById('cropModal');
    // O Bootstrap carrega no rodapé, depois deste script: cria o modal só quando abrir.
    const cropModal = { show: () => bootstrap.Modal.getOrCreateInstance(cropModalEl).show() };

    function openCrop(t, m) {
        crop.t = t; crop.m = m;
        const a = aspectOf(t), st = cropState(t, m);
        $('crop-sub').textContent = `${netLabel(t.acc.platform)} · ${t.fmt.label} · ${a.w}×${a.h}`;
        const maxW = Math.min(640, window.innerWidth - 80), maxH = window.innerHeight * 0.55;
        let dw = maxW, dh = dw * a.h / a.w;
        if (dh > maxH) { dh = maxH; dw = dh * a.w / a.h; }
        const stage = $('crop-stage');
        stage.style.width = dw + 'px'; stage.style.height = dh + 'px';
        const cv = $('crop-canvas');
        const dpr = window.devicePixelRatio || 1;
        cv.width = Math.round(dw * dpr); cv.height = Math.round(dh * dpr);
        $('crop-zoom').value = st.zoom;
        (st.fit ? $('crop-fit') : $('crop-fill')).checked = true;
        drawCrop();
        cropModal.show();
    }

    function drawCrop() {
        if (!crop.t) return;
        const cv = $('crop-canvas');
        draw(cv.getContext('2d'), crop.m.img, cv.width, cv.height, cropState(crop.t, crop.m));
    }

    if (cropModalEl) {
        const stage = $('crop-stage');
        stage.addEventListener('pointerdown', (e) => { crop.drag = { x: e.clientX, y: e.clientY }; stage.setPointerCapture(e.pointerId); stage.style.cursor = 'grabbing'; });
        stage.addEventListener('pointerup', () => { crop.drag = null; stage.style.cursor = ''; });
        stage.addEventListener('pointermove', (e) => {
            if (!crop.drag || !crop.t) return;
            const st = cropState(crop.t, crop.m), img = crop.m.img;
            const W = stage.clientWidth, H = stage.clientHeight;
            const s = (st.fit ? Math.min(W / img.naturalWidth, H / img.naturalHeight) : Math.max(W / img.naturalWidth, H / img.naturalHeight)) * st.zoom;
            const freeX = W - img.naturalWidth * s, freeY = H - img.naturalHeight * s;
            const dx = e.clientX - crop.drag.x, dy = e.clientY - crop.drag.y;
            crop.drag = { x: e.clientX, y: e.clientY };
            if (Math.abs(freeX) > 1) st.fx = Math.min(1, Math.max(0, st.fx + dx / freeX));
            if (Math.abs(freeY) > 1) st.fy = Math.min(1, Math.max(0, st.fy + dy / freeY));
            drawCrop();
        });
        $('crop-zoom').addEventListener('input', (e) => { cropState(crop.t, crop.m).zoom = +e.target.value; drawCrop(); });
        document.querySelectorAll('input[name="crop-mode"]').forEach((r) => r.addEventListener('change', () => { cropState(crop.t, crop.m).fit = $('crop-fit').checked; drawCrop(); }));
        $('crop-reset').addEventListener('click', () => { Object.assign(cropState(crop.t, crop.m), { zoom: 1, fx: 0.5, fy: 0.5 }); $('crop-zoom').value = 1; drawCrop(); });
        cropModalEl.addEventListener('hidden.bs.modal', () => { crop.t = null; renderPreview(); });
    }

    // ------------------------------------------------------------ pré-visualização

    function renderTabs(list) {
        $('cmp-tabs').innerHTML = list.map((t) => {
            const v = validate(t);
            const color = v.errors.length ? '#d32f2f' : (v.warnings.length ? '#f9a825' : '#2e7d32');
            return `<button class="${t.key === S.active ? 'on' : ''}" data-tab="${t.key}"><i class="bi ${netIcon(t.acc.platform)}"></i> ${esc(t.acc.name)} · ${esc(t.fmt.label)}<span class="dot" style="background:${color}"></span></button>`;
        }).join('');
    }

    $('cmp-tabs').addEventListener('click', (e) => {
        const b = e.target.closest('[data-tab]');
        if (b) { S.active = b.dataset.tab; renderPreview(); }
    });

    function captionHtml(text, fold, prefixName) {
        const full = text.trim();
        if (!full) return '';
        const cut = full.length > fold;
        const shown = cut ? full.slice(0, fold).replace(/\s+\S*$/, '') : full;
        return (prefixName ? `<b>${esc(prefixName)}</b> ` : '') + esc(shown) + (cut ? `<span class="mk-more">… mais</span>` : '');
    }

    /** HTML da mídia do destino (imagem já recortada, vídeo com o enquadramento previsto). */
    function mediaHtml(t, m, cssAspect) {
        if (!m) return `<div class="empty">Sem mídia para este formato</div>`;
        if (m.kind === 'image') return `<img src="${renderImage(t, m, 720).toDataURL('image/jpeg', 0.85)}" alt="">`;
        if (m.kind === 'video') {
            const a = aspectOf(t), mode = opt(t).video;
            const fill = !a || aspectMatches(m.w, m.h, a) || (CFG.canReframe && mode === 'fill');
            return `<video src="${m.url}" muted loop autoplay playsinline style="object-fit:${fill ? 'cover' : 'contain'};${cssAspect ? '' : 'height:auto;'}"></video>`;
        }
        return `<div class="mk-doc"><i class="bi bi-file-earmark-richtext fs-1"></i><div class="small fw-semibold px-3 text-center">${esc($('cmp-title').value || m.name)}</div><div class="small">${esc(m.name)}</div></div>`;
    }

    function ratioCss(t, m) {
        const a = aspectOf(t);
        if (a) return `aspect-ratio:${a.w}/${a.h};`;
        if (m && m.w && m.h) return `aspect-ratio:${m.w}/${m.h};`;
        return 'aspect-ratio:1/1;';
    }

    function slideNav(list, o) {
        if (list.length < 2) return '';
        return `<button class="mk-nav" style="left:6px" data-slide="-1">‹</button><button class="mk-nav" style="right:6px" data-slide="1">›</button>
            <div class="mk-dots">${list.map((_, i) => `<span class="${i === o.slide ? 'on' : ''}"></span>`).join('')}</div>`;
    }

    function mock(t) {
        const p = t.acc.platform, f = t.fmt, o = opt(t);
        const list = mediaFor(t);
        if (o.slide >= list.length) o.slide = 0;
        const m = list[o.slide];
        const cap = $('cmp-copy').value;
        const fold = (CFG.formats[p] || {}).caption_fold || 150;
        const handle = t.acc.username || t.acc.name;
        const vertical = ['story', 'reel', 'short'].includes(f.post_type) || (p === 'tiktok');

        if (vertical) {
            const phoneMedia = `<div class="mk-media">${mediaHtml(t, m, true).replace('<img ', '<img style="object-fit:cover;height:100%" ')}</div>`;
            if (f.post_type === 'story') {
                return `<div class="mk mk-phone">${phoneMedia}<div class="top"><div class="bar"><i></i></div><div class="who">${avatar(t.acc, 24)} ${esc(handle)} <span style="opacity:.7;font-weight:400">agora</span></div></div>
                    <div class="reply">Enviar mensagem</div></div>`;
            }
            const icons = p === 'youtube' ? ['bi-hand-thumbs-up', 'bi-hand-thumbs-down', 'bi-chat-left-text', 'bi-share'] : ['bi-heart', 'bi-chat', 'bi-send', 'bi-three-dots'];
            const title = p === 'youtube' ? ($('cmp-yt-title').value || $('cmp-title').value) : cap;
            return `<div class="mk mk-phone">${phoneMedia}<div class="side">${icons.map((i) => `<i class="bi ${i}"></i>`).join('')}</div>
                <div class="bottom"><div class="who mb-1">${avatar(t.acc, 24)} ${esc(p === 'tiktok' ? '@' + handle : handle)}</div><div class="cap">${esc(title)}</div></div></div>`;
        }

        const box = `<div class="mk-media" style="${ratioCss(t, m)}">${mediaHtml(t, m, !!aspectOf(t))}${slideNav(list, o)}</div>`;
        if (p === 'linkedin') {
            return `<div class="mk mk-li"><div class="mk-head">${avatar(t.acc, 40)}<div><div class="n">${esc(t.acc.name)}</div><div class="s">Agora · <i class="bi bi-globe2"></i></div></div></div>
                <div class="mk-cap">${captionHtml(cap, fold).replace('… mais', '…ver mais')}</div>${box}
                <div class="foot"><span><i class="bi bi-hand-thumbs-up"></i> Gostei</span><span><i class="bi bi-chat-text"></i> Comentar</span><span><i class="bi bi-repeat"></i> Compartilhar</span><span><i class="bi bi-send"></i> Enviar</span></div></div>`;
        }
        if (p === 'facebook') {
            return `<div class="mk mk-card"><div class="mk-head">${avatar(t.acc, 36)}<div><div class="n">${esc(t.acc.name)}</div><div class="s">Agora · <i class="bi bi-globe-americas"></i></div></div></div>
                <div class="mk-cap">${captionHtml(cap, fold).replace('… mais', '… Ver mais')}</div>${box}
                <div class="d-flex justify-content-around border-top py-2 small text-muted"><span><i class="bi bi-hand-thumbs-up"></i> Curtir</span><span><i class="bi bi-chat"></i> Comentar</span><span><i class="bi bi-share"></i> Compartilhar</span></div></div>`;
        }
        if (p === 'youtube') {
            return `<div class="mk mk-yt"><div class="mk-media" style="aspect-ratio:16/9;border-radius:10px">${mediaHtml(t, m, true)}</div>
                <div class="t">${esc($('cmp-yt-title').value || $('cmp-title').value || 'Título do vídeo')}</div>
                <div class="d-flex align-items-center gap-2 mt-2 small">${avatar(t.acc, 28)} <span class="fw-semibold">${esc(t.acc.name)}</span></div></div>`;
        }
        // Instagram (feed/carrossel) e demais redes
        return `<div class="mk mk-card"><div class="mk-head">${avatar(t.acc, 30)}<div class="n">${esc(handle)}</div><i class="bi bi-three-dots ms-auto"></i></div>${box}
            <div class="mk-actions"><i class="bi bi-heart"></i><i class="bi bi-chat"></i><i class="bi bi-send"></i><i class="bi bi-bookmark ms-auto"></i></div>
            <div class="mk-cap">${captionHtml(cap, fold, handle)}</div></div>`;
    }

    function renderTargetOpts(t) {
        const parts = [];
        const aspects = t.fmt.aspects || [];
        if (aspects.length > 1) {
            parts.push(`<select class="form-select form-select-sm d-inline-block w-auto" data-aspect>${aspects.map((a, i) => `<option value="${i}" ${opt(t).aspect === i ? 'selected' : ''}>${esc(a.label)} · ${a.w}×${a.h}</option>`).join('')}</select>`);
        } else if (aspects.length === 1) {
            parts.push(`<span class="badge text-bg-light border">${esc(aspects[0].label)} · ${aspects[0].w}×${aspects[0].h}</span>`);
        }
        if (aspects.length) {
            mediaFor(t).forEach((m, i) => {
                if (m.kind === 'image') parts.push(`<button class="btn btn-sm btn-outline-secondary" data-crop="${m.id}"><i class="bi bi-crop"></i> Ajustar imagem${mediaFor(t).length > 1 ? ' ' + (i + 1) : ''}</button>`);
            });
        }
        const v = validate(t);
        if (v.reframe.length && CFG.canReframe) {
            const mode = opt(t).video;
            parts.push(`<select class="form-select form-select-sm d-inline-block w-auto" data-video>
                <option value="fill" ${mode === 'fill' ? 'selected' : ''}>Vídeo: cortar para preencher</option>
                <option value="fit" ${mode === 'fit' ? 'selected' : ''}>Vídeo: encaixar com bordas</option>
                <option value="asis" ${mode === 'asis' ? 'selected' : ''}>Vídeo: enviar como está</option></select>`);
        }
        $('cmp-target-opts').innerHTML = parts.length ? `<div class="d-flex flex-wrap gap-2 align-items-center">${parts.join('')}</div>` : '';
    }

    $('cmp-target-opts').addEventListener('change', (e) => {
        const t = targets().find((x) => x.key === S.active);
        if (!t) return;
        if (e.target.matches('[data-aspect]')) { opt(t).aspect = +e.target.value; opt(t).crops = {}; }
        if (e.target.matches('[data-video]')) opt(t).video = e.target.value;
        renderPreview();
    });
    $('cmp-target-opts').addEventListener('click', (e) => {
        const b = e.target.closest('[data-crop]');
        if (!b) return;
        const t = targets().find((x) => x.key === S.active);
        const m = S.media.find((x) => x.id === +b.dataset.crop);
        if (t && m) openCrop(t, m);
    });
    $('cmp-stage').addEventListener('click', (e) => {
        const b = e.target.closest('[data-slide]');
        if (!b) return;
        const t = targets().find((x) => x.key === S.active);
        if (!t) return;
        const n = mediaFor(t).length, o = opt(t);
        o.slide = (o.slide + +b.dataset.slide + n) % n;
        renderPreview();
    });

    function renderPreview() {
        const list = targets();
        if (!list.find((t) => t.key === S.active)) S.active = list.length ? list[0].key : null;
        renderTabs(list);
        const t = list.find((x) => x.key === S.active);
        if (!t) {
            $('cmp-target-opts').innerHTML = '';
            $('cmp-stage').innerHTML = '<div class="text-muted small align-self-center">Marque uma conta e um formato para ver como fica.</div>';
            $('cmp-msgs').innerHTML = '';
            return;
        }
        renderTargetOpts(t);
        $('cmp-stage').innerHTML = mock(t);
        const v = validate(t);
        $('cmp-msgs').innerHTML = v.errors.map((x) => `<div class="err"><i class="bi bi-x-circle"></i> ${esc(x)}</div>`).join('')
            + v.warnings.map((x) => `<div class="warn"><i class="bi bi-exclamation-triangle"></i> ${esc(x)}</div>`).join('')
            + (!v.errors.length && !v.warnings.length ? '<div class="ok"><i class="bi bi-check-circle"></i> Pronto para este formato.</div>' : '');
    }

    // ------------------------------------------------------------ legenda e resumo

    function renderCounters(list) {
        const cap = $('cmp-copy').value.length;
        const seen = new Set();
        $('cmp-counters').innerHTML = list.filter((t) => !seen.has(t.acc.platform) && seen.add(t.acc.platform)).map((t) => {
            const lim = (CFG.formats[t.acc.platform] || {}).caption_limit;
            if (!lim) return '';
            return `<span class="${cap > lim ? 'text-danger fw-semibold' : 'text-muted'}"><i class="bi ${netIcon(t.acc.platform)}"></i> ${cap}/${lim}</span>`;
        }).join('');
        const hasYt = list.some((t) => t.acc.platform === 'youtube');
        $('cmp-yt-wrap').style.display = hasYt ? '' : 'none';
        if (hasYt && !S.ytTouched) $('cmp-yt-title').value = $('cmp-title').value.slice(0, 100);
    }

    function renderSummary(list) {
        const btn = $('cmp-send');
        if (!list.length) { $('cmp-summary').textContent = 'Marque ao menos uma conta.'; btn.innerHTML = '<i class="bi bi-send"></i> Enviar'; return; }
        const withApproval = list.filter((t) => t.acc.requires_approval).length;
        const bad = list.filter((t) => validate(t).errors.length).length;
        $('cmp-summary').innerHTML = `${list.length} publicação(ões) serão criadas${withApproval && withApproval < list.length ? ` · ${withApproval} passa(m) por aprovação` : ''}`
            + (bad ? ` · <span class="text-danger">${bad} com problema</span>` : '');
        btn.innerHTML = withApproval === list.length ? '<i class="bi bi-send"></i> Enviar para aprovação'
            : (withApproval === 0 ? '<i class="bi bi-calendar-check"></i> Agendar' : '<i class="bi bi-send"></i> Enviar');
    }

    let capTimer = null;
    $('cmp-copy').addEventListener('input', () => { clearTimeout(capTimer); capTimer = setTimeout(refresh, 150); });
    $('cmp-title').addEventListener('input', () => { clearTimeout(capTimer); capTimer = setTimeout(refresh, 200); });
    $('cmp-yt-title').addEventListener('input', () => { S.ytTouched = true; clearTimeout(capTimer); capTimer = setTimeout(renderPreview, 200); });

    function refresh() {
        const list = targets();
        renderAccounts();
        renderMedia();
        renderCounters(list);
        renderSummary(list);
        renderPreview();
    }

    // ------------------------------------------------------------ salvar

    async function post(url, fd) {
        let r;
        try { r = await fetch(CFG.base + url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }); }
        catch (e) { return { error: 'Sem conexão com o servidor.' }; }
        let d;
        try { d = await r.json(); } catch (e) { d = { error: 'Resposta inválida do servidor (HTTP ' + r.status + ').' }; }
        if (!r.ok && !d.error) d.error = 'Erro HTTP ' + r.status;
        return d;
    }

    function canvasBlob(cv) {
        return new Promise((res) => cv.toBlob(res, 'image/jpeg', 0.9));
    }

    /** Título do item: título público (YouTube, documento) vai sem sufixo. */
    function itemTitle(t, many) {
        const base = $('cmp-title').value.trim();
        if (t.acc.platform === 'youtube') return ($('cmp-yt-title').value.trim() || base).slice(0, 100);
        if (t.fmt.post_type === 'document' || !many) return base;
        return `${base} · ${netLabel(t.acc.platform)} ${t.fmt.label}`.slice(0, 255);
    }

    let saving = false;
    async function save(mode) {
        if (saving) return;
        const list = targets();
        const title = $('cmp-title').value.trim();
        if (!title) { alert('Informe o título.'); $('cmp-title').focus(); return; }
        if (!list.length) { alert('Marque ao menos uma conta e um formato.'); return; }
        const when = $('cmp-when').value;
        if (mode === 'send') {
            if (!when) { alert('Informe a data e o horário da publicação.'); $('cmp-when').focus(); return; }
            const bad = list.map((t) => [t, validate(t).errors]).filter((x) => x[1].length);
            if (bad.length) {
                S.active = bad[0][0].key; renderPreview();
                alert('Corrija antes de enviar:\n\n' + bad.map(([t, e]) => `${t.acc.name} · ${t.fmt.label}: ${e.join(' ')}`).join('\n'));
                return;
            }
        }
        saving = true;
        $('cmp-send').disabled = $('cmp-draft').disabled = true;
        const modal = bootstrap.Modal.getOrCreateInstance($('saveModal'));
        $('save-title').textContent = mode === 'send' ? 'Enviando publicações…' : 'Salvando rascunhos…';
        $('save-log').innerHTML = list.map((t) => `<div class="d-flex gap-2 align-items-start mb-2" id="save-${t.key.replace(':', '-')}"><span class="spinner-border spinner-border-sm text-secondary mt-1"></span><div><b>${esc(t.acc.name)} · ${esc(t.fmt.label)}</b><div class="text-muted" data-st>Aguardando…</div></div></div>`).join('');
        $('save-foot').style.display = 'none';
        modal.show();

        let okCount = 0;
        for (const t of list) {
            const row = $('save-' + t.key.replace(':', '-'));
            const st = (txt) => { row.querySelector('[data-st]').textContent = txt; };
            const done = (ok, txt) => { row.querySelector('.spinner-border, .bi')?.replaceWith(Object.assign(document.createElement('i'), { className: 'bi mt-1 ' + (ok ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger') })); st(txt); if (ok) okCount++; };
            try {
                st('Criando item…');
                const fd = new FormData();
                fd.append('title', itemTitle(t, list.length > 1));
                fd.append('scheduled_at', when ? when.replace('T', ' ') : '');
                fd.append('zernio_account_id', t.acc.id);
                fd.append('post_type', t.fmt.post_type);
                fd.append('copy', $('cmp-copy').value);
                fd.append('status', 'rascunho');
                const c = await post('marketing/create', fd);
                if (!c.success) { done(false, c.error || 'Erro ao criar.'); continue; }
                const id = c.item.id;
                const a = aspectOf(t);
                const media = mediaFor(t);
                const reframe = validate(t).reframe.map((m) => m.id);
                let warn = '';
                for (let i = 0; i < media.length; i++) {
                    const m = media[i];
                    st(`Enviando mídia ${i + 1} de ${media.length}…`);
                    const up = new FormData();
                    if (m.kind === 'image' && a) {
                        const blob = await canvasBlob(renderImage(t, m));
                        up.append('file', blob, m.name.replace(/\.[^.]+$/, '') + `_${a.w}x${a.h}.jpg`);
                    } else {
                        up.append('file', m.file, m.name);
                    }
                    const u = await post('marketing/upload/' + id, up);
                    if (!u.success) { warn = u.error || 'Falha no envio da mídia.'; break; }
                    if (m.kind === 'video' && reframe.includes(m.id) && CFG.canReframe && opt(t).video !== 'asis') {
                        st('Ajustando o vídeo (pode levar alguns minutos)…');
                        const rf = new FormData();
                        rf.append('w', a.w); rf.append('h', a.h); rf.append('fit', opt(t).video);
                        rf.append('fx', 0.5); rf.append('fy', 0.5);
                        const r = await post('marketing/reframeVideo/' + u.attachment.id, rf);
                        if (!r.success) warn = 'Vídeo não ajustado: ' + (r.error || 'erro') + ' Vai como está.';
                    }
                }
                if (warn && !warn.startsWith('Vídeo não ajustado')) { done(false, 'Item criado como rascunho, mas: ' + warn); continue; }
                if (mode !== 'send') { done(true, 'Rascunho salvo.' + (warn ? ' ' + warn : '')); continue; }
                st('Enviando…');
                const s = await post('marketing/submit/' + id, new FormData());
                if (!s.success) done(false, 'Salvo como rascunho. Não foi enviado: ' + (s.error || 'erro'));
                else if (s.auto_approved) done(!s.publish_error, s.publish_error ? 'Aprovado, mas a Zernio recusou: ' + s.publish_error : 'Agendado na rede.' + (warn ? ' ' + warn : ''));
                else done(true, 'Enviado para aprovação.' + (warn ? ' ' + warn : ''));
            } catch (e) {
                done(false, 'Erro inesperado: ' + (e && e.message ? e.message : e));
            }
        }
        $('save-title').textContent = `${okCount} de ${list.length} concluída(s)`;
        $('save-foot').style.display = '';
        saving = false;
        $('cmp-send').disabled = $('cmp-draft').disabled = false;
    }

    window.Compose = { save };
    refresh();
})();
