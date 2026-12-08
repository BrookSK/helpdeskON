<?php $pageTitle = 'Meus Leads - CRM'; $currentPage = 'crm_leads'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<?php
$tempMeta = [
    'frio'   => ['Frio', '#3b82f6'],
    'morno'  => ['Morno', '#f59e0b'],
    'quente' => ['Quente', '#ef4444'],
];
$sourceLabels = [
    'telefonema' => 'Telefonema', 'email' => 'E-mail', 'whatsapp' => 'WhatsApp',
    'linkedin' => 'LinkedIn', 'instagram' => 'Instagram', 'facebook' => 'Facebook',
    'apollo' => 'Apollo.io', 'manual_email' => 'E-mail manual', 'form' => 'Formulário',
    'freelas99' => '99Freelas', 'manual' => 'Manual', 'import' => 'Importação',
];
$seqStatusBadge = [
    'active' => ['bg-primary', 'ativo'], 'finished' => ['bg-success', 'finalizado'], 'stopped' => ['bg-secondary', 'interrompido'],
    'paused' => ['bg-warning text-dark', 'pausado'], 'failed' => ['bg-danger', 'falha'],
];
$ui = $ui ?? LeadListRules::parse([]);
$pg = $pg ?? ['pages' => 1, 'page' => 1, 'from' => 0, 'to' => 0, 'limit' => LeadListRules::PAGE_SIZE];
$total = $total ?? count($leads);
$boards = $boards ?? [];
$sequences = $sequences ?? [];
$labels = $labels ?? [];
$owners = $owners ?? [];
$sel = fn($a, $b) => ((string) $a === (string) $b) ? 'selected' : '';
$leadView = $leadView ?? (!empty($showArchived) ? 'archived' : 'active');
// Parâmetro de URL da aba atual (mantido ao filtrar, paginar e limpar).
$viewParam = $leadView === 'archived' ? ['archived' => 1] : ($leadView === 'unsubscribed' ? ['unsubscribed' => 1] : []);
?>

<div class="main-content">
    <div class="top-bar">
        <div>
            <h5 class="mb-0"><i class="bi bi-person-lines-fill"></i> <?= $isComercial ? 'Meus Leads' : 'Leads' ?></h5>
            <small class="text-muted"><?= $isComercial ? 'Leads atribuídos a você ou inscritos por você em sequências' : 'Todos os leads do sistema' ?></small>
        </div>
        <div class="d-flex gap-2">
            <?php if (($user['role'] ?? '') === 'super_admin'): ?>
            <a href="<?= baseUrl('crm/deletions') ?>" class="btn btn-sm btn-outline-danger" id="btn-deletions"><i class="bi bi-clock-history"></i> Histórico de exclusões</a>
            <?php endif; ?>
            <button class="btn btn-sm btn-outline-success" onclick="openImportSheet()" id="btn-import-sheet"><i class="bi bi-file-earmark-spreadsheet"></i> Importar planilha</button>
            <a href="<?= baseUrl('crm') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> CRM</a>
        </div>
    </div>

    <!-- Abas: Ativos / Descadastrados / Arquivados -->
    <?php
        $qs = LeadListRules::toQuery($ui);
        $activeUrl = baseUrl('crm/leads') . ($qs ? '?' . http_build_query($qs) : '');
        $unsubUrl = baseUrl('crm/leads') . '?' . http_build_query($qs + ['unsubscribed' => 1]);
        $archivedUrl = baseUrl('crm/leads') . '?' . http_build_query($qs + ['archived' => 1]);
    ?>
    <ul class="nav nav-pills mb-3" style="font-size:0.85rem;" id="leads-tabs">
        <li class="nav-item">
            <a class="nav-link <?= $leadView === 'active' ? 'active' : '' ?>" href="<?= $activeUrl ?>" id="tab-active">
                <i class="bi bi-person-lines-fill"></i> Ativos
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $leadView === 'unsubscribed' ? 'active' : '' ?>" href="<?= $unsubUrl ?>" id="tab-unsubscribed" title="Leads que pediram para não receber mensagens. Não recebem envios automáticos e não contam como ativos.">
                <i class="bi bi-envelope-slash"></i> Descadastrados
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $leadView === 'archived' ? 'active' : '' ?>" href="<?= $archivedUrl ?>" id="tab-archived">
                <i class="bi bi-archive"></i> Arquivados
            </a>
        </li>
    </ul>

    <!-- Filtros -->
    <div class="card mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" action="<?= baseUrl('crm/leads') ?>" class="row g-2 align-items-end" id="leads-filter-form">
                <?php foreach ($viewParam as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= (int) $v ?>"><?php endforeach; ?>
                <div class="col-12 col-md">
                    <label class="form-label small fw-medium mb-1">Buscar</label>
                    <input type="text" name="q" class="form-control form-control-sm" placeholder="Nome, telefone ou e-mail..." value="<?= escape($ui['search']) ?>">
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Temperatura</label>
                    <select name="temperature" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        <?php foreach ($tempMeta as $k => $t): ?>
                        <option value="<?= $k ?>" <?= $sel($ui['temperature'], $k) ?>><?= $t[0] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Fonte</label>
                    <select name="source" class="form-select form-select-sm">
                        <option value="">Todas</option>
                        <?php foreach ($sourceLabels as $k => $lbl): ?>
                        <option value="<?= $k ?>" <?= $sel($ui['source'], $k) ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="w-100 d-none d-md-block"></div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Contato</label>
                    <select name="channel" id="f-channel" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <?php foreach (LeadListRules::CHANNELS as $k => $lbl): ?>
                        <option value="<?= $k ?>" <?= $sel($ui['channel'], $k) ?>><?= escape($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">WhatsApp enviado</label>
                    <select name="wa" id="f-wa" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <?php foreach (LeadListRules::WA_STATES as $k => $lbl): ?>
                        <option value="<?= $k ?>" <?= $sel($ui['wa'], $k) ?>><?= escape($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Sequência</label>
                    <select name="sequence" id="f-sequence" class="form-select form-select-sm" style="max-width:240px;">
                        <option value="">Todas</option>
                        <option value="any" <?= $sel($ui['sequence'], 'any') ?>>Em alguma sequência</option>
                        <option value="none" <?= $sel($ui['sequence'], 'none') ?>>Fora de sequências</option>
                        <?php foreach ($sequences as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= $sel($ui['sequence'], $s['id']) ?>><?= escape($s['name']) ?><?= empty($s['is_active']) ? ' (inativa)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Situação na sequência</label>
                    <select name="seq_status" id="f-seq-status" class="form-select form-select-sm">
                        <option value="">Qualquer</option>
                        <?php foreach (LeadListRules::SEQ_STATUS as $k => $lbl): ?>
                        <option value="<?= $k ?>" <?= $sel($ui['seq_status'], $k) ?>><?= escape($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1" title="Mostra os leads ativos e os descadastrados juntos">Saiu da sequência por</label>
                    <select name="stop" id="f-stop" class="form-select form-select-sm" style="max-width:240px;">
                        <option value="">Qualquer motivo</option>
                        <?php foreach (LeadListRules::STOP_REASONS as $k => $lbl): ?>
                        <option value="<?= $k ?>" <?= $sel($ui['stop'], $k) ?>><?= escape($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Etapa do CRM</label>
                    <select name="column" id="f-column" class="form-select form-select-sm" style="max-width:240px;">
                        <option value="">Todas</option>
                        <option value="none" <?= $sel($ui['column'], 'none') ?>>Sem card no CRM</option>
                        <?php foreach ($boards as $b): ?>
                        <optgroup label="<?= escape($b['name']) ?>">
                            <?php foreach ($b['columns'] as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= $sel($ui['column'], $c['id']) ?>><?= escape($c['name']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Etiqueta</label>
                    <select name="label" id="f-label" class="form-select form-select-sm" style="max-width:220px;">
                        <option value="">Todas</option>
                        <option value="none" <?= $sel($ui['label'], 'none') ?>>Sem etiqueta</option>
                        <?php foreach ($labels as $l): ?>
                        <option value="<?= (int) $l['id'] ?>" <?= $sel($ui['label'], $l['id']) ?>><?= escape($l['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (!$isComercial): ?>
                <div class="col-6 col-md-auto">
                    <label class="form-label small fw-medium mb-1">Responsável</label>
                    <select name="owner" id="f-owner" class="form-select form-select-sm" style="max-width:200px;">
                        <option value="">Todos</option>
                        <option value="none" <?= $sel($ui['owner'], 'none') ?>>Sem dono</option>
                        <?php foreach ($owners as $o): ?>
                        <option value="<?= (int) $o['id'] ?>" <?= $sel($ui['owner'], $o['id']) ?>><?= escape($o['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-12 col-md-auto">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Filtrar</button>
                    <a href="<?= baseUrl('crm/leads') . ($viewParam ? '?' . http_build_query($viewParam) : '') ?>" class="btn btn-sm btn-outline-secondary" id="btn-clear-filters">Limpar</a>
                </div>
            </form>
        </div>
    </div>

    <!-- O que é a temperatura -->
    <div class="small text-muted mb-2" id="temp-legend">
        <i class="bi bi-thermometer-half"></i> <?= escape(LeadTemperatureRules::legend()) ?>
        Abaixo da temperatura aparecem os pontos do lead (ou "à mão" quando foi ajustada no briefing).
    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div class="small" id="leads-count">
            <?php if ($total > 0): ?>
            <strong><?= (int) $total ?></strong> lead(s)<?= LeadListRules::hasAny($ui) ? ' com este filtro' : '' ?>
            <?php if ($pg['pages'] > 1): ?> <span class="text-muted">— mostrando <?= (int) $pg['from'] ?> a <?= (int) $pg['to'] ?></span><?php endif; ?>
            <?php else: ?><span class="text-muted">Nenhum lead.</span><?php endif; ?>
        </div>
    </div>
    <?php if ($ui['stop'] !== '' && $leadView !== 'archived'): ?>
    <div class="alert alert-info py-2 small" id="stop-filter-note">
        <i class="bi bi-info-circle"></i> Leads que saíram da sequência por <strong><?= escape(LeadListRules::STOP_REASONS[$ui['stop']]) ?></strong>, ativos e descadastrados juntos.
        Para dar como perdido no CRM: marque os leads (ou "todos do filtro"), escolha a etapa "Perdido" ou "Sem Interesse" e clique em <strong>Mover</strong>.
    </div>
    <?php endif; ?>

    <!-- Barra da ação em massa (aparece ao marcar leads) -->
    <div class="card mb-2 border-primary d-none" id="bulk-bar" style="position:sticky;top:0;z-index:20;">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <strong class="small" id="bulk-count">0 selecionado(s)</strong>
                <button type="button" class="btn btn-sm btn-link p-0 d-none" id="bulk-all-filter"></button>
                <button type="button" class="btn btn-sm btn-link p-0 text-danger ms-auto" id="bulk-clear">Limpar seleção</button>
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label class="form-label small mb-1">Mudar de etapa no CRM</label>
                    <div class="input-group input-group-sm">
                        <select id="bulk-stage" class="form-select form-select-sm">
                            <option value="">Escolha a etapa...</option>
                            <?php foreach ($boards as $b): ?>
                            <optgroup label="<?= escape($b['name']) ?>">
                                <?php foreach ($b['columns'] as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= escape($c['name']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-primary" id="bulk-stage-go">Mover</button>
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small mb-1">Etiqueta</label>
                    <div class="input-group input-group-sm">
                        <select id="bulk-label" class="form-select form-select-sm">
                            <option value="">Escolha a etiqueta...</option>
                            <?php foreach ($labels as $l): ?>
                            <option value="<?= (int) $l['id'] ?>"><?= escape($l['name']) ?></option>
                            <?php endforeach; ?>
                            <option value="__new__">+ Nova etiqueta...</option>
                        </select>
                        <button type="button" class="btn btn-success" id="bulk-label-add">Adicionar</button>
                        <button type="button" class="btn btn-outline-danger" id="bulk-label-remove">Remover</button>
                    </div>
                    <input type="text" id="bulk-label-new" class="form-control form-control-sm mt-1 d-none" maxlength="80" placeholder="Nome da nova etiqueta (ex.: prospecção whatsapp)">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1">Temperatura</label>
                    <div class="input-group input-group-sm">
                        <select id="bulk-temp" class="form-select form-select-sm">
                            <option value="">Escolha a temperatura...</option>
                            <?php foreach (LeadListRules::BULK_TEMPERATURES as $k => $lbl): ?>
                            <option value="<?= $k ?>"><?= escape($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-primary" id="bulk-temp-go">Aplicar</button>
                    </div>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label small mb-1">Trocar de sequência</label>
                    <div class="input-group input-group-sm">
                        <select id="bulk-seq" class="form-select form-select-sm">
                            <option value="">Escolha a sequência...</option>
                            <?php foreach ($sequences as $s): if (empty($s['is_active'])) continue; ?>
                            <option value="<?= (int) $s['id'] ?>"><?= escape($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-primary" id="bulk-seq-go">Trocar</button>
                    </div>
                </div>
                <?php if ((new ContactDeletion())->userCanDelete($user)): ?>
                <div class="col-12 col-md-3 d-flex align-items-end">
                    <button type="button" class="btn btn-sm btn-danger w-100" id="bulk-delete"><i class="bi bi-trash"></i> Excluir leads</button>
                </div>
                <?php endif; ?>
            </div>
            <div class="small mt-2 d-none" id="bulk-msg"></div>
        </div>
    </div>

    <!-- Lista -->
    <div class="card">
        <div class="card-body p-0">
            <?php if (empty($leads)): ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox" style="font-size:2rem;"></i>
                <p class="mb-0 mt-2">Nenhum lead encontrado.</p>
            </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size:0.85rem;" id="leads-table">
                    <thead class="table-light">
                        <tr>
                            <th style="width:32px;"><input type="checkbox" class="form-check-input" id="sel-page" title="Marcar todos desta página" aria-label="Marcar todos desta página"></th>
                            <th>Lead</th>
                            <th>Contato</th>
                            <th>WhatsApp</th>
                            <th>Sequência</th>
                            <th>Temperatura <i class="bi bi-info-circle text-muted" title="<?= escape(LeadTemperatureRules::legend()) ?>"></i></th>
                            <th>Fonte</th>
                            <th>Etapa CRM</th>
                            <?php if (!$isComercial): ?><th>Responsável</th><?php endif; ?>
                            <th class="text-end">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leads as $l):
                            $name = $l['contact_name'] ?: ($l['push_name'] ?: 'Sem nome');
                            $tm = $tempMeta[LeadTemperatureRules::effective($l['lead_temperature'] ?? null, $l['engagement_score'] !== null ? (int) $l['engagement_score'] : null)] ?? null;
                        ?>
                        <tr data-lead-id="<?= (int) $l['id'] ?>">
                            <td><input type="checkbox" class="form-check-input lead-sel" value="<?= (int) $l['id'] ?>" aria-label="Marcar <?= escape($name) ?>"></td>
                            <td>
                                <div class="fw-semibold"><?= escape($name) ?></div>
                                <?php if (!empty($l['need'])): ?>
                                <small class="text-muted text-truncate d-block" style="max-width:260px;"><?= escape($l['need']) ?></small>
                                <?php endif; ?>
                                <?php if (!empty($l['labels'])): ?>
                                <div class="mt-1 lead-labels">
                                    <?php foreach ($l['labels'] as $lb): ?>
                                    <span class="badge border text-dark fw-normal me-1" style="background:<?= escape($lb['color'] ?: '#eee') ?>22;border-color:<?= escape($lb['color'] ?: '#ccc') ?> !important;font-size:0.65rem;"><?= escape($lb['name']) ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap">
                                <div class="lead-phone"><?= $l['phone'] ? escape($l['phone']) : '<span class="text-muted">sem telefone</span>' ?></div>
                                <?php if (!empty($l['lead_email'])): ?>
                                <small class="text-muted d-block text-truncate lead-email" style="max-width:190px;" title="<?= escape($l['lead_email']) ?>"><i class="bi bi-envelope"></i> <?= escape($l['lead_email']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="lead-wa">
                                <?php if (!empty($l['wa_replied'])): ?>
                                <span class="badge bg-success">respondeu</span>
                                <?php elseif (!empty($l['wa_sent'])): ?>
                                <span class="badge bg-info text-dark">enviado</span>
                                <?php elseif (!empty($l['phone'])): ?>
                                <span class="badge bg-light text-muted border">não enviado</span>
                                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                            </td>
                            <td class="lead-seq">
                                <?php if (empty($l['sequences'])): ?><span class="text-muted">—</span>
                                <?php else: foreach ($l['sequences'] as $sq): $b = $seqStatusBadge[$sq['status']] ?? ['bg-secondary', $sq['status']]; ?>
                                <div class="small text-truncate" style="max-width:200px;" title="<?= escape($sq['name']) ?>"><?= escape($sq['name']) ?> <span class="badge <?= $b[0] ?>" style="font-size:0.6rem;"><?= escape($b[1]) ?></span></div>
                                <?php endforeach; endif; ?>
                            </td>
                            <td>
                                <?php if ($tm): ?>
                                <span class="badge rounded-pill lead-temp" style="background:<?= $tm[1] ?>1a;color:<?= $tm[1] ?>;" title="<?= escape(LeadTemperatureRules::explain($l['lead_temperature'], $l['engagement_score'] !== null ? (int) $l['engagement_score'] : null)) ?>">
                                    <i class="bi bi-circle-fill" style="font-size:0.5rem;"></i> <?= $tm[0] ?>
                                </span>
                                <small class="text-muted d-block lead-temp-why"><?= escape(LeadTemperatureRules::shortReason($l['lead_temperature'], $l['engagement_score'] !== null ? (int) $l['engagement_score'] : null)) ?></small>
                                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                            </td>
                            <td><?= !empty($l['lead_source']) ? escape($sourceLabels[$l['lead_source']] ?? $l['lead_source']) : '<span class="text-muted">—</span>' ?></td>
                            <td class="lead-stage">
                                <?php if (!empty($l['crm_column_name'])): ?>
                                <span class="badge bg-light text-dark border"><?= escape($l['crm_column_name']) ?></span>
                                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                            </td>
                            <?php if (!$isComercial): ?>
                            <td><?= $l['assigned_name'] ? escape($l['assigned_name']) : '<span class="text-muted">Sem dono</span>' ?></td>
                            <?php endif; ?>
                            <td class="text-end text-nowrap">
                                <?php
                                    $hasPhone = !empty($l['phone']);
                                    $hasEmail = !empty($l['lead_email']);
                                    $hasUrl = !empty($l['lead_source_url']);
                                    $emailData = htmlspecialchars(json_encode([
                                        'contact_id' => $l['id'],
                                        'name' => $l['contact_name'] ?: ($l['push_name'] ?? ''),
                                        'email' => $l['lead_email'] ?? '',
                                    ]), ENT_QUOTES);
                                ?>
                                <div class="btn-group btn-group-sm" role="group">
                                    <!-- Gerenciar -->
                                    <button class="btn btn-outline-secondary" title="Gerenciar lead" onclick="openLead(<?= $l['id'] ?>)"><i class="bi bi-pencil-square"></i></button>
                                    <!-- WhatsApp -->
                                    <a class="btn btn-outline-success <?= $hasPhone ? '' : 'disabled' ?>" title="<?= $hasPhone ? 'Chat no WhatsApp' : 'Sem telefone cadastrado' ?>" href="<?= $hasPhone ? baseUrl('whatsapp/chat/' . $l['id']) : '#' ?>"><i class="bi bi-whatsapp"></i></a>
                                    <!-- E-mail (prospecção pré-preenchida) -->
                                    <button class="btn btn-outline-primary <?= $hasEmail ? '' : 'disabled' ?>" title="<?= $hasEmail ? 'Enviar e-mail (prospecção)' : 'Sem e-mail cadastrado' ?>" <?= $hasEmail ? '' : 'disabled' ?> onclick='openEmailLead(<?= $emailData ?>)'><i class="bi bi-envelope"></i></button>
                                    <!-- Telefonar (webphone) -->
                                    <button class="btn btn-outline-primary btn-call <?= $hasPhone ? '' : 'disabled' ?>" title="<?= $hasPhone ? 'Telefonar (webphone)' : 'Sem telefone cadastrado' ?>" <?= $hasPhone ? '' : 'disabled' ?> onclick="callLead(<?= $l['id'] ?>, this)"><i class="bi bi-telephone-outbound"></i></button>
                                    <!-- Chamada via API -->
                                    <button class="btn btn-outline-secondary <?= $hasPhone ? '' : 'disabled' ?>" title="<?= $hasPhone ? 'Chamada via API' : 'Sem telefone cadastrado' ?>" <?= $hasPhone ? '' : 'disabled' ?> onclick="callLeadRest(<?= $l['id'] ?>, this)"><i class="bi bi-phone-vibrate"></i></button>
                                    <!-- Projeto de origem -->
                                    <a class="btn btn-outline-info <?= $hasUrl ? '' : 'disabled' ?>" title="<?= $hasUrl ? 'Abrir projeto de origem' : 'Sem projeto de origem' ?>" href="<?= $hasUrl ? escape($l['lead_source_url']) : '#' ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i></a>
                                    <!-- Arquivar / Restaurar -->
                                    <?php if (!empty($showArchived)): ?>
                                    <button class="btn btn-outline-success" title="Restaurar" onclick="toggleArchiveLead(<?= $l['id'] ?>, this)"><i class="bi bi-arrow-counterclockwise"></i></button>
                                    <?php else: ?>
                                    <button class="btn btn-outline-danger" title="Arquivar" onclick="toggleArchiveLead(<?= $l['id'] ?>, this)"><i class="bi bi-archive"></i></button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($pg['pages'] > 1):
        $pageUrl = function ($p) use ($ui, $viewParam) {
            $q = LeadListRules::toQuery($ui) + $viewParam;
            if ($p > 1) $q['page'] = $p;
            return baseUrl('crm/leads') . ($q ? '?' . http_build_query($q) : '');
        };
        $from = max(1, $pg['page'] - 2); $to = min($pg['pages'], $pg['page'] + 2);
    ?>
    <nav class="mt-3" aria-label="Páginas de leads" id="leads-pager">
        <ul class="pagination pagination-sm justify-content-center flex-wrap mb-0">
            <li class="page-item <?= $pg['page'] <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= $pageUrl($pg['page'] - 1) ?>">Anterior</a></li>
            <?php if ($from > 1): ?><li class="page-item"><a class="page-link" href="<?= $pageUrl(1) ?>">1</a></li><?php if ($from > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; endif; ?>
            <?php for ($p = $from; $p <= $to; $p++): ?>
            <li class="page-item <?= $p === $pg['page'] ? 'active' : '' ?>"><a class="page-link" href="<?= $pageUrl($p) ?>"><?= $p ?></a></li>
            <?php endfor; ?>
            <?php if ($to < $pg['pages']): if ($to < $pg['pages'] - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?><li class="page-item"><a class="page-link" href="<?= $pageUrl($pg['pages']) ?>"><?= (int) $pg['pages'] ?></a></li><?php endif; ?>
            <li class="page-item <?= $pg['page'] >= $pg['pages'] ? 'disabled' : '' ?>"><a class="page-link" href="<?= $pageUrl($pg['page'] + 1) ?>">Próxima</a></li>
        </ul>
    </nav>
    <?php endif; ?>
</div>

<?php require APP_PATH . '/views/crm/_lead_modal.php'; ?>
<?php require APP_PATH . '/views/crm/_import_sheet_modal.php'; ?>

<script>
const BASE = '<?= baseUrl('') ?>';

// ===== Seleção e ações em massa =====
const LEADS_TOTAL = <?= (int) $total ?>;
const LEADS_ARCHIVED = <?= !empty($showArchived) ? 'true' : 'false' ?>;
const LEADS_UNSUBSCRIBED = <?= $leadView === 'unsubscribed' ? 'true' : 'false' ?>;
const LEADS_FILTER = <?= json_encode(LeadListRules::toQuery($ui), JSON_UNESCAPED_UNICODE) ?>;
const BULK_MAX = <?= (int) LeadListRules::BULK_MAX ?>;
const CSRF_TOKEN = '<?= csrf_token() ?>';
let bulkAllFiltered = false;   // true = a ação vale para TODOS os leads do filtro (não só os marcados)

const bulkBar = document.getElementById('bulk-bar');
const selPage = document.getElementById('sel-page');
const rowBoxes = () => Array.from(document.querySelectorAll('.lead-sel'));
const checkedIds = () => rowBoxes().filter(b => b.checked).map(b => b.value);

function bulkMsg(text, ok) {
    const el = document.getElementById('bulk-msg');
    el.textContent = text || '';
    el.className = 'small mt-2 ' + (text ? (ok ? 'text-success' : 'text-danger') : 'd-none');
}

function refreshBulk() {
    const n = checkedIds().length;
    const boxes = rowBoxes();
    if (selPage) {
        selPage.checked = boxes.length > 0 && n === boxes.length;
        selPage.indeterminate = n > 0 && n < boxes.length;
    }
    if (n === 0) bulkAllFiltered = false;
    bulkBar.classList.toggle('d-none', n === 0);
    const all = document.getElementById('bulk-all-filter');
    const count = bulkAllFiltered ? Math.min(LEADS_TOTAL, BULK_MAX) : n;
    document.getElementById('bulk-count').textContent = count + ' selecionado(s)' + (bulkAllFiltered ? ' (todos do filtro)' : '');
    // Oferece "todos do filtro" quando há mais leads do que os desta página.
    if (n > 0 && LEADS_TOTAL > boxes.length) {
        all.classList.remove('d-none');
        all.textContent = bulkAllFiltered ? 'Voltar a só os marcados' : 'Selecionar todos os ' + LEADS_TOTAL + ' do filtro';
    } else {
        all.classList.add('d-none');
    }
}

document.addEventListener('change', (e) => {
    if (e.target.classList && e.target.classList.contains('lead-sel')) { bulkAllFiltered = false; refreshBulk(); }
});
if (selPage) selPage.addEventListener('change', () => {
    rowBoxes().forEach(b => { b.checked = selPage.checked; });
    bulkAllFiltered = false;
    refreshBulk();
});
document.getElementById('bulk-all-filter').addEventListener('click', () => { bulkAllFiltered = !bulkAllFiltered; refreshBulk(); });
document.getElementById('bulk-clear').addEventListener('click', () => {
    rowBoxes().forEach(b => { b.checked = false; });
    bulkAllFiltered = false;
    bulkMsg('', true);
    refreshBulk();
});
document.getElementById('bulk-label').addEventListener('change', (e) => {
    document.getElementById('bulk-label-new').classList.toggle('d-none', e.target.value !== '__new__');
});

function runBulk(action, extra, confirmText, btn) {
    const ids = checkedIds();
    if (!ids.length) return;
    const count = bulkAllFiltered ? Math.min(LEADS_TOTAL, BULK_MAX) : ids.length;
    if (confirmText !== null && !confirm(confirmText.replace('{n}', count))) return;

    const fd = new FormData();
    fd.append('action', action);
    fd.append('csrf_token', CSRF_TOKEN);
    if (LEADS_ARCHIVED) fd.append('archived', '1');
    if (LEADS_UNSUBSCRIBED) fd.append('unsubscribed', '1');
    if (bulkAllFiltered) {
        fd.append('all_filtered', '1');
        Object.keys(LEADS_FILTER).forEach(k => fd.append(k, LEADS_FILTER[k]));
    } else {
        ids.forEach(id => fd.append('ids[]', id));
    }
    Object.keys(extra).forEach(k => fd.append(k, extra[k]));

    btn.disabled = true;
    bulkMsg('Aplicando...', true);
    fetch(BASE + 'crm/bulkLeads', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF_TOKEN } })
        .then(r => r.json().then(d => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
            btn.disabled = false;
            if (!ok || d.error) { bulkMsg(d.error || 'Não foi possível aplicar.', false); return; }
            bulkMsg(d.message || 'Pronto.', true);
            setTimeout(() => window.location.reload(), 2000);
        })
        .catch(() => { btn.disabled = false; bulkMsg('Erro de conexão. Tente de novo.', false); });
}

document.getElementById('bulk-stage-go').addEventListener('click', function () {
    const col = document.getElementById('bulk-stage');
    if (!col.value) { bulkMsg('Escolha a etapa do CRM.', false); return; }
    const name = col.options[col.selectedIndex].text;
    runBulk('move_stage', { column_id: col.value }, 'Mover {n} lead(s) para a etapa "' + name + '"?', this);
});

function labelPayload() {
    const sel = document.getElementById('bulk-label');
    if (!sel.value) { bulkMsg('Escolha a etiqueta.', false); return null; }
    if (sel.value === '__new__') {
        const name = document.getElementById('bulk-label-new').value.trim();
        if (!name) { bulkMsg('Digite o nome da nova etiqueta.', false); return null; }
        return { extra: { label_name: name }, name };
    }
    return { extra: { label_id: sel.value }, name: sel.options[sel.selectedIndex].text };
}
document.getElementById('bulk-label-add').addEventListener('click', function () {
    const p = labelPayload();
    if (p) runBulk('add_label', p.extra, 'Adicionar a etiqueta "' + p.name + '" a {n} lead(s)?', this);
});
document.getElementById('bulk-label-remove').addEventListener('click', function () {
    const p = labelPayload();
    if (!p) return;
    if (p.extra.label_name) { bulkMsg('Escolha uma etiqueta que já existe para remover.', false); return; }
    runBulk('remove_label', p.extra, 'Remover a etiqueta "' + p.name + '" de {n} lead(s)?', this);
});
document.getElementById('bulk-temp-go').addEventListener('click', function () {
    const sel = document.getElementById('bulk-temp');
    if (!sel.value) { bulkMsg('Escolha a temperatura.', false); return; }
    const name = sel.options[sel.selectedIndex].text;
    runBulk('set_temperature', { temperature: sel.value }, 'Mudar a temperatura de {n} lead(s) para "' + name + '"?', this);
});
document.getElementById('bulk-seq-go').addEventListener('click', function () {
    const sel = document.getElementById('bulk-seq');
    if (!sel.value) { bulkMsg('Escolha a sequência.', false); return; }
    const name = sel.options[sel.selectedIndex].text;
    runBulk('move_sequence', { sequence_id: sel.value },
        'Colocar {n} lead(s) na sequência "' + name + '"?\n\nEles saem das sequências do mesmo canal em que estão e começam a nova do primeiro passo (quem já tinha passado por ela recomeça; descadastrados são reativados).', this);
});
const bulkDeleteBtn = document.getElementById('bulk-delete');
if (bulkDeleteBtn) bulkDeleteBtn.addEventListener('click', function () {
    const n = bulkAllFiltered ? Math.min(LEADS_TOTAL, BULK_MAX) : checkedIds().length;
    if (!n) return;
    const typed = prompt('Excluir ' + n + ' lead(s)? Eles somem de Meus Leads, do chat, do CRM e das campanhas, e saem das sequências. Os dados ficam guardados no histórico de exclusões (o administrador vê quem excluiu e quando). Para voltar a usar um lead, importe ou capte de novo.\n\nDigite <?= LeadListRules::DELETE_CONFIRM ?> para confirmar:');
    if (typed === null) return;
    if (typed.trim() !== '<?= LeadListRules::DELETE_CONFIRM ?>') { bulkMsg('Exclusão cancelada: digite <?= LeadListRules::DELETE_CONFIRM ?> para confirmar.', false); return; }
    runBulk('delete', { confirm: typed.trim() }, null, this);
});
refreshBulk();



// Abre a tela de Prospecção por E-mail com os dados do lead já preenchidos.
function openEmailLead(data) {
    const params = new URLSearchParams({
        contact_id: data.contact_id || '',
        email: data.email || '',
        name: data.name || '',
    });
    window.location = BASE + 'prospection?' + params.toString();
}

// Arquiva ou restaura um lead. Remove a linha da tela sem recarregar tudo.
function toggleArchiveLead(leadId, btn) {
    const isArchivedView = <?= !empty($showArchived) ? 'true' : 'false' ?>;
    const msg = isArchivedView
        ? 'Restaurar este lead para a lista de ativos?'
        : 'Arquivar este lead? Ele sairá da lista mas continua salvo na aba Arquivados.';
    if (!confirm(msg)) return;

    btn.disabled = true;
    fetch(BASE + 'crm/toggleArchiveLead/' + leadId, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(d => {
        if (d && d.success) {
            const row = btn.closest('tr');
            if (row) row.remove();
        } else {
            btn.disabled = false;
            alert((d && d.error) ? d.error : 'Não foi possível arquivar o lead.');
        }
    })
    .catch(() => { btn.disabled = false; alert('Erro ao arquivar o lead.'); });
}

// Teste via API REST /calls/ com checkDDI (Nvoip completa o DDI). Origina click-to-call.
function callLeadRest(leadId, btn) {
    if (btn.dataset.loading === '1') return;
    btn.dataset.loading = '1'; const o = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    fetch(BASE + 'crm/callLead/' + leadId, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            btn.disabled = false; btn.dataset.loading = '0'; btn.innerHTML = o;
            if (d.error) { alert('Erro: ' + d.error); return; }
            alert('Chamada solicitada via API (checkDDI). Verifique o Destino no relatório Nvoip.\ncallId: ' + (d.call_id || '—'));
        })
        .catch(() => { btn.disabled = false; btn.dataset.loading = '0'; btn.innerHTML = o; alert('Erro na chamada.'); });
}

// Origina a ligação pelo webphone nativo (WebRTC). O backend resolve o telefone do lead
// e registra a ligação; o áudio acontece no navegador, dentro do CRM.
function callLead(leadId, btn) {
    if (btn.dataset.loading === '1') return; // bloqueia múltiplos cliques
    btn.dataset.loading = '1';
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Iniciando...';

    // Webphone SIP direto: disca o cliente pelo ramal, com áudio no PC.
    fetch(BASE + 'crm/dialLead/' + leadId, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            btn.disabled = false; btn.dataset.loading = '0'; btn.innerHTML = original;
            if (d.error) { alert(d.error); return; }
            if (typeof window.nvCall !== 'function') { alert('Webphone não disponível. Recarregue (Ctrl+F5).'); return; }
            window.nvCall(d.called, d.call_record_id, d.lead || null);
        })
        .catch(() => {
            btn.disabled = false; btn.dataset.loading = '0'; btn.innerHTML = original;
            alert('Erro ao iniciar a ligação.');
        });
}
</script>
<?php require APP_PATH . '/views/layouts/footer.php'; ?>
