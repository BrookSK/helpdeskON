<?php
/**
 * Campos "Repetir" (recorrência) para cards do Planejamento e reuniões da Agenda.
 * Envia: repeat, repeat_interval, repeat_unit, repeat_end, repeat_count, repeat_until
 * (lidos por RecurrenceRules::parse no servidor).
 *
 * Espera: $recAnchorHint (texto curto dizendo qual data é repetida).
 */
$recAnchorHint = $recAnchorHint ?? 'da data informada';
?>
<div class="rec-box border rounded p-2 mb-3" data-rec-root>
    <div class="d-flex align-items-center gap-2 mb-1">
        <i class="bi bi-arrow-repeat text-primary"></i>
        <label class="form-label small fw-semibold mb-0">Repetir</label>
    </div>
    <select name="repeat" class="form-select form-select-sm rec-repeat" aria-label="Repetir">
        <option value="">Não repete</option>
        <option value="daily">Todo dia</option>
        <option value="weekly">Toda semana</option>
        <option value="biweekly">Quinzenal (a cada 2 semanas)</option>
        <option value="monthly">Todo mês</option>
        <option value="custom">Personalizado…</option>
    </select>
    <div class="rec-custom mt-2" style="display:none;">
        <div class="input-group input-group-sm">
            <span class="input-group-text">A cada</span>
            <input type="number" name="repeat_interval" class="form-control" min="1" max="365" value="1" style="max-width:80px;">
            <select name="repeat_unit" class="form-select">
                <option value="day">dia(s)</option>
                <option value="week">semana(s)</option>
                <option value="month">mês(es)</option>
            </select>
        </div>
    </div>
    <div class="rec-end mt-2" style="display:none;">
        <div class="small text-muted mb-1">Termina</div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select name="repeat_end" class="form-select form-select-sm rec-end-type" style="width:auto;">
                <option value="count">Após</option>
                <option value="until">Em</option>
            </select>
            <span class="rec-end-count d-inline-flex align-items-center gap-1">
                <input type="number" name="repeat_count" class="form-control form-control-sm" min="2" max="<?= RecurrenceRules::MAX_OCCURRENCES ?>" value="4" style="width:80px;">
                <span class="small text-muted">ocorrências (contando a primeira)</span>
            </span>
            <span class="rec-end-until" style="display:none;">
                <input type="date" name="repeat_until" class="form-control form-control-sm">
            </span>
        </div>
        <div class="small text-muted mt-1">Repete a partir <?= $recAnchorHint ?>. Cada ocorrência vira um registro separado (máx. <?= RecurrenceRules::MAX_OCCURRENCES ?>).</div>
    </div>
</div>
<script>
(function () {
    if (window.__recInit) { window.recInitAll && window.recInitAll(); return; }
    window.__recInit = true;
    window.recSync = function (root) {
        const mode = root.querySelector('.rec-repeat').value;
        root.querySelector('.rec-custom').style.display = mode === 'custom' ? '' : 'none';
        root.querySelector('.rec-end').style.display = mode ? '' : 'none';
        const type = root.querySelector('.rec-end-type').value;
        root.querySelector('.rec-end-count').style.display = type === 'count' ? '' : 'none';
        root.querySelector('.rec-end-until').style.display = type === 'until' ? '' : 'none';
    };
    window.recReset = function (root) {
        root.querySelector('.rec-repeat').value = '';
        root.querySelector('.rec-end-type').value = 'count';
        root.querySelector('[name="repeat_count"]').value = 4;
        root.querySelector('[name="repeat_interval"]').value = 1;
        root.querySelector('[name="repeat_unit"]').value = 'day';
        root.querySelector('[name="repeat_until"]').value = '';
        window.recSync(root);
    };
    window.recInitAll = function () {
        document.querySelectorAll('[data-rec-root]').forEach(function (root) {
            if (root.dataset.recBound) return;
            root.dataset.recBound = '1';
            root.querySelectorAll('.rec-repeat, .rec-end-type').forEach(function (el) {
                el.addEventListener('change', function () { window.recSync(root); });
            });
            window.recSync(root);
        });
    };
    document.addEventListener('DOMContentLoaded', window.recInitAll);
    window.recInitAll();
})();
</script>
