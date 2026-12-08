<?php
/**
 * Dashboard CRM → filtro de período, no topo da tela. Vale para os destaques e para
 * os painéis de e-mails e WhatsApp; Leads e Valores são sempre de todo o período.
 */
require_once APP_PATH . '/views/crm/_email_report_vars.php';
require_once APP_PATH . '/views/layouts/_dashboard_panels.php';
?>
<form method="GET" action="<?= baseUrl('crm/dashboard') ?>" class="cd-filters mb-3" id="email-period-form">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="cd-seg" role="group" aria-label="Período">
            <?php foreach (['today', 'yesterday', '7d', '30d', 'month'] as $k): ?>
            <a class="<?= $period['key'] === $k ? 'active' : '' ?>" href="<?= $periodUrl($k) ?>" data-period="<?= $k ?>"><?= escape(EmailReportRules::PERIODS[$k]) ?></a>
            <?php endforeach; ?>
        </div>
        <input type="hidden" name="period" value="custom">
        <input type="date" name="start" class="form-control form-control-sm cd-input" value="<?= escape($period['start']) ?>" aria-label="De">
        <input type="date" name="end" class="form-control form-control-sm cd-input" value="<?= escape($period['end']) ?>" aria-label="Até">
        <?php if (!empty($filterUsers)): ?>
        <select name="user_id" class="form-select form-select-sm cd-input" aria-label="Pessoa" id="cd-user">
            <option value="">Toda a equipe</option>
            <?php foreach (CommercialDashboardRules::groupForFilter($filterUsers) as $roleKey => $people): ?>
            <optgroup label="<?= escape(roleLabel($roleKey)) ?>">
                <?php foreach ($people as $fu): ?>
                <option value="<?= (int) $fu['id'] ?>" <?= (int) $ownerId === (int) $fu['id'] ? 'selected' : '' ?>><?= escape($fu['name']) ?></option>
                <?php endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">Aplicar</button>
    </div>
    <div class="cd-subtitle mt-2" id="email-period-note"><i class="bi bi-info-circle"></i> O período vale para os destaques, os e-mails e o WhatsApp. Leads e Valores são de todo o período.<?php if ($ownerId): ?> Com uma pessoa escolhida, todos os números são dos leads em que ela é a responsável.<?php endif; ?></div>
</form>
