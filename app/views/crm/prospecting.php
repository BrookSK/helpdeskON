<?php $pageTitle = 'Prospecção Automática - CRM'; $currentPage = 'crm_prospecting'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<style>
.chips-group { display:flex; flex-wrap:wrap; gap:6px; }
.chips-group .chip { position:relative; }
.chips-group .chip input { position:absolute; opacity:0; width:0; height:0; }
.chips-group .chip label {
    display:inline-block; padding:4px 10px; border:1px solid #ced4da; border-radius:16px;
    font-size:0.78rem; cursor:pointer; user-select:none; background:#fff; color:#495057; margin:0;
    transition:all .12s ease;
}
.chips-group .chip input:checked + label { background:#00997D; border-color:#00997D; color:#fff; }
.chips-group .chip label:hover { border-color:#00997D; }
.chip-addbox { display:flex; gap:6px; margin-top:6px; }
.chip-hint { font-size:0.72rem; color:#8a8f98; }

/* Situação da campanha (coluna Status) e painel de acompanhamento */
.camp-situation { display:block; border:0; background:none; padding:0; margin-top:4px; font-size:0.74rem;
    font-weight:500; text-align:left; line-height:1.25; max-width:170px; cursor:pointer; }
.camp-situation:hover { text-decoration:underline; }
.cl-hero { border-radius:10px; padding:14px 16px; display:flex; gap:12px; align-items:flex-start; }
.cl-hero > i { font-size:1.6rem; line-height:1; }
.cl-hero h6 { margin:0 0 4px; font-weight:700; }
.cl-hero .cl-todo { margin-top:8px; font-size:0.82rem; }
.cl-stat { border:1px solid #e9ecef; border-radius:8px; padding:10px 12px; height:100%; }
.cl-stat .v { font-size:1.25rem; font-weight:700; line-height:1.1; }
.cl-stat .l { font-size:0.72rem; color:#6c757d; }
.cl-section { font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:#6c757d; margin:18px 0 8px; }
.cl-filters { display:grid; grid-template-columns:max-content 1fr; gap:4px 12px; font-size:0.82rem; }
.cl-filters dt { font-weight:500; color:#6c757d; }
.cl-filters dd { margin:0; word-break:break-word; }
.cl-tl { list-style:none; padding:0; margin:0; font-size:0.82rem; }
.cl-tl li { display:flex; gap:10px; padding:7px 0; border-bottom:1px solid #f1f3f5; }
.cl-tl li > i { flex:0 0 auto; margin-top:1px; }
.cl-tl .when { flex:0 0 auto; width:92px; color:#6c757d; font-size:0.74rem; }
.cl-tl .what { flex:1 1 auto; min-width:0; word-break:break-word; }
@media (max-width: 575.98px) {
    .cl-filters { grid-template-columns:1fr; gap:0; }
    .cl-filters dd { margin-bottom:6px; }
    .cl-tl li { flex-wrap:wrap; gap:4px 8px; }
    .cl-tl .what { flex:1 1 0; }
    .cl-tl .when { width:auto; order:3; flex-basis:100%; padding-left:24px; }
}
</style>

<div class="main-content">
    <div class="top-bar">
        <div>
            <h5 class="mb-0"><i class="bi bi-robot"></i> Prospecção Automática (Apollo)</h5>
            <small class="text-muted">Configure as campanhas de captação. O cron executa Search → filtro → score → reveal → CRM → sequência.</small>
        </div>
        <button class="btn btn-sm btn-primary" onclick="openCampaign()"><i class="bi bi-plus-lg"></i> Nova campanha</button>
    </div>

    <?php if ($campaigns === null): ?>
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> As tabelas de prospecção ainda não existem. Rode as migrations
        <code>072_apollo_email_templates.sql</code>, <code>073_apollo_whatsapp_templates.sql</code> e
        <code>074_apollo_prospecting_sequence.sql</code> no banco.
    </div>
    <?php endif; ?>

    <?php if (empty($apolloConfigured)): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> A API do Apollo não está configurada. Informe a chave em <a href="<?= baseUrl('settings') ?>">Configurações</a>.</div>
    <?php endif; ?>

    <!-- Instruções do cron -->
    <?php $cronQs = !empty($cronToken) ? ('?token=' . rawurlencode($cronToken)) : ''; ?>
    <div class="alert alert-light border d-flex align-items-start gap-2 py-2 px-3 mb-3" style="font-size:0.82rem;">
        <i class="bi bi-clock-history text-info mt-1"></i>
        <div>
            <strong>Agendamento automático:</strong> configure no servidor um cron chamando a URL abaixo (a cada 30 min em horário comercial).
            A cada execução, cada campanha ativa capta até a meta diária restante, respeitando a janela de dias/horário.
            <div class="mt-1"><code id="cron-url"><?= escape($baseUrl) ?>/cron/runProspecting<?= escape($cronQs) ?></code>
            <button class="btn btn-sm btn-outline-secondary py-0 px-1 ms-1" onclick="copyCron()"><i class="bi bi-clipboard"></i></button></div>
            <div class="mt-1 text-muted"><code>*/30 8-18 * * 1-5 curl -s "<?= escape($baseUrl) ?>/cron/runProspecting<?= escape($cronQs) ?>" &gt; /dev/null</code></div>
            <div class="mt-1 text-muted">Também mantenha o worker das sequências: <code>*/5 * * * * curl -s "<?= escape($baseUrl) ?>/cron/runSequences<?= escape($cronQs) ?>" &gt; /dev/null</code></div>
        </div>
    </div>

    <!-- Abas -->
    <ul class="nav nav-pills mb-3" id="prospect-tabs">
        <li class="nav-item"><button class="nav-link active" data-tab="campaigns" onclick="switchProspectTab('campaigns')"><i class="bi bi-collection"></i> Campanhas</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="logs" onclick="switchProspectTab('logs')"><i class="bi bi-clock-history"></i> Logs de execução</button></li>
        <li class="nav-item"><button class="nav-link" data-tab="performance" onclick="switchProspectTab('performance')"><i class="bi bi-graph-up-arrow"></i> Performance</button></li>
    </ul>

    <!-- Lista de campanhas -->
    <div class="card" id="tab-campaigns">
        <?php
        $campActive = 0; $campInactive = 0;
        foreach (($campaigns ?: []) as $cc) { if (!empty($cc['is_active'])) $campActive++; else $campInactive++; }
        ?>
        <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2 py-2">
            <label for="camp-status-filter" class="small text-muted mb-0">Mostrar:</label>
            <select id="camp-status-filter" class="form-select form-select-sm" style="width:auto;" onchange="filterCampaignsByStatus(this.value)" aria-label="Filtrar campanhas por situação">
                <option value="all">Todas (<?= $campActive + $campInactive ?>)</option>
                <option value="active">Ativas (<?= $campActive ?>)</option>
                <option value="inactive">Inativas (<?= $campInactive ?>)</option>
            </select>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size:0.85rem;">
                    <thead class="table-light">
                        <tr>
                            <th>Campanha</th>
                            <th>Fonte</th>
                            <th>Sequência</th>
                            <th>Board / Coluna</th>
                            <th>Meta/dia</th>
                            <th>Hoje</th>
                            <th>Score mín.</th>
                            <th>Reveal</th>
                            <th>Status</th>
                            <th class="text-end">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (($campaigns ?: []) as $c): ?>
                        <tr data-id="<?= $c['id'] ?>" data-status="<?= !empty($c['is_active']) ? 'active' : 'inactive' ?>">
                            <td class="fw-semibold"><?= escape($c['name']) ?><br><small class="text-muted"><?= escape($c['assigned_name'] ?? 'Sem responsável') ?></small></td>
                            <td class="small">
                                <?php if (($c['lead_source'] ?? 'apollo') === 'my_leads'): ?>
                                    <span class="badge bg-secondary"><i class="bi bi-people"></i> Meus Leads</span>
                                <?php else: ?>
                                    <span class="badge bg-dark"><i class="bi bi-robot"></i> Apollo.io</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= escape($c['sequence_name'] ?? '—') ?></td>
                            <td class="small"><?= escape($c['board_name'] ?? '—') ?><?= $c['column_name'] ? ' / ' . escape($c['column_name']) : '' ?></td>
                            <td><?= (int)$c['daily_target'] ?></td>
                            <td class="small" style="min-width:150px;">
                                <span class="badge <?= (int)$c['captured_today'] > 0 ? 'bg-success' : 'bg-light text-dark border' ?>" title="Leads diferentes que esta campanha colocou na sequência hoje / meta do dia"><?= (int)$c['captured_today'] ?> de <?= (int)$c['daily_target'] ?> hoje</span>
                                <div class="text-muted mt-1" style="font-size:0.7rem;" title="Total que a campanha já colocou na sequência · todos os leads da sequência (de qualquer origem) · os que ainda estão recebendo mensagens">
                                    Campanha: <?= (int)$c['captured_total'] ?> no total<br>
                                    Sequência: <?= (int)($c['seq_total'] ?? 0) ?> leads · <?= (int)($c['seq_active'] ?? 0) ?> recebendo
                                </div>
                            </td>
                            <td><?= (int)$c['min_score'] ?></td>
                            <td class="small"><?= $c['reveal_email'] ? '✉️' : '' ?> <?= $c['reveal_phone'] ? '📞' : '' ?></td>
                            <td>
                                <?php if ($c['is_active']): ?><span class="badge bg-success">Ativa</span><?php else: ?><span class="badge bg-secondary">Inativa</span><?php endif; ?>
                                <?php if (!empty($c['diagnosis']) && $c['is_active']): $dg = $c['diagnosis']; ?>
                                <button type="button" class="camp-situation text-<?= escape($dg['tone']) ?>" onclick="showLog(<?= (int)$c['id'] ?>)" title="<?= escape($dg['title'] . ' — clique para ver o que está acontecendo') ?>">
                                    <i class="bi bi-<?= escape($dg['icon']) ?>"></i> <?= escape($dg['short']) ?>
                                </button>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <button class="btn btn-outline-primary" title="Executar agora" onclick="runCampaign(<?= $c['id'] ?>, this)"><i class="bi bi-play-fill"></i></button>
                                    <button class="btn btn-outline-secondary" title="Editar" onclick='editCampaign(<?= json_encode($c, JSON_HEX_APOS|JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
                                    <button class="btn btn-outline-secondary" title="Duplicar campanha" aria-label="Duplicar campanha" onclick='duplicateCampaign(<?= json_encode($c, JSON_HEX_APOS|JSON_HEX_QUOT) ?>)'><i class="bi bi-copy"></i></button>
                                    <button class="btn btn-outline-info" title="Acompanhar: ver o que está acontecendo" onclick="showLog(<?= $c['id'] ?>)"><i class="bi bi-activity"></i></button>
                                    <button class="btn btn-outline-<?= $c['is_active'] ? 'warning' : 'success' ?>" title="Ativar/Inativar" onclick="toggleCampaign(<?= $c['id'] ?>, this)"><i class="bi bi-power"></i></button>
                                    <button class="btn btn-outline-danger" title="Excluir" onclick="deleteCampaign(<?= $c['id'] ?>, this)"><i class="bi bi-trash"></i></button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($campaigns)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">Nenhuma campanha. Clique em "Nova campanha".</td></tr>
                        <?php else: ?>
                        <tr id="camp-filter-empty" style="display:none;"><td colspan="10" class="text-center text-muted py-4">Nenhuma campanha nesta situação.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Aba de logs de execução -->
    <div id="tab-logs" style="display:none;">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <small class="text-muted">Etapas concluídas por cada lead nas sequências de prospecção, participantes e erros.</small>
            <div class="d-flex gap-2">
                <button class="btn btn-sm btn-success" onclick="runSequencesNow(this)" title="Executa agora os passos pendentes das sequências (mesmo que o cron runSequences)"><i class="bi bi-play-circle"></i> Processar sequências agora</button>
                <button class="btn btn-sm btn-outline-danger" onclick="finishAllSequences(this)" title="Encerra TODAS as participações ativas/pausadas em sequências (útil para reiniciar testes com o mesmo contato)"><i class="bi bi-stop-circle"></i> Finalizar todas</button>
                <button class="btn btn-sm btn-outline-info" onclick="testEmailOpen(this)" title="Simula a abertura do último e-mail enviado para conferir se o tracking grava"><i class="bi bi-bug"></i> Testar registro de abertura</button>
                <button class="btn btn-sm btn-outline-secondary" onclick="loadExecLog()"><i class="bi bi-arrow-clockwise"></i> Atualizar</button>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header bg-white py-2 fw-semibold small"><i class="bi bi-people"></i> Participantes</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                        <thead class="table-light"><tr><th>Lead</th><th>E-mail</th><th>Telefone</th><th>Status</th><th>Nó atual</th><th>A/B</th><th>Próx. execução</th><th>Motivo</th></tr></thead>
                        <tbody id="exec-participants"><tr><td colspan="8" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header bg-white py-2 fw-semibold small"><i class="bi bi-journal-text"></i> Registro de prospecção</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                        <thead class="table-light"><tr><th>Quando</th><th>Ação</th><th>Lead</th><th>Detalhe</th><th>Créditos</th></tr></thead>
                        <tbody id="exec-prospectlog"><tr><td colspan="5" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header bg-white py-2 fw-semibold small"><i class="bi bi-check2-square"></i> Etapas executadas</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                        <thead class="table-light"><tr><th>Quando</th><th>Lead</th><th>Etapa</th><th>Tipo</th><th>Resultado</th><th>Detalhe</th><th class="text-end">Ação</th></tr></thead>
                        <tbody id="exec-steps"><tr><td colspan="7" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header bg-white py-2 fw-semibold small"><i class="bi bi-envelope-open"></i> E-mails enviados (abertura / clique / resposta)</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                        <thead class="table-light"><tr><th>Enviado em</th><th>Destinatário</th><th>Assunto</th><th>A/B</th><th class="text-center">Aberturas</th><th class="text-center">1ª abertura</th><th class="text-center">Cliques</th><th class="text-center">Respondeu</th></tr></thead>
                        <tbody id="exec-emails"><tr><td colspan="8" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-white py-2 fw-semibold small text-danger"><i class="bi bi-exclamation-triangle"></i> Erros recentes</div>
            <div class="card-body">
                <pre id="exec-errors" class="small mb-0" style="max-height:280px;overflow:auto;white-space:pre-wrap;background:#f8f9fa;padding:10px;border-radius:8px;">Carregando...</pre>
            </div>
        </div>
    </div>

    <!-- Aba de performance (Camada 1: medição) -->
    <div id="tab-performance" style="display:none;">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <small class="text-muted">Desempenho da prospecção: funil de conversão e ranking de mensagens por taxa de reunião agendada.</small>
            <div class="d-flex gap-2 align-items-center">
                <select id="perf-days" class="form-select form-select-sm" style="width:auto;" onchange="loadPerformance()">
                    <option value="7">Últimos 7 dias</option>
                    <option value="30">Últimos 30 dias</option>
                    <option value="90" selected>Últimos 90 dias</option>
                    <option value="365">Último ano</option>
                </select>
                <button class="btn btn-sm btn-outline-secondary" onclick="loadPerformance()"><i class="bi bi-arrow-clockwise"></i> Atualizar</button>
            </div>
        </div>

        <!-- Volume por canal (E-mail x WhatsApp) -->
        <div class="row g-2 mb-3" id="perf-volume">
            <div class="col-12"><div class="text-muted small">Carregando...</div></div>
        </div>

        <!-- Funil -->
        <div class="row g-2 mb-3" id="perf-funnel">
            <div class="col-12"><div class="text-muted small">Carregando...</div></div>
        </div>

        <!-- Sugestões de copy da IA (Camada 2) -->
        <div class="card mb-3">
            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-semibold small"><i class="bi bi-magic"></i> Sugestões da IA — novas mensagens para você aprovar</span>
                <button class="btn btn-sm btn-outline-primary" onclick="runOptimizerNow(this)" title="Gera uma sugestão agora com base no que já performou (sem esperar o gatilho de respostas)"><i class="bi bi-lightning-charge"></i> Gerar agora</button>
            </div>
            <div class="card-body p-0">
                <div id="perf-suggestions"><div class="text-muted small p-3">Carregando...</div></div>
            </div>
        </div>

        <!-- Ranking de mensagens -->
        <div class="card">
            <div class="card-header bg-white py-2 fw-semibold small"><i class="bi bi-trophy"></i> Ranking de mensagens — o que mais converte em reunião</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                        <thead class="table-light"><tr>
                            <th>Sequência</th><th>Variante</th><th class="text-center">Enviados</th>
                            <th class="text-center">Resp.</th><th class="text-center">Interesse</th>
                            <th class="text-center">Reuniões</th><th class="text-center">Taxa reunião</th><th>Atributos / amostra</th>
                        </tr></thead>
                        <tbody id="perf-ranking"><tr><td colspan="8" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
        <p class="text-muted small mt-2 mb-0"><i class="bi bi-info-circle"></i> A taxa de reunião é a métrica que mais importa. Use o ranking para decidir qual mensagem manter e qual descartar.</p>

        <!-- Templates por interação (E-mail e WhatsApp separados) -->
        <div class="row g-3 mt-1">
            <div class="col-12 col-lg-6">
                <div class="card">
                    <div class="card-header bg-white py-2 fw-semibold small"><i class="bi bi-envelope"></i> E-mails — qual mensagem teve mais interação</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                            <thead class="table-light"><tr>
                                <th>Mensagem</th><th class="text-center">Copie</th><th class="text-center">Enviados</th><th class="text-center">Resp.</th>
                                <th class="text-center text-success">Positiva</th><th class="text-center text-danger">Negativa</th><th class="text-center">Reuniões</th>
                            </tr></thead>
                            <tbody id="perf-tpl-email"><tr><td colspan="7" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-6">
                <div class="card">
                    <div class="card-header bg-white py-2 fw-semibold small"><i class="bi bi-whatsapp"></i> WhatsApp — qual mensagem teve mais interação</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0" style="font-size:0.8rem;">
                            <thead class="table-light"><tr>
                                <th>Mensagem</th><th class="text-center">Copie</th><th class="text-center">Enviados</th><th class="text-center">Resp.</th>
                                <th class="text-center text-success">Positiva</th><th class="text-center text-danger">Negativa</th><th class="text-center">Reuniões</th>
                            </tr></thead>
                            <tbody id="perf-tpl-whatsapp"><tr><td colspan="7" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div><!-- /.main-content -->

<!-- Modal Campanha -->
<div class="modal fade" id="campaignModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="bi bi-robot"></i> <span id="camp-modal-title">Nova campanha</span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="camp-id">
                <div class="alert alert-info py-2 px-3 small mb-3" id="camp-copy-note" style="display:none;">
                    <i class="bi bi-copy"></i> Cópia com as mesmas configurações da campanha original. Mude o que precisar (segmento, nº de funcionários...) e salve. Ela é criada <strong>inativa</strong>: marque "Ativa" quando quiser que comece a captar. Os leads já captados pela original não vêm junto.
                </div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-medium">Nome da campanha *</label>
                        <input type="text" id="camp-name" class="form-control form-control-sm" placeholder="Ex: Captação SaaS SP">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Fonte dos leads *</label>
                        <select id="camp-source" class="form-select form-select-sm" onchange="onCampSourceChange()">
                            <option value="apollo">Apollo.io</option>
                            <option value="my_leads">Meus Leads</option>
                        </select>
                    </div>
                    <?php
                        // Monta as opções de sequência (com canal) uma vez para reaproveitar.
                        $seqOptions = '';
                        foreach ($sequences as $s) {
                            $chLbl = ['email' => 'E-mail', 'whatsapp' => 'WhatsApp', 'mixed' => 'Mista'][$s['channel_type'] ?? 'email'] ?? 'E-mail';
                            [$gMin, $gMax] = WhatsappPacingRules::normalize($s['wa_gap_min_minutes'] ?? null, $s['wa_gap_max_minutes'] ?? null);
                            $seqOptions .= '<option value="' . $s['id'] . '" data-channel="' . escape($s['channel_type'] ?? 'email') . '" data-gap="' . $gMin . '-' . $gMax . '">' . escape($s['name']) . ' · ' . $chLbl . '</option>';
                        }
                    ?>
                    <div class="col-md-4" id="camp-single-seq-wrap">
                        <label class="form-label small fw-medium">Sequência</label>
                        <select id="camp-sequence" class="form-select form-select-sm" onchange="onCampSequenceChange()">
                            <option value="">Selecione...</option>
                            <?= $seqOptions ?>
                        </select>
                        <small id="camp-channel-hint" class="text-muted d-block mt-1" style="display:none;font-size:0.72rem;"></small>
                    </div>
                    <div class="col-md-8 apollo-section">
                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" id="camp-auto-route" onchange="onAutoRouteChange()">
                            <label class="form-check-label small fw-medium" for="camp-auto-route">
                                <i class="bi bi-signpost-split"></i> Rotear por canal automaticamente
                            </label>
                        </div>
                        <small class="text-muted d-block" style="font-size:0.72rem;">Escolhe a sequência conforme os dados que o Apollo encontrar: e-mail + telefone → mista; só e-mail → e-mail; só telefone → WhatsApp.</small>
                        <div id="camp-route-slots" class="row g-2 mt-1" style="display:none;">
                            <div class="col-md-4">
                                <label class="form-label small mb-1">E-mail + telefone → mista</label>
                                <select id="camp-seq-mixed" class="form-select form-select-sm"><option value="">Selecione...</option><?= $seqOptions ?></select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Só e-mail → e-mail</label>
                                <select id="camp-seq-email" class="form-select form-select-sm"><option value="">Selecione...</option><?= $seqOptions ?></select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Só telefone → WhatsApp</label>
                                <select id="camp-seq-whatsapp" class="form-select form-select-sm"><option value="">Selecione...</option><?= $seqOptions ?></select>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Board</label>
                        <select id="camp-board" class="form-select form-select-sm" onchange="onCampBoardChange()">
                            <option value="">Selecione...</option>
                            <?php foreach ($boards as $b): ?><option value="<?= $b['id'] ?>"><?= escape($b['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Coluna</label>
                        <select id="camp-column" class="form-select form-select-sm"><option value="">Selecione o board...</option></select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-medium">Responsável (leads)</label>
                        <select id="camp-assigned" class="form-select form-select-sm">
                            <option value="">Sem responsável</option>
                            <?php foreach ($team as $t): ?><option value="<?= $t['id'] ?>"><?= escape($t['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-medium">Meta/dia</label>
                        <input type="number" id="camp-daily" class="form-control form-control-sm" value="12" min="1">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-medium">Score mín.</label>
                        <input type="number" id="camp-minscore" class="form-control form-control-sm" value="50" min="0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-medium">Por página</label>
                        <input type="number" id="camp-perpage" class="form-control form-control-sm" value="50" min="10" max="100">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="camp-active" checked>
                            <label class="form-check-label small" for="camp-active">Ativa</label>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-medium">Dias da semana</label>
                        <div class="chips-group" id="camp-days-chips">
                            <span class="chip"><input type="checkbox" id="day-1" value="1" checked><label for="day-1">Seg</label></span>
                            <span class="chip"><input type="checkbox" id="day-2" value="2" checked><label for="day-2">Ter</label></span>
                            <span class="chip"><input type="checkbox" id="day-3" value="3" checked><label for="day-3">Qua</label></span>
                            <span class="chip"><input type="checkbox" id="day-4" value="4" checked><label for="day-4">Qui</label></span>
                            <span class="chip"><input type="checkbox" id="day-5" value="5" checked><label for="day-5">Sex</label></span>
                            <span class="chip"><input type="checkbox" id="day-6" value="6"><label for="day-6">Sáb</label></span>
                            <span class="chip"><input type="checkbox" id="day-7" value="7"><label for="day-7">Dom</label></span>
                        </div>
                        <input type="hidden" id="camp-days" value="1,2,3,4,5">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-medium">Início</label>
                        <input type="time" id="camp-wstart" class="form-control form-control-sm" value="08:00">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-medium">Fim</label>
                        <input type="time" id="camp-wend" class="form-control form-control-sm" value="18:00">
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="camp-global-dedupe" checked>
                            <label class="form-check-label small" for="camp-global-dedupe">Deduplicação global — nunca prospectar novamente quem já foi captado por qualquer campanha automática</label>
                        </div>
                    </div>

                    <!-- ===== Origem: Meus Leads ===== -->
                    <div class="col-12 myleads-section" style="display:none;">
                        <div class="row g-3">
                            <div class="col-12"><hr class="my-1"><strong class="small"><i class="bi bi-people"></i> Filtros de Meus Leads</strong>
                                <div class="text-muted small">Inscreve leads já existentes no CRM. Não busca nem revela na Apollo, e não altera o responsável do lead.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Temperatura</label>
                                <select id="camp-ml-temperature" class="form-select form-select-sm">
                                    <option value="">Qualquer</option>
                                    <option value="frio">Frio</option>
                                    <option value="morno">Morno</option>
                                    <option value="quente">Quente</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Fonte do lead</label>
                                <input type="text" id="camp-ml-source" class="form-control form-control-sm" placeholder="ex: apollo, manual_email, form">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Responsável</label>
                                <select id="camp-ml-assigned" class="form-select form-select-sm">
                                    <option value="">Qualquer</option>
                                    <?php foreach ($team as $t): ?><option value="<?= $t['id'] ?>"><?= escape($t['name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="d-flex align-items-center justify-content-between border rounded p-2 bg-light">
                                    <div class="small">
                                        <strong><i class="bi bi-check2-square"></i> Leads específicos (opcional)</strong>
                                        <div class="text-muted" id="camp-ml-selected-info">Nenhum lead específico selecionado — usa os filtros acima.</div>
                                    </div>
                                    <div class="text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="openLeadPicker()"><i class="bi bi-list-check"></i> Selecionar</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearLeadSelection()" id="camp-ml-clear" style="display:none;"><i class="bi bi-x-lg"></i></button>
                                    </div>
                                </div>
                                <input type="hidden" id="camp-ml-ids" value="">
                            </div>
                        </div>
                    </div>

                    <!-- ===== Origem: Apollo ===== -->
                    <div class="col-12 apollo-section">
                        <div class="row g-3">
                    <div class="col-12">
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" id="camp-reveal-email" checked>
                            <label class="form-check-label small" for="camp-reveal-email">Revelar e-mail</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" id="camp-reveal-phone">
                            <label class="form-check-label small" for="camp-reveal-phone">Revelar telefone no início (não recomendado — o padrão é progressivo)</label>
                        </div>
                    </div>

                    <div class="col-12"><hr class="my-1"><strong class="small"><i class="bi bi-funnel"></i> Filtros da busca (Apollo)</strong>
                        <div class="chip-hint">Marque as opções desejadas. Você pode adicionar valores personalizados nos campos com "+".</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small">Cargos (person_titles)</label>
                        <div class="chips-group" data-chipset="f-titles"></div>
                        <div class="chip-addbox">
                            <input type="text" class="form-control form-control-sm" id="add-f-titles" placeholder="Adicionar cargo (ex: head de vendas)">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="chipAdd('f-titles','add-f-titles')">+</button>
                        </div>
                        <input type="hidden" id="camp-f-titles">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small">Senioridades</label>
                        <div class="chips-group" data-chipset="f-seniorities"></div>
                        <input type="hidden" id="camp-f-seniorities">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small">Localização da pessoa</label>
                        <div class="chips-group" data-chipset="f-ploc"></div>
                        <div class="chip-addbox">
                            <input type="text" class="form-control form-control-sm" id="add-f-ploc" placeholder="Adicionar local (ex: São Paulo, Brazil)">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="chipAdd('f-ploc','add-f-ploc')">+</button>
                        </div>
                        <input type="hidden" id="camp-f-ploc">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small">Faixas de funcionários</label>
                        <div class="chips-group" data-chipset="f-emp"></div>
                        <input type="hidden" id="camp-f-emp">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small">Nicho (segmento da empresa)</label>
                        <div class="chips-group" data-chipset="f-keywords"></div>
                        <div class="chip-addbox">
                            <input type="text" class="form-control form-control-sm" id="add-f-keywords" placeholder="Adicionar nicho (ex: odontologia)">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="chipAdd('f-keywords','add-f-keywords')">+</button>
                        </div>
                        <div class="chip-hint">Pode marcar vários: a campanha busca empresas de <b>qualquer um</b> dos nichos marcados.</div>
                        <div class="chip-hint text-warning-emphasis" id="niche-unknown" style="display:none;"></div>
                        <input type="hidden" id="camp-f-keywords">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small">Domínios (opcional)</label>
                        <input type="text" id="camp-f-domains" class="form-control form-control-sm" placeholder="empresa.com, outra.com">
                    </div>

                    <div class="col-12"><hr class="my-1"><strong class="small"><i class="bi bi-sliders"></i> ICP e pesos do score</strong>
                        <div class="chip-hint">O ICP qualifica os candidatos após a busca. Marque as senioridades/cargos que caracterizam seu cliente ideal.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">ICP — senioridades aceitas</label>
                        <div class="chips-group" data-chipset="icp-sen"></div>
                        <input type="hidden" id="camp-icp-sen">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">ICP — cargos (contém)</label>
                        <div class="chips-group" data-chipset="icp-titles"></div>
                        <div class="chip-addbox">
                            <input type="text" class="form-control form-control-sm" id="add-icp-titles" placeholder="Adicionar cargo (ex: gerente comercial)">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="chipAdd('icp-titles','add-icp-titles')">+</button>
                        </div>
                        <input type="hidden" id="camp-icp-titles">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Funcionários mín.</label>
                        <input type="number" id="camp-icp-empmin" class="form-control form-control-sm" placeholder="11">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Funcionários máx.</label>
                        <input type="number" id="camp-icp-empmax" class="form-control form-control-sm" placeholder="500">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="camp-icp-website" checked>
                            <label class="form-check-label small" for="camp-icp-website">Exigir empresa com site</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small">Pesos do score</label>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="input-group input-group-sm" style="width:auto;"><span class="input-group-text">Decisor</span><input type="number" id="camp-w-decisor" class="form-control" value="35" style="width:70px;"></span>
                            <span class="input-group input-group-sm" style="width:auto;"><span class="input-group-text">Cargo</span><input type="number" id="camp-w-title" class="form-control" value="30" style="width:70px;"></span>
                            <span class="input-group input-group-sm" style="width:auto;"><span class="input-group-text">Porte</span><input type="number" id="camp-w-size" class="form-control" value="10" style="width:70px;"></span>
                            <span class="input-group input-group-sm" style="width:auto;"><span class="input-group-text">Região</span><input type="number" id="camp-w-region" class="form-control" value="15" style="width:70px;"></span>
                            <span class="input-group input-group-sm" style="width:auto;"><span class="input-group-text">Site</span><input type="number" id="camp-w-website" class="form-control" value="10" style="width:70px;"></span>
                            <span class="input-group input-group-sm" style="width:auto;"><span class="input-group-text">Tec.</span><input type="number" id="camp-w-technology" class="form-control" value="0" style="width:70px;"></span>
                        </div>
                    </div>
                        </div><!-- /.row (apollo-section) -->
                    </div><!-- /.apollo-section -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                <button class="btn btn-sm btn-primary" id="camp-save" onclick="saveCampaign(this)"><i class="bi bi-check-lg"></i> Salvar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Seleção de Leads (multiseleção) -->
<div class="modal fade" id="leadPickerModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="bi bi-list-check"></i> Selecionar leads específicos</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex gap-2 mb-2">
                    <input type="text" id="lp-search" class="form-control form-control-sm" placeholder="Buscar por nome, e-mail ou telefone...">
                    <button class="btn btn-sm btn-outline-secondary text-nowrap" onclick="loadLeadPicker()"><i class="bi bi-search"></i></button>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2 small">
                    <div>
                        <a href="#" onclick="lpSelectAll(true);return false;">Selecionar todos</a> ·
                        <a href="#" onclick="lpSelectAll(false);return false;">Limpar</a>
                    </div>
                    <span class="text-muted"><span id="lp-count">0</span> selecionado(s)</span>
                </div>
                <div class="table-responsive" style="max-height:420px;overflow:auto;">
                    <table class="table table-sm table-hover mb-0" style="font-size:0.82rem;">
                        <thead class="table-light sticky-top"><tr>
                            <th style="width:36px;"></th><th>Nome</th><th>E-mail</th><th>Responsável</th><th>Temp.</th><th>Status</th>
                        </tr></thead>
                        <tbody id="lp-body"><tr><td colspan="6" class="text-center text-muted py-3">Carregando...</td></tr></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="applyLeadSelection()"><i class="bi bi-check-lg"></i> Aplicar seleção</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Log -->
<div class="modal fade" id="campLogModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <div style="min-width:0;">
                    <h6 class="modal-title mb-0"><i class="bi bi-activity"></i> Acompanhamento da campanha</h6>
                    <small class="text-muted d-block text-truncate" id="camp-log-name"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body"><div id="camp-log-body">Carregando...</div></div>
            <div class="modal-footer justify-content-between">
                <small class="text-muted" id="camp-log-updated"></small>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="camp-log-edit"><i class="bi bi-pencil"></i> Editar campanha</button>
                    <button type="button" class="btn btn-sm btn-primary" id="camp-log-refresh"><i class="bi bi-arrow-clockwise"></i> Atualizar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const BASE = '<?= baseUrl('') ?>';
const CAMP_BOARDS = <?= json_encode(array_map(fn($b) => ['id' => $b['id'], 'columns' => array_map(fn($c) => ['id' => $c['id'], 'name' => $c['name']], $b['columns'])], $boards)) ?>;
let campModal, logModal;

function copyCron() { navigator.clipboard.writeText(document.getElementById('cron-url').textContent); }

// ===== Chips de multiseleção =====
// Opções pré-definidas por conjunto. { value: enviado à Apollo, label: exibido }
const CHIP_OPTIONS = {
    'f-seniorities': [
        {value:'owner', label:'Owner (Dono)'}, {value:'founder', label:'Founder (Fundador)'},
        {value:'c_suite', label:'C-Level (CEO/CFO/CTO)'}, {value:'partner', label:'Partner (Sócio)'},
        {value:'vp', label:'VP'}, {value:'head', label:'Head'}, {value:'director', label:'Diretor'},
        {value:'manager', label:'Gerente'}, {value:'senior', label:'Sênior'},
        {value:'entry', label:'Júnior/Analista'}, {value:'intern', label:'Estagiário'}
    ],
    'f-titles': [
        {value:'ceo', label:'CEO'}, {value:'cfo', label:'CFO'}, {value:'cto', label:'CTO'},
        {value:'diretor', label:'Diretor'}, {value:'gerente', label:'Gerente'},
        {value:'gerente comercial', label:'Gerente Comercial'}, {value:'gerente de marketing', label:'Gerente de Marketing'},
        {value:'sócio', label:'Sócio'}, {value:'proprietário', label:'Proprietário'},
        {value:'coordenador', label:'Coordenador'}, {value:'head de vendas', label:'Head de Vendas'}
    ],
    'f-ploc': [
        {value:'Brazil', label:'Brasil'}, {value:'São Paulo, Brazil', label:'São Paulo'},
        {value:'Rio de Janeiro, Brazil', label:'Rio de Janeiro'}, {value:'Minas Gerais, Brazil', label:'Minas Gerais'},
        {value:'Paraná, Brazil', label:'Paraná'}, {value:'Santa Catarina, Brazil', label:'Santa Catarina'},
        {value:'Rio Grande do Sul, Brazil', label:'Rio Grande do Sul'}, {value:'Bahia, Brazil', label:'Bahia'}
    ],
    'f-emp': [
        {value:'1,10', label:'1–10'}, {value:'11,50', label:'11–50'}, {value:'51,200', label:'51–200'},
        {value:'201,500', label:'201–500'}, {value:'501,1000', label:'501–1000'},
        {value:'1001,5000', label:'1001–5000'}, {value:'5001,10000', label:'5001–10000'}
    ],
    'f-keywords': [
        {value:'saúde', label:'Saúde'}, {value:'clínica', label:'Clínicas'}, {value:'odontologia', label:'Odontologia'},
        {value:'estética', label:'Estética/Beleza'}, {value:'logística', label:'Logística'}, {value:'transporte', label:'Transporte'},
        {value:'educação', label:'Educação'}, {value:'varejo', label:'Varejo'}, {value:'atacado', label:'Atacado/Distribuição'},
        {value:'indústria', label:'Indústria'}, {value:'tecnologia', label:'Tecnologia'}, {value:'construção civil', label:'Construção Civil'},
        {value:'imobiliária', label:'Imobiliário'}, {value:'financeiro', label:'Financeiro'}, {value:'contabilidade', label:'Contabilidade'},
        {value:'seguros', label:'Seguros'}, {value:'advocacia', label:'Advocacia'}, {value:'agronegócio', label:'Agronegócio'},
        {value:'alimentos', label:'Alimentos'}, {value:'restaurantes', label:'Restaurantes'}, {value:'hotelaria', label:'Hotelaria/Turismo'},
        {value:'e-commerce', label:'E-commerce'}, {value:'marketing', label:'Marketing/Agências'}, {value:'consultoria', label:'Consultoria'},
        {value:'serviços', label:'Serviços'}, {value:'energia', label:'Energia'}, {value:'automotivo', label:'Automotivo'}
    ],
    'icp-sen': [
        {value:'owner', label:'Owner (Dono)'}, {value:'founder', label:'Founder (Fundador)'},
        {value:'c_suite', label:'C-Level'}, {value:'partner', label:'Partner (Sócio)'},
        {value:'vp', label:'VP'}, {value:'head', label:'Head'}, {value:'director', label:'Diretor'}, {value:'manager', label:'Gerente'}
    ],
    'icp-titles': [
        {value:'ceo', label:'CEO'}, {value:'diretor', label:'Diretor'}, {value:'gerente', label:'Gerente'},
        {value:'sócio', label:'Sócio'}, {value:'proprietário', label:'Proprietário'}, {value:'head', label:'Head'}
    ]
};
// Conjuntos que aceitam valores personalizados adicionados pelo usuário
const CHIP_CUSTOM_STORE = {}; // chipset -> [{value,label}] extras

function chipRender(chipset, selectedValues) {
    const box = document.querySelector('.chips-group[data-chipset="'+chipset+'"]');
    if (!box) return;
    selectedValues = (selectedValues || []).map(v => String(v).trim()).filter(Boolean);
    const base = CHIP_OPTIONS[chipset] ? CHIP_OPTIONS[chipset].slice() : [];
    // Injeta valores selecionados que não existem nas opções (personalizados salvos)
    const known = new Set(base.map(o => o.value.toLowerCase()));
    (CHIP_CUSTOM_STORE[chipset] || []).forEach(o => { if (!known.has(o.value.toLowerCase())) { base.push(o); known.add(o.value.toLowerCase()); } });
    selectedValues.forEach(v => { if (!known.has(v.toLowerCase())) { base.push({value:v, label:v}); known.add(v.toLowerCase()); } });

    const sel = new Set(selectedValues.map(v => v.toLowerCase()));
    box.innerHTML = base.map((o, i) => {
        const id = 'chip-' + chipset + '-' + i;
        const checked = sel.has(o.value.toLowerCase()) ? 'checked' : '';
        return `<span class="chip"><input type="checkbox" id="${id}" value="${escapeAttr(o.value)}" ${checked} onchange="chipSync('${chipset}')"><label for="${id}">${escapeH(o.label)}</label></span>`;
    }).join('');
    chipSync(chipset);
}

function chipSync(chipset) {
    const box = document.querySelector('.chips-group[data-chipset="'+chipset+'"]');
    const hidden = document.getElementById('camp-' + chipset);
    if (!box || !hidden) return;
    const vals = Array.from(box.querySelectorAll('input:checked')).map(cb => cb.value);
    // O chipset de faixas de funcionários tem valores no formato "min,max" (com
    // vírgula interna). Para não corromper os pares, usa ';' como separador entre
    // as faixas. Os demais chipsets seguem com vírgula.
    hidden.value = vals.join(chipset === 'f-emp' ? ';' : ', ');
    if (chipset === 'f-keywords') nicheHint(vals);
}

// Nichos reconhecidos viram segmento do Apollo; os outros são buscados como
// palavra-chave (bem menos resultados). Avisa quais termos caem nesse caso.
const NICHE_KEYS = new Set(<?= json_encode(ApolloNicheRules::nicheKeys(), JSON_UNESCAPED_UNICODE) ?>);
const NICHE_INDUSTRIES = new Set(<?= json_encode(ApolloNicheRules::knownIndustries(), JSON_UNESCAPED_UNICODE) ?>);
function nicheNorm(s) {
    return String(s || '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ');
}
function nicheHint(vals) {
    const el = document.getElementById('niche-unknown');
    if (!el) return;
    const unknown = vals.filter(v => !NICHE_KEYS.has(nicheNorm(v)) && !NICHE_INDUSTRIES.has(nicheNorm(v)));
    el.style.display = unknown.length ? '' : 'none';
    el.innerHTML = unknown.length
        ? '<i class="bi bi-exclamation-triangle"></i> Não reconheci como nicho: <b>' + unknown.map(escapeH).join(', ')
          + '</b>. Esses termos são buscados como palavra-chave no perfil da pessoa e trazem bem menos contatos. Prefira um dos nichos da lista.'
        : '';
}

function chipAdd(chipset, inputId) {
    const inp = document.getElementById(inputId);
    const val = (inp.value || '').trim();
    if (!val) return;
    CHIP_CUSTOM_STORE[chipset] = CHIP_CUSTOM_STORE[chipset] || [];
    if (!CHIP_CUSTOM_STORE[chipset].some(o => o.value.toLowerCase() === val.toLowerCase())) {
        CHIP_CUSTOM_STORE[chipset].push({value:val, label:val});
    }
    // Mantém a seleção atual e marca o novo. O chipset f-emp usa ';' como separador
    // entre faixas (cada valor "min,max" contém vírgula interna).
    const sep = chipset === 'f-emp' ? ';' : ',';
    const current = (document.getElementById('camp-' + chipset).value || '').split(sep).map(s=>s.trim()).filter(Boolean);
    current.push(val);
    chipRender(chipset, current);
    inp.value = '';
}

function escapeAttr(s){ return String(s??'').replace(/"/g,'&quot;'); }

// Lê os dias marcados e grava no hidden camp-days
function syncDays() {
    const days = [];
    document.querySelectorAll('#camp-days-chips input:checked').forEach(cb => days.push(cb.value));
    document.getElementById('camp-days').value = days.join(',');
}
function setDays(csv) {
    const set = new Set(String(csv||'').split(',').map(s=>s.trim()).filter(Boolean));
    for (let d=1; d<=7; d++) { const cb = document.getElementById('day-'+d); if (cb) cb.checked = set.has(String(d)); }
    syncDays();
}
// liga o onchange dos dias
document.addEventListener('change', function(e){ if (e.target && e.target.closest && e.target.closest('#camp-days-chips')) syncDays(); });

// Converte o array salvo de faixas de funcionários numa string separada por ';'
// (formato esperado pelo chipset f-emp). Aceita pares já corretos ["11,50"] e
// repara o formato legado com números soltos ["11","50","51","200"] agrupando-os
// em pares "min,max".
function normalizeEmpRangesForChips(arr) {
    if (!Array.isArray(arr)) arr = [arr];
    const pairs = [];
    const loose = [];
    arr.forEach(item => {
        const s = String(item == null ? '' : item).trim();
        if (!s) return;
        if (s.indexOf(',') !== -1) {
            const parts = s.split(',').map(x => x.trim()).filter(Boolean);
            if (parts.length >= 2) pairs.push(parts[0] + ',' + parts[1]);
        } else {
            loose.push(s);
        }
    });
    for (let i = 0; i + 1 < loose.length; i += 2) pairs.push(loose[i] + ',' + loose[i + 1]);
    return Array.from(new Set(pairs)).join(';');
}

// Renderiza todos os chipsets com os valores informados. Usado em open/edit.
// O chipset f-emp recebe as faixas já separadas por ';' (cada faixa é "min,max");
// os demais usam vírgula como separador.
function chipRenderAll(values) {
    Object.keys(CHIP_OPTIONS).forEach(cs => {
        const raw = values && values[cs] != null ? values[cs] : '';
        const sep = cs === 'f-emp' ? ';' : ',';
        const arr = String(raw).split(sep).map(s=>s.trim()).filter(Boolean);
        chipRender(cs, arr);
    });
}

// ===== Filtro de campanhas: ativas / inativas / todas =====
function filterCampaignsByStatus(status) {
    let shown = 0;
    document.querySelectorAll('#tab-campaigns tbody tr[data-status]').forEach(tr => {
        const ok = status === 'all' || tr.dataset.status === status;
        tr.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });
    const empty = document.getElementById('camp-filter-empty');
    if (empty) empty.style.display = shown === 0 ? '' : 'none';
    try { localStorage.setItem('prospCampStatus', status); } catch (e) {}
}
document.addEventListener('DOMContentLoaded', function () {
    const sel = document.getElementById('camp-status-filter');
    if (!sel) return;
    let saved = 'all';
    try { saved = localStorage.getItem('prospCampStatus') || 'all'; } catch (e) {}
    if (['all','active','inactive'].indexOf(saved) === -1) saved = 'all';
    sel.value = saved;
    filterCampaignsByStatus(saved);
});

// ===== Abas =====
function switchProspectTab(tab) {
    document.querySelectorAll('#prospect-tabs .nav-link').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
    document.getElementById('tab-campaigns').style.display = tab === 'campaigns' ? '' : 'none';
    document.getElementById('tab-logs').style.display = tab === 'logs' ? '' : 'none';
    const perf = document.getElementById('tab-performance'); if (perf) perf.style.display = tab === 'performance' ? '' : 'none';
    if (tab === 'logs') loadExecLog();
    if (tab === 'performance') loadPerformance();
}

// ===== Performance (Camada 1: medição) =====
function loadPerformance() {
    const days = document.getElementById('perf-days').value;
    const funnelBox = document.getElementById('perf-funnel');
    const volumeBox = document.getElementById('perf-volume');
    const rankBox = document.getElementById('perf-ranking');
    funnelBox.innerHTML = '<div class="col-12"><div class="text-muted small">Carregando...</div></div>';
    if (volumeBox) volumeBox.innerHTML = '<div class="col-12"><div class="text-muted small">Carregando...</div></div>';
    rankBox.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">Carregando...</td></tr>';

    loadCopySuggestions();
    fetch(BASE + 'crm/prospectingInsights?days=' + days, { headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            if (!d.ready) {
                funnelBox.innerHTML = '<div class="col-12"><div class="alert alert-warning py-2 small mb-0">' + escapeH(d.error || 'Analytics ainda não disponível.') + '</div></div>';
                if (volumeBox) volumeBox.innerHTML = '';
                rankBox.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">—</td></tr>';
                return;
            }

            // Volume por canal (fonte real: email_messages / whatsapp_messages)
            const v = d.volume || {};
            const volCard = (icon, label, val, sub, color) =>
                `<div class="col-6 col-md-3"><div class="card h-100"><div class="card-body py-2 px-2 text-center">
                    <div class="small text-muted"><i class="bi ${icon}"></i> ${label}</div>
                    <div class="fw-bold" style="font-size:1.3rem;color:${color}">${val}</div>
                    <div class="small text-muted">${sub||''}</div>
                </div></div></div>`;
            if (volumeBox) volumeBox.innerHTML =
                volCard('bi-envelope-fill', 'E-mails enviados', v.email_sent||0, '', '#0d6efd') +
                volCard('bi-reply-fill', 'E-mails respondidos', v.email_replied||0, (v.email_reply_rate||0)+'% de resposta', '#0dcaf0') +
                volCard('bi-whatsapp', 'WhatsApp enviados', v.wa_sent||0, '', '#198754') +
                volCard('bi-chat-dots-fill', 'WhatsApp recebidos', v.wa_received||0, (v.wa_reply_rate||0)+'% de resposta', '#20c997');

            // Funil em cards
            const f = d.funnel || {};
            const card = (label, val, sub, color) =>
                `<div class="col-6 col-md-2"><div class="card h-100"><div class="card-body py-2 px-2 text-center">
                    <div class="small text-muted">${label}</div>
                    <div class="fw-bold" style="font-size:1.3rem;color:${color}">${val}</div>
                    <div class="small text-muted">${sub||''}</div>
                </div></div></div>`;
            funnelBox.innerHTML =
                card('Leads', f.total||0, 'no período', '#0d6efd') +
                card('Responderam', f.replied||0, (f.reply_rate||0)+'%', '#0dcaf0') +
                card('Interessados', f.interested||0, (f.interest_rate||0)+'%', '#20c997') +
                card('Reuniões', f.scheduled||0, (f.meeting_rate||0)+'%', '#198754') +
                card('Compareceram', f.attended||0, '', '#6f42c1') +
                card('Fechados', f.won||0, '', '#e0a800');

            // Ranking
            // Rankings por template/mensagem (E-mail e WhatsApp), interação +/-
            renderTemplateRanking('perf-tpl-email', d.templates_email || []);
            renderTemplateRanking('perf-tpl-whatsapp', d.templates_whatsapp || []);

            const rows = d.ranking || [];
            if (!rows.length) { rankBox.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">Sem dados suficientes ainda. Rode as campanhas e volte aqui.</td></tr>'; return; }
            rankBox.innerHTML = rows.map((r, i) => {
                const win = i === 0 && r.scheduled > 0 ? ' <i class="bi bi-trophy-fill text-warning"></i>' : '';
                const attr = r.attributes ? Object.entries(r.attributes).map(([k,v]) => `<span class="badge bg-light text-dark border">${escapeH(k)}: ${escapeH(String(v))}</span>`).join(' ') : '';
                const sample = r.sample_subject ? ('<div class="small text-muted mt-1">"'+escapeH(r.sample_subject)+'"</div>') : (r.sample_body ? ('<div class="small text-muted mt-1">'+escapeH(r.sample_body)+'</div>') : '');
                return `<tr>
                    <td>${escapeH(r.sequence_name)}${win}</td>
                    <td><span class="badge bg-${r.variant==='B'?'info':'primary'}">${escapeH(r.variant)}</span></td>
                    <td class="text-center">${r.sent}</td>
                    <td class="text-center">${r.replied} <span class="text-muted">(${r.reply_rate}%)</span></td>
                    <td class="text-center">${r.interested}</td>
                    <td class="text-center fw-bold">${r.scheduled}</td>
                    <td class="text-center"><span class="badge bg-success">${r.meeting_rate}%</span></td>
                    <td>${attr}${sample}</td>
                </tr>`;
            }).join('');
        })
        .catch(()=>{
            funnelBox.innerHTML = '<div class="col-12"><div class="alert alert-danger py-2 small mb-0">Erro ao carregar performance.</div></div>';
            rankBox.innerHTML = '<tr><td colspan="8" class="text-center text-danger py-3">Erro ao carregar.</td></tr>';
        });
}

// Renderiza um ranking de templates por interação positiva/negativa
function renderTemplateRanking(elId, rows) {
    const box = document.getElementById(elId);
    if (!box) return;
    if (!rows.length) { box.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Sem dados neste canal ainda.</td></tr>'; return; }
    box.innerHTML = rows.map((r, i) => {
        const top = i === 0 && (r.positive > 0 || r.scheduled > 0) ? ' <i class="bi bi-star-fill text-warning"></i>' : '';
        const variant = r.variant || 'A';
        const vbadge = `<span class="badge bg-${variant==='B'?'info':'primary'}">${escapeH(variant)}</span>`;
        // Nome clicável: abre o editor da sequência (com o template) em nova aba.
        const title = escapeH((r.title||'—').slice(0,60));
        const nameCell = r.sequence_id
            ? `<a href="${BASE}sequences/edit/${r.sequence_id}" target="_blank" rel="noopener" title="Abrir template para editar — ${escapeH(r.sample||'')}">${title}</a>`
            : `<span title="${escapeH(r.sample||'')}">${title}</span>`;
        return `<tr>
            <td>${nameCell}${top}</td>
            <td class="text-center">${vbadge}</td>
            <td class="text-center">${r.sent}</td>
            <td class="text-center">${r.replied} <span class="text-muted">(${r.reply_rate}%)</span></td>
            <td class="text-center text-success fw-bold">${r.positive}</td>
            <td class="text-center text-danger">${r.negative}</td>
            <td class="text-center">${r.scheduled}</td>
        </tr>`;
    }).join('');
}

// Sugestões de copy da IA (pendentes de aprovação)
function loadCopySuggestions() {
    const box = document.getElementById('perf-suggestions');
    if (!box) return;
    box.innerHTML = '<div class="text-muted small p-3">Carregando...</div>';
    fetch(BASE + 'crm/copySuggestions?status=pending', { headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            const list = d.suggestions || [];
            if (!list.length) { box.innerHTML = '<div class="text-muted small p-3">Nenhuma sugestão pendente. A IA gera novas propostas a cada 6 respostas recebidas — ou clique em "Gerar agora".</div>'; return; }
            box.innerHTML = list.map(s => {
                const subj = s.suggested_subject ? `<div class="small"><strong>Assunto:</strong> ${escapeH(s.suggested_subject)}</div>` : '';
                const obj = s.top_objections ? `<div class="small text-muted mt-1"><i class="bi bi-shield-exclamation"></i> Objeções: ${escapeH(s.top_objections)}</div>` : '';
                return `<div class="border-bottom p-3">
                    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                        <div class="flex-grow-1">
                            <div class="small text-muted mb-1">${escapeH(s.sequence_name||('Seq #'+s.sequence_id))} · canal ${escapeH(s.channel)} · base variante ${escapeH(s.based_on_variant||'—')} · reunião ${s.winner_meeting_rate||0}%</div>
                            ${subj}
                            <div class="small" style="white-space:pre-wrap;background:#f8f9fa;border-radius:8px;padding:8px;margin-top:4px;">${escapeH(s.suggested_body||'')}</div>
                            ${s.rationale ? `<div class="small text-muted mt-1"><i class="bi bi-lightbulb"></i> ${escapeH(s.rationale)}</div>` : ''}
                            ${obj}
                        </div>
                        <div class="d-flex flex-column gap-1">
                            <button class="btn btn-sm btn-success" onclick="reviewSuggestion(${s.id},'approve',this)"><i class="bi bi-check-lg"></i> Aprovar</button>
                            <button class="btn btn-sm btn-outline-danger" onclick="reviewSuggestion(${s.id},'reject',this)"><i class="bi bi-x-lg"></i> Rejeitar</button>
                        </div>
                    </div>
                </div>`;
            }).join('');
        })
        .catch(()=>{ box.innerHTML = '<div class="text-danger small p-3">Erro ao carregar sugestões.</div>'; });
}

function reviewSuggestion(id, action, btn) {
    btn.disabled = true;
    const fd = new FormData(); fd.append('action', action);
    fetch(BASE + 'crm/reviewCopySuggestion/' + id, { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            if (action === 'approve') {
                alert(d.published
                    ? 'Aprovada e publicada como variante B — já entra em teste A/B contra a mensagem atual.'
                    : 'Aprovada. (Não foi possível publicar automaticamente no bloco; verifique a sequência.)');
            }
            loadCopySuggestions();
        })
        .catch(()=>{ btn.disabled=false; alert('Erro ao processar.'); });
}

function runOptimizerNow(btn) {
    const orig = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Gerando...';
    fetch(BASE + 'crm/runOptimizerNow', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            btn.disabled=false; btn.innerHTML=orig;
            if (d.error) { alert(d.error); return; }
            alert('Análise concluída. Sugestões geradas: ' + (d.suggested||0) + '.');
            loadCopySuggestions();
        })
        .catch(()=>{ btn.disabled=false; btn.innerHTML=orig; alert('Erro ao gerar sugestão.'); });
}

const STEP_LABELS = { send:'E-mail', whatsapp:'WhatsApp', wait:'Aguardar', condition:'Condição', tag:'Etiqueta', score:'Score', move:'Mover card', reveal_phone:'Revelar (Apollo)', end:'Encerrar' };

function loadExecLog() {
    fetch(BASE + 'crm/prospectingExecLog', { headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            // Participantes
            const pt = document.getElementById('exec-participants');
            const parts = d.participants || [];
            pt.innerHTML = parts.length ? parts.map(p => {
                const st = { active:'success', paused:'warning', finished:'secondary', stopped:'info', failed:'danger' }[p.status] || 'secondary';
                return `<tr>
                    <td>${escapeH(p.contact_name||'—')}</td>
                    <td>${escapeH(p.lead_email||'—')}</td>
                    <td>${escapeH(p.phone||'—')}</td>
                    <td><span class="badge bg-${st}">${escapeH(p.status)}</span></td>
                    <td>${escapeH(p.current_node||'—')}</td>
                    <td>${escapeH(p.ab_variant||'—')}</td>
                    <td>${escapeH(p.next_run_at||'—')}</td>
                    <td>${escapeH(p.stop_reason||'—')}</td>
                </tr>`;
            }).join('') : '<tr><td colspan="8" class="text-center text-muted py-3">Nenhum participante ainda.</td></tr>';

            // Etapas
            const stb = document.getElementById('exec-steps');
            const steps = d.steps || [];
            stb.innerHTML = steps.length ? steps.map(s => {
                const rc = { done:'success', waiting:'warning', skipped:'secondary', failed:'danger' }[s.result] || 'secondary';
                const canRetry = s.participant_id && s.node_id;
                const retryBtn = canRetry
                    ? `<button class="btn btn-sm btn-outline-primary py-0 px-1" title="Reexecutar esta etapa isoladamente" onclick="retryNode(${s.participant_id}, '${escapeAttr(s.node_id)}', this)"><i class="bi bi-arrow-repeat"></i> Testar</button>`
                    : '';
                return `<tr>
                    <td class="text-nowrap">${escapeH(s.executed_at||'')}</td>
                    <td>${escapeH(s.contact_name||s.lead_email||'—')}</td>
                    <td>${escapeH(s.node_id||'')}</td>
                    <td>${escapeH(STEP_LABELS[s.node_type]||s.node_type)}</td>
                    <td><span class="badge bg-${rc}">${escapeH(s.result||'')}</span></td>
                    <td class="text-muted">${escapeH(s.detail||'')}</td>
                    <td class="text-end text-nowrap">${retryBtn}</td>
                </tr>`;
            }).join('') : '<tr><td colspan="7" class="text-center text-muted py-3">Nenhuma etapa executada ainda.</td></tr>';

            // Registro de prospecção
            const plb = document.getElementById('exec-prospectlog');
            const plog = d.prospect_log || [];
            plb.innerHTML = plog.length ? plog.map(l => `<tr>
                <td class="text-nowrap">${escapeH(l.created_at||'')}</td>
                <td><span class="badge bg-light text-dark border">${escapeH(l.action||'')}</span></td>
                <td>${escapeH(l.contact_name||l.lead_email||'—')}</td>
                <td class="text-muted">${escapeH(l.detail||'')}</td>
                <td>${escapeH(String(l.credits||0))}</td>
            </tr>`).join('') : '<tr><td colspan="5" class="text-center text-muted py-3">Nenhum registro ainda.</td></tr>';

            // E-mails enviados (abertura/clique/resposta)
            const emb = document.getElementById('exec-emails');
            const emails = d.emails || [];
            emb.innerHTML = emails.length ? emails.map(m => `<tr>
                <td class="text-nowrap">${escapeH(m.sent_at||'—')}</td>
                <td>${escapeH(m.contact_name||m.recipient_email||'—')}</td>
                <td>${escapeH(m.subject||'')}</td>
                <td>${escapeH(m.ab_variant||'—')}</td>
                <td class="text-center">${(Number(m.open_count)>0)?('<span class="badge bg-success">'+m.open_count+'</span>'):'<span class="text-muted">0</span>'}</td>
                <td class="text-center small">${escapeH(m.first_open_at||'—')}</td>
                <td class="text-center">${escapeH(String(m.click_count||0))}</td>
                <td class="text-center">${m.replied_at?'<span class="badge bg-primary">sim</span>':'<span class="text-muted">não</span>'}</td>
            </tr>`).join('') : '<tr><td colspan="8" class="text-center text-muted py-3">Nenhum e-mail enviado ainda.</td></tr>';

            // Erros
            const errs = d.errors || [];
            document.getElementById('exec-errors').textContent = errs.length ? errs.join('\n') : 'Sem erros registrados.';
        })
        .catch(()=>{ document.getElementById('exec-errors').textContent = 'Erro ao carregar os logs.'; });
}

function onCampSourceChange() {
    const src = document.getElementById('camp-source').value;
    const isMy = src === 'my_leads';
    document.querySelectorAll('.apollo-section').forEach(el => el.style.display = isMy ? 'none' : '');
    document.querySelectorAll('.myleads-section').forEach(el => el.style.display = isMy ? '' : 'none');

    // O roteamento automático por canal só existe no Apollo (que revela dados).
    // Em "Meus Leads" o lead já existe: sempre usa UMA sequência escolhida.
    const single = document.getElementById('camp-single-seq-wrap');
    if (isMy) {
        if (single) single.style.display = '';   // garante o campo Sequência visível
    } else {
        onAutoRouteChange();                       // Apollo: respeita o toggle de auto-route
    }
}

// Alterna entre "uma sequência" e "roteamento por canal" (3 slots).
function onAutoRouteChange() {
    const on = document.getElementById('camp-auto-route').checked;
    const slots = document.getElementById('camp-route-slots');
    const single = document.getElementById('camp-single-seq-wrap');
    if (slots) slots.style.display = on ? '' : 'none';
    if (single) single.style.display = on ? 'none' : '';
}

// Mostra o canal da sequência escolhida (define a elegibilidade dos leads).
function onCampSequenceChange() {
    const sel = document.getElementById('camp-sequence');
    const hint = document.getElementById('camp-channel-hint');
    if (!hint) return;
    const opt = sel.options[sel.selectedIndex];
    const ch = opt ? (opt.dataset.channel || '') : '';
    const map = {
        email:    'Canal E-mail: só entram leads COM e-mail.',
        whatsapp: 'Canal WhatsApp: só entram leads COM telefone.',
        mixed:    'Canal Misto: entram leads com e-mail e/ou telefone (blocos sem o canal do lead são pulados).',
    };
    let txt = ch ? map[ch] || '' : '';
    // Intervalo entre WhatsApps (configurado na sequência, em Configurações)
    if (ch === 'whatsapp' || ch === 'mixed') {
        const [a, b] = String(opt.dataset.gap || '').split('-').map(n => parseInt(n, 10) || 0);
        txt += b > 0
            ? ` Os WhatsApps saem com intervalo variado de ${a} a ${b} min entre um lead e outro (ajuste em Sequências → Configurações).`
            : ' Atenção: esta sequência está sem intervalo entre WhatsApps (ajuste em Sequências → Configurações).';
    }
    hint.textContent = txt;
    hint.style.display = ch ? '' : 'none';
}

// ===== Seleção de leads específicos (multiseleção) =====
let leadPickerModal;
let selectedLeadIds = [];      // aplicados à campanha
let lpTempSelected = new Set(); // seleção temporária no modal
let lpLeadCache = {};           // id -> nome (para exibir contagem)

function refreshLeadSelectionInfo() {
    const info = document.getElementById('camp-ml-selected-info');
    const clearBtn = document.getElementById('camp-ml-clear');
    document.getElementById('camp-ml-ids').value = selectedLeadIds.join(',');
    if (selectedLeadIds.length) {
        info.innerHTML = '<span class="text-success fw-medium">' + selectedLeadIds.length + ' lead(s) selecionado(s)</span> — os filtros acima serão ignorados.';
        clearBtn.style.display = '';
    } else {
        info.textContent = 'Nenhum lead específico selecionado — usa os filtros acima.';
        clearBtn.style.display = 'none';
    }
}

function clearLeadSelection() {
    selectedLeadIds = [];
    refreshLeadSelectionInfo();
}

function openLeadPicker() {
    if (!leadPickerModal) leadPickerModal = new bootstrap.Modal(document.getElementById('leadPickerModal'));
    lpTempSelected = new Set(selectedLeadIds.map(String));
    document.getElementById('lp-search').value = '';
    leadPickerModal.show();
    loadLeadPicker();
}

function loadLeadPicker() {
    const body = document.getElementById('lp-body');
    body.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Carregando...</td></tr>';
    const qs = new URLSearchParams();
    const s = document.getElementById('lp-search').value.trim();
    if (s) qs.set('search', s);
    const t = document.getElementById('camp-ml-temperature').value; if (t) qs.set('temperature', t);
    const src = document.getElementById('camp-ml-source').value.trim(); if (src) qs.set('source', src);
    const a = document.getElementById('camp-ml-assigned').value; if (a) qs.set('assigned_to', a);
    // Canal da sequência escolhida define a elegibilidade dos leads listados.
    const seqOpt = document.getElementById('camp-sequence');
    const ch = seqOpt && seqOpt.options[seqOpt.selectedIndex] ? (seqOpt.options[seqOpt.selectedIndex].dataset.channel || '') : '';
    if (ch) qs.set('channel', ch);

    fetch(BASE + 'crm/leadsForCampaign?' + qs.toString(), { headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            const leads = d.leads || [];
            if (!leads.length) { body.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Nenhum lead elegível para o canal desta sequência.</td></tr>'; return; }
            body.innerHTML = leads.map(l => {
                lpLeadCache[l.id] = l.contact_name || l.lead_email;
                const checked = lpTempSelected.has(String(l.id)) ? 'checked' : '';
                const inactive = Number(l.unsubscribed) === 1;
                const statusBtn = inactive
                    ? `<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Inativo — clique para ativar" onclick="event.stopPropagation();lpToggleStatus(${l.id}, this)"><i class="bi bi-toggle-off"></i> Inativo</button>`
                    : `<button type="button" class="btn btn-sm btn-outline-success py-0 px-2" title="Ativo — clique para inativar" onclick="event.stopPropagation();lpToggleStatus(${l.id}, this)"><i class="bi bi-toggle-on"></i> Ativo</button>`;
                return `<tr onclick="lpToggleRow(${l.id}, event)" style="cursor:pointer;${inactive?'opacity:.7;':''}" data-lead-row="${l.id}">
                    <td><input type="checkbox" class="form-check-input lp-check" value="${l.id}" ${checked} onclick="event.stopPropagation();lpToggle(${l.id}, this.checked)"></td>
                    <td>${escapeH(l.contact_name||'—')}</td>
                    <td>${escapeH(l.lead_email||'—')}</td>
                    <td>${escapeH(l.assigned_name||'—')}</td>
                    <td>${escapeH(l.lead_temperature||'—')}</td>
                    <td>${statusBtn}</td>
                </tr>`;
            }).join('');
            lpUpdateCount();
        })
        .catch(()=>{ body.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-3">Erro ao carregar leads.</td></tr>'; });
}

// Alterna o status ativo/inativo do lead (grava na coluna sequence_status).
function lpToggleStatus(id, btn) {
    const orig = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    const fd = new FormData(); fd.append('contact_id', id);
    fetch(BASE + 'crm/toggleLeadStatus', { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            btn.disabled = false;
            if (d.error) { alert(d.error); btn.innerHTML = orig; return; }
            const row = document.querySelector(`tr[data-lead-row="${id}"]`);
            if (Number(d.unsubscribed) === 1) {
                btn.className = 'btn btn-sm btn-outline-secondary py-0 px-2';
                btn.title = 'Inativo — clique para ativar';
                btn.innerHTML = '<i class="bi bi-toggle-off"></i> Inativo';
                if (row) row.style.opacity = '.7';
            } else {
                btn.className = 'btn btn-sm btn-outline-success py-0 px-2';
                btn.title = 'Ativo — clique para inativar';
                btn.innerHTML = '<i class="bi bi-toggle-on"></i> Ativo';
                if (row) row.style.opacity = '';
            }
        })
        .catch(()=>{ btn.disabled=false; btn.innerHTML=orig; alert('Erro ao alterar o status.'); });
}

function lpToggle(id, on) {
    if (on) lpTempSelected.add(String(id)); else lpTempSelected.delete(String(id));
    lpUpdateCount();
}
function lpToggleRow(id, ev) {
    const cb = ev.currentTarget.querySelector('.lp-check');
    if (cb) { cb.checked = !cb.checked; lpToggle(id, cb.checked); }
}
function lpSelectAll(on) {
    document.querySelectorAll('#lp-body .lp-check').forEach(cb => { cb.checked = on; lpToggle(parseInt(cb.value,10), on); });
}
function lpUpdateCount() { document.getElementById('lp-count').textContent = lpTempSelected.size; }

function applyLeadSelection() {
    selectedLeadIds = Array.from(lpTempSelected).map(v => parseInt(v,10)).filter(Boolean);
    refreshLeadSelectionInfo();
    leadPickerModal.hide();
}

function onCampBoardChange() {
    const bid = document.getElementById('camp-board').value;
    const sel = document.getElementById('camp-column');
    const b = CAMP_BOARDS.find(x => String(x.id) === String(bid));
    if (!b || !b.columns.length) { sel.innerHTML = '<option value="">Sem colunas</option>'; return; }
    sel.innerHTML = '<option value="">Selecione...</option>' + b.columns.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
}

function openCampaign() {
    document.getElementById('camp-modal-title').textContent = 'Nova campanha';
    document.getElementById('camp-copy-note').style.display = 'none';
    ['camp-id','camp-name','camp-f-titles','camp-f-seniorities','camp-f-ploc','camp-f-emp','camp-f-keywords','camp-f-domains','camp-icp-sen','camp-icp-titles','camp-icp-empmin','camp-icp-empmax'].forEach(f => document.getElementById(f).value = '');
    document.getElementById('camp-sequence').value = '';
    document.getElementById('camp-board').value = '';
    document.getElementById('camp-column').innerHTML = '<option value="">Selecione o board...</option>';
    document.getElementById('camp-assigned').value = '';
    document.getElementById('camp-daily').value = 12;
    document.getElementById('camp-minscore').value = 50;
    document.getElementById('camp-perpage').value = 50;
    setDays('1,2,3,4,5');
    document.getElementById('camp-wstart').value = '08:00';
    document.getElementById('camp-wend').value = '18:00';
    document.getElementById('camp-active').checked = true;
    document.getElementById('camp-reveal-email').checked = true;
    document.getElementById('camp-reveal-phone').checked = false;
    document.getElementById('camp-icp-website').checked = true;
    // Reseta chips (limpa personalizados e desmarca tudo)
    Object.keys(CHIP_CUSTOM_STORE).forEach(k => delete CHIP_CUSTOM_STORE[k]);
    chipRenderAll({});
    document.getElementById('camp-source').value = 'apollo';
    document.getElementById('camp-auto-route').checked = false;
    document.getElementById('camp-seq-mixed').value = '';
    document.getElementById('camp-seq-email').value = '';
    document.getElementById('camp-seq-whatsapp').value = '';
    onAutoRouteChange();
    onCampSequenceChange();
    document.getElementById('camp-global-dedupe').checked = true;
    document.getElementById('camp-ml-temperature').value = '';
    document.getElementById('camp-ml-source').value = '';
    document.getElementById('camp-ml-assigned').value = '';
    selectedLeadIds = [];
    refreshLeadSelectionInfo();
    onCampSourceChange();
    ['decisor:35','title:30','size:10','region:15','website:10','technology:0'].forEach(p => { const [k,v]=p.split(':'); document.getElementById('camp-w-'+k).value = v; });
    if (!campModal) campModal = new bootstrap.Modal(document.getElementById('campaignModal'));
    campModal.show();
}

function editCampaign(c) {
    openCampaign();
    document.getElementById('camp-modal-title').textContent = 'Editar campanha';
    document.getElementById('camp-id').value = c.id;
    document.getElementById('camp-name').value = c.name || '';
    document.getElementById('camp-sequence').value = c.sequence_id || '';
    document.getElementById('camp-auto-route').checked = !!Number(c.auto_route);
    document.getElementById('camp-seq-mixed').value = c.sequence_id_mixed || '';
    document.getElementById('camp-seq-email').value = c.sequence_id_email || '';
    document.getElementById('camp-seq-whatsapp').value = c.sequence_id_whatsapp || '';
    onAutoRouteChange();
    onCampSequenceChange();
    document.getElementById('camp-board').value = c.board_id || '';
    onCampBoardChange();
    document.getElementById('camp-column').value = c.column_id || '';
    document.getElementById('camp-assigned').value = c.assigned_to || '';
    document.getElementById('camp-daily').value = c.daily_target;
    document.getElementById('camp-minscore').value = c.min_score;
    document.getElementById('camp-perpage').value = c.search_per_page;
    setDays(c.days_of_week || '1,2,3,4,5');
    document.getElementById('camp-wstart').value = (c.window_start||'08:00:00').slice(0,5);
    document.getElementById('camp-wend').value = (c.window_end||'18:00:00').slice(0,5);
    document.getElementById('camp-active').checked = !!Number(c.is_active);
    document.getElementById('camp-reveal-email').checked = !!Number(c.reveal_email);
    document.getElementById('camp-reveal-phone').checked = !!Number(c.reveal_phone);
    document.getElementById('camp-source').value = c.lead_source || 'apollo';
    document.getElementById('camp-global-dedupe').checked = c.global_dedupe == null ? true : !!Number(c.global_dedupe);
    onCampSourceChange();

    try {
        const ml = JSON.parse(c.my_leads_filters || '{}');
        document.getElementById('camp-ml-temperature').value = ml.temperature || '';
        document.getElementById('camp-ml-source').value = ml.source || '';
        document.getElementById('camp-ml-assigned').value = ml.assigned_to || '';
    } catch(e){}
    try {
        const ids = JSON.parse(c.my_leads_ids || '[]');
        selectedLeadIds = Array.isArray(ids) ? ids.map(v => parseInt(v,10)).filter(Boolean) : [];
    } catch(e){ selectedLeadIds = []; }
    refreshLeadSelectionInfo();

    // Monta os valores dos chips a partir do que está salvo e renderiza
    const chipVals = {};
    try {
        const f = JSON.parse(c.search_filters || '{}');
        chipVals['f-titles'] = (f.person_titles||[]).join(', ');
        chipVals['f-seniorities'] = (f.person_seniorities||[]).join(', ');
        chipVals['f-ploc'] = (f.person_locations||[]).join(', ');
        // Faixas de funcionários: cada faixa é "min,max". Junta com ';' para não
        // conflitar com a vírgula interna. Repara dados legados gravados como
        // números soltos (["11","50",...]) reagrupando-os em pares "min,max".
        chipVals['f-emp'] = normalizeEmpRangesForChips(f.organization_num_employees_ranges || []);
        chipVals['f-keywords'] = (c.niche_terms || f.niches || []).join(', ');
        document.getElementById('camp-f-domains').value = (f.q_organization_domains_list||[]).join(', ');
    } catch(e){}
    try {
        const icp = JSON.parse(c.icp_rules || '{}');
        chipVals['icp-sen'] = (icp.seniorities||[]).join(', ');
        chipVals['icp-titles'] = (icp.titles_any||[]).join(', ');
        document.getElementById('camp-icp-empmin').value = icp.employee_min || '';
        document.getElementById('camp-icp-empmax').value = icp.employee_max || '';
        document.getElementById('camp-icp-website').checked = !!icp.require_website;
        const w = icp.score || {};
        ['decisor','title','size','region','website','technology'].forEach(k => { if (w[k]!=null) document.getElementById('camp-w-'+k).value = w[k]; });
    } catch(e){}
    chipRenderAll(chipVals);
}

// Duplicar: abre o formulário já preenchido com tudo da campanha original, como
// campanha NOVA (sem id), com "(cópia)" no nome e inativa — só começa a captar
// depois de revisar e marcar "Ativa". Os leads já captados não vêm junto.
function duplicateCampaign(c) {
    editCampaign(c);
    document.getElementById('camp-modal-title').textContent = 'Duplicar campanha';
    document.getElementById('camp-id').value = '';
    const names = Array.from(document.querySelectorAll('#tab-campaigns tbody tr[data-id] td:first-child'))
        .map(td => (td.childNodes[0] ? td.childNodes[0].textContent : '').trim());
    let name = (c.name || 'Campanha') + ' (cópia)', n = 2;
    while (names.includes(name)) name = (c.name || 'Campanha') + ' (cópia ' + (n++) + ')';
    document.getElementById('camp-name').value = name;
    document.getElementById('camp-active').checked = false;
    const note = document.getElementById('camp-copy-note');
    if (note) note.style.display = '';
}

function saveCampaign(btn) {
    const name = document.getElementById('camp-name').value.trim();
    if (!name) { alert('Informe o nome.'); return; }
    btn.disabled = true;
    const fd = new FormData();
    fd.append('id', document.getElementById('camp-id').value);
    fd.append('name', name);
    fd.append('sequence_id', document.getElementById('camp-sequence').value);
    if (document.getElementById('camp-auto-route').checked) {
        fd.append('auto_route', '1');
        fd.append('sequence_id_mixed', document.getElementById('camp-seq-mixed').value);
        fd.append('sequence_id_email', document.getElementById('camp-seq-email').value);
        fd.append('sequence_id_whatsapp', document.getElementById('camp-seq-whatsapp').value);
    }
    fd.append('board_id', document.getElementById('camp-board').value);
    fd.append('column_id', document.getElementById('camp-column').value);
    fd.append('assigned_to', document.getElementById('camp-assigned').value);
    fd.append('daily_target', document.getElementById('camp-daily').value);
    fd.append('min_score', document.getElementById('camp-minscore').value);
    fd.append('search_per_page', document.getElementById('camp-perpage').value);
    fd.append('days_of_week', document.getElementById('camp-days').value);
    fd.append('window_start', document.getElementById('camp-wstart').value);
    fd.append('window_end', document.getElementById('camp-wend').value);
    if (document.getElementById('camp-active').checked) fd.append('is_active', '1');
    if (document.getElementById('camp-reveal-email').checked) fd.append('reveal_email', '1');
    if (document.getElementById('camp-reveal-phone').checked) fd.append('reveal_phone', '1');
    fd.append('lead_source', document.getElementById('camp-source').value);
    if (document.getElementById('camp-global-dedupe').checked) fd.append('global_dedupe', '1');
    fd.append('ml_temperature', document.getElementById('camp-ml-temperature').value);
    fd.append('ml_source', document.getElementById('camp-ml-source').value);
    fd.append('ml_assigned_to', document.getElementById('camp-ml-assigned').value);
    fd.append('my_leads_ids', selectedLeadIds.join(','));
    fd.append('f_titles', document.getElementById('camp-f-titles').value);
    fd.append('f_seniorities', document.getElementById('camp-f-seniorities').value);
    fd.append('f_person_locations', document.getElementById('camp-f-ploc').value);
    fd.append('f_employee_ranges', document.getElementById('camp-f-emp').value);
    fd.append('f_keywords', document.getElementById('camp-f-keywords').value);
    fd.append('f_domains', document.getElementById('camp-f-domains').value);
    fd.append('icp_seniorities', document.getElementById('camp-icp-sen').value);
    fd.append('icp_titles', document.getElementById('camp-icp-titles').value);
    fd.append('icp_employee_min', document.getElementById('camp-icp-empmin').value);
    fd.append('icp_employee_max', document.getElementById('camp-icp-empmax').value);
    if (document.getElementById('camp-icp-website').checked) fd.append('icp_require_website', '1');
    ['decisor','title','size','region','website','technology'].forEach(k => fd.append('w_'+k, document.getElementById('camp-w-'+k).value));

    fetch(BASE + 'crm/saveCampaign', { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{ btn.disabled=false; if(d.error){alert(d.error);return;} location.reload(); })
        .catch(()=>{ btn.disabled=false; alert('Erro ao salvar.'); });
}

function runCampaign(id, btn) {
    if (!confirm('Executar esta campanha agora? Isso consome créditos do Apollo.')) return;
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    fetch(BASE + 'crm/runCampaign/' + id, { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            btn.disabled=false; btn.innerHTML='<i class="bi bi-play-fill"></i>';
            if(d.error){alert(d.error);return;}
            const r = d.result || {};
            const s = d.summary || {};
            alert((s.text || `Captados: ${r.enrolled||0}`) + '\n\nOs detalhes ficam em "Acompanhar" (ícone azul) na linha da campanha.');
            location.reload();
        })
        .catch(()=>{ btn.disabled=false; btn.innerHTML='<i class="bi bi-play-fill"></i>'; alert('Erro ao executar.'); });
}

function toggleCampaign(id, btn) {
    fetch(BASE + 'crm/toggleCampaign/' + id, { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{ if(d.error){alert(d.error);return;} location.reload(); });
}

function deleteCampaign(id, btn) {
    if (!confirm('Excluir esta campanha? (os leads já captados permanecem)')) return;
    fetch(BASE + 'crm/deleteCampaign/' + id, { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{ if(d.error){alert(d.error);return;} location.reload(); });
}

// ===== Acompanhamento da campanha (o que está acontecendo, em linguagem simples) =====
const CL_TONE_BG = { success:'#e8f6f1', warning:'#fff6e0', danger:'#fdecec', info:'#e7f3fb', secondary:'#f1f3f5' };
let clCurrentId = null;

function showLog(id) {
    if (!logModal) {
        logModal = new bootstrap.Modal(document.getElementById('campLogModal'));
        document.getElementById('camp-log-refresh').onclick = () => clLoad(clCurrentId);
        document.getElementById('camp-log-edit').onclick = () => {
            const btn = document.querySelector(`tr[data-id="${clCurrentId}"] button[title="Editar"]`);
            logModal.hide();
            if (btn) btn.click();
        };
    }
    clCurrentId = id;
    const row = document.querySelector(`tr[data-id="${id}"] td`);
    document.getElementById('camp-log-name').textContent = row ? (row.childNodes[0].textContent || '').trim() : '';
    logModal.show();
    clLoad(id);
}

function clFmtTime(dt) {
    if (!dt) return '';
    const [d, t] = String(dt).split(' ');
    const [y, m, day] = d.split('-');
    const today = new Date();
    const isToday = +y === today.getFullYear() && +m === today.getMonth() + 1 && +day === today.getDate();
    return (isToday ? '' : `${day}/${m} `) + (t || '').slice(0, 5);
}

function clLoad(id) {
    const body = document.getElementById('camp-log-body');
    body.innerHTML = '<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm"></span> Carregando...</div>';
    fetch(BASE + 'crm/campaignLog/' + id, { headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r => r.json())
        .then(d => {
            if (d.error) { body.innerHTML = `<div class="alert alert-danger">${escapeH(d.error)}</div>`; return; }
            body.innerHTML = clRender(d);
            document.getElementById('camp-log-updated').textContent = 'Atualizado às ' + new Date().toLocaleTimeString('pt-BR', {hour:'2-digit', minute:'2-digit'});
        })
        .catch(() => { body.innerHTML = '<div class="alert alert-danger">Não foi possível carregar o acompanhamento. Tente "Atualizar".</div>'; });
}

function clRender(d) {
    const dg = d.diagnosis || {}, t = d.today || {}, sc = d.schedule || {};
    const tone = dg.tone || 'secondary';
    const pct = t.target > 0 ? Math.min(100, Math.round((t.captured / t.target) * 100)) : 0;
    let h = '';

    // 1) Situação: o que está acontecendo e o que fazer
    h += `<div class="cl-hero" style="background:${CL_TONE_BG[tone] || CL_TONE_BG.secondary};">
            <i class="bi bi-${escapeH(dg.icon || 'info-circle')} text-${escapeH(tone)}"></i>
            <div style="min-width:0;">
                <h6 class="text-${escapeH(tone)}">${escapeH(dg.title || '')}</h6>
                <div class="small">${escapeH(dg.text || '')}</div>
                ${dg.action ? `<div class="cl-todo"><strong>O que fazer:</strong> ${escapeH(dg.action)}</div>` : ''}
            </div>
          </div>`;

    // 2) Números de hoje
    const apollo = (d.campaign || {}).source !== 'my_leads';
    h += `<div class="cl-section">Hoje</div><div class="row g-2">
            <div class="col-6 col-md-3"><div class="cl-stat"><div class="v">${t.captured||0} <small class="text-muted fw-normal" style="font-size:.8rem;">de ${t.target||0}</small></div>
                <div class="l">leads captados (meta do dia)</div>
                <div class="progress mt-1" style="height:5px;"><div class="progress-bar bg-success" style="width:${pct}%"></div></div></div></div>
            <div class="col-6 col-md-3"><div class="cl-stat"><div class="v">${t.searched||0}</div><div class="l">${apollo ? 'pessoas encontradas no Apollo' : 'leads encontrados'}</div></div></div>
            <div class="col-6 col-md-3"><div class="cl-stat"><div class="v">${t.runs||0}</div><div class="l">execuções${d.last_run_ago ? ' · última ' + escapeH(d.last_run_ago) : ''}</div></div></div>
            <div class="col-6 col-md-3"><div class="cl-stat"><div class="v">${t.credits||0}</div><div class="l">créditos Apollo gastos</div></div></div>
          </div>`;

    const reasons = [];
    if (t.duplicated) reasons.push(`<li><strong>${t.duplicated}</strong> já estavam no sistema (não são captados de novo)</li>`);
    if (t.out_of_icp) reasons.push(`<li><strong>${t.out_of_icp}</strong> fora do perfil (ICP)</li>`);
    if (t.low_score) reasons.push(`<li><strong>${t.low_score}</strong> com score abaixo do mínimo</li>`);
    if (t.reveal_failed) reasons.push(`<li><strong>${t.reveal_failed}</strong> sem e-mail/telefone disponível</li>`);
    if (reasons.length) {
        h += `<div class="small mt-2"><span class="text-muted">Das pessoas encontradas hoje, não entraram:</span><ul class="mb-0 ps-3">${reasons.join('')}</ul></div>`;
    }

    // 3) Horário
    h += `<div class="cl-section">Horário de captação</div>
          <div class="small"><i class="bi bi-clock"></i> Capta ${escapeH(sc.label || '')}.
            ${sc.inside ? '<span class="badge bg-success-subtle text-success border border-success-subtle">Dentro do horário agora</span>'
                        : `<span class="badge bg-secondary-subtle text-secondary border">Fora do horário agora</span> Próxima captação: <strong>${escapeH(sc.next || '')}</strong>.`}
          </div>`;

    // 4) O que a campanha procura
    const f = d.filters || [];
    h += `<div class="cl-section">O que a campanha procura</div>
          <dl class="cl-filters mb-0">${f.map(x => `<dt>${escapeH(x.label)}</dt><dd>${escapeH(x.value)}</dd>`).join('')}</dl>`;

    // 5) Leads captados
    const leads = d.leads || [];
    h += `<div class="cl-section">Últimos leads captados</div>`;
    h += leads.length
        ? `<ul class="cl-tl">${leads.map(l => `<li><i class="bi bi-person-check text-success"></i>
                <span class="what">${escapeH(l.contact_name || 'Lead #' + (l.contact_id || ''))}${l.lead_email ? ` <span class="text-muted">· ${escapeH(l.lead_email)}</span>` : ''}</span>
                <span class="when text-end">${escapeH(clFmtTime(l.created_at))}</span></li>`).join('')}</ul>`
        : '<div class="small text-muted">Nenhum lead captado por esta campanha ainda.</div>';

    // 6) Histórico (execuções iguais seguidas aparecem agrupadas)
    const tl = d.timeline || [];
    h += `<div class="cl-section">Histórico</div>`;
    h += tl.length
        ? `<ul class="cl-tl">${tl.map(i => {
                const when = i.count > 1 ? `${clFmtTime(i.from)} – ${clFmtTime(i.to)}` : clFmtTime(i.to);
                const times = i.count > 1 ? ` <span class="badge bg-light text-dark border">${i.count}x</span>` : '';
                return `<li><i class="bi bi-${escapeH(i.icon)} text-${escapeH(i.tone)}"></i><span class="what">${escapeH(i.text)}${times}</span><span class="when text-end">${escapeH(when)}</span></li>`;
            }).join('')}</ul>`
        : '<div class="small text-muted">A campanha ainda não rodou nenhuma vez.</div>';

    // 7) Registro técnico (para suporte)
    const raw = d.log || [];
    if (raw.length) {
        h += `<details class="mt-3"><summary class="small text-muted">Detalhes técnicos (para o suporte)</summary>
                <div class="mt-2" style="font-size:.72rem;">${raw.map(l => `<div class="border-bottom py-1"><span class="badge bg-light text-dark border">${escapeH(l.action)}</span> <span class="text-muted">${escapeH(l.created_at)}</span>${l.detail ? '<div style="word-break:break-all;">' + escapeH(l.detail) + '</div>' : ''}</div>`).join('')}</div>
              </details>`;
    }
    return h;
}
function escapeH(s){ const d=document.createElement('div'); d.textContent=String(s??''); return d.innerHTML; }

// Executa os passos pendentes das sequências agora (equivalente ao cron runSequences)
function runSequencesNow(btn) {
    const orig = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Processando...';
    fetch(BASE + 'crm/runSequencesNow', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            btn.disabled = false; btn.innerHTML = orig;
            if (d.error) { alert(d.error); return; }
            const e = d.engine || {};
            alert(`Sequências processadas.\n\nProcessados: ${e.processed||0}\nEnviados: ${e.sent||0}\nFinalizados: ${e.finished||0}\nPulados: ${e.skipped||0}\nErros: ${e.errors||0}\nRespostas detectadas: ${d.replies_detected||0}`);
            loadExecLog();
        })
        .catch(()=>{ btn.disabled=false; btn.innerHTML=orig; alert('Erro ao processar sequências.'); });
}

// Finaliza TODAS as participações ativas/pausadas em sequências (reiniciar testes)
function finishAllSequences(btn) {
    if (!confirm('Encerrar TODAS as participações ativas/pausadas em sequências?\n\nÚtil para reiniciar um teste com o mesmo contato. Não desfaz mensagens já enviadas.')) return;
    const orig = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Finalizando...';
    fetch(BASE + 'crm/finishAllSequences', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            btn.disabled = false; btn.innerHTML = orig;
            if (d.error) { alert(d.error); return; }
            alert(`Sequências finalizadas: ${d.finished||0}.`);
            loadExecLog();
        })
        .catch(()=>{ btn.disabled=false; btn.innerHTML=orig; alert('Erro ao finalizar sequências.'); });
}

// Reexecuta UMA etapa específica de um participante (testar/forçar sem refazer o fluxo)
function retryNode(participantId, nodeId, btn) {
    const orig = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    const fd = new FormData();
    fd.append('participant_id', participantId);
    fd.append('node_id', nodeId);
    fetch(BASE + 'crm/runSequenceNode', { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            btn.disabled = false; btn.innerHTML = orig;
            if (d.error) { alert(d.error); return; }
            const ok = d.result === 'done';
            alert('Etapa "' + (STEP_LABELS[d.node_type]||d.node_type) + '": ' + (ok ? 'sucesso' : 'falhou') + (d.detail ? '\n\n' + d.detail : ''));
            loadExecLog();
        })
        .catch(()=>{ btn.disabled=false; btn.innerHTML=orig; alert('Erro ao reexecutar a etapa.'); });
}

// Diagnóstico: simula a abertura do último e-mail e recarrega os logs
function testEmailOpen(btn) {
    const orig = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    fetch(BASE + 'crm/testEmailOpen', { method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(r=>r.json()).then(d=>{
            btn.disabled = false; btn.innerHTML = orig;
            if (d.error) { alert(d.error); return; }
            alert((d.message||'Registrado.') + '\n\nURL do pixel:\n' + (d.pixel_url||''));
            loadExecLog();
        })
        .catch(()=>{ btn.disabled=false; btn.innerHTML=orig; alert('Erro no diagnóstico.'); });
}
</script>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
