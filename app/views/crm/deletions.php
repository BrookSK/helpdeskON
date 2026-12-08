<?php $pageTitle = 'Histórico de exclusões'; $currentPage = 'crm_leads'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>
<?php
$fmt = fn($d) => $d ? date('d/m/Y H:i:s', strtotime($d)) : '';
$qs = array_filter($f, fn($v) => $v !== '');
?>
<div class="main-content">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="mb-0"><i class="bi bi-clock-history"></i> Histórico de exclusões</h4>
            <div class="small text-muted">Leads e contatos excluídos: dados na hora da exclusão, quem excluiu, quando e de onde. A exclusão é lógica: os dados ficam guardados e o contato volta a ser usado quando é importado ou captado de novo.</div>
        </div>
        <a href="<?= baseUrl('crm/leads') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Meus Leads</a>
    </div>

    <?php if (!$available): ?>
    <div class="alert alert-warning">A exclusão de leads ainda não está ativa: aplique a migration <code>183_contact_soft_delete.sql</code>.</div>
    <?php endif; ?>

    <form method="GET" action="<?= baseUrl('crm/deletions') ?>" class="card card-body py-2 mb-3" id="deletions-filter">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md">
                <label class="form-label small mb-1">Lead</label>
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Nome, telefone ou e-mail" value="<?= escape($f['q']) ?>">
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Excluído por</label>
                <select name="user" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>" <?= (string) $f['user'] === (string) $u['id'] ? 'selected' : '' ?>><?= escape($u['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">De</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= escape($f['from']) ?>">
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">Até</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= escape($f['to']) ?>">
            </div>
            <div class="col-6 col-md-auto">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Filtrar</button>
                <a href="<?= baseUrl('crm/deletions') ?>" class="btn btn-sm btn-outline-secondary">Limpar</a>
            </div>
        </div>
    </form>

    <div class="small mb-2" id="deletions-count"><strong><?= (int) $total ?></strong> exclusão(ões)<?php if ($pg['pages'] > 1): ?> <span class="text-muted">— mostrando <?= (int) $pg['from'] ?> a <?= (int) $pg['to'] ?></span><?php endif; ?></div>

    <div class="card">
        <div class="card-body p-0">
            <?php if (!$rows): ?>
            <div class="text-center text-muted py-5">Nenhuma exclusão encontrada.</div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.85rem;" id="deletions-table">
                    <thead class="table-light">
                        <tr><th>Data e hora</th><th>Lead</th><th>Excluído por</th><th>De onde</th><th>Situação</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $r):
                        $snap = json_decode((string) ($r['snapshot'] ?? ''), true) ?: [];
                        $c = $snap['contact'] ?? [];
                        $b = $snap['briefing'] ?? [];
                    ?>
                        <tr data-deletion="<?= (int) $r['id'] ?>" data-contact="<?= (int) $r['contact_id'] ?>">
                            <td class="text-nowrap"><?= escape($fmt($r['deleted_at'])) ?></td>
                            <td>
                                <div class="fw-medium"><?= escape($r['contact_name'] ?? '') ?></div>
                                <small class="text-muted d-block"><?= escape(implode(' · ', array_filter([$r['phone'] ?? '', $r['lead_email'] ?? '']))) ?></small>
                            </td>
                            <td><?= escape($r['deleted_by_name'] ?: ('Usuário #' . (int) $r['deleted_by'])) ?>
                                <?php if (!empty($r['ip'])): ?><small class="text-muted d-block">IP <?= escape($r['ip']) ?></small><?php endif; ?></td>
                            <td><?= escape(ContactDeletionRules::ORIGINS[$r['origin'] ?? ''] ?? ($r['origin'] ?: '—')) ?></td>
                            <td>
                                <?php if (!empty($r['restored_at'])): ?>
                                <span class="badge bg-success">voltou a ser usado</span>
                                <small class="text-muted d-block"><?= escape($fmt($r['restored_at'])) ?> · <?= escape(ContactDeletionRules::RESTORED_VIA[$r['restored_via'] ?? ''] ?? ($r['restored_via'] ?? '')) ?><?= !empty($r['restored_by_name']) ? ' · ' . escape($r['restored_by_name']) : '' ?></small>
                                <?php else: ?><span class="badge bg-secondary">excluído</span><?php endif; ?>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#del-<?= (int) $r['id'] ?>">Ver dados</button>
                            </td>
                        </tr>
                        <tr class="collapse" id="del-<?= (int) $r['id'] ?>">
                            <td colspan="6" class="bg-light small">
                                <div class="row g-3 p-2">
                                    <div class="col-md-4">
                                        <div class="fw-semibold mb-1">Contato</div>
                                        <?php foreach (['contact_name' => 'Nome', 'push_name' => 'Nome no WhatsApp', 'phone' => 'Telefone', 'lead_email' => 'E-mail', 'job_title' => 'Cargo', 'company_name' => 'Empresa', 'linkedin_url' => 'LinkedIn', 'assigned_to' => 'Responsável (id)', 'created_at' => 'Criado em'] as $k => $lbl): if (empty($c[$k])) continue; ?>
                                        <div><span class="text-muted"><?= $lbl ?>:</span> <?= escape((string) $c[$k]) ?></div>
                                        <?php endforeach; ?>
                                        <div><span class="text-muted">Mensagens guardadas:</span> <?= (int) ($snap['messages'] ?? 0) ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="fw-semibold mb-1">Comercial</div>
                                        <?php foreach (['lead_temperature' => 'Temperatura', 'lead_source' => 'Fonte', 'need' => 'Necessidade', 'investment_range' => 'Investimento', 'notes' => 'Observações'] as $k => $lbl): if (empty($b[$k])) continue; ?>
                                        <div><span class="text-muted"><?= $lbl ?>:</span> <?= escape(mb_strimwidth((string) $b[$k], 0, 300, '…')) ?></div>
                                        <?php endforeach; ?>
                                        <?php if (!empty($snap['labels'])): ?><div><span class="text-muted">Etiquetas:</span> <?= escape(implode(', ', $snap['labels'])) ?></div><?php endif; ?>
                                        <?php if (isset($snap['score']['score'])): ?><div><span class="text-muted">Pontos de engajamento:</span> <?= (int) $snap['score']['score'] ?></div><?php endif; ?>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="fw-semibold mb-1">CRM e sequências</div>
                                        <?php foreach (($snap['cards'] ?? []) as $cd): ?>
                                        <div>Card: <?= escape(($cd['board_name'] ?? '') . ' › ' . ($cd['column_name'] ?? '')) ?><?= !empty($cd['value']) ? ' · R$ ' . number_format((float) $cd['value'], 2, ',', '.') : '' ?><?= !empty($cd['lead_outcome']) ? ' · ' . escape($cd['lead_outcome']) : '' ?></div>
                                        <?php endforeach; ?>
                                        <?php foreach (($snap['sequences'] ?? []) as $sq): ?>
                                        <div>Sequência: <?= escape($sq['name'] ?? '') ?> (<?= escape(($sq['status'] ?? '') . ($sq['stop_reason'] ? ' · ' . $sq['stop_reason'] : '')) ?>)</div>
                                        <?php endforeach; ?>
                                        <?php if (empty($snap['cards']) && empty($snap['sequences'])): ?><div class="text-muted">Sem card nem sequência.</div><?php endif; ?>
                                        <?php if (!empty($r['user_agent'])): ?><div class="text-muted mt-2" style="font-size:0.72rem;">Navegador: <?= escape($r['user_agent']) ?></div><?php endif; ?>
                                    </div>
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

    <?php if ($pg['pages'] > 1): ?>
    <nav class="mt-3"><ul class="pagination pagination-sm">
        <?php for ($i = 1; $i <= $pg['pages']; $i++): ?>
        <li class="page-item <?= $i === $pg['page'] ? 'active' : '' ?>"><a class="page-link" href="<?= baseUrl('crm/deletions') . '?' . http_build_query($qs + ['page' => $i]) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
    </ul></nav>
    <?php endif; ?>
</div>
<?php require APP_PATH . '/views/layouts/footer.php'; ?>
