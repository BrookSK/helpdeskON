<?php $pageTitle = ($sequence ? 'Editar' : 'Nova') . ' Sequência - CRM'; $currentPage = 'sequences'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<div class="main-content">
    <div class="top-bar">
        <div class="d-flex align-items-center gap-2 flex-grow-1">
            <a href="<?= baseUrl('sequences') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
            <input type="text" id="seq-name" class="form-control form-control-sm" style="max-width:320px;"
                   placeholder="Nome da sequência" value="<?= $sequence ? escape($sequence['name']) : '' ?>">
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-primary" onclick="openParticipants()" <?= $sequence ? '' : 'disabled title="Salve primeiro"' ?>><i class="bi bi-people"></i> Leads</button>
            <button class="btn btn-sm btn-outline-success" onclick="testSequence(this)" <?= $sequence ? '' : 'disabled title="Salve primeiro"' ?>><i class="bi bi-play-circle"></i> Testar agora</button>
            <button class="btn btn-sm btn-primary" onclick="saveSeq()"><i class="bi bi-check-lg"></i> Salvar</button>
        </div>
    </div>

    <!-- Barra superior: Blocos + Configurações -->
    <div class="card mb-2">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold small me-1" style="color:#667;">Blocos:</span>
                <button class="btn btn-sm btn-outline-primary" onclick="addNode('send')"><i class="bi bi-envelope"></i> E-mail</button>
                <button class="btn btn-sm btn-outline-success" onclick="addNode('whatsapp')"><i class="bi bi-whatsapp"></i> WhatsApp</button>
                <button class="btn btn-sm btn-outline-warning" onclick="addNode('wait')"><i class="bi bi-clock"></i> Aguardar</button>
                <button class="btn btn-sm btn-outline-secondary" onclick="addNode('condition')"><i class="bi bi-signpost-split"></i> Condição</button>
                <button class="btn btn-sm btn-outline-primary" onclick="addNode('ai')"><i class="bi bi-robot"></i> IA (ChatGPT)</button>
                <button class="btn btn-sm btn-outline-primary" onclick="addNode('ai_agent')"><i class="bi bi-arrow-repeat"></i> Atendente IA (FAQ)</button>
                <button class="btn btn-sm btn-outline-secondary" onclick="addNode('tag')"><i class="bi bi-tag"></i> Tag</button>
                <button class="btn btn-sm btn-outline-secondary" onclick="addNode('score')"><i class="bi bi-star"></i> Score</button>
                <button class="btn btn-sm btn-outline-info" onclick="addNode('move')"><i class="bi bi-kanban"></i> Mover card</button>
                <button class="btn btn-sm btn-outline-danger" onclick="addNode('unsubscribe')"><i class="bi bi-person-dash"></i> Remover da lista</button>
                <button class="btn btn-sm btn-outline-primary" onclick="addNode('linkedin')"><i class="bi bi-linkedin"></i> LinkedIn (tarefa)</button>
                <button class="btn btn-sm btn-outline-dark" onclick="addNode('reveal_phone')"><i class="bi bi-telephone-plus"></i> Revelar telefone (Apollo)</button>
                <button class="btn btn-sm btn-outline-success" onclick="addNode('schedule')"><i class="bi bi-calendar2-check"></i> Agendamento</button>
                <button class="btn btn-sm btn-outline-primary" onclick="addNode('connect')"><i class="bi bi-diagram-2"></i> Conexão de sequência</button>
                <button class="btn btn-sm btn-outline-info" onclick="addNode('reply')"><i class="bi bi-reply"></i> Responder ao lead</button>
                <button class="btn btn-sm btn-outline-danger" onclick="addNode('end')"><i class="bi bi-stop-circle"></i> Encerrar</button>
                <div class="ms-auto">
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#seq-config">
                        <i class="bi bi-gear"></i> Configurações
                    </button>
                </div>
            </div>
            <!-- Configurações (collapse) -->
            <div class="collapse mt-2" id="seq-config">
                <div class="row g-2 align-items-end border-top pt-2">
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Canal</label>
                        <select id="seq-channel" class="form-select form-select-sm" title="Define quais leads são elegíveis: e-mail exige e-mail; WhatsApp exige telefone; mista aceita e-mail e/ou telefone">
                            <?php $chan = $sequence['channel_type'] ?? 'email'; ?>
                            <option value="email" <?= $chan === 'email' ? 'selected' : '' ?>>E-mail</option>
                            <option value="whatsapp" <?= $chan === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
                            <option value="mixed" <?= $chan === 'mixed' ? 'selected' : '' ?>>Mista (e-mail + WhatsApp)</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1">Conta de envio (e-mail)</label>
                        <select id="seq-account" class="form-select form-select-sm">
                            <option value="">Primeira ativa</option>
                            <?php foreach ($accounts as $a): ?>
                            <option value="<?= $a['id'] ?>" <?= ($sequence && $sequence['email_account_id'] == $a['id']) ? 'selected' : '' ?>><?= escape($a['display_name'] ?: $a['email']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1">Conta de envio (WhatsApp)</label>
                        <select id="seq-wa-instance" class="form-select form-select-sm">
                            <option value="">Instância padrão</option>
                            <?php foreach (($whatsappInstances ?? []) as $wi): ?>
                            <option value="<?= $wi['id'] ?>" <?= ($sequence && ($sequence['whatsapp_instance_id'] ?? null) == $wi['id']) ? 'selected' : '' ?>><?= escape($wi['display_name'] ?: $wi['instance_name']) ?><?= ($wi['connection_status'] ?? '') && !in_array($wi['connection_status'], ['open','connected'], true) ? ' (desconectada)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Limite diário</label>
                        <input type="number" id="seq-daily" class="form-control form-control-sm" min="1" value="<?= $sequence ? (int)$sequence['daily_limit'] : 100 ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Início</label>
                        <input type="time" id="seq-wstart" class="form-control form-control-sm" value="<?= $sequence ? substr($sequence['window_start'],0,5) : '08:00' ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Fim</label>
                        <input type="time" id="seq-wend" class="form-control form-control-sm" value="<?= $sequence ? substr($sequence['window_end'],0,5) : '18:00' ?>">
                    </div>
                    <div class="col-6 col-md-3 d-flex gap-3 align-items-center">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="seq-weekends" <?= ($sequence && $sequence['send_weekends']) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="seq-weekends">Fim de semana</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="seq-active" <?= (!$sequence || $sequence['is_active']) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="seq-active">Ativa</label>
                        </div>
                    </div>
                    <?php [$gapMin, $gapMax] = WhatsappPacingRules::normalize($sequence['wa_gap_min_minutes'] ?? null, $sequence['wa_gap_max_minutes'] ?? null); ?>
                    <div class="col-12" id="seq-wa-gap">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <label class="small fw-medium me-1" for="seq-gap-min"><i class="bi bi-whatsapp text-success"></i> Intervalo entre WhatsApps (proteção contra spam):</label>
                            <span class="small">de</span>
                            <input type="number" id="seq-gap-min" class="form-control form-control-sm" style="width:4.5rem;" min="0" max="<?= WhatsappPacingRules::LIMIT ?>" value="<?= $gapMin ?>" oninput="seqGapHint()">
                            <span class="small">a</span>
                            <input type="number" id="seq-gap-max" class="form-control form-control-sm" style="width:4.5rem;" min="0" max="<?= WhatsappPacingRules::LIMIT ?>" value="<?= $gapMax ?>" oninput="seqGapHint()">
                            <span class="small">minutos, sorteado a cada mensagem</span>
                        </div>
                        <small class="text-muted d-block" id="seq-gap-hint"></small>
                    </div>
                    <?php [$batchSize, $batchInterval] = EmailPacingRules::normalize($sequence['email_batch_size'] ?? null, $sequence['email_batch_interval_minutes'] ?? null); ?>
                    <div class="col-12" id="seq-email-pacing">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <label class="small fw-medium me-1" for="seq-batch-size"><i class="bi bi-envelope text-primary"></i> Ritmo dos e-mails (proteção contra spam): no máximo</label>
                            <input type="number" id="seq-batch-size" class="form-control form-control-sm" style="width:4.5rem;" min="0" max="<?= EmailPacingRules::MAX_SIZE ?>" value="<?= $batchSize ?>" oninput="seqBatchHint()">
                            <span class="small">e-mails a cada</span>
                            <input type="number" id="seq-batch-interval" class="form-control form-control-sm" style="width:4.5rem;" min="0" max="<?= EmailPacingRules::MAX_INTERVAL ?>" value="<?= $batchInterval ?>" oninput="seqBatchHint()">
                            <span class="small">minutos, por conta de e-mail</span>
                        </div>
                        <small class="text-muted d-block" id="seq-batch-hint"></small>
                    </div>
                    <?php $bounceTarget = (int) ($sequence['bounce_target_sequence_id'] ?? 0); ?>
                    <div class="col-12" id="seq-bounce-target-wrap">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <label class="small fw-medium me-1" for="seq-bounce-target"><i class="bi bi-envelope-x text-danger"></i> Quando o e-mail do lead voltar, tirar da sequência e passar para:</label>
                            <select id="seq-bounce-target" class="form-select form-select-sm" style="width:auto;max-width:22rem;">
                                <option value="">Nenhuma (só tirar da sequência)</option>
                                <?php foreach (($sequencesList ?? []) as $s): if (($s['channel_type'] ?? 'email') === 'email') continue; ?>
                                <option value="<?= (int) $s['id'] ?>" <?= $bounceTarget === (int) $s['id'] ? 'selected' : '' ?>><?= escape($s['name']) ?> · <?= ($s['channel_type'] ?? '') === 'whatsapp' ? 'WhatsApp' : 'Mista' ?><?= empty($s['is_active']) ? ' (inativa)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <small class="text-muted d-block">Vale quando o endereço não existe ou o servidor do lead recusa o e-mail. Só aparecem sequências mistas ou de WhatsApp (ex.: contato por LinkedIn): sequência só de e-mail não aceita lead com e-mail devolvido.</small>
                    </div>
                    <?php $replyActivity = !$sequence || !array_key_exists('reply_creates_activity', $sequence) || !empty($sequence['reply_creates_activity']); ?>
                    <div class="col-12" id="seq-reply-activity-wrap">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="seq-reply-activity" <?= $replyActivity ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="seq-reply-activity"><i class="bi bi-reply text-primary"></i> Quando o lead responder (e-mail ou WhatsApp), criar a atividade <strong>Responder o cliente</strong> em Atividades do dia</label>
                        </div>
                    </div>
                </div>
            </div>
            <small class="text-muted d-block mt-1" style="font-size:0.7rem;">Clique num bloco acima para adicioná-lo. Arraste no quadro para posicionar. Selecione um bloco para editar as propriedades.</small>
        </div>
    </div>

    <?php if ($sequence && !empty($_GET['copiada'])): ?>
    <div class="alert alert-success py-2 px-3 small mb-2 d-flex align-items-start gap-2" id="seq-copy-notice">
        <i class="bi bi-files mt-1"></i>
        <div>Cópia criada e já salva, com o mesmo fluxo e as mesmas configurações. Os leads da sequência original não vieram junto. Mude o que precisar e clique em <strong>Salvar</strong>.</div>
    </div>
    <?php endif; ?>

    <!-- Canvas em largura total -->
    <div class="card">
        <!-- Barra de seleção: vários blocos de uma vez -->
        <div class="seq-sel-bar" id="seq-sel-bar">
            <span class="seq-sel-count" id="sel-count">Nenhum bloco selecionado</span>
            <div class="d-flex flex-wrap gap-1">
                <button type="button" class="btn btn-sm btn-light border" id="sel-all" onclick="selectAllNodes()" title="Selecionar todos os blocos (Ctrl+A)"><i class="bi bi-check2-all"></i> Todos</button>
                <button type="button" class="btn btn-sm btn-light border" id="sel-dup" onclick="duplicateSelection()" title="Duplicar os selecionados (Ctrl+D)" disabled><i class="bi bi-files"></i> Duplicar</button>
                <button type="button" class="btn btn-sm btn-light border" id="sel-copy" onclick="copySelection()" title="Copiar os selecionados (Ctrl+C). Dá para colar nesta ou em outra sequência." disabled><i class="bi bi-clipboard"></i> Copiar</button>
                <button type="button" class="btn btn-sm btn-light border" id="sel-paste" onclick="pasteClipboard()" title="Colar os blocos copiados (Ctrl+V)" disabled><i class="bi bi-clipboard-check"></i> Colar</button>
                <button type="button" class="btn btn-sm btn-light border text-danger" id="sel-del" onclick="deleteSelection()" title="Excluir os selecionados (Delete)" disabled><i class="bi bi-trash"></i> Excluir</button>
                <button type="button" class="btn btn-sm btn-light border" id="sel-clear" onclick="clearSelection()" title="Limpar a seleção (Esc)" disabled><i class="bi bi-x-lg"></i></button>
            </div>
            <span class="seq-sel-tip"><i class="bi bi-mouse"></i> Arraste no fundo do quadro para selecionar vários (ou Shift+clique). Arraste um selecionado para mover todos juntos. Setas movem um pouco.</span>
        </div>
        <div class="position-relative">
            <!-- Controles de zoom -->
            <div class="seq-zoom-ctrl">
                <button type="button" class="btn btn-sm btn-light border" onclick="zoomStep(0.1)" title="Aproximar"><i class="bi bi-zoom-in"></i></button>
                <button type="button" class="btn btn-sm btn-light border" onclick="zoomReset()" title="Redefinir zoom"><span id="zoom-label">100%</span></button>
                <button type="button" class="btn btn-sm btn-light border" onclick="zoomStep(-0.1)" title="Afastar"><i class="bi bi-zoom-out"></i></button>
            </div>
            <div class="card-body p-0" id="canvas-wrap">
                <div id="canvas-zoom" style="transform-origin:0 0;width:3000px;height:3000px;position:relative;">
                    <svg id="edges" style="position:absolute;top:0;left:0;width:3000px;height:3000px;pointer-events:none;"></svg>
                    <div id="canvas" style="position:relative;width:3000px;height:3000px;"></div>
                </div>
            </div>
        </div>
    </div>
    <div id="sel-toast" role="status" aria-live="polite"></div>
    <style>
    .seq-zoom-ctrl { position:absolute; top:8px; right:8px; z-index:50; display:flex; flex-direction:column; gap:4px; }
    .seq-zoom-ctrl .btn { width:38px; padding:4px 0; }
    #zoom-label { font-size:0.7rem; }
    .seq-sel-bar { display:flex; flex-wrap:wrap; align-items:center; gap:6px 10px; padding:6px 10px; border-bottom:1px solid #eee; background:#fff; border-radius:var(--bs-card-inner-border-radius, 6px) var(--bs-card-inner-border-radius, 6px) 0 0; }
    .seq-sel-bar .btn { font-size:0.74rem; padding:2px 8px; }
    .seq-sel-count { font-size:0.76rem; font-weight:600; color:#667; min-width:150px; }
    .seq-sel-count.on { color:var(--primary); }
    .seq-sel-tip { font-size:0.68rem; color:#8a8f98; flex:1 1 260px; }
    .part-search { flex:1 1 260px; }
    .part-status { width:auto; flex:0 1 210px; }
    #part-list mark { padding:0 1px; background:#fff3a3; }
    #part-list td { overflow-wrap:anywhere; }
    #part-list td:nth-child(2) { width:1%; min-width:96px; }
    #part-list td:last-child { width:1%; }
    @media (max-width: 575.98px) { .part-status { flex:1 1 100%; } #part-count { margin-left:0 !important; } }
    #sel-toast { position:fixed; bottom:20px; left:50%; transform:translateX(-50%); background:#1a1a2e; color:#fff; padding:8px 16px;
        border-radius:20px; font-size:0.8rem; z-index:2000; box-shadow:0 4px 12px rgba(0,0,0,.3); display:none; max-width:calc(100vw - 24px); text-align:center; }
    @media (max-width: 575.98px) {
        .seq-sel-count { min-width:0; width:100%; }
        .seq-sel-tip { display:none; }
    }
    </style>

    <!-- Propriedades: drawer flutuante (não ocupa espaço do canvas) -->
    <div id="inspector-drawer">
        <div class="drawer-hd">
            <span class="fw-semibold small"><i class="bi bi-sliders"></i> Propriedades</span>
            <button class="btn btn-sm btn-link p-0 text-muted" onclick="closeInspector()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="drawer-bd" id="inspector">
            <p class="text-muted small mb-0">Selecione um bloco para editar.</p>
        </div>
    </div>
</div>

<!-- Modal participantes -->
<div class="modal fade" id="partModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="bi bi-people"></i> Leads na sequência</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-3">
                    <select id="add-lead-select" class="form-select form-select-sm"><option value="">Carregando leads...</option></select>
                    <button class="btn btn-primary" onclick="addSelectedLead()"><i class="bi bi-plus-lg"></i> Adicionar</button>
                </div>
                <div class="part-tools d-flex flex-wrap gap-2 align-items-center mb-2">
                    <div class="input-group input-group-sm part-search">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" id="part-search" class="form-control" placeholder="Pesquisar lead na sequência (nome ou e-mail)" oninput="renderParticipants()" autocomplete="off">
                    </div>
                    <select id="part-status" class="form-select form-select-sm part-status" onchange="renderParticipants()" title="Filtrar pela situação">
                        <option value="">Todas as situações</option>
                        <option value="active">Ativos</option>
                        <option value="paused">Pausados</option>
                        <option value="finished">Concluídos</option>
                        <option value="stopped">Interrompidos</option>
                        <option value="bounce">E-mail voltou (inválido ou recusado)</option>
                        <option value="failed">Falha</option>
                    </select>
                    <small class="text-muted ms-auto" id="part-count"></small>
                    <button type="button" class="btn btn-sm btn-outline-danger text-nowrap" id="part-scan-bounces" onclick="scanBounces(this, () => loadParticipants())" title="Procura e-mails que voltaram (endereço não existe) e tira esses leads das sequências"><i class="bi bi-envelope-x"></i> E-mails devolvidos</button>
                </div>
                <div id="part-list"><div class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm"></span></div></div>
            </div>
        </div>
    </div>
</div>

<?php require APP_PATH . '/views/layouts/_var_picker.php'; ?>
<?php require APP_PATH . '/views/layouts/_rich_editor.php'; ?>
<?php require APP_PATH . '/views/layouts/_wa_editor.php'; ?>
<?php require APP_PATH . '/views/sequences/_editor_script.php'; ?>
<?php require APP_PATH . '/views/sequences/_bounce_scan.php'; ?>
<?php require APP_PATH . '/views/layouts/footer.php'; ?>
