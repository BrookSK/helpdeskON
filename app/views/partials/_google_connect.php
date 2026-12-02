<?php
/**
 * Botão "Conectar Google Agenda" (por usuário).
 *
 * Só aparece quando o administrador já configurou o Client ID e o Client Secret
 * em Configurações ($googleCalendar['configured']). Sem isso não renderiza nada.
 *
 * Espera: $googleCalendar (GoogleUserCalendar::statusFor), $googleReturn ('planning'|'agenda').
 * Opcional: $googleShowToggle (true no Planejamento: chave "Mostrar meu Google").
 */
$gc = $googleCalendar ?? ['configured' => false];
if (empty($gc['configured'])) return;
$gReturn = $googleReturn ?? 'planning';
$gToggle = !empty($googleShowToggle);
?>
<span class="google-connect d-inline-flex align-items-center gap-2 flex-wrap" id="google-connect">
    <?php if (!empty($gc['connected'])): ?>
        <?php if ($gToggle): ?>
        <label class="form-check form-switch mb-0 small" title="Mostrar os eventos do meu Google Agenda no calendário">
            <input class="form-check-input" type="checkbox" role="switch" id="google-toggle" checked>
            <span class="form-check-label"><i class="bi bi-google"></i> Meu Google</span>
        </label>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="google-disconnect-btn"
                title="<?= escape('Conectado' . (!empty($gc['email']) ? ' como ' . $gc['email'] : '') . '. Clique para desconectar.') ?>">
            <i class="bi bi-google"></i> <span class="d-none d-md-inline">Desconectar Google</span>
        </button>
    <?php else: ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= baseUrl('google/connect?return=' . rawurlencode($gReturn)) ?>"
           title="Trazer os eventos do seu Google Agenda para cá">
            <i class="bi bi-google"></i> Conectar Google Agenda
        </a>
    <?php endif; ?>
</span>
<?php if (!empty($gc['connected'])): ?>
<script>
(function () {
    const btn = document.getElementById('google-disconnect-btn');
    if (!btn) return;
    btn.addEventListener('click', function () {
        if (!confirm('Desconectar seu Google Agenda? Os eventos deixam de aparecer aqui (nada é apagado no Google).')) return;
        const token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        fetch('<?= baseUrl('google/disconnect') ?>', {
            method: 'POST',
            headers: {'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': token}
        }).then(r => r.json()).then(d => {
            if (d.error) { alert(d.error); return; }
            location.reload();
        });
    });
})();
</script>
<?php endif; ?>
