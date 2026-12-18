<?php $pageTitle = escape($board['name']) . ' - CRM'; $currentPage = 'crm'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<div class="main-content">
    <div class="top-bar">
        <div>
            <h5 class="mb-0"><i class="bi bi-kanban"></i> <?= escape($board['name']) ?></h5>
            <small class="text-muted"><?= escape($board['description'] ?? 'Board CRM') ?></small>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= baseUrl('crm') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Boards</a>
            <?php if (in_array($user['role'] ?? '', ['super_admin', 'comercial'], true)): ?>
            <button class="btn btn-sm btn-outline-success" onclick="openImportSheet()" id="btn-import-sheet"><i class="bi bi-file-earmark-spreadsheet"></i> Importar planilha</button>
            <?php endif; ?>
            <button class="btn btn-sm btn-outline-primary" onclick="openAddColumnModal()"><i class="bi bi-plus-lg"></i> Coluna</button>
            <button class="btn btn-sm btn-primary" onclick="openAddCardModal()"><i class="bi bi-plus-lg"></i> Card</button>
        </div>
    </div>

    <!-- Busca e filtro por tag -->
    <div class="d-flex gap-2 align-items-center mb-2 flex-wrap" id="board-filters">
        <div class="input-group input-group-sm" style="max-width:340px;">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="search" id="board-search" class="form-control" placeholder="Buscar por nome, telefone, e-mail ou empresa" oninput="filterBoardCards()">
        </div>
        <select id="board-label-filter" class="form-select form-select-sm" style="max-width:220px;" onchange="filterBoardCards()">
            <option value="">Todas as tags</option>
            <?php foreach (($labels ?? []) as $l): ?>
            <option value="<?= (int) $l['id'] ?>"><?= escape($l['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <small class="text-muted" id="board-filter-count"></small>
    </div>

    <!-- Kanban Board -->
    <div class="crm-kanban-scroll">
        <div class="d-flex gap-3" id="kanban-board" style="min-width:max-content;">
            <?php foreach ($columns as $col): ?>
            <div class="crm-column" data-column-id="<?= $col['id'] ?>" data-total="<?= (int) $col['total'] ?>" style="width:280px;flex-shrink:0;">
                <div class="crm-column-header">
                    <div class="d-flex align-items-center gap-2">
                        <span class="crm-col-dot" style="background:<?= escape($col['color']) ?>;"></span>
                        <span class="fw-bold" style="font-size:0.85rem;"><?= escape($col['name']) ?></span>
                        <span class="badge rounded-pill bg-light text-dark crm-col-count" style="font-size:0.65rem;"><?= (int) $col['total'] ?></span>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-sm p-0 text-muted" data-bs-toggle="dropdown"><i class="bi bi-three-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end" style="font-size:0.8rem;">
                            <li><a class="dropdown-item" href="#" onclick="renameColumn(<?= $col['id'] ?>,'<?= escape($col['name']) ?>')">Renomear</a></li>
                            <li><a class="dropdown-item" href="#" onclick="moveColumn(event,<?= $col['id'] ?>,-1)"><i class="bi bi-arrow-left"></i> Mover para a esquerda</a></li>
                            <li><a class="dropdown-item" href="#" onclick="moveColumn(event,<?= $col['id'] ?>,1)"><i class="bi bi-arrow-right"></i> Mover para a direita</a></li>
                            <li><a class="dropdown-item text-danger" href="#" onclick="deleteColumn(<?= $col['id'] ?>)">Excluir</a></li>
                        </ul>
                    </div>
                </div>
                <div class="crm-cards-scroll">
                    <div class="crm-cards-list" data-column-id="<?= $col['id'] ?>" data-column-name="<?= escape($col['name']) ?>">
                        <?php foreach ($col['cards'] as $card) require APP_PATH . '/views/crm/_board_card.php'; ?>
                    </div>
                    <?php $remaining = max(0, (int) $col['total'] - count($col['cards'])); ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary crm-load-more <?= $remaining > 0 ? '' : 'd-none' ?>" data-column-id="<?= $col['id'] ?>" onclick="loadMoreCards(<?= (int) $col['id'] ?>)">
                        <i class="bi bi-chevron-down"></i> Carregar mais <span class="crm-load-more-count">(<?= $remaining ?>)</span>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Modal Quem Fechou (ao mover para coluna Fechado) -->
<div class="modal fade" id="moveClosedByModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title"><i class="bi bi-check-circle text-success"></i> Quem fechou o negócio?</h6>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Selecione o responsável pelo fechamento deste lead:</p>
                <select id="move-closed-by" class="form-select form-select-sm">
                    <?php foreach ($teamMembers as $m): ?>
                    <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="cancelMoveToFechado()">Cancelar</button>
                <button type="button" class="btn btn-sm btn-success" onclick="confirmMoveToFechado()"><i class="bi bi-check-lg"></i> Confirmar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Adicionar Card -->
<div class="modal fade" id="addCardModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Novo Card</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-medium">Título / Nome *</label>
                    <input type="text" id="new-card-title" class="form-control form-control-sm" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-medium" for="new-card-email">E-mail</label>
                    <input type="email" id="new-card-email" class="form-control form-control-sm" autocomplete="off" placeholder="nome@empresa.com">
                    <small class="text-muted" style="font-size:0.68rem">Com e-mail, o lead também aparece em Meus Leads e pode entrar em sequências.</small>
                </div>
                <div class="row g-2">
                    <div class="col-sm-6 mb-3">
                        <label class="form-label small fw-medium">Telefone</label>
                        <input type="text" id="new-card-phone" class="form-control form-control-sm" placeholder="(11) 99999-9999">
                    </div>
                    <div class="col-sm-6 mb-3">
                        <label class="form-label small fw-medium">Valor (R$)</label>
                        <input type="text" id="new-card-value" class="form-control form-control-sm" placeholder="R$ 0,00" oninput="formatCardCurrency(this)">
                        <small class="text-muted" style="font-size:0.68rem">Sincroniza com a Faixa de investimento do briefing.</small>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-sm-6 mb-3">
                        <label class="form-label small fw-medium">Coluna</label>
                        <select id="new-card-column" class="form-select form-select-sm">
                            <?php foreach ($columns as $col): ?>
                            <option value="<?= $col['id'] ?>"><?= escape($col['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6 mb-3">
                        <label class="form-label small fw-medium">Responsável</label>
                        <select id="new-card-assigned" class="form-select form-select-sm">
                            <option value="">Ninguém</option>
                            <?php foreach ($teamMembers as $m): ?>
                            <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-sm-6 mb-3">
                        <label class="form-label small fw-medium">Etiqueta (opcional)</label>
                        <select id="new-card-label" class="form-select form-select-sm">
                            <option value="">Nenhuma</option>
                            <?php foreach (($labels ?? []) as $l): ?>
                            <option value="<?= $l['id'] ?>"><?= escape($l['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6 mb-3">
                        <label class="form-label small fw-medium">Status (opcional)</label>
                        <select id="new-card-status" class="form-select form-select-sm">
                            <option value="">Nenhum</option>
                            <option value="novo">Novo</option>
                            <option value="em_atendimento">Em atendimento</option>
                            <option value="aguardando">Aguardando</option>
                            <option value="concluido">Concluído</option>
                            <option value="perdido">Perdido</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-medium">Descrição</label>
                    <textarea id="new-card-description" class="form-control form-control-sm" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="createCard()">Criar Card</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Adicionar Coluna -->
<div class="modal fade" id="addColumnModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Nova Coluna</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-medium">Nome *</label>
                    <input type="text" id="new-col-name" class="form-control form-control-sm" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-medium">Cor</label>
                    <input type="color" id="new-col-color" class="form-control form-control-sm form-control-color" value="#6c757d">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-medium">Etiqueta (opcional)</label>
                    <select id="new-col-label" class="form-select form-select-sm">
                        <option value="">Nenhuma</option>
                        <?php foreach (($labels ?? []) as $l): ?>
                        <option value="<?= $l['id'] ?>"><?= escape($l['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-medium">Status (opcional)</label>
                    <select id="new-col-status" class="form-select form-select-sm">
                        <option value="">Nenhum</option>
                        <option value="novo">Novo</option>
                        <option value="em_atendimento">Em atendimento</option>
                        <option value="aguardando">Aguardando</option>
                        <option value="concluido">Concluído</option>
                        <option value="perdido">Perdido</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="createColumn()">Criar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Detalhe do Card -->
<div class="modal fade" id="cardDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="card-detail-title">Card</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-card-details" type="button"><i class="bi bi-card-text"></i> Detalhes</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-card-briefing" type="button"><i class="bi bi-clipboard-data"></i> Briefing Comercial</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-card-personal" type="button"><i class="bi bi-person-vcard"></i> Dados pessoais</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-card-engagement" type="button"><i class="bi bi-diagram-3"></i> Sequência e tags</button></li>
                    <li class="nav-item"><button class="nav-link" id="tab-card-emails-btn" data-bs-toggle="tab" data-bs-target="#tab-card-emails" type="button"><i class="bi bi-envelope"></i> E-mails <span class="badge rounded-pill bg-secondary" id="card-emails-count" style="display:none;"></span></button></li>
                    <li class="nav-item"><button class="nav-link" id="tab-card-meetings-btn" data-bs-toggle="tab" data-bs-target="#tab-card-meetings" type="button"><i class="bi bi-calendar2-week"></i> Agendamentos <span class="badge rounded-pill bg-secondary" id="card-meetings-count" style="display:none;"></span></button></li>
                </ul>
                <div class="tab-content">
                <div class="tab-pane fade show active" id="tab-card-details">
                <div class="row g-3">
                    <div class="col-md-8">
                        <div id="card-lead-profile" class="card-lead-profile mb-3" style="display:none;"></div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Nome / Título</label>
                            <input type="text" id="card-title" class="form-control form-control-sm">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Descrição</label>
                            <textarea id="card-description" class="form-control form-control-sm" rows="4"></textarea>
                        </div>
                        <hr>
                        <label class="form-label small fw-medium"><i class="bi bi-clock-history"></i> Atividades</label>
                        <div id="card-activities" style="max-height:200px;overflow-y:auto;" class="mb-3"></div>
                        <div class="d-flex gap-2">
                            <input type="text" id="card-note-input" class="form-control form-control-sm" placeholder="Adicionar nota..." onkeypress="if(event.key==='Enter')addCardNote()">
                            <button class="btn btn-sm btn-outline-primary" onclick="addCardNote()"><i class="bi bi-send"></i></button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Telefone</label>
                            <input type="text" id="card-phone" class="form-control form-control-sm">
                        </div>
                        <div class="mb-3" id="card-email-wrap">
                            <label class="form-label small fw-medium mb-0">E-mail</label>
                            <span class="text-muted d-block" style="font-weight:400;font-size:0.68rem">Vale também em Meus Leads e nas sequências</span>
                            <input type="email" id="card-lead-email" class="form-control form-control-sm" autocomplete="off" placeholder="nome@empresa.com">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium mb-0">Valor (R$)</label>
                            <span class="text-muted d-block" style="font-weight:400;font-size:0.68rem">Faixa de investimento do briefing</span>
                            <input type="text" id="card-value" class="form-control form-control-sm" placeholder="R$ 0,00" oninput="formatCardCurrency(this)">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-medium">Responsável</label>
                            <select id="card-assigned" class="form-select form-select-sm">
                                <option value="">Ninguém</option>
                                <?php foreach ($teamMembers as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3 p-2 rounded" style="background:#fff8e1;">
                            <label class="form-label small fw-medium mb-1"><i class="bi bi-clock-history"></i> Retomar contato em</label>
                            <div class="d-flex gap-1 mb-1">
                                <input type="number" min="1" id="card-followup-amount" class="form-control form-control-sm" placeholder="Ex: 7" style="max-width:80px;">
                                <select id="card-followup-unit" class="form-select form-select-sm">
                                    <option value="minutes">Minutos</option>
                                    <option value="hours">Horas</option>
                                    <option value="days" selected>Dias</option>
                                </select>
                            </div>
                            <label class="form-label small fw-medium mb-1" style="font-size:0.72rem;">Mover para a coluna:</label>
                            <select id="card-followup-column" class="form-select form-select-sm mb-2">
                                <option value="">Primeira coluna (padrão)</option>
                                <?php foreach ($columns as $col): ?>
                                <option value="<?= $col['id'] ?>"><?= escape($col['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-warning w-100" onclick="setFollowUp()"><i class="bi bi-clock"></i> Agendar retomada</button>
                            <small id="card-followup-info" class="text-muted d-block mt-1" style="font-size:0.68rem;"></small>
                        </div>
                        <div class="d-flex gap-2 mb-2">
                            <button class="btn btn-sm btn-success flex-fill" onclick="convertLead()"><i class="bi bi-check-circle"></i> Convertido</button>
                            <button class="btn btn-sm btn-danger flex-fill" onclick="lostLead()"><i class="bi bi-x-circle"></i> Perdido</button>
                        </div>
                        <!-- Select quem fechou (aparece ao converter) -->
                        <div id="closed-by-crm-field" class="mb-2" style="display:none;">
                            <label class="form-label small fw-medium mb-1">Quem fechou o negócio?</label>
                            <select id="crm-closed-by" class="form-select form-select-sm">
                                <?php foreach ($teamMembers as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= escape($m['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="d-flex gap-2 mt-1">
                                <button class="btn btn-sm btn-success flex-fill" onclick="confirmConvert()"><i class="bi bi-check-lg"></i> Confirmar</button>
                                <button class="btn btn-sm btn-outline-secondary flex-fill" onclick="cancelConvert()">Cancelar</button>
                            </div>
                        </div>
                        <button id="card-call-btn" class="btn btn-sm btn-outline-primary w-100 mb-2" style="display:none;" onclick="callFromCardDetail(this)">
                            <i class="bi bi-telephone-outbound"></i> Telefonar
                        </button>
                        <a href="#" id="card-open-chat" class="btn btn-sm btn-outline-success w-100 mb-2" style="display:none;">
                            <i class="bi bi-whatsapp"></i> Abrir no Chat
                        </a>
                        <button class="btn btn-sm btn-primary w-100 mb-2" onclick="saveCardDetail()">Salvar</button>
                        <button class="btn btn-sm btn-outline-danger w-100" onclick="deleteCard()"><i class="bi bi-trash"></i> Excluir</button>
                    </div>
                </div>
                </div><!-- /tab-card-details -->

                <div class="tab-pane fade" id="tab-card-engagement">
                    <div id="card-engagement"></div>
                </div>

                <div class="tab-pane fade" id="tab-card-personal">
                    <div id="card-personal-content"></div>
                </div>
                <div class="tab-pane fade" id="tab-card-briefing">
                    <div id="card-briefing-content">
                        <div class="text-muted small text-center py-4">Carregando briefing...</div>
                    </div>
                </div>

                <div class="tab-pane fade" id="tab-card-emails">
                    <div id="card-emails-content">
                        <div class="text-muted small text-center py-4">Carregando e-mails...</div>
                    </div>
                </div>

                <!-- Agendamentos: reuniões do lead, com o mesmo formulário da Agenda -->
                <div class="tab-pane fade" id="tab-card-meetings">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="small text-muted">Reuniões deste lead na Agenda.</div>
                        <button type="button" class="btn btn-sm btn-primary" id="card-meeting-new" onclick="cardScheduleMeeting()" style="display:none;"><i class="bi bi-calendar-plus"></i> Agendar reunião</button>
                    </div>
                    <div id="card-meetings-content">
                        <div class="text-muted small text-center py-4">Carregando agendamentos...</div>
                    </div>
                </div>
                </div><!-- /tab-content -->
            </div>
        </div>
    </div>
</div>

<style>
.crm-kanban-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 10px; }
.crm-card-role { font-size: 0.72rem; color: #6c757d; margin: -2px 0 4px; }
.crm-origin-badge { font-size: 0.62rem; color: #fff; }
.card-lead-profile { border: 1px solid #e3e8ee; border-radius: 10px; padding: 10px 12px; background: #f8fbff; }
.card-lead-profile .clp-title { font-size: 0.78rem; font-weight: 700; color: #495057; }
.card-lead-profile .badge { font-size: 0.68rem; white-space: normal; text-align: left; }
.clp-grid { display: grid; grid-template-columns: max-content 1fr; gap: 3px 12px; font-size: 0.82rem; }
.clp-grid dt { font-weight: 500; color: #6c757d; }
.clp-grid dd { margin: 0; word-break: break-word; min-width: 0; }
@media (max-width: 575.98px) {
    .clp-grid { grid-template-columns: 1fr; gap: 0; }
    .clp-grid dd { margin-bottom: 5px; }
}
/* Aba E-mails do card */
.ce-summary { font-size: 0.8rem; color: #495057; background: #f8f9fb; border: 1px solid #e9ecef; border-radius: 8px; padding: 8px 10px; }
.ce-conv { border: 1px solid #e3e8ee; border-radius: 10px; margin-top: 12px; overflow: hidden; }
.ce-conv-hd { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; padding: 8px 12px; background: #f8fbff; border-bottom: 1px solid #e3e8ee; }
.ce-conv-subject { font-weight: 600; font-size: 0.86rem; color: #333; word-break: break-word; min-width: 0; }
.ce-conv-bd { padding: 10px 12px; display: flex; flex-direction: column; gap: 10px; }
.ce-msg { border-radius: 10px; padding: 8px 10px; max-width: 92%; font-size: 0.82rem; min-width: 0; }
.ce-msg.out { align-self: flex-end; background: #eef5ff; border: 1px solid #d6e6ff; }
.ce-msg.in { align-self: flex-start; background: #ecfaf5; border: 1px solid #c9eee0; }
.ce-msg.failed { background: #fff3f3; border-color: #f5c2c7; }
.ce-msg-hd { display: flex; flex-wrap: wrap; gap: 4px 8px; align-items: center; font-size: 0.74rem; color: #555; margin-bottom: 4px; }
.ce-msg-hd strong { color: #222; }
.ce-msg-hd .badge { font-size: 0.64rem; font-weight: 500; }
.ce-msg-preview { color: #444; word-break: break-word; }
.ce-msg-text { white-space: pre-wrap; word-break: break-word; color: #222; }
.ce-msg-toggle { font-size: 0.74rem; padding: 0; }
.ce-frame { width: 100%; border: 1px solid #e3e8ee; border-radius: 6px; background: #fff; min-height: 120px; margin-top: 6px; }
.ce-legacy { font-size: 0.76rem; color: #6c757d; align-self: flex-start; }
@media (max-width: 575.98px) {
    .ce-msg { max-width: 100%; }
    .ce-conv-bd { padding: 8px; }
}
.briefing-view-item { padding: 8px 0; border-bottom: 1px solid #f0f0f0; }
.briefing-view-item:last-child { border-bottom: none; }
.briefing-view-label { font-size: 0.72rem; color: #888; text-transform: uppercase; letter-spacing: 0.3px; }
.briefing-view-value { font-size: 0.88rem; color: #333; margin-top: 2px; white-space: pre-wrap; }
.crm-column { background: #f8f9fa; border-radius: 12px; padding: 0; display: flex; flex-direction: column; max-height: calc(100vh - 180px); }
.crm-column-header { padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; flex-shrink: 0; }
.crm-col-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
.crm-cards-scroll { flex: 1; overflow-y: auto; min-height: 80px; padding-bottom: 8px; }
.crm-cards-list { padding: 8px 8px 0; min-height: 80px; }
.crm-load-more { display: block; width: calc(100% - 16px); margin: 0 8px; font-size: 0.75rem; }
.crm-card { background: #fff; border-radius: 8px; padding: 12px; margin-bottom: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); cursor: pointer; transition: transform 0.15s, box-shadow 0.15s; }
.crm-card:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
.crm-card.outcome-converted { border-left: 3px solid #2e7d32; }
.crm-card.outcome-lost { border-left: 3px solid #c62828; opacity: 0.75; }
.crm-card-title { font-size: 0.85rem; font-weight: 500; margin-bottom: 4px; }
.crm-card-phone { font-size: 0.72rem; color: #666; margin-bottom: 4px; }
.crm-card-footer { display: flex; justify-content: space-between; align-items: center; font-size: 0.7rem; margin-top: 6px; }
.crm-ghost { opacity: 0.4; background: #E0F7F4 !important; border: 2px dashed var(--primary) !important; }
.crm-drag { box-shadow: 0 8px 25px rgba(0,0,0,0.15) !important; transform: rotate(2deg); }
.activity-item { padding: 6px 0; border-bottom: 1px solid #f0f0f0; font-size: 0.78rem; }
.activity-item:last-child { border-bottom: none; }
.activity-note { background: #fffde7; padding: 6px 10px; border-radius: 6px; margin: 4px 0; }
</style>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
const BASE = '<?= baseUrl("") ?>';
const BOARD_ID = <?= $board['id'] ?>;
let currentCardId = null;

// =========================================
// DRAG AND DROP
// =========================================
let pendingMoveData = null; // Armazena dados de move pendente (coluna Fechado)

// Cada coluna abre com os primeiros cards (CrmBoard::CARDS_PAGE_SIZE); "Carregar mais"
// traz os próximos. Com poucos cards na tela a animação do arraste fica leve.
const columnEl = (columnId) => document.querySelector(`.crm-column[data-column-id="${columnId}"]`);
const columnTotal = (columnId) => parseInt(columnEl(columnId)?.dataset.total || '0', 10);

// Ajusta o total da coluna (badge e "Carregar mais") sem recarregar.
function setColumnTotal(columnId, total) {
    const col = columnEl(columnId);
    if (!col) return;
    col.dataset.total = Math.max(0, total);
    updateColumnCounts();
}

// Vizinhos do card na tela: o servidor coloca o card entre eles (a tela tem só parte da coluna).
function cardNeighbors(item) {
    let before = item.nextElementSibling, after = item.previousElementSibling;
    while (before && !before.dataset.cardId) before = before.nextElementSibling;
    while (after && !after.dataset.cardId) after = after.previousElementSibling;
    return { before: before ? before.dataset.cardId : '', after: after ? after.dataset.cardId : '' };
}

// Devolve o card para onde estava (falha ou cancelamento).
function revertCardMove(evt) {
    evt.item.remove(); // tira antes: oldIndex é a posição entre os OUTROS cards
    evt.from.insertBefore(evt.item, evt.from.children[evt.oldIndex] || null);
    if (evt.from !== evt.to) {
        setColumnTotal(evt.from.dataset.columnId, columnTotal(evt.from.dataset.columnId) + 1);
        setColumnTotal(evt.to.dataset.columnId, columnTotal(evt.to.dataset.columnId) - 1);
    }
}

document.querySelectorAll('.crm-cards-list').forEach(list => {
    new Sortable(list, {
        group: 'crm-cards',
        animation: 200,
        ghostClass: 'crm-ghost',
        dragClass: 'crm-drag',
        onEnd: function(evt) {
            // Soltou no mesmo lugar: nada a gravar.
            if (evt.from === evt.to && evt.oldIndex === evt.newIndex) return;

            const cardId = evt.item.dataset.cardId;
            const newColumnId = evt.to.dataset.columnId;
            const position = [...evt.to.children].indexOf(evt.item);
            const nb = cardNeighbors(evt.item);
            if (evt.from !== evt.to) {
                setColumnTotal(evt.from.dataset.columnId, columnTotal(evt.from.dataset.columnId) - 1);
                setColumnTotal(newColumnId, columnTotal(newColumnId) + 1);
            }

            const fd = new FormData();
            fd.append('card_id', cardId);
            fd.append('column_id', newColumnId);
            fd.append('position', position);
            fd.append('before_card_id', nb.before);
            fd.append('after_card_id', nb.after);

            fetch(BASE + 'crm/moveCard', { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
            .then(r => r.json())
            .then(data => {
                if (data.success) return;
                // Coluna de fechamento (Fechado/Ganho/Convertido — regra do servidor):
                // pede quem fechou e grava pelo modal.
                if (data.requires_closed_by) {
                    pendingMoveData = { cardId, newColumnId, position, nb, evt };
                    new bootstrap.Modal(document.getElementById('moveClosedByModal')).show();
                    return;
                }
                revertCardMove(evt);
                alert(data.error || 'Não foi possível mover o card.');
            })
            .catch(() => {
                revertCardMove(evt);
                alert('Não foi possível mover o card (conexão ou sessão expirada). Recarregue a página e tente de novo.');
            });
        }
    });
});

function confirmMoveToFechado() {
    if (!pendingMoveData) return;
    const closedBy = document.getElementById('move-closed-by').value;
    if (!closedBy) { alert('Selecione quem fechou o negócio.'); return; }

    const fd = new FormData();
    fd.append('card_id', pendingMoveData.cardId);
    fd.append('column_id', pendingMoveData.newColumnId);
    fd.append('position', pendingMoveData.position);
    fd.append('before_card_id', pendingMoveData.nb.before);
    fd.append('after_card_id', pendingMoveData.nb.after);
    fd.append('closed_by', closedBy);

    fetch(BASE + 'crm/moveCard', { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .catch(() => ({ success: false, error: 'Não foi possível mover o card (conexão ou sessão expirada).' }))
    .then(data => {
        if (data.success) {
            bootstrap.Modal.getInstance(document.getElementById('moveClosedByModal')).hide();
            updateColumnCounts();
            // Atualizar visual do card para mostrar como convertido
            const cardEl = document.querySelector(`[data-card-id="${pendingMoveData.cardId}"]`);
            if (cardEl) cardEl.classList.add('outcome-converted');
            pendingMoveData = null;
        } else {
            alert(data.error || 'Erro ao mover card.');
        }
    });
}

function cancelMoveToFechado() {
    if (pendingMoveData) {
        // Reverter o card para a posição original
        revertCardMove(pendingMoveData.evt);
        pendingMoveData = null;
    }
    bootstrap.Modal.getInstance(document.getElementById('moveClosedByModal')).hide();
}

// Badge = total da coluna no banco (não só os carregados); "Carregar mais" mostra quantos faltam.
function updateColumnCounts() {
    document.querySelectorAll('.crm-column').forEach(col => {
        const list = col.querySelector('.crm-cards-list');
        const badge = col.querySelector('.crm-col-count');
        const total = parseInt(col.dataset.total || '0', 10);
        if (badge) badge.textContent = total;
        const more = col.querySelector('.crm-load-more');
        if (list && more) {
            const left = Math.max(0, total - list.querySelectorAll('.crm-card').length);
            more.classList.toggle('d-none', left === 0);
            const n = more.querySelector('.crm-load-more-count');
            if (n) n.textContent = '(' + left + ')';
        }
    });
}

// Filtro atual da busca do quadro (vale para "Carregar mais" e para recarregar as colunas).
function boardFilterParams() {
    const p = new URLSearchParams();
    const q = (document.getElementById('board-search').value || '').trim();
    const label = document.getElementById('board-label-filter').value;
    if (q) p.set('q', q);
    if (label) p.set('label', label);
    return p;
}

// Busca a página de cards da coluna. replace=true troca a lista (filtro novo).
function fetchColumnCards(columnId, offset, replace) {
    const col = columnEl(columnId);
    const list = col.querySelector('.crm-cards-list');
    const btn = col.querySelector('.crm-load-more');
    const p = boardFilterParams();
    p.set('offset', offset);
    if (btn) btn.disabled = true;
    return fetch(BASE + 'crm/columnCards/' + columnId + '?' + p.toString(), { headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            if (btn) btn.disabled = false;
            if (!d.success) { alert(d.error || 'Não foi possível carregar os cards.'); return; }
            if (replace) list.innerHTML = '';
            const tmp = document.createElement('div');
            tmp.innerHTML = d.html;
            // Não repete card que já está na tela (ex.: arrastado para cá enquanto isso).
            [...tmp.children].forEach(el => {
                if (!document.querySelector(`.crm-card[data-card-id="${el.dataset.cardId}"]`)) list.appendChild(el);
            });
            col.dataset.total = d.total;
            updateColumnCounts();
        })
        .catch(() => { if (btn) btn.disabled = false; alert('Não foi possível carregar os cards. Tente de novo.'); });
}

function loadMoreCards(columnId) {
    const list = columnEl(columnId).querySelector('.crm-cards-list');
    fetchColumnCards(columnId, list.querySelectorAll('.crm-card').length, false);
}

// =========================================
// CARDS CRUD
// =========================================
function openAddCardModal() {
    document.getElementById('new-card-title').value = '';
    document.getElementById('new-card-email').value = '';
    document.getElementById('new-card-phone').value = '';
    document.getElementById('new-card-value').value = '';
    document.getElementById('new-card-description').value = '';
    new bootstrap.Modal(document.getElementById('addCardModal')).show();
}

function createCard() {
    const fd = new FormData();
    fd.append('column_id', document.getElementById('new-card-column').value);
    fd.append('title', document.getElementById('new-card-title').value);
    fd.append('lead_email', document.getElementById('new-card-email').value.trim());
    fd.append('phone', document.getElementById('new-card-phone').value);
    fd.append('value', parseCurrency(document.getElementById('new-card-value').value));
    fd.append('assigned_to', document.getElementById('new-card-assigned').value);
    fd.append('label_id', document.getElementById('new-card-label').value);
    fd.append('status', document.getElementById('new-card-status').value);
    fd.append('description', document.getElementById('new-card-description').value);

    fetch(BASE + 'crm/createCard', { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.error || 'Erro ao criar card');
        }
    });
}

// Ligação VoIP direto do card (kanban)
function callFromCard(contactId, name, phone, btn) {
    if (btn.dataset.loading === '1') return;
    btn.dataset.loading = '1';
    const o = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:12px;height:12px;"></span>';
    fetch(BASE + 'crm/dialLead/' + contactId, { method: 'POST', headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            btn.dataset.loading = '0'; btn.innerHTML = o;
            if (d.error) { alert(d.error); return; }
            if (typeof window.nvCall !== 'function') { alert('Webphone não disponível. Recarregue a página.'); return; }
            window.nvCall(d.called, d.call_record_id, d.lead || { id: contactId, name: name, phone: phone });
        })
        .catch(() => { btn.dataset.loading = '0'; btn.innerHTML = o; alert('Erro ao iniciar a ligação.'); });
}

// Ligação VoIP do modal de detalhes do card
function callFromCardDetail(btn) {
    if (!currentCardId) return;
    // Pega o contact_id do card aberto via o link do chat (que contém o contact_id)
    const chatBtn = document.getElementById('card-open-chat');
    if (!chatBtn || chatBtn.style.display === 'none') { alert('Este card não tem um contato vinculado.'); return; }
    const href = chatBtn.href || '';
    const contactId = href.split('/').pop();
    if (!contactId) { alert('Contato não encontrado.'); return; }
    callFromCard(parseInt(contactId), document.getElementById('card-title').value, document.getElementById('card-phone').value, btn);
}

// Busca/etiqueta no banco (a tela só tem parte dos cards): recarrega cada coluna
// com o filtro. Espera a digitação parar para não disparar uma busca por tecla.
let boardFilterTimer = null;
function filterBoardCards() {
    clearTimeout(boardFilterTimer);
    boardFilterTimer = setTimeout(() => {
        const filtering = boardFilterParams().toString() !== '';
        const cols = [...document.querySelectorAll('.crm-column')];
        Promise.all(cols.map(c => fetchColumnCards(c.dataset.columnId, 0, true))).then(() => {
            const found = cols.reduce((s, c) => s + parseInt(c.dataset.total || '0', 10), 0);
            document.getElementById('board-filter-count').textContent = filtering ? (found + ' card(s) encontrado(s)') : '';
        });
    }, 300);
}

function moveColumn(ev, columnId, dir) {
    ev.preventDefault();
    const ids = Array.from(document.querySelectorAll('#kanban-board > .crm-column')).map(c => parseInt(c.dataset.columnId));
    const i = ids.indexOf(columnId), j = i + dir;
    if (i < 0 || j < 0 || j >= ids.length) return;
    [ids[i], ids[j]] = [ids[j], ids[i]];
    const fd = new FormData();
    ids.forEach(id => fd.append('column_ids[]', id));
    fetch(BASE + 'crm/reorderColumns/<?= (int) $board['id'] ?>', { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json()).then(d => { if (d.error) alert(d.error); else location.reload(); });
}

function openCardDetail(cardId) {
    event.stopPropagation();
    currentCardId = cardId;

    fetch(BASE + 'crm/cardDetail/' + cardId, { headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => {
        const card = data.card;
        currentCard = card;
        // Título do lead = nome atual do contato do WhatsApp (se vinculado), senão o título do card
        const displayTitle = card.contact_name || card.title || '';
        const titleEl = document.getElementById('card-detail-title');
        titleEl.textContent = displayTitle;
        if (card.in_recovery == 1) {
            titleEl.insertAdjacentHTML('beforeend', ' <span class="badge align-middle" style="font-size:0.6rem;background:#7e57c2;color:#fff;"><i class="bi bi-arrow-repeat"></i> Em recuperação</span>');
        }
        const cardTitleEl = document.getElementById('card-title');
        const cardPhoneEl = document.getElementById('card-phone');
        const cardEmailEl = document.getElementById('card-lead-email');
        cardTitleEl.value = displayTitle;
        document.getElementById('card-description').value = card.description || '';
        cardPhoneEl.value = card.phone || card.contact_phone || '';
        cardEmailEl.value = card.lead_email || '';
        // Valores originais: só o que o usuário mudou é enviado (não sobrescreve o contato à toa).
        cardTitleEl.dataset.orig = cardTitleEl.value;
        cardPhoneEl.dataset.orig = cardPhoneEl.value;
        cardEmailEl.dataset.orig = cardEmailEl.value;
        cardTitleEl.dataset.linked = card.contact_id ? '1' : '';
        // Valor: prioriza a faixa de investimento do briefing; senão usa o value numérico
        let displayValue = '';
        if (card.investment_range) {
            displayValue = card.investment_range;
        } else if (card.value) {
            displayValue = 'R$ ' + parseFloat(card.value).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        document.getElementById('card-value').value = displayValue;
        document.getElementById('card-assigned').value = card.assigned_to || '';

        // Botão "Abrir no Chat" — leva direto à conversa do contato vinculado
        const openChatBtn = document.getElementById('card-open-chat');
        const callBtn = document.getElementById('card-call-btn');
        if (openChatBtn) {
            if (card.contact_id) {
                openChatBtn.href = BASE + 'whatsapp/chat/' + card.contact_id;
                openChatBtn.style.display = '';
                if (callBtn) callBtn.style.display = '';
            } else {
                openChatBtn.style.display = 'none';
                if (callBtn) callBtn.style.display = 'none';
            }
        }
        document.getElementById('card-followup-amount').value = '';
        document.getElementById('card-followup-unit').value = 'days';
        document.getElementById('card-followup-column').value = card.follow_up_column_id || '';
        const fuInfo = document.getElementById('card-followup-info');
        if (fuInfo) {
            if (card.follow_up_at) {
                const dt = new Date(card.follow_up_at.replace(' ', 'T'));
                fuInfo.textContent = 'Retomada agendada para ' + dt.toLocaleString('pt-BR');
            } else {
                fuInfo.textContent = '';
            }
        }

        // Atividades
        const actDiv = document.getElementById('card-activities');
        if (data.activities && data.activities.length) {
            actDiv.innerHTML = data.activities.map(a => {
                const icon = a.activity_type === 'note' ? 'bi-sticky' : (a.activity_type === 'move' ? 'bi-arrows-move' : 'bi-plus-circle');
                const cls = a.activity_type === 'note' ? 'activity-note' : '';
                return `<div class="activity-item ${cls}"><i class="bi ${icon} me-1"></i><strong>${a.user_name || 'Sistema'}</strong>: ${a.description}<br><small class="text-muted">${formatTime(a.created_at)}</small></div>`;
            }).join('');
        } else {
            actDiv.innerHTML = '<div class="text-muted small">Nenhuma atividade</div>';
        }

        renderBriefing(data.briefing);
        renderPersonal(data.personal);
        renderLeadProfile(data.profile || {}, data.origin || null);
        prepareCardEmails(cardId, data.email_summary || null);
        loadLeadEngagement('card-engagement', card.contact_id || null);
        loadCardMeetings(cardId);

        bootstrap.Modal.getOrCreateInstance(document.getElementById('cardDetailModal')).show();
    });
}

// =========================================
// ABA AGENDAMENTOS DO CARD: reuniões do lead e "Agendar reunião" com o mesmo
// formulário da Agenda (agenda/_modal.php). O card fecha enquanto o formulário está
// aberto e volta sozinho, já com a lista atualizada.
// =========================================
let currentCard = null;
let cardMeetingReturn = false; // reabrir o card quando o formulário de reunião fechar
const MEETING_STATUS = { a_agendar: ['A agendar', 'bg-secondary'], agendada: ['Agendada', 'bg-primary'], confirmada: ['Confirmada', 'bg-info text-dark'],
    realizada: ['Realizada', 'bg-success'], convertida: ['Convertida', 'bg-success'], remarcada: ['Remarcada', 'bg-warning text-dark'], cancelada: ['Cancelada', 'bg-danger'] };
const MEETING_TYPE = { comercial: 'Comercial', operacional: 'Operacional', externo: 'Convite externo', interno: 'Interno' };

function loadCardMeetings(cardId) {
    const box = document.getElementById('card-meetings-content');
    const badge = document.getElementById('card-meetings-count');
    box.innerHTML = '<div class="text-muted small text-center py-4">Carregando agendamentos...</div>';
    document.getElementById('card-meeting-new').style.display = 'none';
    fetch(BASE + 'crm/cardMeetings/' + cardId, { headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => { if (currentCardId === cardId) renderCardMeetings(d); })
        .catch(() => { box.innerHTML = '<div class="text-danger small text-center py-4">Não foi possível carregar os agendamentos.</div>'; if (badge) badge.style.display = 'none'; });
}

function renderCardMeetings(d) {
    const box = document.getElementById('card-meetings-content');
    const badge = document.getElementById('card-meetings-count');
    const list = (d && d.meetings) || [];
    const canSchedule = !!(d && d.can_schedule) && typeof openMeetingModalForContact === 'function';
    if (badge) { badge.textContent = list.length; badge.style.display = list.length ? '' : 'none'; }
    document.getElementById('card-meeting-new').style.display = (canSchedule && d.has_contact) ? '' : 'none';
    if (!d || !d.success) { box.innerHTML = '<div class="text-danger small text-center py-4">' + ceEsc((d && d.error) || 'Não foi possível carregar os agendamentos.') + '</div>'; return; }
    if (!d.has_contact) { box.innerHTML = '<div class="text-muted small text-center py-4">Este card não tem um lead vinculado. Preencha o e-mail em Detalhes e salve para poder agendar por aqui.</div>'; return; }
    if (!list.length) {
        box.innerHTML = '<div class="text-muted small text-center py-4">Nenhuma reunião com este lead ainda.' + (canSchedule ? ' Use "Agendar reunião".' : '') + '</div>';
        return;
    }
    box.innerHTML = '<div class="list-group" id="card-meetings-list">' + list.map(m => {
        const st = MEETING_STATUS[m.status] || [m.status || '—', 'bg-secondary'];
        const when = m.meeting_at ? ceDate(m.meeting_at) : 'Sem data';
        const tag = canSchedule ? 'button type="button"' : 'div';
        const close = canSchedule ? 'button' : 'div';
        return `<${tag} class="list-group-item list-group-item-action d-flex justify-content-between align-items-start gap-2" data-meeting-id="${m.id}" ${canSchedule ? `onclick="cardOpenMeeting(${parseInt(m.id, 10)})"` : ''}>
            <div class="text-start">
                <div class="fw-semibold small">${ceEsc(m.title || 'Reunião')}</div>
                <div class="text-muted" style="font-size:0.75rem;"><i class="bi bi-clock"></i> ${when} · ${ceEsc(MEETING_TYPE[m.meeting_type] || m.meeting_type || '')}${m.assigned_name ? ' · ' + ceEsc(m.assigned_name) : ''}</div>
                ${m.meet_link ? `<a href="${ceEsc(m.meet_link)}" target="_blank" rel="noopener" class="small" onclick="event.stopPropagation()"><i class="bi bi-camera-video"></i> Link da reunião</a>` : ''}
            </div>
            <span class="badge ${st[1]}">${ceEsc(st[0])}</span>
        </${close}>`;
    }).join('') + '</div>';
}

// Fecha o card, abre o formulário da Agenda e marca para o card voltar depois.
function openMeetingFromCard(openFn) {
    if (typeof openMeetingModal !== 'function') { alert('Você não tem acesso à Agenda.'); return; }
    cardMeetingReturn = true;
    const el = document.getElementById('cardDetailModal');
    el.addEventListener('hidden.bs.modal', () => openFn(), { once: true });
    bootstrap.Modal.getOrCreateInstance(el).hide();
}
function cardScheduleMeeting() {
    if (!currentCard || !currentCard.contact_id) return;
    const c = currentCard;
    openMeetingFromCard(() => openMeetingModalForContact({
        contact_id: c.contact_id, name: c.contact_name || c.title || '', email: c.lead_email || '',
        phone: c.contact_phone || c.phone || '', assigned_to: c.assigned_to || null,
    }));
}
function cardOpenMeeting(id) { openMeetingFromCard(() => openMeetingModal(id)); }

// Salvou/excluiu no formulário: o próprio formulário fecha; aqui só não recarrega a página.
window.onMeetingSaved = function () {};
document.addEventListener('DOMContentLoaded', () => {
    const mm = document.getElementById('meetingModal');
    if (!mm) return;
    mm.addEventListener('hidden.bs.modal', () => {
        if (!cardMeetingReturn) return;
        cardMeetingReturn = false;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('cardDetailModal')).show();
        const tabBtn = document.getElementById('tab-card-meetings-btn');
        if (tabBtn) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        if (currentCardId) loadCardMeetings(currentCardId);
    });
});

// =========================================
// ABA E-MAILS DO CARD: enviados, respostas do lead e nossas respostas
// =========================================
let cardEmailsFor = null;      // card cujos e-mails já estão na aba
let cardEmailsItems = {};      // key -> item (para abrir o e-mail completo)
const CE_SOURCE = { sequence: 'Sequência', manual: 'Envio manual', inbox_reply: 'Resposta pela Caixa de entrada' };

function ceEsc(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function ceDate(dt) {
    if (!dt) return '';
    const d = new Date(String(dt).replace(' ', 'T'));
    if (isNaN(d)) return ceEsc(dt);
    const p = n => String(n).padStart(2, '0');
    return `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`;
}
function ceCount(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

// Ao abrir o card: mostra a contagem na aba e só busca os e-mails quando a aba for aberta.
function prepareCardEmails(cardId, summary) {
    cardEmailsFor = null;
    cardEmailsItems = {};
    const badge = document.getElementById('card-emails-count');
    if (badge) {
        const total = summary ? (summary.total || 0) : 0;
        badge.textContent = total;
        badge.style.display = total ? '' : 'none';
        const replied = summary && summary.replies, bounced = summary && summary.bounced;
        badge.className = 'badge rounded-pill ' + (replied ? 'bg-success' : (bounced ? 'bg-danger' : 'bg-secondary'));
        badge.title = replied ? 'O lead respondeu' : (bounced ? 'Um e-mail para este lead voltou' : '');
    }
    document.getElementById('card-emails-content').innerHTML = '<div class="text-muted small text-center py-4">Carregando e-mails...</div>';
    const pane = document.getElementById('tab-card-emails');
    if (pane && pane.classList.contains('active')) loadCardEmails(cardId);
}
document.getElementById('tab-card-emails-btn').addEventListener('shown.bs.tab', () => { if (currentCardId) loadCardEmails(currentCardId); });

function loadCardEmails(cardId) {
    if (cardEmailsFor === cardId) return;
    cardEmailsFor = cardId;
    const box = document.getElementById('card-emails-content');
    fetch(BASE + 'crm/cardEmails/' + cardId, { headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => { if (cardEmailsFor === cardId) renderCardEmails(d); })
        .catch(() => { cardEmailsFor = null; box.innerHTML = '<div class="text-danger small text-center py-4">Não foi possível carregar os e-mails.</div>'; });
}

function renderCardEmails(d) {
    const box = document.getElementById('card-emails-content');
    if (d.error) { box.innerHTML = `<div class="text-danger small text-center py-4">${ceEsc(d.error)}</div>`; return; }
    if (!d.linked) { box.innerHTML = '<div class="text-muted small text-center py-4">Este card não está ligado a um lead, então não há e-mails para mostrar.</div>'; return; }
    const convs = d.conversations || [];
    if (!convs.length) {
        box.innerHTML = '<div class="text-muted small text-center py-4"><i class="bi bi-envelope" style="font-size:1.6rem;opacity:.4"></i><br>Nenhum e-mail com este lead ainda.<br>Os e-mails enviados pelas sequências e pela Prospecção E-mail, as respostas do lead e as respostas que mandarmos pela Caixa de entrada aparecem aqui.</div>';
        return;
    }
    const s = d.summary || {};
    let sum = `<i class="bi bi-envelope-paper"></i> <strong>${ceCount(s.sent || 0, 'e-mail enviado', 'e-mails enviados')}</strong> · <strong>${ceCount(s.replies || 0, 'resposta do lead', 'respostas do lead')}</strong>`;
    if (s.last_reply_at) sum += ` · última resposta em ${ceDate(s.last_reply_at)}`;
    if (s.failed) sum += ` · <span class="text-danger">${ceCount(s.failed, 'envio falhou', 'envios falharam')}</span>`;
    if (s.bounced) sum += ` · <span class="text-danger">${ceCount(s.bounced, 'e-mail devolvido', 'e-mails devolvidos')}</span>`;

    cardEmailsItems = {};
    box.innerHTML = `<div class="ce-summary" id="ce-summary">${sum}</div>` + convs.map(c => {
        const msgs = c.items.map(ceMessage).join('');
        const legacy = c.reply_without_text_at
            ? `<div class="ce-legacy"><i class="bi bi-reply"></i> O lead respondeu em ${ceDate(c.reply_without_text_at)}. O texto dessa resposta não foi guardado (resposta detectada antes desta melhoria); veja na Caixa de entrada.</div>`
            : '';
        return `<div class="ce-conv">
            <div class="ce-conv-hd">
                <span class="ce-conv-subject"><i class="bi bi-chat-left-text"></i> ${ceEsc(c.subject)}</span>
                <span class="small text-muted">${ceCount(c.count, 'e-mail', 'e-mails')}${c.has_reply ? ' <span class="badge bg-success">Lead respondeu</span>' : ''}</span>
            </div>
            <div class="ce-conv-bd">${msgs}${legacy}</div>
        </div>`;
    }).join('');
}

function ceMessage(it) {
    cardEmailsItems[it.key] = it;
    const hasFull = it.direction === 'in' ? !!it.body_text : !!it.body_html;
    let hd;
    if (it.direction === 'in') {
        hd = `<i class="bi bi-reply-fill text-success"></i> <strong>Resposta do lead</strong>${it.from ? ' <span class="text-muted">' + ceEsc(it.from) + '</span>' : ''} · ${ceDate(it.at)}`;
    } else {
        const src = CE_SOURCE[it.source] || 'Envio';
        hd = `<i class="bi bi-send-fill text-primary"></i> <strong>Enviado</strong>${it.sender ? ' por ' + ceEsc(it.sender) : ''} · ${src}${it.sequence ? ': ' + ceEsc(it.sequence) : ''} · ${ceDate(it.at)}`;
        if (it.bounced_at) hd += ` <span class="badge bg-danger" title="O servidor do lead devolveu este e-mail">Devolvido em ${ceDate(it.bounced_at)}</span>`;
        if (it.status === 'failed') hd += ` <span class="badge bg-danger" title="${ceEsc(it.error || '')}">Falhou</span>`;
        else if (it.status === 'queued') hd += ' <span class="badge bg-secondary">Na fila</span>';
        if (it.opens > 0) hd += ` <span class="badge bg-light text-dark border" title="Aberturas registradas pelo pixel (sinal aproximado)">Aberto ${it.opens}x</span>`;
        if (it.clicks > 0) hd += ` <span class="badge bg-light text-dark border">Clicou em link</span>`;
        if (it.replied_at) hd += ` <span class="badge bg-success">Respondido em ${ceDate(it.replied_at)}</span>`;
    }
    const to = (it.direction === 'out' && it.to) ? `<div class="text-muted" style="font-size:0.72rem;">Para: ${ceEsc(it.to)}</div>` : '';
    const failed = (it.status === 'failed' || it.bounced_at) && it.error
        ? `<div class="text-danger" style="font-size:0.74rem;">${it.bounced_at ? '' : 'Erro: '}${ceEsc(it.error)}</div>` : '';
    return `<div class="ce-msg ${it.direction}${(it.status === 'failed' || it.bounced_at) ? ' failed' : ''}" data-key="${ceEsc(it.key)}">
        <div class="ce-msg-hd">${hd}</div>${to}${failed}
        <div class="ce-msg-preview">${it.preview ? ceEsc(it.preview) : '<em class="text-muted">sem texto</em>'}</div>
        <div class="ce-msg-full" style="display:none;"></div>
        ${hasFull ? `<button type="button" class="btn btn-link ce-msg-toggle" onclick="toggleCardEmail(this)"><i class="bi bi-arrows-angle-expand"></i> Ver e-mail completo</button>` : ''}
    </div>`;
}

// Abre/fecha o e-mail completo. E-mail enviado (HTML) abre num quadro isolado,
// sem scripts; resposta do lead (texto) aparece como texto.
function toggleCardEmail(btn) {
    const msg = btn.closest('.ce-msg');
    const it = cardEmailsItems[msg.dataset.key];
    const full = msg.querySelector('.ce-msg-full');
    const preview = msg.querySelector('.ce-msg-preview');
    const open = full.style.display === 'none';
    if (open && !full.dataset.ready && it) {
        if (it.direction === 'in') {
            full.innerHTML = `<div class="ce-msg-text">${ceEsc(it.body_text)}</div>`;
        } else {
            const frame = document.createElement('iframe');
            frame.className = 'ce-frame';
            frame.title = 'E-mail enviado';
            frame.setAttribute('sandbox', 'allow-same-origin allow-popups allow-popups-to-escape-sandbox');
            frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><base target="_blank">'
                + '<style>body{font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#333;margin:10px;word-break:break-word}img{max-width:100%;height:auto}</style>'
                + '</head><body>' + (it.body_html || '') + '</body></html>';
            frame.addEventListener('load', () => {
                try { frame.style.height = Math.min(700, frame.contentDocument.documentElement.scrollHeight + 6) + 'px'; } catch (e) {}
            });
            full.appendChild(frame);
        }
        full.dataset.ready = '1';
    }
    full.style.display = open ? '' : 'none';
    preview.style.display = open ? 'none' : '';
    btn.innerHTML = open ? '<i class="bi bi-arrows-angle-contract"></i> Recolher' : '<i class="bi bi-arrows-angle-expand"></i> Ver e-mail completo';
}

// Dados do lead (e-mail, cargo, empresa, LinkedIn...) e origem, no topo do card.
function renderLeadProfile(p, origin) {
    const box = document.getElementById('card-lead-profile');
    if (!box) return;
    const esc = (s) => escapeHtmlSafe(String(s ?? ''));
    const safeUrl = (u) => {
        u = String(u || '').trim();
        if (!u) return '';
        if (!/^https?:\/\//i.test(u)) u = 'https://' + u;
        return /^https?:\/\/[^\s"'<>]+$/i.test(u) ? u : '';
    };
    const rows = [];
    if (p.email) rows.push(['envelope', 'E-mail', `<a href="mailto:${esc(p.email)}">${esc(p.email)}</a>`
        + (p.email_bounced ? ' <span class="badge bg-danger" id="card-email-bounced" title="Um e-mail para este endereço voltou como inexistente. O lead saiu das sequências e novos e-mails ficam bloqueados. Corrigir o e-mail do lead libera de novo.">e-mail inválido</span>' : '')]);
    if (p.phone) rows.push(['telephone', 'Telefone', esc(p.phone)]);
    if (p.job_title) rows.push(['briefcase', 'Cargo', esc(p.job_title)]);
    if (p.company) rows.push(['building', 'Empresa', esc(p.company)]);
    if (p.linkedin) { const u = safeUrl(p.linkedin); rows.push(['linkedin', 'LinkedIn', u ? `<a href="${esc(u)}" target="_blank" rel="noopener">${esc(p.linkedin.replace(/^https?:\/\/(www\.)?/i, ''))}</a>` : esc(p.linkedin)]); }
    if (p.website) { const u = safeUrl(p.website); rows.push(['globe', 'Site', u ? `<a href="${esc(u)}" target="_blank" rel="noopener">${esc(p.website.replace(/^https?:\/\/(www\.)?/i, ''))}</a>` : esc(p.website)]); }
    if (p.location) rows.push(['geo-alt', 'Local', esc(p.location)]);
    if (!rows.length && !origin) { box.style.display = 'none'; box.innerHTML = ''; return; }
    box.innerHTML =
        `<div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
            <span class="clp-title"><i class="bi bi-person-vcard"></i> Dados do lead</span>
            ${origin ? `<span class="badge" style="background:${esc(origin.color)};" id="card-origin-badge"><i class="bi bi-${esc(origin.icon)}"></i> ${esc(origin.label)}</span>` : ''}
         </div>` +
        (rows.length
            ? `<dl class="clp-grid mb-0">${rows.map(r => `<dt><i class="bi bi-${r[0]}"></i> ${r[1]}</dt><dd>${r[2]}</dd>`).join('')}</dl>`
            : '<div class="small text-muted">Sem e-mail, cargo ou empresa cadastrados.</div>');
    box.style.display = '';
}

function renderBriefing(b) {
    const container = document.getElementById('card-briefing-content');
    if (!container) return;
    b = b || {};
    const v = (k) => (b[k] != null ? String(b[k]) : '');
    const sel = (k, opt) => v(k) === opt ? 'selected' : '';
    // Formulário editável do briefing comercial (preenchível direto no card)
    container.innerHTML = `
        <div class="row g-2">
            <div class="col-12">
                <label class="form-label small mb-1">Necessidade do lead</label>
                <textarea id="bf-need" class="form-control form-control-sm" rows="2">${escapeHtmlSafe(v('need'))}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Principal dor/problema</label>
                <textarea id="bf-main_pain" class="form-control form-control-sm" rows="2">${escapeHtmlSafe(v('main_pain'))}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Objetivo esperado</label>
                <textarea id="bf-expected_goal" class="form-control form-control-sm" rows="2">${escapeHtmlSafe(v('expected_goal'))}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Solução atual utilizada</label>
                <input type="text" id="bf-current_solution" class="form-control form-control-sm" value="${escapeAttrSafe(v('current_solution'))}">
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Faixa de investimento</label>
                <input type="text" id="bf-investment_range" class="form-control form-control-sm" value="${escapeAttrSafe(v('investment_range'))}" placeholder="R$ 0,00">
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Urgência/prazo</label>
                <input type="text" id="bf-urgency" class="form-control form-control-sm" value="${escapeAttrSafe(v('urgency'))}">
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Nível de decisão</label>
                <input type="text" id="bf-decision_level" class="form-control form-control-sm" value="${escapeAttrSafe(v('decision_level'))}">
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Temperatura</label>
                <select id="bf-lead_temperature" class="form-select form-select-sm">
                    <option value="">—</option>
                    <option value="frio" ${sel('lead_temperature','frio')}>🔵 Frio</option>
                    <option value="morno" ${sel('lead_temperature','morno')}>🟠 Morno</option>
                    <option value="quente" ${sel('lead_temperature','quente')}>🔴 Quente</option>
                </select>
                <small class="text-muted d-block mt-1" style="font-size:0.7rem;" id="bf-temp-help">Calculada sozinha pelo engajamento (e-mail aberto +1, clique +3, resposta +5). Frio 0 · Morno 1–4 · Quente 5+.</small>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Principal objeção</label>
                <textarea id="bf-main_objection" class="form-control form-control-sm" rows="2">${escapeHtmlSafe(v('main_objection'))}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Próximo passo combinado</label>
                <textarea id="bf-next_step" class="form-control form-control-sm" rows="2">${escapeHtmlSafe(v('next_step'))}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">Data do próximo contato</label>
                <input type="date" id="bf-next_contact_date" class="form-control form-control-sm" value="${escapeAttrSafe(v('next_contact_date'))}">
            </div>
            <div class="col-12">
                <label class="form-label small mb-1">Observações importantes</label>
                <textarea id="bf-notes" class="form-control form-control-sm" rows="2">${escapeHtmlSafe(v('notes'))}</textarea>
            </div>
            <div class="col-12 d-flex justify-content-end">
                <button type="button" class="btn btn-sm btn-primary" onclick="saveCardBriefing(this)"><i class="bi bi-check-lg"></i> Salvar briefing</button>
            </div>
        </div>`;
}

const CARD_BF_FIELDS = ['need','main_pain','current_solution','expected_goal','urgency','investment_range','decision_level','lead_temperature','main_objection','next_step','next_contact_date','notes'];

function saveCardBriefing(btn) {
    if (!currentCardId) return;
    const fd = new FormData();
    CARD_BF_FIELDS.forEach(k => {
        const el = document.getElementById('bf-' + k);
        if (el) fd.append('bf_' + k, el.value);
    });
    const original = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Salvando...';
    fetch(BASE + 'crm/saveCardBriefing/' + currentCardId, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            btn.disabled = false; btn.innerHTML = original;
            if (d.error) { alert(d.error); return; }
            btn.innerHTML = '<i class="bi bi-check-lg"></i> Salvo!';
            setTimeout(() => { btn.innerHTML = original; }, 1500);
        })
        .catch(() => { btn.disabled = false; btn.innerHTML = original; alert('Erro ao salvar o briefing.'); });
}

// ===== Dados pessoais (PF/PJ): alimentam as variáveis do contrato =====
const CARD_PD_FIELDS = ['full_name','document','rg','nationality','marital_status','profession','legal_name','trade_name','state_registration',
    'representative_name','representative_document','representative_role','zip','street','number','complement','district','city','state'];
function renderPersonal(p) {
    const box = document.getElementById('card-personal-content');
    if (!box) return;
    p = p || {};
    const v = (k) => escapeAttrSafe(p[k] != null ? String(p[k]) : '');
    const isPj = p.person_type === 'pj';
    const inp = (id, label, extra = '', col = 'col-md-6') => `<div class="${col}"><label class="form-label small mb-1">${label}</label><input type="text" id="pd-${id}" class="form-control form-control-sm" value="${v(id)}" ${extra}></div>`;
    box.innerHTML = `
        <p class="text-muted small mb-2">Dados do cliente usados para preencher o contrato. Escolha pessoa física ou jurídica.</p>
        <div class="btn-group btn-group-sm mb-3" role="group">
            <input type="radio" class="btn-check" name="pd-type" id="pd-type-pf" value="pf" ${isPj ? '' : 'checked'} onchange="togglePersonType()">
            <label class="btn btn-outline-primary" for="pd-type-pf"><i class="bi bi-person"></i> Pessoa física</label>
            <input type="radio" class="btn-check" name="pd-type" id="pd-type-pj" value="pj" ${isPj ? 'checked' : ''} onchange="togglePersonType()">
            <label class="btn btn-outline-primary" for="pd-type-pj"><i class="bi bi-building"></i> Pessoa jurídica</label>
        </div>
        <div class="row g-2">
            <div class="col-12 pd-pf">${''}<label class="form-label small mb-1">Nome completo</label><input type="text" id="pd-full_name" class="form-control form-control-sm" value="${v('full_name')}"></div>
            <div class="col-12 pd-pj"><label class="form-label small mb-1">Razão social</label><input type="text" id="pd-legal_name" class="form-control form-control-sm" value="${v('legal_name')}"></div>
            <div class="col-md-6 pd-pj"><label class="form-label small mb-1">Nome fantasia</label><input type="text" id="pd-trade_name" class="form-control form-control-sm" value="${v('trade_name')}"></div>
            <div class="col-md-6"><label class="form-label small mb-1" id="pd-doc-label">${isPj ? 'CNPJ' : 'CPF'}</label><input type="text" id="pd-document" class="form-control form-control-sm" inputmode="numeric" data-mask="${isPj ? 'cnpj' : 'cpf'}" value="${v('document')}"></div>
            <div class="col-md-6 pd-pj"><label class="form-label small mb-1">Inscrição estadual</label><input type="text" id="pd-state_registration" class="form-control form-control-sm" value="${v('state_registration')}"></div>
            <div class="col-md-4 pd-pf"><label class="form-label small mb-1">RG</label><input type="text" id="pd-rg" class="form-control form-control-sm" value="${v('rg')}"></div>
            <div class="col-md-4 pd-pf"><label class="form-label small mb-1">Nacionalidade</label><input type="text" id="pd-nationality" class="form-control form-control-sm" value="${v('nationality')}" placeholder="brasileiro(a)"></div>
            <div class="col-md-4 pd-pf"><label class="form-label small mb-1">Estado civil</label>
                <select id="pd-marital_status" class="form-select form-select-sm">${['', 'solteiro(a)','casado(a)','divorciado(a)','viúvo(a)','união estável'].map(o => `<option value="${o}" ${p.marital_status === o ? 'selected' : ''}>${o || '—'}</option>`).join('')}</select></div>
            <div class="col-md-12 pd-pf"><label class="form-label small mb-1">Profissão</label><input type="text" id="pd-profession" class="form-control form-control-sm" value="${v('profession')}"></div>
            <div class="col-12 pd-pj"><hr class="my-1"><strong class="small">Representante legal</strong></div>
            <div class="col-md-6 pd-pj"><label class="form-label small mb-1">Nome</label><input type="text" id="pd-representative_name" class="form-control form-control-sm" value="${v('representative_name')}"></div>
            <div class="col-md-3 pd-pj"><label class="form-label small mb-1">CPF</label><input type="text" id="pd-representative_document" class="form-control form-control-sm" inputmode="numeric" data-mask="cpf" value="${v('representative_document')}"></div>
            <div class="col-md-3 pd-pj"><label class="form-label small mb-1">Cargo</label><input type="text" id="pd-representative_role" class="form-control form-control-sm" value="${v('representative_role')}" placeholder="sócio-administrador"></div>
            <div class="col-12"><hr class="my-1"><strong class="small" id="pd-addr-title">Endereço</strong></div>
            <div class="col-md-3"><label class="form-label small mb-1">CEP</label><input type="text" id="pd-zip" class="form-control form-control-sm" inputmode="numeric" data-mask="cep" value="${v('zip')}" onblur="lookupCep()"></div>
            <div class="col-md-7"><label class="form-label small mb-1">Rua / Avenida</label><input type="text" id="pd-street" class="form-control form-control-sm" value="${v('street')}"></div>
            <div class="col-md-2"><label class="form-label small mb-1">Número</label><input type="text" id="pd-number" class="form-control form-control-sm" value="${v('number')}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Complemento</label><input type="text" id="pd-complement" class="form-control form-control-sm" value="${v('complement')}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Bairro</label><input type="text" id="pd-district" class="form-control form-control-sm" value="${v('district')}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Cidade</label><input type="text" id="pd-city" class="form-control form-control-sm" value="${v('city')}"></div>
            <div class="col-md-1"><label class="form-label small mb-1">UF</label><input type="text" id="pd-state" maxlength="2" class="form-control form-control-sm text-uppercase" value="${v('state')}"></div>
            <div class="col-12 d-flex justify-content-end">
                <button type="button" class="btn btn-sm btn-primary" onclick="saveCardPersonal(this)"><i class="bi bi-check-lg"></i> Salvar dados pessoais</button>
            </div>
        </div>`;
    togglePersonType();
    box.querySelectorAll('input[data-mask]').forEach(el => el.dispatchEvent(new Event('input', { bubbles: true })));
}
function togglePersonType() {
    const pj = document.getElementById('pd-type-pj') && document.getElementById('pd-type-pj').checked;
    document.querySelectorAll('#card-personal-content .pd-pf').forEach(el => el.style.display = pj ? 'none' : '');
    document.querySelectorAll('#card-personal-content .pd-pj').forEach(el => el.style.display = pj ? '' : 'none');
    const doc = document.getElementById('pd-document'), lab = document.getElementById('pd-doc-label');
    if (doc) { doc.dataset.mask = pj ? 'cnpj' : 'cpf'; doc.dispatchEvent(new Event('input', { bubbles: true })); }
    if (lab) lab.textContent = pj ? 'CNPJ' : 'CPF';
    const t = document.getElementById('pd-addr-title'); if (t) t.textContent = pj ? 'Endereço da sede' : 'Endereço residencial';
}
// Preenche rua/bairro/cidade/UF pelo CEP (ViaCEP), sem sobrescrever o que já foi digitado.
function lookupCep() {
    const zip = (document.getElementById('pd-zip').value || '').replace(/\D/g, '');
    if (zip.length !== 8) return;
    fetch('https://viacep.com.br/ws/' + zip + '/json/').then(r => r.json()).then(d => {
        if (!d || d.erro) return;
        const set = (id, val) => { const el = document.getElementById(id); if (el && !el.value && val) el.value = val; };
        set('pd-street', d.logradouro); set('pd-district', d.bairro); set('pd-city', d.localidade); set('pd-state', d.uf);
    }).catch(() => {});
}
function saveCardPersonal(btn) {
    if (!currentCardId) return;
    const fd = new FormData();
    const pj = document.getElementById('pd-type-pj').checked;
    fd.append('pd_person_type', pj ? 'pj' : 'pf');
    CARD_PD_FIELDS.forEach(k => { const el = document.getElementById('pd-' + k); if (el) fd.append('pd_' + k, el.value); });
    const original = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Salvando...';
    fetch(BASE + 'crm/saveCardPersonal/' + currentCardId, { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            btn.disabled = false; btn.innerHTML = original;
            if (d.error) { alert(d.error); return; }
            btn.innerHTML = '<i class="bi bi-check-lg"></i> Salvo!';
            setTimeout(() => { btn.innerHTML = original; }, 1500);
        })
        .catch(() => { btn.disabled = false; btn.innerHTML = original; alert('Erro ao salvar os dados pessoais.'); });
}
function escapeAttrSafe(str) {
    return escapeHtmlSafe(str).replace(/"/g, '&quot;');
}

function escapeHtmlSafe(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function saveCardDetail() {
    if (!currentCardId) return;
    const titleEl = document.getElementById('card-title');
    const phoneEl = document.getElementById('card-phone');
    const emailEl = document.getElementById('card-lead-email');
    const linked = titleEl.dataset.linked === '1';
    const fd = new FormData();
    if (linked) {
        // Card ligado a um contato: nome e e-mail são do contato (valem em Meus Leads e nas sequências).
        if (titleEl.value !== titleEl.dataset.orig) fd.append('contact_name', titleEl.value);
        if (emailEl.value.trim() !== (emailEl.dataset.orig || '').trim()) fd.append('lead_email', emailEl.value.trim());
        if (phoneEl.value !== phoneEl.dataset.orig) fd.append('phone', phoneEl.value);
    } else {
        fd.append('title', titleEl.value);
        fd.append('phone', phoneEl.value);
        // Card sem lead: o e-mail cria (ou encontra) o lead e vincula o card a ele.
        if (emailEl.value.trim()) fd.append('lead_email', emailEl.value.trim());
    }
    fd.append('description', document.getElementById('card-description').value);
    fd.append('value', parseCurrency(document.getElementById('card-value').value));
    fd.append('assigned_to', document.getElementById('card-assigned').value);

    fetch(BASE + 'crm/updateCard/' + currentCardId, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => {
        if (data.error) { alert(data.error); return; }
        if (data.success) location.reload();
    });
}

function deleteCard() {
    if (!currentCardId || !confirm('Excluir este card?')) return;
    const fd = new FormData();
    fetch(BASE + 'crm/deleteCard/' + currentCardId, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(() => location.reload());
}

function convertLead() {
    if (!currentCardId) return;
    // Mostra o campo de quem fechou
    document.getElementById('closed-by-crm-field').style.display = '';
}

function cancelConvert() {
    document.getElementById('closed-by-crm-field').style.display = 'none';
}

function confirmConvert() {
    const closedBy = document.getElementById('crm-closed-by').value;
    if (!closedBy) { alert('Selecione quem fechou o negócio.'); return; }

    const fd = new FormData();
    fd.append('closed_by', closedBy);

    fetch(BASE + 'crm/convertLead/' + currentCardId, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => { if (data.success) location.reload(); else alert(data.error || 'Erro'); });
}

function lostLead() {
    if (!currentCardId || !confirm('Marcar este lead como PERDIDO?')) return;
    fetch(BASE + 'crm/lostLead/' + currentCardId, { method: 'POST', body: new FormData(), headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => { if (data.success) location.reload(); else alert(data.error || 'Erro'); });
}

function setFollowUp() {
    if (!currentCardId) return;
    const amount = parseInt(document.getElementById('card-followup-amount').value, 10);
    const unit = document.getElementById('card-followup-unit').value;
    const targetColumn = document.getElementById('card-followup-column').value;
    if (!amount || amount <= 0) { alert('Informe um valor válido.'); return; }
    const fd = new FormData();
    fd.append('amount', amount);
    fd.append('unit', unit);
    fd.append('target_column_id', targetColumn);
    fetch(BASE + 'crm/setFollowUp/' + currentCardId, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const dt = new Date(data.follow_up_at.replace(' ', 'T'));
            document.getElementById('card-followup-info').textContent = 'Retomada agendada para ' + dt.toLocaleString('pt-BR');
            showToast && showToast('Retomada de contato agendada!');
        } else alert(data.error || 'Erro');
    });
}

// Formata o campo de valor do card como moeda BRL enquanto digita
function formatCardCurrency(el) {
    let digits = (el.value || '').replace(/\D/g, '');
    if (!digits) { el.value = ''; return; }
    const value = (parseInt(digits, 10) / 100);
    el.value = 'R$ ' + value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Extrai número de uma string monetária "R$ 1.234,56" -> 1234.56
function parseCurrency(str) {
    if (!str) return '';
    const digits = String(str).replace(/\D/g, '');
    if (!digits) return '';
    return (parseInt(digits, 10) / 100).toFixed(2);
}

function addCardNote() {
    if (!currentCardId) return;
    const input = document.getElementById('card-note-input');
    const text = input.value.trim();
    if (!text) return;

    const fd = new FormData();
    fd.append('description', text);

    fetch(BASE + 'crm/addNote/' + currentCardId, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const actDiv = document.getElementById('card-activities');
            actDiv.insertAdjacentHTML('afterbegin',
                `<div class="activity-item activity-note"><i class="bi bi-sticky me-1"></i><strong>${data.activity.user_name}</strong>: ${data.activity.description}<br><small class="text-muted">agora</small></div>`
            );
            input.value = '';
        }
    });
}
</script>

<script>
// =========================================
// COLUNAS
// =========================================
function openAddColumnModal() {
    document.getElementById('new-col-name').value = '';
    document.getElementById('new-col-color').value = '#6c757d';
    new bootstrap.Modal(document.getElementById('addColumnModal')).show();
}

function createColumn() {
    const fd = new FormData();
    fd.append('board_id', BOARD_ID);
    fd.append('name', document.getElementById('new-col-name').value);
    fd.append('color', document.getElementById('new-col-color').value);
    fd.append('label_id', document.getElementById('new-col-label').value);
    fd.append('status', document.getElementById('new-col-status').value);

    fetch(BASE + 'crm/createColumn', { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(data => {
        if (data.success) location.reload();
        else alert(data.error || 'Erro');
    });
}

function renameColumn(colId, currentName) {
    const newName = prompt('Novo nome da coluna:', currentName);
    if (!newName || newName === currentName) return;

    const fd = new FormData();
    fd.append('name', newName);

    fetch(BASE + 'crm/updateColumn/' + colId, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(() => location.reload());
}

function deleteColumn(colId) {
    if (!confirm('Excluir esta coluna e todos os cards nela?')) return;

    const fd = new FormData();
    fetch(BASE + 'crm/deleteColumn/' + colId, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} })
    .then(r => r.json())
    .then(() => location.reload());
}

// =========================================
// UTILS
// =========================================
function formatTime(datetime) {
    if (!datetime) return '';
    const d = new Date(datetime.replace(' ', 'T'));
    return d.getDate().toString().padStart(2,'0') + '/' + (d.getMonth()+1).toString().padStart(2,'0') + ' ' + d.getHours().toString().padStart(2,'0') + ':' + d.getMinutes().toString().padStart(2,'0');
}
</script>

<?php if (in_array($user['role'] ?? '', ['super_admin', 'comercial'], true)) { $importDefaultBoardId = (int) $board['id']; require APP_PATH . '/views/crm/_import_sheet_modal.php'; } ?>

<?php require APP_PATH . '/views/crm/_lead_engagement.php'; ?>
<?php
// Formulário "Nova reunião" da Agenda (o mesmo arquivo), para a aba Agendamentos do card.
if (!empty($meetingModal)) {
    $team = $meetingModal['team'];
    $leads = $meetingModal['leads'];
    $companies = $meetingModal['companies'];
    $participants = $meetingModal['participants'];
    require APP_PATH . '/views/agenda/_modal.php';
}
?>
<?php require APP_PATH . '/views/layouts/footer.php'; ?>
