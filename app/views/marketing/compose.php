<?php $pageTitle = 'Nova publicação - Marketing'; $currentPage = 'marketing'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<style>
.cmp-card { border:1px solid var(--bs-border-color); border-radius:.6rem; background:#fff; padding:1rem; margin-bottom:1rem; }
.cmp-card h6 { font-size:.85rem; font-weight:600; margin-bottom:.75rem; }
.cmp-step { display:inline-flex; width:1.4rem; height:1.4rem; border-radius:50%; background:var(--primary,#00bfa6); color:#fff; font-size:.72rem; align-items:center; justify-content:center; margin-right:.35rem; }
.cmp-acc { border:1px solid var(--bs-border-color); border-radius:.5rem; padding:.55rem .65rem; cursor:pointer; transition:border-color .15s, box-shadow .15s; }
.cmp-acc.on { border-color:var(--primary,#00bfa6); box-shadow:0 0 0 2px rgba(0,191,166,.15); }
.cmp-acc img, .cmp-avatar { width:30px; height:30px; border-radius:50%; object-fit:cover; background:#e9ecef; flex-shrink:0; }
.cmp-avatar { display:inline-flex; align-items:center; justify-content:center; font-weight:600; font-size:.8rem; color:#555; position:relative; overflow:hidden; }
.cmp-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; border-radius:50%; }
.cmp-net { font-size:.95rem; }
.cmp-net-instagram { color:#d6249f; } .cmp-net-facebook { color:#1877f2; } .cmp-net-linkedin { color:#0a66c2; }
.cmp-net-youtube { color:#ff0000; } .cmp-net-tiktok { color:#000; } .cmp-net-twitter, .cmp-net-x { color:#000; }
.cmp-fmt { display:flex; flex-wrap:wrap; gap:.3rem; margin-top:.5rem; }
.cmp-fmt label { font-size:.75rem; border:1px solid var(--bs-border-color); border-radius:1rem; padding:.15rem .6rem; cursor:pointer; user-select:none; }
.cmp-fmt input { display:none; }
.cmp-fmt input:checked + span { color:#fff; }
.cmp-fmt label:has(input:checked) { background:var(--primary,#00bfa6); border-color:var(--primary,#00bfa6); color:#fff; }
.cmp-drop { border:2px dashed var(--bs-border-color); border-radius:.6rem; padding:1.2rem; text-align:center; color:#6c757d; cursor:pointer; }
.cmp-drop.over { border-color:var(--primary,#00bfa6); background:rgba(0,191,166,.05); }
.cmp-media { display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.75rem; }
.cmp-thumb { position:relative; width:92px; }
.cmp-thumb .box { width:92px; height:92px; border-radius:.4rem; overflow:hidden; background:#212529; display:flex; align-items:center; justify-content:center; color:#fff; }
.cmp-thumb .box img, .cmp-thumb .box video { width:100%; height:100%; object-fit:cover; }
.cmp-thumb .meta { font-size:.65rem; color:#6c757d; line-height:1.2; margin-top:2px; word-break:break-all; }
.cmp-thumb .acts { position:absolute; top:3px; right:3px; display:flex; gap:2px; }
.cmp-thumb .acts button { border:0; background:rgba(0,0,0,.6); color:#fff; width:20px; height:20px; border-radius:3px; font-size:.65rem; padding:0; }
.cmp-thumb .idx { position:absolute; top:3px; left:3px; background:rgba(0,0,0,.6); color:#fff; font-size:.65rem; border-radius:3px; padding:0 4px; }
.cmp-preview { position:sticky; top:1rem; }
.cmp-tabs { display:flex; flex-wrap:wrap; gap:.3rem; margin-bottom:.75rem; }
.cmp-tabs button { font-size:.75rem; border:1px solid var(--bs-border-color); background:#fff; border-radius:1rem; padding:.2rem .65rem; }
.cmp-tabs button.on { background:#212529; color:#fff; border-color:#212529; }
.cmp-tabs .dot { display:inline-block; width:7px; height:7px; border-radius:50%; margin-left:4px; }
.cmp-stage { background:#f1f3f5; border-radius:.6rem; padding:1rem; display:flex; justify-content:center; min-height:380px; }
.cmp-msgs { font-size:.78rem; margin-top:.6rem; }
.cmp-msgs div { padding:.25rem .5rem; border-radius:.3rem; margin-bottom:.25rem; }
.cmp-msgs .err { background:#fdecea; color:#b71c1c; } .cmp-msgs .warn { background:#fff8e1; color:#8d6e00; } .cmp-msgs .ok { background:#e8f5e9; color:#1b5e20; }
.cmp-footer { position:sticky; bottom:0; background:#fff; border-top:1px solid var(--bs-border-color); padding:.75rem 1rem; margin:0 -1rem; z-index:5; }
/* ---- mocks ---- */
.mk { background:#fff; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; color:#111; font-size:13px; }
.mk-card { width:330px; border:1px solid #dbdbdb; border-radius:8px; overflow:hidden; }
.mk-head { display:flex; align-items:center; gap:8px; padding:8px 10px; }
.mk-head .n { font-weight:600; font-size:13px; line-height:1.1; }
.mk-head .s { font-size:11px; color:#666; }
.mk-media { position:relative; background:#000; overflow:hidden; }
.mk-media img, .mk-media video { width:100%; height:100%; display:block; }
.mk-media .empty { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; color:#adb5bd; font-size:12px; text-align:center; padding:1rem; }
.mk-dots { position:absolute; bottom:8px; left:0; right:0; display:flex; justify-content:center; gap:4px; }
.mk-dots span { width:6px; height:6px; border-radius:50%; background:rgba(255,255,255,.5); }
.mk-dots span.on { background:#fff; }
.mk-nav { position:absolute; top:50%; transform:translateY(-50%); background:rgba(255,255,255,.85); border:0; border-radius:50%; width:24px; height:24px; font-size:12px; padding:0; }
.mk-actions { display:flex; gap:14px; padding:8px 10px 4px; font-size:20px; }
.mk-cap { padding:2px 10px 10px; white-space:pre-wrap; word-break:break-word; }
.mk-more { color:#737373; }
.mk-phone { width:250px; aspect-ratio:9/16; border-radius:22px; overflow:hidden; position:relative; background:#000; color:#fff; box-shadow:0 6px 20px rgba(0,0,0,.25); }
.mk-phone .mk-media { position:absolute; inset:0; }
.mk-phone .top { position:absolute; top:8px; left:10px; right:10px; z-index:2; }
.mk-phone .bar { height:2px; background:rgba(255,255,255,.5); border-radius:2px; margin-bottom:8px; }
.mk-phone .bar i { display:block; height:100%; width:35%; background:#fff; }
.mk-phone .who { display:flex; align-items:center; gap:6px; font-size:12px; font-weight:600; text-shadow:0 1px 2px rgba(0,0,0,.6); }
.mk-phone .who .cmp-avatar, .mk-phone .who img { width:24px; height:24px; }
.mk-phone .side { position:absolute; right:8px; bottom:70px; display:flex; flex-direction:column; gap:14px; font-size:20px; z-index:2; text-shadow:0 1px 2px rgba(0,0,0,.6); }
.mk-phone .bottom { position:absolute; left:10px; right:46px; bottom:12px; z-index:2; font-size:12px; text-shadow:0 1px 2px rgba(0,0,0,.7); }
.mk-phone .bottom .cap { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; white-space:pre-wrap; }
.mk-phone .reply { position:absolute; left:10px; right:10px; bottom:12px; border:1px solid rgba(255,255,255,.7); border-radius:20px; padding:6px 12px; font-size:12px; z-index:2; }
.mk-li { width:340px; border:1px solid #e0dfdc; border-radius:8px; }
.mk-li .mk-cap { padding:2px 12px 8px; }
.mk-li .foot { display:flex; justify-content:space-around; border-top:1px solid #e0dfdc; padding:6px; color:#555; font-size:12px; }
.mk-doc { aspect-ratio:4/5; background:#f3f2ef; display:flex; flex-direction:column; align-items:center; justify-content:center; color:#555; gap:6px; }
.mk-yt { width:360px; }
.mk-yt .t { font-weight:600; font-size:14px; margin-top:8px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.crop-stage { position:relative; margin:0 auto; background:#000; cursor:grab; touch-action:none; }
.crop-stage canvas { width:100%; height:100%; display:block; }
</style>

<div class="main-content">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <a href="<?= baseUrl('marketing') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Marketing</a>
            <h5 class="mb-0 fw-semibold"><i class="bi bi-send-plus"></i> Nova publicação</h5>
            <small class="text-muted">Escolha as contas e os formatos, suba a mídia e veja como vai ficar em cada rede.</small>
        </div>
    </div>

    <?php if (empty($accounts)): ?>
    <div class="alert alert-light border"><i class="bi bi-info-circle"></i> Nenhuma conta Zernio conectada. <?= $isAdmin ? 'Conecte em Marketing → Contas Zernio.' : 'Peça a um administrador para conectar as contas.' ?></div>
    <?php else: ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="cmp-card">
                <h6><span class="cmp-step">1</span> Publicação</h6>
                <div class="row g-2">
                    <div class="col-sm-7">
                        <label class="form-label small mb-1">Título *</label>
                        <input type="text" id="cmp-title" class="form-control form-control-sm" maxlength="255" placeholder="Ex.: Post Dia do Cliente">
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small mb-1">Data e horário</label>
                        <input type="datetime-local" id="cmp-when" class="form-control form-control-sm" value="<?= $prefillDate ? escape($prefillDate) . 'T09:00' : '' ?>">
                    </div>
                </div>
            </div>

            <div class="cmp-card">
                <h6><span class="cmp-step">2</span> Onde publicar <small class="text-muted fw-normal">(marque a conta e os formatos)</small></h6>
                <div class="row g-2" id="cmp-accounts"></div>
            </div>

            <div class="cmp-card">
                <h6><span class="cmp-step">3</span> Mídia</h6>
                <div class="cmp-drop" id="cmp-drop">
                    <i class="bi bi-cloud-arrow-up fs-4 d-block"></i>
                    Arraste imagens, vídeos ou um PDF aqui, ou <u>clique para escolher</u>.
                    <div class="small mt-1">O sistema ajusta cada imagem ao tamanho do formato. A ordem aqui é a ordem do carrossel.</div>
                </div>
                <input type="file" id="cmp-file" class="d-none" multiple accept="image/*,video/*,.pdf,.ppt,.pptx,.doc,.docx">
                <div class="cmp-media" id="cmp-media"></div>
            </div>

            <div class="cmp-card">
                <h6><span class="cmp-step">4</span> Legenda</h6>
                <textarea id="cmp-copy" class="form-control form-control-sm" rows="6" placeholder="Escreva a legenda..."></textarea>
                <div id="cmp-counters" class="d-flex flex-wrap gap-2 mt-1 small"></div>
                <div id="cmp-yt-wrap" class="mt-2" style="display:none;">
                    <label class="form-label small mb-1"><i class="bi bi-youtube cmp-net-youtube"></i> Título do vídeo no YouTube <small class="text-muted">(até 100 caracteres)</small></label>
                    <input type="text" id="cmp-yt-title" class="form-control form-control-sm" maxlength="100">
                </div>
            </div>

            <div class="cmp-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted" id="cmp-summary">Marque ao menos uma conta.</small>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm btn-outline-secondary" id="cmp-draft" onclick="Compose.save('draft')"><i class="bi bi-file-earmark"></i> Salvar como rascunho</button>
                    <button class="btn btn-sm btn-primary" id="cmp-send" onclick="Compose.save('send')"><i class="bi bi-send"></i> Enviar</button>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="cmp-preview">
                <div class="cmp-card">
                    <h6><i class="bi bi-eye"></i> Pré-visualização</h6>
                    <div class="cmp-tabs" id="cmp-tabs"></div>
                    <div id="cmp-target-opts" class="mb-2"></div>
                    <div class="cmp-stage" id="cmp-stage"><div class="text-muted small align-self-center">Marque uma conta e um formato para ver como fica.</div></div>
                    <div class="cmp-msgs" id="cmp-msgs"></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Ajustar enquadramento da imagem -->
<div class="modal fade" id="cropModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title"><i class="bi bi-crop"></i> Ajustar enquadramento <small class="text-muted" id="crop-sub"></small></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="crop-stage" id="crop-stage"><canvas id="crop-canvas"></canvas></div>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-3 justify-content-center">
                    <div class="btn-group btn-group-sm">
                        <input type="radio" class="btn-check" name="crop-mode" id="crop-fill" value="fill" checked>
                        <label class="btn btn-outline-secondary" for="crop-fill">Preencher (corta)</label>
                        <input type="radio" class="btn-check" name="crop-mode" id="crop-fit" value="fit">
                        <label class="btn btn-outline-secondary" for="crop-fit">Encaixar com bordas</label>
                    </div>
                    <div class="d-flex align-items-center gap-2 small"><i class="bi bi-zoom-out"></i><input type="range" id="crop-zoom" min="1" max="3" step="0.01" value="1" style="width:160px;"><i class="bi bi-zoom-in"></i></div>
                    <button class="btn btn-sm btn-link" id="crop-reset">Centralizar</button>
                </div>
                <div class="small text-muted text-center mt-2">Arraste a imagem para escolher o que aparece.</div>
            </div>
            <div class="modal-footer py-2">
                <button class="btn btn-sm btn-primary" data-bs-dismiss="modal">Pronto</button>
            </div>
        </div>
    </div>
</div>

<!-- Progresso do salvamento -->
<div class="modal fade" id="saveModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2"><h6 class="modal-title" id="save-title">Salvando publicações…</h6></div>
            <div class="modal-body small" id="save-log"></div>
            <div class="modal-footer py-2" id="save-foot" style="display:none;">
                <button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Continuar editando</button>
                <a class="btn btn-sm btn-primary" href="<?= baseUrl('marketing') ?>">Ir para o Marketing</a>
            </div>
        </div>
    </div>
</div>

<script>
window.COMPOSE_CFG = {
    base: '<?= baseUrl('') ?>',
    accounts: <?= json_encode(array_map(fn($a) => [
        'id' => (int) $a['id'], 'platform' => strtolower($a['platform']),
        'name' => $a['display_name'] ?: ($a['username'] ?: $a['platform']), 'username' => $a['username'],
        'avatar' => $a['avatar'], 'requires_approval' => !empty($a['requires_approval']),
    ], $accounts), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?>,
    formats: <?= json_encode($formats, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?>,
    canReframe: <?= $canReframe ? 'true' : 'false' ?>,
};
</script>
<script src="<?= baseUrl('assets/js/marketing-compose.js') ?>?v=<?= @filemtime(PUBLIC_PATH . '/assets/js/marketing-compose.js') ?: 1 ?>"></script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
