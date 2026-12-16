<?php $pageTitle = 'Nova publicação - Marketing'; $currentPage = 'marketing'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<?php require APP_PATH . '/views/marketing/_compose_styles.php'; ?>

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
<script src="<?= baseUrl('assets/js/marketing-preview.js') ?>?v=<?= @filemtime(PUBLIC_PATH . '/assets/js/marketing-preview.js') ?: 1 ?>"></script>
<script src="<?= baseUrl('assets/js/marketing-compose.js') ?>?v=<?= @filemtime(PUBLIC_PATH . '/assets/js/marketing-compose.js') ?: 1 ?>"></script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
