<?php $pageTitle = $item['title'] . ' - Marketing'; $currentPage = 'marketing'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>
<?php require APP_PATH . '/views/marketing/_compose_styles.php'; ?>
<?php
$status = $item['status'];
$colors = [
    'rascunho' => '#757575', 'ideia' => '#607d8b', 'em_producao' => '#e65100', 'aguardando_aprovacao' => '#7b1fa2',
    'aprovado' => '#2e7d32', 'agendado' => '#1565c0', 'publicado' => '#00796b', 'rejeitado' => '#d32f2f',
    'falhou' => '#b71c1c', 'arquivado' => '#546e7a',
];
$historyLabels = [
    'created' => 'Criado', 'updated' => 'Atualizado', 'submitted' => 'Enviado para aprovação', 'changes_requested' => 'Ajustes solicitados',
    'approved' => 'Aprovado', 'rejected' => 'Rejeitado', 'adjusted' => 'Ajustes feitos', 'scheduled' => 'Enviado à Zernio',
    'published' => 'Publicado', 'failed' => 'Falha', 'archived' => 'Arquivado', 'reminded' => 'Lembrete',
];
$locked = in_array($status, ['aprovado', 'agendado', 'publicado', 'arquivado'], true);
$editable = $canManage && !$locked;
$deciding = $isAdmin && in_array($status, ['ideia', 'em_producao', 'aguardando_aprovacao'], true);
$submittable = $canManage && in_array($status, ['rascunho', 'ideia', 'em_producao', 'rejeitado', 'falhou'], true);
$backUrl = baseUrl('marketing?tab=' . $from);
$fallback = strtolower(preg_replace('/\W.*/', '', (string) $item['social_network']));
$platforms = array_keys($formats);
$ext = fn($a) => ['id' => (int) $a['id'], 'file_name' => $a['file_name'], 'file_path' => $a['file_path'], 'file_type' => $a['file_type']];
?>

<div class="main-content">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <a href="<?= escape($backUrl) ?>" class="small text-decoration-none" id="rev-back"><i class="bi bi-arrow-left"></i> <?= $from === 'aprovacoes' ? 'Aprovações' : 'Marketing' ?></a>
            <h5 class="mb-1 fw-semibold text-break"><?= escape($item['title']) ?></h5>
            <span class="badge" id="rev-status" style="background:<?= $colors[$status] ?? '#757575' ?>"><?= escape(MarketingRules::label($status)) ?></span>
            <small class="text-muted ms-1">Responsável: <?= escape($item['assigned_name'] ?: 'sem responsável') ?></small>
        </div>
        <?php if ($nextId): ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= baseUrl("marketing/review/{$nextId}?from=aprovacoes") ?>">Pular para o próximo <i class="bi bi-arrow-right"></i></a>
        <?php endif; ?>
    </div>

    <?php if ($status === 'falhou'): ?>
    <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-octagon"></i> <strong>Falha ao publicar:</strong> <?= escape($item['zernio_error'] ?: 'motivo não informado') ?></div>
    <?php elseif ($status === 'aprovado' && $item['zernio_account_id'] && !$item['zernio_post_id']): ?>
    <div class="alert alert-info py-2 small"><i class="bi bi-hourglass-split"></i> Aprovado. O envio para a rede está em andamento; atualize a página em instantes.</div>
    <?php elseif ($status === 'publicado' && $item['zernio_url']): ?>
    <div class="alert alert-success py-2 small"><i class="bi bi-send-check"></i> Publicado. <a href="<?= escape($item['zernio_url']) ?>" target="_blank" rel="noopener">Ver o post</a></div>
    <?php elseif ($item['review_notes']): ?>
    <div class="alert alert-warning py-2 small" style="white-space:pre-wrap;"><strong><?= $status === 'rejeitado' ? 'Motivo da rejeição' : 'Ajustes solicitados' ?>:</strong> <?= escape($item['review_notes']) ?></div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-7 order-2 order-lg-1">
            <div class="cmp-card">
                <div class="row g-2">
                    <div class="col-sm-7">
                        <label class="form-label small mb-1" for="rev-title">Título</label>
                        <input type="text" id="rev-title" class="form-control form-control-sm" maxlength="255" value="<?= escape($item['title']) ?>">
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small mb-1" for="rev-when">Data e horário</label>
                        <input type="datetime-local" id="rev-when" class="form-control form-control-sm" value="<?= $item['scheduled_at'] ? date('Y-m-d\TH:i', strtotime($item['scheduled_at'])) : '' ?>">
                    </div>
                    <div class="col-sm-7">
                        <label class="form-label small mb-1" for="rev-account">Conta</label>
                        <select id="rev-account" class="form-select form-select-sm">
                            <option value="">Sem conta</option>
                            <?php foreach ($accounts as $a): ?>
                            <option value="<?= (int) $a['id'] ?>" <?= (int) $a['id'] === (int) $item['zernio_account_id'] ? 'selected' : '' ?>><?= escape(ucfirst($a['platform']) . ' — ' . ($a['display_name'] ?: $a['username'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small mb-1" for="rev-type">Formato</label>
                        <select id="rev-type" class="form-select form-select-sm"></select>
                    </div>
                    <div class="col-12">
                        <div class="d-flex justify-content-between"><label class="form-label small mb-1" for="rev-copy">Legenda</label><span id="rev-count" class="small text-muted"></span></div>
                        <textarea id="rev-copy" class="form-control form-control-sm" rows="9"><?= escape($item['copy'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <div class="cmp-card">
                <h6>Anexos</h6>
                <div class="cmp-media mt-0" id="rev-atts"></div>
                <?php if ($editable): ?>
                <input type="file" id="rev-file" class="form-control form-control-sm mt-2" multiple aria-label="Adicionar anexo">
                <small class="text-muted">O arquivo adicionado aqui vai como está, sem corte.</small>
                <?php endif; ?>
            </div>

            <?php if ($item['briefing']): ?>
            <div class="cmp-card"><h6>Briefing</h6><div class="small" style="white-space:pre-wrap;"><?= escape($item['briefing']) ?></div></div>
            <?php endif; ?>

            <details class="cmp-card" <?= $isAdmin ? '' : 'open' ?>>
                <summary class="small fw-semibold">Histórico (<?= count($history) ?>)</summary>
                <div class="mt-2">
                    <?php foreach ($history as $h): ?>
                    <div class="small border-bottom py-1">
                        <span class="fw-medium"><?= escape($historyLabels[$h['action']] ?? $h['action']) ?></span><?= $h['user_name'] ? ' — ' . escape($h['user_name']) : '' ?>
                        <span class="text-muted"><?= date('d/m/Y H:i', strtotime($h['created_at'])) ?></span>
                        <?php if ($h['notes']): ?><div class="text-muted" style="white-space:pre-wrap;"><?= escape($h['notes']) ?></div><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </details>
        </div>

        <div class="col-lg-5 order-1 order-lg-2">
            <div class="cmp-preview">
                <div class="cmp-card">
                    <h6 class="d-flex justify-content-between"><span><i class="bi bi-eye"></i> Pré-visualização</span><span class="fw-normal" id="rev-net"></span></h6>
                    <div class="cmp-stage" id="rev-stage"></div>
                    <div class="cmp-msgs" id="rev-msgs"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="cmp-footer d-flex flex-wrap justify-content-between align-items-center gap-2" id="rev-actions">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($canManage): ?>
            <button type="button" class="btn btn-sm btn-outline-danger" data-act="remove"><i class="bi bi-trash"></i> Excluir</button>
            <?php if ($item['assigned_to']): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-act="notify"><i class="bi bi-whatsapp"></i> Avisar responsável</button><?php endif; ?>
            <?php if (!$item['zernio_account_id'] && in_array($status, ['aprovado', 'agendado'], true)): ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= baseUrl('marketing?item=' . (int) $item['id']) ?>">Agendar no Buffer</a>
            <?php endif; ?>
            <?php endif; ?>
            <span id="rev-msg" class="small text-muted" role="status"></span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($editable): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-act="save">Salvar</button><?php endif; ?>
            <?php if ($canManage && $status === 'falhou'): ?><button type="button" class="btn btn-sm btn-warning" data-act="retry"><i class="bi bi-arrow-repeat"></i> Tentar publicar novamente</button><?php endif; ?>
            <?php if ($submittable): ?><button type="button" class="btn btn-sm <?= $deciding ? 'btn-outline-primary' : 'btn-primary' ?>" data-act="submit"><i class="bi bi-send"></i> Salvar e enviar</button><?php endif; ?>
            <?php if ($isAdmin && in_array($status, ['aprovado', 'agendado'], true)): ?><button type="button" class="btn btn-sm btn-outline-secondary" data-act="back"><i class="bi bi-arrow-return-left"></i> Devolver para aprovação</button><?php endif; ?>
            <?php if ($deciding || ($isAdmin && $status === 'aprovado')): ?><button type="button" class="btn btn-sm btn-outline-warning text-dark" data-act="changes"><i class="bi bi-arrow-counterclockwise"></i> Solicitar ajustes</button><?php endif; ?>
            <?php if ($deciding): ?>
            <button type="button" class="btn btn-sm btn-outline-danger" data-act="reject"><i class="bi bi-x-lg"></i> Rejeitar</button>
            <button type="button" class="btn btn-sm btn-success" data-act="approve"><i class="bi bi-check-lg"></i> Aprovar</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($isAdmin): ?>
<div class="modal fade" id="rev-notes-modal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header py-2"><h6 class="modal-title" id="rev-notes-title"></h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
        <div class="modal-body">
            <label class="form-label small" for="rev-notes" id="rev-notes-label"></label>
            <textarea id="rev-notes" class="form-control form-control-sm" rows="4"></textarea>
            <div class="invalid-feedback">Escreva o que precisa mudar.</div>
        </div>
        <div class="modal-footer py-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
            <button type="button" class="btn btn-sm btn-warning" id="rev-notes-ok"></button>
        </div>
    </div></div>
</div>
<?php endif; ?>

<script>
window.REVIEW_CFG = <?= json_encode([
    'base' => baseUrl(''),
    'item' => ['id' => (int) $item['id'], 'status' => $status, 'post_type' => $item['post_type'] ?: 'image', 'social_network' => $item['social_network']],
    'attachments' => array_map($ext, $attachments),
    'accounts' => array_map(fn($a) => [
        'id' => (int) $a['id'], 'platform' => strtolower($a['platform']), 'name' => $a['display_name'] ?: ($a['username'] ?: $a['platform']),
        'username' => $a['username'], 'avatar' => $a['avatar'],
    ], $accounts),
    'formats' => $formats,
    'typeLabels' => ZernioRules::TYPE_LABELS,
    'fallbackPlatform' => in_array($fallback, $platforms, true) ? $fallback : 'instagram',
    'canManage' => $canManage,
    'backUrl' => $backUrl,
    'nextUrl' => $nextId ? baseUrl("marketing/review/{$nextId}?from=aprovacoes") : null,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
</script>
<?php foreach (['marketing-preview', 'marketing-review'] as $js): ?>
<script src="<?= baseUrl("assets/js/{$js}.js") ?>?v=<?= @filemtime(PUBLIC_PATH . "/assets/js/{$js}.js") ?: 1 ?>"></script>
<?php endforeach; ?>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
