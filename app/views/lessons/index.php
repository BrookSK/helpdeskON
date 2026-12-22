<?php $pageTitle = 'Aulas - ON Solutions Helpdesk'; $currentPage = 'lessons'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<div class="main-content">
    <div class="top-bar">
        <div>
            <h5 class="mb-0">Aulas</h5>
            <small class="text-muted">Vídeos e materiais grandes. Só o super administrador acessa.</small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#linkModal"><i class="bi bi-link-45deg"></i> Adicionar link</button>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#fileModal"><i class="bi bi-upload"></i> Enviar arquivo</button>
        </div>
    </div>

    <?php if ($msg = flash('success')): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= escape($msg) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if ($msg = flash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= escape($msg) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <?php if (!$lessons): ?>
        <div class="text-center text-muted py-5">Nenhuma aula ainda.</div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Aula</th><th>Categoria</th><th>Tamanho</th><th>Enviada</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($lessons as $l): ?>
                <tr>
                    <td>
                        <i class="bi <?= $l['kind'] === 'link' ? 'bi-link-45deg' : 'bi-file-earmark-play' ?>"></i>
                        <strong><?= escape($l['title']) ?></strong>
                        <?php if ($l['description']): ?><div class="small text-muted"><?= escape($l['description']) ?></div><?php endif; ?>
                    </td>
                    <td><?= escape($l['category'] ?? '') ?></td>
                    <td><?= $l['kind'] === 'file' ? escape(LessonRules::formatSize((int) $l['file_size'])) : 'Link' ?></td>
                    <td class="small"><?= escape(date('d/m/Y', strtotime($l['created_at']))) ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($l['kind'] === 'link'): ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= escape($l['external_url']) ?>" target="_blank" rel="noopener noreferrer">Abrir</a>
                        <?php else: ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= baseUrl('lessons/open/' . (int) $l['id']) ?>" target="_blank">Assistir/abrir</a>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= baseUrl('lessons/open/' . (int) $l['id']) ?>?download=1">Baixar</a>
                        <?php endif; ?>
                        <form method="post" action="<?= baseUrl('lessons/delete/' . (int) $l['id']) ?>" class="d-inline" onsubmit="return confirm('Excluir esta aula? O arquivo sai do servidor.')">
                            <?= csrf_field() ?>
                            <button class="btn btn-sm btn-outline-danger">Excluir</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="fileModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h6 class="modal-title">Enviar arquivo</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="mb-2"><label class="form-label">Título</label><input id="lf-title" class="form-control" maxlength="255"></div>
            <div class="mb-2"><label class="form-label">Categoria</label><input id="lf-category" class="form-control" maxlength="120"></div>
            <div class="mb-2"><label class="form-label">Descrição</label><textarea id="lf-desc" class="form-control" rows="2"></textarea></div>
            <div class="mb-2"><label class="form-label">Arquivo</label><input id="lf-file" type="file" class="form-control"></div>
            <div class="progress mb-1" style="height:18px;display:none" id="lf-bar-wrap"><div class="progress-bar" id="lf-bar" style="width:0%">0%</div></div>
            <div class="small text-muted" id="lf-status">Enviado em partes de 5 MB. Se cair, é só enviar de novo. Não feche a página durante o envio.</div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary btn-sm" id="lf-send">Enviar</button></div>
    </div></div>
</div>

<div class="modal fade" id="linkModal" tabindex="-1">
    <div class="modal-dialog"><form method="post" action="<?= baseUrl('lessons/addLink') ?>" class="modal-content">
        <?= csrf_field() ?>
        <div class="modal-header"><h6 class="modal-title">Adicionar link</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="mb-2"><label class="form-label">Título</label><input name="title" class="form-control" required maxlength="255"></div>
            <div class="mb-2"><label class="form-label">Link (Drive, YouTube, etc.)</label><input name="url" type="url" class="form-control" required></div>
            <div class="mb-2"><label class="form-label">Categoria</label><input name="category" class="form-control" maxlength="120"></div>
            <div class="mb-2"><label class="form-label">Descrição</label><textarea name="description" class="form-control" rows="2"></textarea></div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary btn-sm">Salvar</button></div>
    </form></div>
</div>

<script>
(function () {
    var CHUNK = 5 * 1024 * 1024, csrf = <?= json_encode(csrf_token()) ?>;
    var base = <?= json_encode(baseUrl('lessons')) ?>;
    var $ = function (id) { return document.getElementById(id); };

    function rid() { var a = new Uint8Array(16); crypto.getRandomValues(a); return Array.from(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
    function post(path, fd) {
        return fetch(base + '/' + path, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) {
            return r.json().catch(function () { return { success: false, error: 'Resposta inesperada do servidor (' + r.status + ').' }; });
        });
    }
    function sendChunk(id, i, total, blob, tries) {
        var fd = new FormData();
        fd.append('csrf_token', csrf); fd.append('upload_id', id); fd.append('index', i); fd.append('total', total); fd.append('chunk', blob, 'p.part');
        return post('chunk', fd).catch(function () { return { success: false, error: 'Falha de rede.' }; }).then(function (r) {
            if (r.success) return;
            if (tries < 3) return sendChunk(id, i, total, blob, tries + 1);
            throw new Error(r.error || 'Falha ao enviar a parte ' + (i + 1));
        });
    }

    $('lf-send').addEventListener('click', async function () {
        var file = $('lf-file').files[0], title = $('lf-title').value.trim();
        if (!title || !file) { $('lf-status').textContent = 'Informe o título e escolha o arquivo.'; return; }
        var btn = this, total = Math.ceil(file.size / CHUNK) || 1, id = rid();
        btn.disabled = true; $('lf-bar-wrap').style.display = '';
        try {
            for (var i = 0; i < total; i++) {
                await sendChunk(id, i, total, file.slice(i * CHUNK, (i + 1) * CHUNK), 0);
                var pct = Math.round(((i + 1) / total) * 100);
                $('lf-bar').style.width = pct + '%'; $('lf-bar').textContent = pct + '%';
                $('lf-status').textContent = 'Enviando parte ' + (i + 1) + ' de ' + total + '...';
            }
            $('lf-status').textContent = 'Juntando o arquivo no servidor...';
            var fd = new FormData();
            fd.append('csrf_token', csrf); fd.append('upload_id', id); fd.append('total', total); fd.append('filename', file.name);
            fd.append('title', title); fd.append('category', $('lf-category').value); fd.append('description', $('lf-desc').value);
            var r = await post('finish', fd);
            if (!r.success) throw new Error(r.error || 'Falha ao finalizar.');
            location.reload();
        } catch (e) {
            $('lf-status').textContent = 'Erro: ' + e.message;
            btn.disabled = false;
        }
    });
})();
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
