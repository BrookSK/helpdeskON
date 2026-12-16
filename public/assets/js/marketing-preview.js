/*
 * Pré-visualização dos posts no estilo de cada rede. Usada pela criação
 * (marketing/compose) e pela revisão (marketing/review).
 *
 * MktPreview.mock(v) devolve o HTML. v:
 *   acc        {platform, name, username, avatar}
 *   postType   image | carousel | video | story | reel | short | document
 *   caption, fold (quantos caracteres a rede mostra antes do "mais"), title
 *   media      lista de mídias; slide: índice da que aparece
 *   mediaHtml  (mídia, preencher?) => HTML da mídia
 *   ratio      (mídia) => CSS de proporção do quadro; fixed: proporção definida pelo formato
 */
window.MktPreview = (function () {
    'use strict';
    const NET = {
        instagram: ['Instagram', 'bi-instagram'], facebook: ['Facebook', 'bi-facebook'], linkedin: ['LinkedIn', 'bi-linkedin'],
        youtube: ['YouTube', 'bi-youtube'], tiktok: ['TikTok', 'bi-tiktok'], twitter: ['X', 'bi-twitter-x'], x: ['X', 'bi-twitter-x'],
        threads: ['Threads', 'bi-threads'], pinterest: ['Pinterest', 'bi-pinterest'], bluesky: ['Bluesky', 'bi-cloud'],
    };
    const netLabel = (p) => (NET[p] || [p.charAt(0).toUpperCase() + p.slice(1)])[0];
    const netIcon = (p) => (NET[p] || [null, 'bi-globe'])[1];
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function avatar(acc, size) {
        const st = size ? ` style="width:${size}px;height:${size}px"` : '';
        // A inicial fica por baixo; a foto da rede (URL assinada, que expira) cobre
        // a inicial quando carrega e some se der erro, sem ícone de imagem quebrada.
        const initial = esc((acc.name || '?').replace(/[^\p{L}\p{N}]/gu, '').charAt(0).toUpperCase() || '?');
        const img = acc.avatar ? `<img src="${esc(acc.avatar)}" alt="" referrerpolicy="no-referrer" loading="lazy" onerror="this.remove()">` : '';
        return `<span class="cmp-avatar"${st}>${initial}${img}</span>`;
    }

    function captionHtml(text, fold, prefixName) {
        const full = text.trim();
        if (!full) return '';
        const cut = full.length > fold;
        const shown = cut ? full.slice(0, fold).replace(/\s+\S*$/, '') : full;
        return (prefixName ? `<b>${esc(prefixName)}</b> ` : '') + esc(shown) + (cut ? `<span class="mk-more">… mais</span>` : '');
    }

    function slideNav(list, slide) {
        if (list.length < 2) return '';
        return `<button type="button" class="mk-nav" style="left:6px" data-slide="-1">‹</button><button type="button" class="mk-nav" style="right:6px" data-slide="1">›</button>
            <div class="mk-dots">${list.map((_, i) => `<span class="${i === slide ? 'on' : ''}"></span>`).join('')}</div>`;
    }

    function docHtml(title, name) {
        return `<div class="mk-doc"><i class="bi bi-file-earmark-richtext fs-1"></i><div class="small fw-semibold px-3 text-center">${esc(title || name)}</div><div class="small">${esc(name)}</div></div>`;
    }

    function mock(v) {
        const acc = v.acc, p = acc.platform;
        const m = v.media[v.slide];
        const html = (fill) => (m ? v.mediaHtml(m, fill) : '<div class="empty">Sem mídia para este formato</div>');
        const handle = acc.username || acc.name;
        const vertical = ['story', 'reel', 'short'].includes(v.postType) || p === 'tiktok';

        if (vertical) {
            const phoneMedia = `<div class="mk-media">${html(true)}</div>`;
            if (v.postType === 'story') {
                return `<div class="mk mk-phone">${phoneMedia}<div class="top"><div class="bar"><i></i></div><div class="who">${avatar(acc, 24)} ${esc(handle)} <span style="opacity:.7;font-weight:400">agora</span></div></div>
                    <div class="reply">Enviar mensagem</div></div>`;
            }
            const icons = p === 'youtube' ? ['bi-hand-thumbs-up', 'bi-hand-thumbs-down', 'bi-chat-left-text', 'bi-share'] : ['bi-heart', 'bi-chat', 'bi-send', 'bi-three-dots'];
            return `<div class="mk mk-phone">${phoneMedia}<div class="side">${icons.map((i) => `<i class="bi ${i}"></i>`).join('')}</div>
                <div class="bottom"><div class="who mb-1">${avatar(acc, 24)} ${esc(p === 'tiktok' ? '@' + handle : handle)}</div><div class="cap">${esc(p === 'youtube' ? v.title : v.caption)}</div></div></div>`;
        }

        const box = `<div class="mk-media" style="${v.ratio(m)}">${html(v.fixed)}${slideNav(v.media, v.slide)}</div>`;
        if (p === 'linkedin') {
            return `<div class="mk mk-li"><div class="mk-head">${avatar(acc, 40)}<div><div class="n">${esc(acc.name)}</div><div class="s">Agora · <i class="bi bi-globe2"></i></div></div></div>
                <div class="mk-cap">${captionHtml(v.caption, v.fold).replace('… mais', '…ver mais')}</div>${box}
                <div class="foot"><span><i class="bi bi-hand-thumbs-up"></i> Gostei</span><span><i class="bi bi-chat-text"></i> Comentar</span><span><i class="bi bi-repeat"></i> Compartilhar</span><span><i class="bi bi-send"></i> Enviar</span></div></div>`;
        }
        if (p === 'facebook') {
            return `<div class="mk mk-card"><div class="mk-head">${avatar(acc, 36)}<div><div class="n">${esc(acc.name)}</div><div class="s">Agora · <i class="bi bi-globe-americas"></i></div></div></div>
                <div class="mk-cap">${captionHtml(v.caption, v.fold).replace('… mais', '… Ver mais')}</div>${box}
                <div class="d-flex justify-content-around border-top py-2 small text-muted"><span><i class="bi bi-hand-thumbs-up"></i> Curtir</span><span><i class="bi bi-chat"></i> Comentar</span><span><i class="bi bi-share"></i> Compartilhar</span></div></div>`;
        }
        if (p === 'youtube') {
            return `<div class="mk mk-yt"><div class="mk-media" style="aspect-ratio:16/9;border-radius:10px">${html(true)}</div>
                <div class="t">${esc(v.title || 'Título do vídeo')}</div>
                <div class="d-flex align-items-center gap-2 mt-2 small">${avatar(acc, 28)} <span class="fw-semibold">${esc(acc.name)}</span></div></div>`;
        }
        // Instagram (feed/carrossel) e demais redes
        return `<div class="mk mk-card"><div class="mk-head">${avatar(acc, 30)}<div class="n">${esc(handle)}</div><i class="bi bi-three-dots ms-auto"></i></div>${box}
            <div class="mk-actions"><i class="bi bi-heart"></i><i class="bi bi-chat"></i><i class="bi bi-send"></i><i class="bi bi-bookmark ms-auto"></i></div>
            <div class="mk-cap">${captionHtml(v.caption, v.fold, handle)}</div></div>`;
    }

    return { netLabel, netIcon, esc, avatar, docHtml, mock };
})();
