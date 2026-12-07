<?php $pageTitle = 'Dashboard CRM'; $currentPage = 'crm_dashboard'; ?>
<?php require APP_PATH . '/views/layouts/header.php'; ?>
<?php require APP_PATH . '/views/layouts/sidebar.php'; ?>

<div class="main-content">
    <?php require_once APP_PATH . '/views/layouts/_dashboard_panels.php'; ?>

    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="cd-title mb-0">Dashboard CRM</h4>
            <div class="cd-subtitle" id="cd-subtitle">Visão geral dos leads · e-mails e WhatsApp de <?= escape($period['label']) ?> · <?= escape(!empty($ownerName) ? $ownerName : 'Toda a equipe') ?></div>
        </div>
        <a href="<?= baseUrl('crm') ?>" class="btn btn-sm btn-outline-secondary bg-white"><i class="bi bi-arrow-left"></i> Boards</a>
    </div>

    <!-- Filtro de período no topo; os blocos (mesmos da Performance Comercial) logo abaixo -->
    <?php require APP_PATH . '/views/crm/_email_report_filter.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <?php require APP_PATH . '/views/crm/_dashboard_body.php'; ?>
</div>

<?php require APP_PATH . '/views/layouts/footer.php'; ?>
