<!-- Modal: Item / Demanda -->
<div class="modal fade" id="itemModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="bi bi-megaphone"></i> <span id="item-modal-title">Nova demanda</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="item-id">
                <input type="hidden" id="item-holiday-id">

                <div id="item-review-alert" class="alert alert-warning py-2 px-3 small" style="display:none;">
                    <i class="bi bi-exclamation-triangle"></i> <strong>Ajustes solicitados:</strong> <span id="item-review-notes"></span>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-medium">Título *</label>
                        <input type="text" id="item-title" class="form-control form-control-sm" placeholder="Ex: Post Dia do Cliente">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-medium">Data e horário</label>
                        <input type="datetime-local" id="item-scheduled" class="form-control form-control-sm">
                        <small class="text-muted mkt-admin-only" style="display:none;">Datas podem ser alteradas pelo admin.</small>
                    </div>
                    <?php if (!empty($zernioAccounts)): ?>
                    <div class="col-sm-6">
                        <label class="form-label small fw-medium">Conta *</label>
                        <select id="item-zernio" class="form-select form-select-sm">
                            <option value="">Selecione a conta...</option>
                            <?php foreach ($zernioAccounts as $za): ?>
                            <option value="<?= $za['id'] ?>" data-approval="<?= $za['requires_approval'] ? 1 : 0 ?>"><?= escape(ucfirst($za['platform'])) ?> — <?= escape($za['display_name'] ?: $za['username']) ?> (<?= escape($za['connection_name']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" id="item-zernio-hint"></small>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-medium">Tipo de publicação *</label>
                        <select id="item-post-type" class="form-select form-select-sm" onchange="updateTypeHint()">
                            <option value="image">Post (1 imagem)</option>
                            <option value="carousel">Carrossel (2 a 20 mídias)</option>
                            <option value="video">Vídeo / Reels (1 vídeo)</option>
                            <option value="story">Story (1 imagem ou vídeo)</option>
                            <option value="reel">Reel (1 vídeo vertical)</option>
                            <option value="short">Short do YouTube (1 vídeo vertical)</option>
                            <option value="document">Documento do LinkedIn (1 PDF)</option>
                        </select>
                        <small class="text-muted" id="item-type-hint"></small>
                    </div>
                    <input type="hidden" id="item-social" value="">
                    <?php else: ?>
                    <div class="col-12">
                        <div class="alert alert-light border small py-2 mb-0"><i class="bi bi-info-circle"></i> Nenhuma conta Zernio conectada. <?= $isAdmin ? 'Use o botão "Contas Zernio" para conectar.' : 'Peça a um administrador para conectar as contas.' ?></div>
                    </div>
                    <input type="hidden" id="item-zernio" value="">
                    <input type="hidden" id="item-post-type" value="image">
                    <input type="hidden" id="item-social" value="">
                    <?php endif; ?>
                    <div class="col-sm-6 d-none" id="item-assigned-wrap">
                        <label class="form-label small fw-medium">Responsável</label>
                        <select id="item-assigned" class="form-select form-select-sm">
                            <option value="">Sem responsável</option>
                            <?php foreach ($team as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= escape($t['name']) ?> (<?= roleLabel($t['role']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted mkt-marketing-only" style="display:none;">Você será o responsável por esta demanda.</small>
                    </div>
                    <div class="col-sm-6 d-none" id="item-approver-wrap">
                        <label class="form-label small fw-medium">Aprovador</label>
                        <select id="item-approver" class="form-select form-select-sm">
                            <option value="">Selecione o aprovador...</option>
                            <?php foreach ($approvers as $ap): ?>
                            <option value="<?= $ap['id'] ?>"><?= escape($ap['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Escolha um administrador. Ele recebe notificação de envio e de ajustes.</small>
                    </div>
                    <div class="col-sm-6 d-none">
                        <label class="form-label small fw-medium">Status</label>
                        <select id="item-status" class="form-select form-select-sm">
                            <option value="rascunho">Rascunho</option>
                            <option value="ideia">Ideia</option>
                            <option value="em_producao">Em produção</option>
                            <option value="aguardando_aprovacao">Aguardando aprovação</option>
                            <option value="aprovado" class="opt-approve">Aprovado</option>
                            <option value="agendado">Agendado</option>
                            <option value="publicado">Publicado</option>
                            <option value="rejeitado" class="opt-reject">Rejeitado</option>
                        </select>
                    </div>
                    <div class="col-12 d-none">
                        <label class="form-label small fw-medium">Briefing</label>
                        <textarea id="item-briefing" class="form-control form-control-sm" rows="3"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-medium">Legenda</label>
                        <textarea id="item-copy" class="form-control form-control-sm" rows="5" placeholder="Legenda do post..."></textarea>
                    </div>
                    <div class="col-12" id="item-zernio-status" style="display:none;"></div>

                    <!-- Agendar nas redes sociais (Buffer) — item aprovado -->
                    <div class="col-12" id="item-buffer-wrap" style="display:none;">
                        <hr>
                        <label class="form-label small fw-medium"><i class="bi bi-share"></i> Publicar nas redes sociais (Buffer)</label>
                        <div id="item-buffer-channels" class="d-flex flex-wrap gap-2 mb-2"></div>
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text">URL da imagem (opcional)</span>
                            <input type="url" id="item-buffer-image" class="form-control" placeholder="https://... (arte pública)">
                        </div>
                        <button class="btn btn-sm btn-primary" onclick="scheduleToBuffer()"><i class="bi bi-calendar-check"></i> Agendar no Buffer</button>
                        <small class="text-muted d-block mt-1">Usa a data/horário do item. Selecione os canais acima.</small>
                        <div id="item-buffer-result" class="small mt-1"></div>
                    </div>

                    <!-- Anexos -->
                    <div class="col-12" id="item-attachments-wrap">
                        <label class="form-label small fw-medium">Anexos (artes, documentos, materiais)</label>
                        <div id="item-attachments" class="d-flex flex-wrap gap-2 mb-2"></div>
                        <!-- Lista de arquivos selecionados antes de salvar (item novo) -->
                        <div id="item-pending-files" class="d-flex flex-wrap gap-2 mb-2"></div>
                        <div class="d-flex gap-2">
                            <input type="file" id="item-file" class="form-control form-control-sm" multiple onchange="onItemFileChange()">
                            <button class="btn btn-sm btn-outline-primary" id="item-file-btn" onclick="uploadItemFile()" style="display:none;"><i class="bi bi-upload"></i></button>
                        </div>
                        <small class="text-muted" id="item-file-hint">Os anexos serão enviados ao salvar a demanda.</small>
                    </div>

                    <!-- Histórico da demanda -->
                    <div class="col-12" id="item-history-wrap" style="display:none;">
                        <hr>
                        <label class="form-label small fw-medium"><i class="bi bi-clock-history"></i> Histórico</label>
                        <div id="item-history" class="small" style="max-height:200px;overflow-y:auto;"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <div class="d-flex gap-2">
                    <button class="btn btn-sm btn-outline-danger" id="item-delete-btn" onclick="deleteItem()" style="display:none;"><i class="bi bi-trash"></i> Excluir</button>
                    <button class="btn btn-sm btn-outline-success" id="item-notify-btn" onclick="notifyResponsible()" style="display:none;" title="Reenviar a notificação ao responsável via WhatsApp"><i class="bi bi-whatsapp"></i> Notificar responsável</button>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <!-- Ações de aprovação (admin) -->
                    <button class="btn btn-sm mkt-btn-warning mkt-approval-action" onclick="requestChanges()" style="display:none;"><i class="bi bi-arrow-counterclockwise"></i> Solicitar ajustes</button>
                    <button class="btn btn-sm mkt-btn-danger mkt-approval-action" onclick="rejectItem()" style="display:none;"><i class="bi bi-x-lg"></i> Rejeitar</button>
                    <button class="btn btn-sm btn-success mkt-approval-action" onclick="approveItem()" style="display:none;"><i class="bi bi-check-lg"></i> Aprovar</button>
                    <!-- Retornar para aprovações (admin): aparece em demandas agendadas,
                         no lugar de "Aprovar". Única forma de devolver à fila de aprovações. -->
                    <button class="btn btn-sm btn-success" id="item-return-approval-btn" onclick="returnToApproval()" style="display:none;"><i class="bi bi-arrow-return-left"></i> Retornar para aprovações</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                    <!-- Salvar padrão (admin) -->
                    <button class="btn btn-sm btn-warning" id="item-retry-btn" onclick="retryPublish()" style="display:none;"><i class="bi bi-arrow-repeat"></i> Tentar publicar novamente</button>
                    <button class="btn btn-sm btn-primary" id="item-save-btn" onclick="saveItem()"><i class="bi bi-check-lg"></i> Salvar</button>
                    <!-- Salvar (marketing): rascunho ou enviar para revisão -->
                    <button class="btn btn-sm btn-outline-secondary" id="item-save-draft-btn" onclick="saveItemAs('rascunho')" style="display:none;"><i class="bi bi-file-earmark"></i> Salvar como rascunho</button>
                    <button class="btn btn-sm btn-primary" id="item-save-review-btn" onclick="saveItemAs('aguardando_aprovacao')" style="display:none;"><i class="bi bi-send"></i> Salvar e enviar para revisão</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Solicitar ajustes (admin) -->
<?php if ($isAdmin): ?>
<div class="modal fade" id="requestChangesModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="rc-modal-title"><i class="bi bi-arrow-counterclockwise text-warning"></i> Solicitar ajustes</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="rc-item-id">
                <label class="form-label small fw-medium" id="rc-notes-label">Descreva os ajustes necessários</label>
                <textarea id="rc-notes" class="form-control form-control-sm" rows="4" placeholder="Ex: ajustar a chamada, revisar a arte, trocar a data..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-sm mkt-btn-warning" id="rc-confirm-btn" onclick="confirmRequestChanges()"><i class="bi bi-send"></i> Enviar solicitação</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Datas comemorativas com IA (admin) -->
<?php if ($isAdmin): ?>
<div class="modal fade" id="holidaysModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="bi bi-stars text-warning"></i> Datas comemorativas</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">A IA identifica as datas comerciais e comemorativas relevantes do <strong>ano inteiro</strong> e insere no calendário. Ao clicar, novas datas são adicionadas e as já existentes são mantidas. Ela não cria briefing nem copy.</p>
                <div class="mb-2">
                    <label class="form-label small fw-medium">Ano</label>
                    <input type="number" id="holiday-year" class="form-control form-control-sm" value="<?= date('Y') ?>" min="2020" max="2100">
                </div>
                <div id="holiday-result" class="small"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                <button class="btn btn-sm btn-primary" id="holiday-gen-btn" onclick="generateHolidays()"><i class="bi bi-stars"></i> Gerar datas do ano</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
let itemModalInstance = null;
let currentItem = null;
let pendingFiles = []; // arquivos selecionados antes de salvar um item novo

function getItemModal() {
    if (!itemModalInstance) itemModalInstance = new bootstrap.Modal(document.getElementById('itemModal'));
    return itemModalInstance;
}

// Abre modal: novo (id null) ou edição. dateStr opcional pré-preenche a data.
function openItemModal(id = null, dateStr = null) {
    resetItemForm();
    if (dateStr) {
        document.getElementById('item-scheduled').value = dateStr + 'T09:00';
    }
    if (id) {
        fetch(`${BASE}marketing/get/${id}`).then(r => r.json()).then(data => {
            if (data.error) { alert(data.error); return; }
            fillItemForm(data.item);
            getItemModal().show();
        });
    } else {
        document.getElementById('item-modal-title').textContent = 'Nova demanda';
        applyRoleUiForNew();
        getItemModal().show();
    }
}

// Abre criação de conteúdo já vinculado a uma data comemorativa
function openHolidayCreate(holidayId, title, dateStr) {
    resetItemForm();
    document.getElementById('item-modal-title').textContent = 'Criar conteúdo para data comemorativa';
    document.getElementById('item-holiday-id').value = holidayId;
    document.getElementById('item-title').value = title;
    document.getElementById('item-scheduled').value = dateStr + 'T09:00';
    applyRoleUiForNew();
    getItemModal().show();
}

function resetItemForm() {
    currentItem = null;
    pendingFiles = [];
    ['item-id','item-holiday-id','item-title','item-scheduled','item-social','item-assigned','item-approver','item-briefing','item-copy'].forEach(f => { const el = document.getElementById(f); if (el) el.value = ''; });
    document.getElementById('item-status').value = 'rascunho';
    document.getElementById('item-post-type').value = 'image';
    const zs = document.getElementById('item-zernio-status'); if (zs) { zs.style.display = 'none'; zs.innerHTML = ''; }
    updateTypeHint(); updateZernioHint();
    const hw = document.getElementById('item-history-wrap'); if (hw) hw.style.display = 'none';
    document.getElementById('item-review-alert').style.display = 'none';
    document.getElementById('item-attachments-wrap').style.display = '';
    document.getElementById('item-attachments').innerHTML = '';
    document.getElementById('item-pending-files').innerHTML = '';
    const bw = document.getElementById('item-buffer-wrap');
    if (bw) bw.style.display = 'none';
    document.getElementById('item-delete-btn').style.display = 'none';
    const dbtn = document.getElementById('item-save-draft-btn'); if (dbtn) dbtn.style.display = 'none';
    const rbtn = document.getElementById('item-save-review-btn'); if (rbtn) rbtn.style.display = 'none';
    const sbtn = document.getElementById('item-save-btn'); if (sbtn) sbtn.style.display = '';
    const nbtn = document.getElementById('item-notify-btn');
    if (nbtn) nbtn.style.display = 'none';
    document.querySelectorAll('.mkt-approval-action').forEach(b => b.style.display = 'none');
    document.getElementById('item-file').value = '';
    document.getElementById('item-file').disabled = false;
    document.getElementById('item-file-btn').style.display = 'none';
    document.getElementById('item-file-hint').style.display = '';
    // Reabilita todos os campos (podem ter sido desabilitados numa edição anterior)
    ['item-title','item-scheduled','item-social','item-zernio','item-post-type','item-assigned','item-approver','item-briefing','item-copy','item-status'].forEach(f => {
        const el = document.getElementById(f); if (el) el.disabled = false;
    });
    document.getElementById('item-file').parentElement.style.display = '';
}

// Seleção de arquivos: se item novo, acumula em pendingFiles; se edição, mostra botão de upload
function onItemFileChange() {
    const id = document.getElementById('item-id').value;
    const input = document.getElementById('item-file');
    if (id) {
        // Edição: envia imediatamente
        uploadItemFile();
        return;
    }
    // Novo: acumula arquivos para enviar após salvar
    for (const f of input.files) pendingFiles.push(f);
    input.value = '';
    renderPendingFiles();
}

function renderPendingFiles() {
    const box = document.getElementById('item-pending-files');
    if (!pendingFiles.length) { box.innerHTML = ''; return; }
    box.innerHTML = pendingFiles.map((f, i) => {
        const isImg = /\.(jpg|jpeg|png|gif|webp)$/i.test(f.name);
        const icon = isImg ? 'bi-file-earmark-image' : 'bi-file-earmark-text';
        return `<div class="d-flex align-items-center gap-2 border rounded p-1 pe-2" style="background:#f0faf8;">
            <i class="bi ${icon}" style="font-size:1.2rem;color:#00997D;"></i>
            <span class="small text-truncate" style="max-width:140px;">${escapeHtml(f.name)}</span>
            <button class="btn btn-sm btn-link text-danger p-0" onclick="removePendingFile(${i})"><i class="bi bi-x-lg"></i></button>
        </div>`;
    }).join('');
}

function removePendingFile(i) {
    pendingFiles.splice(i, 1);
    renderPendingFiles();
}

// UI para novo item conforme papel
function applyRoleUiForNew() {
    const assignedWrap = document.getElementById('item-assigned-wrap');
    const approverWrap = document.getElementById('item-approver-wrap');
    if (IS_ADMIN) {
        assignedWrap.style.display = '';
        document.querySelector('.mkt-marketing-only').style.display = 'none';
    } else {
        // marketing: sempre responsável; oculta seletor
        assignedWrap.style.display = 'none';
        document.querySelector('.mkt-marketing-only').style.display = '';
    }
    // Aprovador (sempre um admin): marketing e admin podem escolher.
    if (approverWrap) {
        approverWrap.style.display = '';
        document.getElementById('item-approver').disabled = false;
    }
    // Status: liberado para todos (admin e marketing). Os botões de salvar do
    // marketing definem o destino, mas o select fica editável.
    document.getElementById('item-status').disabled = false;
    toggleApproveOption();
    // Botões de salvar por papel
    const saveBtn = document.getElementById('item-save-btn');
    const draftBtn = document.getElementById('item-save-draft-btn');
    const reviewBtn = document.getElementById('item-save-review-btn');
    if (IS_ADMIN) {
        saveBtn.style.display = '';
        if (draftBtn) draftBtn.style.display = 'none';
        if (reviewBtn) reviewBtn.style.display = 'none';
    } else {
        saveBtn.style.display = 'none';
        if (draftBtn) draftBtn.style.display = '';
        if (reviewBtn) reviewBtn.style.display = '';
    }
    toggleApproveOption();
    applyActionButtons();
}

const TYPE_HINTS = {
    image: 'Anexe 1 imagem.',
    carousel: 'Anexe de 2 a 20 imagens/vídeos, na ordem desejada.',
    video: 'Anexe 1 vídeo (no Instagram será publicado como Reels).',
    story: 'Anexe 1 imagem ou vídeo vertical (9:16). Story não mostra legenda.',
    reel: 'Anexe 1 vídeo vertical (9:16).',
    short: 'Anexe 1 vídeo vertical de até 3 minutos.',
    document: 'Anexe 1 PDF, PPT ou DOC (LinkedIn).'
};
function updateTypeHint() {
    const h = document.getElementById('item-type-hint');
    if (h) h.textContent = TYPE_HINTS[document.getElementById('item-post-type').value] || '';
}
function updateZernioHint() {
    const sel = document.getElementById('item-zernio'), h = document.getElementById('item-zernio-hint');
    if (!sel || !h || sel.tagName !== 'SELECT') return;
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) { h.textContent = ''; return; }
    h.textContent = opt.dataset.approval === '1' ? 'Esta conta exige aprovação antes de publicar.' : 'Esta conta publica sem aprovação: ao enviar, já fica agendado.';
}
document.addEventListener('change', e => { if (e.target && e.target.id === 'item-zernio') updateZernioHint(); });

// Botões conforme o estado do item: rascunho/rejeitado/ajustes/falha = salvar rascunho
// ou salvar e enviar; aguardando aprovação = só salvar conteúdo; pós-aprovação = só leitura.
function applyActionButtons() {
    const it = currentItem;
    const st = it ? it.status : 'rascunho';
    const canManage = !it || it.can_manage;
    const editable = !['aguardando_aprovacao', 'aprovado', 'agendado', 'publicado', 'arquivado'].includes(st);
    const saveBtn = document.getElementById('item-save-btn');
    const draftBtn = document.getElementById('item-save-draft-btn');
    const reviewBtn = document.getElementById('item-save-review-btn');
    const retryBtn = document.getElementById('item-retry-btn');
    draftBtn.style.display = (canManage && editable) ? '' : 'none';
    reviewBtn.style.display = (canManage && editable) ? '' : 'none';
    reviewBtn.innerHTML = '<i class="bi bi-send"></i> Salvar e enviar';
    saveBtn.style.display = (it && canManage && st === 'aguardando_aprovacao') ? '' : 'none';
    if (retryBtn) retryBtn.style.display = (it && canManage && st === 'falhou') ? '' : 'none';
    // Pós-aprovação: campos em leitura (alterar exige devolver para aprovação/ajustes)
    const lock = ['aprovado', 'agendado', 'publicado'].includes(st);
    ['item-title','item-scheduled','item-zernio','item-post-type','item-copy'].forEach(f => {
        const el = document.getElementById(f); if (el) el.disabled = lock || (it && !canManage);
    });
    const fileRow = document.getElementById('item-file').parentElement;
    if (it) fileRow.style.display = (canManage && !lock) ? '' : 'none';
}

// Bloco de status da Zernio dentro do modal
function renderZernioStatus(it) {
    const box = document.getElementById('item-zernio-status');
    if (!box) return;
    let html = '';
    if (it.status === 'falhou' && it.zernio_error) {
        html = `<div class="alert alert-danger py-2 px-3 small mb-0"><i class="bi bi-exclamation-octagon"></i> <strong>Falha ao publicar:</strong> ${escapeHtml(it.zernio_error)}</div>`;
    } else if (it.status === 'agendado') {
        html = `<div class="alert alert-primary py-2 px-3 small mb-0"><i class="bi bi-calendar-check"></i> Programado para publicação automática via Zernio.</div>`;
    } else if (it.status === 'publicado') {
        html = `<div class="alert alert-success py-2 px-3 small mb-0"><i class="bi bi-send-check"></i> Publicado${it.zernio_url ? ` — <a href="${escapeAttr(it.zernio_url)}" target="_blank" rel="noopener">ver post</a>` : ''}.</div>`;
    } else if (it.approval_type) {
        const who = it.approval_type === 'dispensada' ? 'Conta sem exigência de aprovação' : `${it.approval_type === 'massa' ? 'Aprovado em massa' : 'Aprovado'}${it.approved_by_name ? ' por ' + escapeHtml(it.approved_by_name) : ''}`;
        html = `<div class="small text-muted"><i class="bi bi-patch-check"></i> ${who}.</div>`;
    }
    box.innerHTML = html;
    box.style.display = html ? '' : 'none';
}

// Esconde opções "Aprovado" e "Rejeitado" do select para não-admin (decisão do admin)
function toggleApproveOption() {
    const approve = document.querySelector('#item-status .opt-approve');
    if (approve) approve.style.display = IS_ADMIN ? '' : 'none';
    const reject = document.querySelector('#item-status .opt-reject');
    if (reject) reject.style.display = IS_ADMIN ? '' : 'none';
}

// Mostrar/ocultar seção do Buffer baseado no status selecionado
document.getElementById('item-status').addEventListener('change', function() {
    const bufferWrap = document.getElementById('item-buffer-wrap');
    if (['aprovado', 'agendado', 'publicado'].includes(this.value)) {
        bufferWrap.style.display = '';
        loadBufferChannels();
    } else {
        bufferWrap.style.display = 'none';
    }
});

function fillItemForm(it) {
    currentItem = it;
    document.getElementById('item-modal-title').textContent = 'Editar demanda';
    document.getElementById('item-id').value = it.id;
    document.getElementById('item-holiday-id').value = it.holiday_id || '';
    document.getElementById('item-title').value = it.title || '';
    document.getElementById('item-scheduled').value = it.scheduled_at ? it.scheduled_at.replace(' ', 'T').slice(0,16) : '';
    document.getElementById('item-social').value = it.social_network || '';
    document.getElementById('item-assigned').value = it.assigned_to || '';
    const apprEl = document.getElementById('item-approver'); if (apprEl) apprEl.value = it.approver_id || '';
    document.getElementById('item-briefing').value = it.briefing || '';
    document.getElementById('item-copy').value = it.copy || '';
    document.getElementById('item-status').value = it.status || 'ideia';
    const zSel = document.getElementById('item-zernio'); if (zSel) zSel.value = it.zernio_account_id || '';
    document.getElementById('item-post-type').value = it.post_type || 'image';
    updateTypeHint(); updateZernioHint();
    toggleApproveOption();

    const canManage = it.can_manage;
    // Responsável: só admin altera
    document.getElementById('item-assigned-wrap').style.display = IS_ADMIN ? '' : 'none';
    document.querySelector('.mkt-marketing-only').style.display = 'none';
    // Data: só admin altera
    document.getElementById('item-scheduled').disabled = !IS_ADMIN;

    // Campos de conteúdo: editáveis por quem gerencia (marketing responsável ou admin).
    ['item-title','item-social','item-briefing','item-copy'].forEach(f => document.getElementById(f).disabled = !canManage);
    // Após a aprovação, Marketing não pode devolver a demanda a etapas anteriores.
    // O backend também valida essa regra para cobrir requisições antigas ou manipuladas.
    const isApproved = it.status === 'aprovado';
    document.getElementById('item-status').disabled = !canManage || (!IS_ADMIN && isApproved);

    // Botões de salvar conforme o papel
    const saveBtn = document.getElementById('item-save-btn');
    const draftBtn = document.getElementById('item-save-draft-btn');
    const reviewBtn = document.getElementById('item-save-review-btn');
    if (IS_ADMIN) {
        saveBtn.style.display = canManage ? '' : 'none';
        if (draftBtn) draftBtn.style.display = 'none';
        if (reviewBtn) reviewBtn.style.display = 'none';
    } else {
        // Marketing: uma demanda aprovada não pode ser salva como rascunho ou reenviada
        // para revisão. Caso precise ser reaberta, o admin deve solicitar ajustes.
        saveBtn.style.display = 'none';
        if (draftBtn) draftBtn.style.display = canManage && !isApproved ? '' : 'none';
        if (reviewBtn) reviewBtn.style.display = canManage && !isApproved ? '' : 'none';
    }
    document.getElementById('item-delete-btn').style.display = canManage ? '' : 'none';

    // Alerta de ajustes
    if (it.review_notes) {
        document.getElementById('item-review-notes').textContent = it.review_notes;
        document.getElementById('item-review-alert').style.display = '';
    }

    // Botão "Notificar responsável" (fallback manual): visível para quem gerencia
    // quando houver um responsável definido na demanda.
    const notifyBtn = document.getElementById('item-notify-btn');
    if (notifyBtn) notifyBtn.style.display = (canManage && it.assigned_to) ? '' : 'none';

    // Ações de aprovação (admin), conforme a fase da demanda.
    const returnApprovalBtn = document.getElementById('item-return-approval-btn');
    const approveBtn = document.querySelector('.mkt-approval-action[onclick="approveItem()"]');
    const rejectBtn = document.querySelector('.mkt-approval-action[onclick="rejectItem()"]');
    const requestChangesBtn = document.querySelector('.mkt-approval-action[onclick="requestChanges()"]');
    // Começa tudo oculto e liga só o que faz sentido para o status atual.
    document.querySelectorAll('.mkt-approval-action').forEach(b => b.style.display = 'none');
    if (returnApprovalBtn) returnApprovalBtn.style.display = 'none';

    if (IS_ADMIN) {
        // Fase de avaliação: pode solicitar ajustes, rejeitar ou aprovar.
        const evaluatingStatuses = ['ideia', 'em_producao', 'aguardando_aprovacao'];
        if (evaluatingStatuses.includes(it.status)) {
            if (requestChangesBtn) requestChangesBtn.style.display = '';
            if (rejectBtn) rejectBtn.style.display = '';
            if (approveBtn) approveBtn.style.display = '';
        } else if (it.status === 'aprovado') {
            // Aprovada: só pode ser reaberta via "Solicitar ajustes" (volta para produção).
            if (requestChangesBtn) requestChangesBtn.style.display = '';
        } else if (it.status === 'agendado') {
            // Agendada: já passou da aprovação. A ÚNICA ação disponível é
            // "Retornar para aprovações" (devolve a demanda para a fila de aprovações).
            if (returnApprovalBtn) returnApprovalBtn.style.display = '';
        }
    }

    // Agendamento no Buffer: disponível quando aprovado/agendado
    const bufferWrap = document.getElementById('item-buffer-wrap');
    if (['aprovado', 'agendado', 'publicado'].includes(it.status) && !it.zernio_account_id) {
        bufferWrap.style.display = '';
        loadBufferChannels();
        document.getElementById('item-buffer-result').innerHTML = '';
    } else {
        bufferWrap.style.display = 'none';
    }

    // Anexos (item existente: upload direto)
    document.getElementById('item-attachments-wrap').style.display = '';
    document.getElementById('item-pending-files').innerHTML = '';
    document.getElementById('item-file-hint').style.display = 'none';
    document.getElementById('item-file').disabled = !canManage;
    document.getElementById('item-file').parentElement.style.display = canManage ? '' : 'none';
    renderAttachments(it.attachments || []);

    // Aprovador (sempre um admin): quem gerencia a demanda pode escolher.
    const apprWrap = document.getElementById('item-approver-wrap');
    if (apprWrap) {
        apprWrap.style.display = '';
        document.getElementById('item-approver').disabled = !canManage;
    }

    // Histórico da demanda
    renderHistory(it.history || []);
    renderZernioStatus(it);
    applyActionButtons();
}

const MKT_HISTORY_LABELS = {
    created: '📝 Criada', updated: '✏️ Atualizada', submitted: '📤 Enviada p/ aprovação',
    changes_requested: '🔄 Ajustes solicitados', approved: '✅ Aprovada', rejected: '❌ Rejeitada',
    adjusted: '🛠️ Ajustes realizados'
};

function renderHistory(history) {
    const wrap = document.getElementById('item-history-wrap');
    const box = document.getElementById('item-history');
    if (!wrap || !box) return;
    if (!history.length) { wrap.style.display = 'none'; return; }
    wrap.style.display = '';
    box.innerHTML = history.map(h => {
        const label = MKT_HISTORY_LABELS[h.action] || h.action;
        const when = h.created_at ? new Date(h.created_at.replace(' ', 'T')).toLocaleString('pt-BR') : '';
        const who = h.user_name ? ` — ${escapeHtml(h.user_name)}` : '';
        const notes = h.notes ? `<div class="text-muted" style="white-space:pre-wrap;">${escapeHtml(h.notes)}</div>` : '';
        return `<div class="border-start ps-2 mb-2" style="border-width:3px !important;border-color:#00997D !important;">
            <div class="fw-medium">${label}${who}</div>
            <div class="text-muted" style="font-size:0.72rem;">${when}</div>
            ${notes}
        </div>`;
    }).join('');
}

function renderAttachments(atts) {
    const box = document.getElementById('item-attachments');
    if (!atts.length) { box.innerHTML = '<span class="text-muted small">Nenhum anexo.</span>'; return; }
    box.innerHTML = atts.map(a => {
        const isImg = /\.(jpg|jpeg|png|gif|webp)$/i.test(a.file_name);
        const thumb = isImg
            ? `<img src="${BASE + a.file_path}" style="width:46px;height:46px;object-fit:cover;border-radius:6px;">`
            : `<i class="bi bi-file-earmark-text" style="font-size:1.4rem;color:#00997D;"></i>`;
        const canDel = currentItem && currentItem.can_manage;
        return `<div class="d-flex align-items-center gap-2 border rounded p-1 pe-2" style="background:#fafbfc;">
            <a href="${BASE + a.file_path}" target="_blank">${thumb}</a>
            <span class="small text-truncate" style="max-width:120px;">${escapeHtml(a.file_name)}</span>
            ${canDel ? `<button class="btn btn-sm btn-link text-danger p-0" onclick="deleteAttachment(${a.id})"><i class="bi bi-x-lg"></i></button>` : ''}
        </div>`;
    }).join('');
}

// Monta o payload do salvamento.
// IMPORTANTE: o campo "status" só é enviado quando includeStatus === true, ou seja,
// numa mudança de status EXPLÍCITA (enviar para revisão, salvar como rascunho, ou o
// admin realmente alterando o select). Edições comuns de conteúdo NÃO reenviam o
// status, evitando que uma tela desatualizada sobrescreva o status atual da demanda
// (ex.: regravar "aguardando_aprovacao" por cima de um "aprovado").
function collectItemPayload(includeStatus) {
    const fd = new FormData();
    fd.append('title', document.getElementById('item-title').value.trim());
    fd.append('scheduled_at', document.getElementById('item-scheduled').value.replace('T', ' '));
    fd.append('social_network', document.getElementById('item-social').value);
    fd.append('zernio_account_id', document.getElementById('item-zernio').value);
    fd.append('post_type', document.getElementById('item-post-type').value);
    fd.append('briefing', document.getElementById('item-briefing').value);
    fd.append('copy', document.getElementById('item-copy').value);
    if (includeStatus === true) {
        fd.append('status', document.getElementById('item-status').value);
    }
    if (IS_ADMIN) {
        fd.append('assigned_to', document.getElementById('item-assigned').value);
    }
    // Aprovador pode ser definido por quem gerencia (marketing ou admin)
    fd.append('approver_id', document.getElementById('item-approver').value);
    const hid = document.getElementById('item-holiday-id').value;
    if (hid) fd.append('holiday_id', hid);
    return fd;
}

// Salvar do marketing com destino explícito: 'rascunho' ou 'aguardando_aprovacao'.
function saveItemAs(targetStatus) {
    const title = document.getElementById('item-title').value.trim();
    if (!title) { alert('Informe o título.'); return; }

    if (targetStatus === 'aguardando_aprovacao') {
        return saveAndSubmit();
    }
    // Rascunho: mudança de status explícita.
    document.getElementById('item-status').value = targetStatus;
    saveItem(true);
}

// Salva o conteúdo, envia os anexos pendentes e dispara o envio (aprovação ou publicação direta).
function saveAndSubmit() {
    if (!document.getElementById('item-title').value.trim()) { alert('Informe o título.'); return; }
    if (!document.getElementById('item-scheduled').value) { alert('Informe a data e o horário da publicação.'); return; }
    if (!document.getElementById('item-zernio').value) { alert('Selecione a conta onde o post será publicado.'); return; }
    const id = document.getElementById('item-id').value;
    const btns = ['item-save-draft-btn', 'item-save-review-btn'].map(i => document.getElementById(i));
    btns.forEach(b => b.disabled = true);
    const done = () => btns.forEach(b => b.disabled = false);

    // Novo item é criado como rascunho; o envio muda o status depois de validar a mídia.
    persistItem(id, !id).then(itemId => {
        return fetch(`${BASE}marketing/submit/${itemId}`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
            .then(r => r.json()).then(data => {
                done();
                if (data.error) {
                    alert('Salvo como rascunho, mas não foi enviado: ' + data.error);
                    if (!id) { currentItem = null; }
                    getItemModal().hide(); afterItemChange();
                    return;
                }
                if (data.auto_approved) {
                    alert(data.publish_error
                        ? 'Aprovado automaticamente, mas a publicação na Zernio falhou: ' + data.publish_error
                        : 'Conta sem exigência de aprovação: publicação programada na Zernio.');
                } else {
                    alert('Enviado para aprovação.');
                }
                getItemModal().hide(); afterItemChange();
            });
    }).catch(e => { done(); alert(e.message || 'Erro ao salvar.'); });
}

// Cria/atualiza o item e envia anexos pendentes. Resolve com o id do item.
function persistItem(id, sendStatus) {
    const url = id ? `${BASE}marketing/update/${id}` : `${BASE}marketing/create`;
    return fetch(url, { method: 'POST', body: collectItemPayload(sendStatus === true || !id), headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => {
            if (data.error) throw new Error(data.error);
            const itemId = id || data.item.id;
            if (pendingFiles.length) return uploadPendingFiles(itemId).then(() => itemId);
            return itemId;
        });
}

function retryPublish() {
    const id = document.getElementById('item-id').value;
    if (!id) return;
    fetch(`${BASE}marketing/retryPublish/${id}`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.error) { alert(data.error); return; }
            getItemModal().hide(); afterItemChange();
        });
}

function saveItem(skipDraftGuard) {
    const title = document.getElementById('item-title').value.trim();
    if (!title) { alert('Informe o título.'); return; }
    const id = document.getElementById('item-id').value;
    const statusSel = document.getElementById('item-status');
    const status = statusSel.value;
    if (skipDraftGuard === true) {
        // Chamado por saveItemAs — mudança de status explícita; envia o status.
        return doSaveItem(id, true);
    }

    // Salvamento comum do admin: só envia o status quando ele foi REALMENTE alterado
    // em relação ao valor carregado. Editar apenas conteúdo não reenvia o status,
    // preservando o estado atual da demanda no servidor.
    const statusChanged = !currentItem || status !== currentItem.status;

    // Regra (marketing): sem imagem, só pode salvar como rascunho.
    const needsImage = ['em_producao','aguardando_aprovacao','aprovado','agendado','publicado'].includes(status);
    if (!IS_ADMIN && needsImage) {
        const hasExisting = currentItem && currentItem.has_image;
        const hasNewImg = pendingFiles.some(f => /\.(jpe?g|png|gif|webp|bmp|svg)$/i.test(f.name));
        if (!hasExisting && !hasNewImg) {
            if (!confirm('Esta demanda ainda não tem imagem. Sem imagem só é possível salvar como RASCUNHO. Deseja salvar como rascunho?')) return;
            statusSel.value = 'rascunho';
            return doSaveItem(id, true);
        }
    }

    doSaveItem(id, statusChanged);
}

// Executa o salvamento (create/update) + upload dos anexos pendentes.
// includeStatus indica se o campo "status" deve ir no payload (mudança explícita).
// Na CRIAÇÃO o status é sempre enviado (define o status inicial da nova demanda).
function doSaveItem(id, includeStatus) {
    const url = id ? `${BASE}marketing/update/${id}` : `${BASE}marketing/create`;
    const sendStatus = includeStatus === true || !id;

    fetch(url, { method: 'POST', body: collectItemPayload(sendStatus), headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => {
            if (data.error) { alert(data.error); return; }
            if (!id && pendingFiles.length) {
                // Envia os anexos selecionados antes de salvar
                uploadPendingFiles(data.item.id).then(() => { getItemModal().hide(); afterItemChange(); });
            } else {
                getItemModal().hide();
                afterItemChange();
            }
        });
}

// Faz upload sequencial dos arquivos para o item (usa pendingFiles se não vier lista)
function uploadPendingFiles(itemId, files = null) {
    if (files === null) { files = pendingFiles.slice(); pendingFiles = []; }
    return files.reduce((chain, f) => chain.then(() => {
        const fd = new FormData();
        fd.append('file', f);
        return fetch(`${BASE}marketing/upload/${itemId}`, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
            .then(r => r.json());
    }), Promise.resolve());
}

function approveItem() {
    const id = document.getElementById('item-id').value;
    if (!id) return;
    fetch(`${BASE}marketing/approve/${id}`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.error) { alert(data.error); return; }
            getItemModal().hide();
            afterItemChange();
        });
}

// Retorna uma demanda aprovada para a fila de aprovações (ação explícita, somente admin).
function returnToApproval() {
    const id = document.getElementById('item-id').value;
    if (!id) return;
    if (!confirm('Retornar esta demanda para a fila de aprovações?')) return;
    fetch(`${BASE}marketing/returnToApproval/${id}`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.error) { alert(data.error); return; }
            getItemModal().hide();
            afterItemChange();
        });
}

let requestChangesModalInstance = null;
let rcMode = 'ajustes'; // 'ajustes' ou 'rejeitar'

function requestChanges() {
    openRcModal('ajustes');
}

function rejectItem() {
    openRcModal('rejeitar');
}

function openRcModal(mode) {
    const id = document.getElementById('item-id').value;
    if (!id) return;
    rcMode = mode;
    document.getElementById('rc-item-id').value = id;
    document.getElementById('rc-notes').value = '';

    const title = document.getElementById('rc-modal-title');
    const confirmBtn = document.getElementById('rc-confirm-btn');
    const notesLabel = document.getElementById('rc-notes-label');
    if (mode === 'rejeitar') {
        title.innerHTML = '<i class="bi bi-x-circle text-danger"></i> Rejeitar conteúdo';
        confirmBtn.className = 'btn btn-sm mkt-btn-danger';
        confirmBtn.innerHTML = '<i class="bi bi-x-lg"></i> Rejeitar';
        notesLabel.textContent = 'Motivo da rejeição (opcional)';
    } else {
        title.innerHTML = '<i class="bi bi-arrow-counterclockwise text-warning"></i> Solicitar ajustes';
        confirmBtn.className = 'btn btn-sm mkt-btn-warning';
        confirmBtn.innerHTML = '<i class="bi bi-send"></i> Enviar solicitação';
        notesLabel.textContent = 'Descreva os ajustes necessários';
    }

    if (!requestChangesModalInstance) requestChangesModalInstance = new bootstrap.Modal(document.getElementById('requestChangesModal'));
    requestChangesModalInstance.show();
}

function confirmRequestChanges() {
    const id = document.getElementById('rc-item-id').value;
    const notes = document.getElementById('rc-notes').value.trim();
    if (!id) return;
    // Ajustes exige texto; rejeição o motivo é opcional
    if (rcMode === 'ajustes' && !notes) { document.getElementById('rc-notes').focus(); return; }

    const endpoint = rcMode === 'rejeitar' ? 'reject' : 'requestChanges';
    const btn = document.getElementById('rc-confirm-btn');
    btn.disabled = true;
    const fd = new FormData();
    fd.append('review_notes', notes);
    fetch(`${BASE}marketing/${endpoint}/${id}`, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            btn.disabled = false;
            if (data.error) { alert(data.error); return; }
            if (requestChangesModalInstance) requestChangesModalInstance.hide();
            getItemModal().hide();
            afterItemChange();
        })
        .catch(() => { btn.disabled = false; });
}

// Reenvia manualmente ao responsável a notificação da demanda via WhatsApp.
// Fallback para quando o disparo automático não ocorreu. A mensagem é montada
// no backend conforme o status atual da demanda.
function notifyResponsible() {
    const id = document.getElementById('item-id').value;
    if (!id) return;
    if (!confirm('Reenviar a notificação desta demanda para o responsável via WhatsApp?')) return;

    const btn = document.getElementById('item-notify-btn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enviando...'; }
    fetch(`${BASE}marketing/notifyResponsible/${id}`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-whatsapp"></i> Notificar responsável'; }
            if (data.error) { alert(data.error); return; }
            alert('Notificação enviada ao responsável via WhatsApp.');
        })
        .catch(() => {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-whatsapp"></i> Notificar responsável'; }
            alert('Erro ao enviar a notificação.');
        });
}

function deleteItem() {
    const id = document.getElementById('item-id').value;
    if (!id || !confirm('Excluir esta demanda?')) return;
    fetch(`${BASE}marketing/delete/${id}`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.error) { alert(data.error); return; }
            getItemModal().hide();
            afterItemChange();
        });
}

function uploadItemFile() {
    const id = document.getElementById('item-id').value;
    const input = document.getElementById('item-file');
    if (!id || !input.files.length) return;
    uploadPendingFiles(id, Array.from(input.files)).then(() => {
        input.value = '';
        fetch(`${BASE}marketing/get/${id}`).then(r => r.json()).then(d => { currentItem = d.item; renderAttachments(d.item.attachments || []); });
    });
}

function deleteAttachment(attId) {
    if (!confirm('Remover anexo?')) return;
    fetch(`${BASE}marketing/deleteAttachment/${attId}`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.error) { alert(data.error); return; }
            const id = document.getElementById('item-id').value;
            fetch(`${BASE}marketing/get/${id}`).then(r => r.json()).then(d => { currentItem = d.item; renderAttachments(d.item.attachments || []); });
        });
}

// ===== Integração Buffer (agendamento social) =====
let bufferChannelsCache = null;

function loadBufferChannels() {
    const box = document.getElementById('item-buffer-channels');
    const render = (channels) => {
        if (!channels.length) {
            box.innerHTML = '<span class="text-muted small">Nenhum canal. Sincronize em Métricas Sociais.</span>';
            return;
        }
        box.innerHTML = channels.map(c => `
            <label class="d-inline-flex align-items-center gap-1 border rounded px-2 py-1" style="cursor:pointer;font-size:0.78rem;user-select:none;">
                <input type="checkbox" class="form-check-input buffer-channel-cb" value="${c.channel_id}" style="width:16px;height:16px;margin:0;">
                <i class="bi bi-${bufferIcon(c.service)}"></i> ${escapeHtml(c.name || c.service)}
            </label>`).join('');
    };
    if (bufferChannelsCache) { render(bufferChannelsCache); return; }
    fetch(`${BASE}buffer/channels`).then(r => r.json()).then(data => {
        bufferChannelsCache = data.channels || [];
        render(bufferChannelsCache);
    });
}

function bufferIcon(service) {
    const map = { instagram:'instagram', facebook:'facebook', linkedin:'linkedin', twitter:'twitter-x', youtube:'youtube', tiktok:'tiktok', pinterest:'pinterest' };
    return map[service] || 'share';
}

let bufferScheduling = false;
function scheduleToBuffer() {
    // Guarda de reentrância: evita disparar múltiplas requisições em paralelo
    // (duplo clique, Enter, etc.) que estouram o rate limit do Buffer.
    if (bufferScheduling) return;

    const id = document.getElementById('item-id').value;
    const channels = Array.from(document.querySelectorAll('.buffer-channel-cb:checked')).map(cb => cb.value);
    const result = document.getElementById('item-buffer-result');
    const btn = document.querySelector('[onclick="scheduleToBuffer()"]');
    if (!channels.length) { result.innerHTML = '<span class="text-danger">Selecione ao menos um canal.</span>'; return; }

    // Se é nova demanda (sem ID), avisar que precisa salvar primeiro
    if (!id) {
        result.innerHTML = '<span class="text-danger">Salve a demanda primeiro antes de agendar no Buffer.</span>';
        return;
    }

    const text = document.getElementById('item-copy').value.trim() || document.getElementById('item-title').value.trim();
    const dueAt = document.getElementById('item-scheduled').value;
    const imageUrl = document.getElementById('item-buffer-image').value.trim();

    const fd = new FormData();
    fd.append('marketing_item_id', id);
    fd.append('text', text);
    fd.append('channel_ids', channels.join(','));
    if (dueAt) fd.append('due_at', dueAt.replace('T', ' '));
    if (imageUrl) fd.append('image_url', imageUrl);

    // Desabilitar botão para evitar cliques duplos
    bufferScheduling = true;
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Agendando...'; }
    result.innerHTML = '<span class="text-muted">Agendando no Buffer, aguarde...</span>';
    fetch(`${BASE}buffer/schedule`, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            if (data.error) { result.innerHTML = `<span class="text-danger">${data.error}</span>`; return; }
            const simBadge = data.simulated ? ' <span class="badge bg-warning text-dark">MODO TESTE</span>' : '';
            if (data.message) {
                result.innerHTML = `<div class="alert alert-success small py-2 px-3 mb-0 mt-1"><i class="bi bi-check-circle"></i> ${data.message}${simBadge}</div>`;
            } else if (data.simulated) {
                result.innerHTML = `<div class="alert alert-warning small py-2 px-3 mb-0 mt-1"><i class="bi bi-check-circle"></i> Fluxo validado: ${data.created} publicação(ões) simulada(s) com sucesso (não foram enviadas às redes).${simBadge}</div>`;
            } else {
                result.innerHTML = `<span class="text-success"><i class="bi bi-check-circle"></i> ${data.created} publicação(ões) agendada(s) no Buffer com sucesso!</span>`;
            }
            // Marca o item como agendado
            const fd2 = new FormData();
            fd2.append('status', 'agendado');
            fetch(`${BASE}marketing/update/${id}`, { method: 'POST', body: fd2, headers: {'X-Requested-With':'XMLHttpRequest'} })
                .then(() => afterItemChange());
        })
        .catch(() => { result.innerHTML = '<span class="text-danger">Erro na requisição.</span>'; })
        .finally(() => { bufferScheduling = false; if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-calendar-check"></i> Agendar no Buffer'; } });
}

// Recarrega a aba ativa após mudanças
function afterItemChange() {
    const active = document.querySelector('#mkt-tabs .nav-link.active');
    const tab = active ? active.dataset.tab : 'calendario';
    if (tab === 'calendario') loadCalendar();
    else if (tab === 'painel') loadBoard();
    else if (tab === 'relatorio') loadReport();
    else loadItems(tab);
    refreshApprovalCount();
}

<?php if ($isAdmin): ?>
function openHolidaysModal() {
    document.getElementById('holiday-result').innerHTML = '';
    new bootstrap.Modal(document.getElementById('holidaysModal')).show();
}

function generateHolidays() {
    const btn = document.getElementById('holiday-gen-btn');
    const result = document.getElementById('holiday-result');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Gerando ano inteiro...';
    result.innerHTML = '<span class="text-muted">Consultando a IA, isso pode levar alguns segundos...</span>';
    const fd = new FormData();
    fd.append('year', document.getElementById('holiday-year').value);
    fetch(`${BASE}marketing/generateHolidays`, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json()).then(data => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-stars"></i> Gerar datas do ano';
            if (data.error) { result.innerHTML = `<span class="text-danger">${data.error}</span>`; return; }
            const parts = [`<i class="bi bi-check-circle"></i> ${data.inserted} nova(s) data(s) adicionada(s) em ${data.year}.`];
            if (data.skipped) parts.push(`${data.skipped} já existiam.`);
            result.innerHTML = `<span class="text-success">${parts.join(' ')}</span>`;
            loadCalendar();
        })
        .catch(() => { btn.disabled = false; btn.innerHTML = '<i class="bi bi-stars"></i> Gerar datas do ano'; result.innerHTML = '<span class="text-danger">Erro na requisição.</span>'; });
}

// ===== Avisos de aprovação (admin) =====
function openAlertsModal() {
    alertsMsg('');
    bootstrap.Modal.getOrCreateInstance(document.getElementById('alertsModal')).show();
    fetch(`${BASE}marketing/approvalAlerts`, { headers: {'X-Requested-With':'XMLHttpRequest'} }).then(r => r.json()).then(renderAlerts)
        .catch(() => alertsMsg('Não foi possível carregar.', 'danger'));
}
function alertsMsg(t, cls) { const el = document.getElementById('alerts-msg'); el.className = 'small text-' + (cls || 'muted'); el.textContent = t; }
function renderAlerts(d) {
    if (d.error) { alertsMsg(d.error, 'danger'); return; }
    document.getElementById('alerts-reminders').checked = d.reminders;
    document.getElementById('alerts-list').innerHTML = d.admins.map(a => `
        <div class="form-check mb-2">
            <input class="form-check-input alerts-admin" type="checkbox" id="al-${a.id}" value="${a.id}" ${a.receives ? 'checked' : ''}>
            <label class="form-check-label small" for="al-${a.id}">${escapeHtml(a.name)}
                ${a.phone ? `<span class="text-muted">${escapeHtml(a.phone)}</span>` : '<span class="text-danger">sem telefone: não recebe. Cadastre em Minha Conta ou no cadastro do usuário.</span>'}</label>
        </div>`).join('');
}
function saveAlerts() {
    const fd = new FormData();
    document.querySelectorAll('.alerts-admin:checked').forEach(c => fd.append('recipients[]', c.value));
    if (document.getElementById('alerts-reminders').checked) fd.append('reminders', '1');
    fetch(`${BASE}marketing/approvalAlerts`, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} }).then(r => r.json())
        .then(d => { if (d.error) { alertsMsg(d.error, 'danger'); return; } renderAlerts(d); alertsMsg('Salvo.', 'success'); })
        .catch(() => alertsMsg('Erro de conexão. Tente de novo.', 'danger'));
}
function testAlert(btn) {
    btn.disabled = true; alertsMsg('Enviando o teste…');
    fetch(`${BASE}marketing/testApprovalAlert`, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} }).then(r => r.json())
        .then(d => alertsMsg(d.error || 'Teste enviado. Confira o seu WhatsApp.', d.error ? 'danger' : 'success'))
        .catch(() => alertsMsg('Erro de conexão. Tente de novo.', 'danger'))
        .finally(() => { btn.disabled = false; });
}

// ===== Contas Zernio (admin) =====
let zernioModalInstance = null;
function openZernioModal() {
    if (!zernioModalInstance) zernioModalInstance = new bootstrap.Modal(document.getElementById('zernioModal'));
    document.getElementById('zernio-msg').innerHTML = '';
    loadZernioOverview();
    zernioModalInstance.show();
}
function zernioPost(url, fd) {
    return fetch(`${BASE}${url}`, { method: 'POST', body: fd || new FormData(), headers: {'X-Requested-With':'XMLHttpRequest'} }).then(r => r.json());
}
function zMsg(html, cls) { document.getElementById('zernio-msg').innerHTML = `<div class="alert alert-${cls || 'info'} py-2 small mb-2">${html}</div>`; }
function loadZernioOverview() {
    fetch(`${BASE}zernio/overview`, { headers: {'X-Requested-With':'XMLHttpRequest'} }).then(r => r.json()).then(d => {
        const box = document.getElementById('zernio-list');
        if (d.error) { box.innerHTML = `<div class="text-danger small">${escapeHtml(d.error)}</div>`; return; }
        const accs = d.accounts || [];
        if (!(d.connections || []).length) { box.innerHTML = '<div class="text-muted small">Nenhuma conta Zernio cadastrada.</div>'; return; }
        box.innerHTML = d.connections.map(c => {
            const mine = accs.filter(a => String(a.connection_id) === String(c.id));
            return `<div class="border rounded p-2 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div><strong>${escapeHtml(c.name)}</strong> ${c.is_active == 1 ? '' : '<span class="badge bg-secondary">Inativa</span>'}
                        <div class="small text-muted">${c.last_sync_at ? 'Sincronizada em ' + new Date(c.last_sync_at.replace(' ', 'T')).toLocaleString('pt-BR') : 'Nunca sincronizada'}</div>
                        ${c.last_error ? `<div class="small text-danger">${escapeHtml(c.last_error)}</div>` : ''}</div>
                    <div class="d-flex gap-1">
                        <button class="btn btn-sm btn-outline-primary" onclick="syncZernioConn(${c.id})"><i class="bi bi-arrow-repeat"></i> Sincronizar contas</button>
                        <button class="btn btn-sm btn-outline-secondary" onclick="toggleZernioConn(${c.id}, ${c.is_active == 1 ? 0 : 1})">${c.is_active == 1 ? 'Desativar' : 'Ativar'}</button>
                        <button class="btn btn-sm btn-outline-danger" onclick="deleteZernioConn(${c.id})"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                ${mine.length ? mine.map(a => `
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-top pt-2 mt-2">
                        <div><span class="badge bg-light text-dark border">${escapeHtml(a.platform)}</span> ${escapeHtml(a.display_name || a.username || a.zernio_account_id)} ${a.is_active == 1 ? '' : '<span class="badge bg-secondary">Desconectada</span>'}</div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="zreq-${a.id}" ${a.requires_approval == 1 ? 'checked' : ''} onchange="toggleZernioApproval(${a.id}, this.checked)">
                            <label class="form-check-label small" for="zreq-${a.id}">Exige aprovação</label>
                        </div>
                    </div>`).join('') : '<div class="small text-muted">Nenhuma conta social conectada nesta conta Zernio. Conecte no painel da Zernio e sincronize.</div>'}
            </div>`;
        }).join('');
    });
}
function addZernioConn() {
    const fd = new FormData();
    fd.append('name', document.getElementById('zernio-new-name').value.trim());
    fd.append('api_key', document.getElementById('zernio-new-key').value.trim());
    zernioPost('zernio/addConnection', fd).then(d => {
        if (d.error) { zMsg(escapeHtml(d.error), 'danger'); return; }
        document.getElementById('zernio-new-name').value = ''; document.getElementById('zernio-new-key').value = '';
        zMsg(`Conta adicionada. ${d.accounts} conta(s) social(is) encontrada(s). Recarregue a página para usá-las no formulário.`, 'success');
        loadZernioOverview();
    });
}
function syncZernioConn(id) {
    zMsg('Sincronizando...');
    zernioPost('zernio/syncConnection/' + id).then(d => {
        if (d.error) { zMsg(escapeHtml(d.error), 'danger'); } else { zMsg(`${d.accounts} conta(s) social(is). Recarregue a página para atualizar o formulário.`, 'success'); }
        loadZernioOverview();
    });
}
function toggleZernioConn(id, active) { const fd = new FormData(); fd.append('is_active', active); zernioPost('zernio/updateConnection/' + id, fd).then(() => loadZernioOverview()); }
function deleteZernioConn(id) {
    if (!confirm('Excluir esta conta Zernio?')) return;
    zernioPost('zernio/deleteConnection/' + id).then(d => { if (d.error) zMsg(escapeHtml(d.error), 'danger'); loadZernioOverview(); });
}
function toggleZernioApproval(accId, checked) {
    const fd = new FormData(); fd.append('requires_approval', checked ? '1' : '0');
    zernioPost('zernio/toggleApproval/' + accId, fd).then(d => {
        if (d.error) { zMsg(escapeHtml(d.error), 'danger'); loadZernioOverview(); return; }
        zMsg(checked ? 'Esta conta agora exige aprovação.' : 'Esta conta agora publica sem aprovação.', 'success');
    });
}
<?php endif; ?>
</script>

<?php if ($isAdmin): ?>
<div class="modal fade" id="alertsModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header py-2"><h6 class="modal-title"><i class="bi bi-bell"></i> Avisos de aprovação</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
        <div class="modal-body">
            <p class="small text-muted">Quem está marcado recebe um WhatsApp com o link quando um post é enviado para aprovação.</p>
            <div id="alerts-list"></div>
            <hr>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="alerts-reminders">
                <label class="form-check-label small" for="alerts-reminders">Lembrar, uma vez por dia, dos posts de hoje e de amanhã que ainda não foram aprovados</label>
            </div>
        </div>
        <div class="modal-footer py-2 justify-content-between">
            <span id="alerts-msg" class="small" role="status"></span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="testAlert(this)"><i class="bi bi-whatsapp"></i> Testar no meu número</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="saveAlerts()">Salvar</button>
            </div>
        </div>
    </div></div>
</div>
<div class="modal fade" id="zernioModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="bi bi-plug"></i> Contas Zernio</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="zernio-msg"></div>
                <p class="small text-muted">Cada conta Zernio tem sua própria API key e hospeda algumas contas sociais (Instagram, LinkedIn...). Para cada conta social, defina se as publicações precisam de aprovação.</p>
                <div id="zernio-list" class="mb-3"></div>
                <div class="border rounded p-2" style="background:#fafbfc;">
                    <div class="fw-medium small mb-2">Adicionar conta Zernio</div>
                    <div class="row g-2">
                        <div class="col-12 col-md-4"><input type="text" id="zernio-new-name" class="form-control form-control-sm" placeholder="Nome (ex: Zernio 2)"></div>
                        <div class="col-12 col-md-5"><input type="password" id="zernio-new-key" class="form-control form-control-sm" placeholder="API key (sk_...)" autocomplete="off"></div>
                        <div class="col-12 col-md-3"><button class="btn btn-sm btn-primary w-100" onclick="addZernioConn()"><i class="bi bi-plus-lg"></i> Adicionar</button></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
