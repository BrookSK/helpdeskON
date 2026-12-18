<?php
$appName = htmlspecialchars((string) Config::get('app_name') ?: 'ON Solutions', ENT_QUOTES);
$logo = Config::get('app_logo');
$token = htmlspecialchars($contract['public_token'], ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contrato · <?= htmlspecialchars($contract['title'], ENT_QUOTES) ?></title>
    <?php if ($fav = Config::get('app_favicon')): ?><link rel="icon" href="<?= baseUrl($fav) ?>"><?php endif; ?>
    <style>
        * { box-sizing:border-box; }
        body { margin:0; background:#e9ebf2; color:#1b1d2a; font-family:'Segoe UI',system-ui,Arial,sans-serif; }
        .top { max-width:210mm; margin:20px auto 0; padding:0 8px; }
        .banner { padding:12px 16px; border-radius:8px; font-size:.9rem; margin-bottom:14px; }
        .banner.ok { background:#e6f7f3; color:#0b8c7a; } .banner.info { background:#eef2ff; color:#3a46a0; }
        #paper { padding:12px 0 24px; transform-origin:top center; }
        .page { position:relative; width:210mm; height:297mm; margin:0 auto 18px; background:#fff; box-shadow:0 8px 30px rgba(0,0,0,.10); overflow:hidden; }
        .pg-hd { position:absolute; left:20mm; right:20mm; top:10mm; height:14mm; display:flex; align-items:center; gap:12px; border-bottom:2px solid #00BFA6; }
        .pg-hd img { max-height:10mm; max-width:55mm; } .pg-hd .co { font-weight:700; font-size:12pt; } .pg-hd .sp { flex:1; } .pg-hd span.t { font-size:9pt; color:#6b7088; }
        .pg-body { position:absolute; left:20mm; right:20mm; top:30mm; bottom:24mm; overflow:hidden; font-size:11pt; line-height:1.7; text-align:justify; }
        .pg-ft { position:absolute; left:20mm; right:20mm; bottom:9mm; height:9mm; display:flex; justify-content:space-between; align-items:center; border-top:1px solid #d7dae6; font-size:8.5pt; color:#6b7088; }
        #src { width:170mm; font-size:11pt; line-height:1.7; text-align:justify; }
        #src.measure { position:absolute; left:-9999px; top:0; visibility:hidden; }
        .pg-body p, #src p { margin:0 0 10pt; } .pg-body li, #src li { margin-bottom:4pt; }
        .pg-body table, #src table { width:100%; border-collapse:collapse; margin:6pt 0 12pt; }
        .pg-body td, .pg-body th, #src td, #src th { border:1px solid #c9cde0; padding:6pt 8pt; }
        .dock { position:sticky; bottom:0; z-index:10; max-width:210mm; margin:0 auto; padding:10px 8px 16px; text-align:center; pointer-events:none; }
        .dock > * { pointer-events:auto; }
        .dock .actions { display:flex; flex-direction:column; align-items:center; gap:6px; width:max-content; max-width:100%; margin:0 auto; padding:14px 22px 10px; background:rgba(255,255,255,.97); border-radius:16px; box-shadow:0 4px 18px rgba(0,0,0,.18); }
        .btn-main { min-width:280px; padding:16px 36px; font-size:1.1rem; font-weight:700; border-radius:12px; box-shadow:0 3px 10px rgba(0,191,166,.35); }
        .btn-link { background:none; border:none; color:#c0392b; font-size:.85rem; padding:6px 10px; cursor:pointer; text-decoration:underline; text-underline-offset:3px; }
        .btn-link:hover { color:#922b21; }
        .actions { display:flex; justify-content:center; gap:10px; margin:6px 0 20px; }
        .btn { border:none; border-radius:8px; padding:11px 18px; font-size:.95rem; cursor:pointer; }
        .btn-ok { background:#00BFA6; color:#fff; } .btn-no { background:#fff; color:#c0392b; border:1px solid #c0392b; }
        textarea { width:100%; border:1px solid #cfd3e2; border-radius:8px; padding:10px; font-family:inherit; }
        .modal-bg { display:none; position:fixed; inset:0; z-index:100; background:rgba(15,18,35,.55); align-items:center; justify-content:center; padding:16px; }
        .modal-bg.open { display:flex; }
        .modal-box { background:#fff; border-radius:14px; padding:22px; width:100%; max-width:480px; box-shadow:0 12px 40px rgba(0,0,0,.3); }
        .modal-box h3 { margin:0 0 8px; font-size:1.1rem; } .modal-box p { margin:0 0 12px; font-size:.9rem; color:#4a4f68; }
        .modal-actions { display:flex; justify-content:flex-end; gap:10px; margin-top:14px; }
        .btn-cancel { background:#eef0f7; color:#333; }
        @page { size:A4; margin:0; }
        @media print { body { background:#fff; } .top, .dock, .modal-bg { display:none !important; } #paper { zoom:1 !important; padding:0; } .page { box-shadow:none; margin:0; page-break-after:always; } }
    </style>
</head>
<body>
    <div class="top">
        <?php if ($contract['status'] === 'approved' || $contract['status'] === 'awaiting_signature'): ?>
            <div class="banner ok">✓ Você aprovou este contrato. Em breve enviaremos para assinatura.</div>
        <?php elseif ($contract['status'] === 'signed'): ?>
            <div class="banner ok">✓ Contrato assinado. Obrigado!</div>
        <?php elseif ($contract['status'] === 'client_rejected'): ?>
            <div class="banner info">Você solicitou ajustes. Vamos revisar e reenviar.</div>
        <?php endif; ?>
    </div>

    <div id="paper">
        <!-- Corpo completo; o script abaixo distribui em folhas A4 (sem JS, fica como texto corrido). -->
        <div id="src"><?= ContractRules::formatBody((string)$contract['body']) /* corpo é HTML confiável, montado pela equipe */ ?></div>
    </div>

    <?php if ($canDecide): ?>
    <div class="dock">
        <div class="actions">
            <button class="btn btn-ok btn-main" onclick="approve()">Aprovar contrato</button>
            <button class="btn-link" onclick="openAdjust()">Pedir ajuste</button>
        </div>
    </div>

    <div id="adj-modal" class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="adj-title">
        <div class="modal-box">
            <h3 id="adj-title">Pedir ajuste no contrato</h3>
            <p>Conte o que precisa ser alterado. A nossa equipe recebe o seu pedido, ajusta o contrato e envia novamente.</p>
            <textarea id="reason" rows="5" placeholder="Descreva o ajuste…"></textarea>
            <div class="modal-actions">
                <button class="btn btn-cancel" onclick="closeAdjust()">Cancelar</button>
                <button class="btn btn-ok" id="adj-send" onclick="requestChanges()">Enviar pedido de ajuste</button>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <div id="m-info" class="modal-bg" role="alertdialog" aria-modal="true">
        <div class="modal-box" style="text-align:center;max-width:420px;">
            <div id="info-ic" style="width:54px;height:54px;border-radius:50%;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;font-size:1.7rem;font-weight:800;color:#fff;"></div>
            <h3 id="info-title"></h3>
            <p id="info-text"></p>
            <div class="modal-actions" style="justify-content:center;"><button class="btn btn-ok" onclick="closeInfo()">Entendi</button></div>
        </div>
    </div>
    <script>
        const BRAND = <?= json_encode(html_entity_decode($appName, ENT_QUOTES)) ?>;
        const LOGO = <?= json_encode($logo ? baseUrl($logo) : '') ?>;
        const DOC_TITLE = <?= json_encode((string)$contract['title']) ?>;
        // Distribui os blocos do contrato em folhas A4, sem cortar nenhum bloco,
        // com cabeçalho e rodapé em cada folha.
        (function paginate() {
            const src = document.getElementById('src');
            const paper = document.getElementById('paper');
            const blocks = Array.from(src.children);
            if (!blocks.length) return;
            src.classList.add('measure');
            const mk = () => {
                const pg = document.createElement('div'); pg.className = 'page';
                const hd = document.createElement('div'); hd.className = 'pg-hd';
                hd.innerHTML = (LOGO ? '<img alt="">' : '<span class="co"></span>') + '<span class="sp"></span><span class="t"></span>';
                if (LOGO) hd.querySelector('img').src = LOGO; else hd.querySelector('.co').textContent = BRAND;
                hd.querySelector('.t').textContent = 'Contrato';
                const bd = document.createElement('div'); bd.className = 'pg-body';
                const ft = document.createElement('div'); ft.className = 'pg-ft';
                ft.innerHTML = '<span></span><span class="n"></span>';
                ft.firstChild.textContent = BRAND + ' · ' + DOC_TITLE;
                pg.append(hd, bd, ft); paper.appendChild(pg);
                return bd;
            };
            let body = mk();
            blocks.forEach(el => {
                body.appendChild(el);
                // Estourou a folha: o bloco vai inteiro para a próxima (nunca é cortado).
                if (body.scrollHeight > body.clientHeight + 1 && body.children.length > 1) {
                    body = mk(); body.appendChild(el);
                }
            });
            src.remove();
            const pages = paper.querySelectorAll('.page');
            pages.forEach((pg, i) => { pg.querySelector('.n').textContent = 'Página ' + (i + 1) + ' de ' + pages.length; });
            // Telas estreitas: reduz a folha para caber.
            const fit = () => {
                const w = pages[0].offsetWidth + 16;
                paper.style.zoom = Math.min(1, window.innerWidth / w);
            };
            fit(); window.addEventListener('resize', fit);
        })();
        const BASE = '<?= rtrim(baseUrl(''), '/') ?>';
        const TOKEN = '<?= $token ?>';
        async function approve() {
            if (!confirm('Confirmar a aprovação deste contrato?')) return;
            const r = await fetch(`${BASE}/contract/approve/${TOKEN}`, { method:'POST' }).then(x=>x.json()).catch(()=>({error:'Falha de rede'}));
            if (r.error) { showInfo('Não foi possível aprovar', r.error, 'err'); return; }
            document.getElementById('adj-modal') && document.getElementById('adj-modal').classList.remove('open');
            showInfo('Contrato aprovado', 'Recebemos a sua aprovação. Em breve você receberá o link para a assinatura digital.', 'ok', () => location.reload());
        }
        let infoOnClose = null;
        function showInfo(title, text, kind, onClose) {
            const ic = document.getElementById('info-ic');
            ic.textContent = kind === 'ok' ? '✓' : '!';
            ic.style.background = kind === 'ok' ? '#00BFA6' : '#e0a100';
            document.getElementById('info-title').textContent = title;
            document.getElementById('info-text').textContent = text;
            infoOnClose = onClose || null;
            document.getElementById('m-info').classList.add('open');
        }
        function closeInfo() {
            document.getElementById('m-info').classList.remove('open');
            if (infoOnClose) { const f = infoOnClose; infoOnClose = null; f(); }
        }
        function openAdjust() { document.getElementById('adj-modal').classList.add('open'); setTimeout(() => document.getElementById('reason').focus(), 50); }
        function closeAdjust() { document.getElementById('adj-modal').classList.remove('open'); }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAdjust(); });
        async function requestChanges() {
            const reason = document.getElementById('reason').value.trim();
            if (!reason) { showInfo('Atenção', 'Descreva o ajuste que você precisa.', 'err'); return; }
            const btn = document.getElementById('adj-send'); btn.disabled = true; btn.textContent = 'Enviando...';
            const fd = new URLSearchParams(); fd.append('reason', reason);
            const r = await fetch(`${BASE}/contract/requestChanges/${TOKEN}`, { method:'POST', body: fd }).then(x=>x.json()).catch(()=>({error:'Falha de rede'}));
            if (r.error) { showInfo('Não foi possível enviar', r.error, 'err'); btn.disabled = false; btn.textContent = 'Enviar pedido de ajuste'; return; }
            closeAdjust();
            showInfo('Pedido de ajuste enviado', 'Recebemos a sua solicitação. A nossa equipe vai ajustar o contrato e enviar novamente para você.', 'ok', () => location.reload());
        }
    </script>
</body>
</html>
