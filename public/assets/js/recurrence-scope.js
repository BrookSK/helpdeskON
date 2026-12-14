/**
 * Pergunta o que excluir de uma série recorrente: só esta, esta e as próximas,
 * ou a série inteira. Usado no Planejamento (cards) e na Agenda (reuniões).
 *
 *   askRecurrenceScope({ noun: 'card' }).then(scope => { if (scope) ... })
 *
 * Resolve com 'this' | 'following' | 'all', ou null se cancelar.
 */
(function () {
    if (window.askRecurrenceScope) return;

    let modalEl = null;
    let resolver = null;

    function build() {
        modalEl = document.createElement('div');
        modalEl.className = 'modal fade';
        modalEl.id = 'recurrenceScopeModal';
        modalEl.tabIndex = -1;
        modalEl.innerHTML =
            '<div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content">' +
            '<div class="modal-header py-2"><h6 class="modal-title fw-bold mb-0"><i class="bi bi-arrow-repeat text-primary"></i> <span data-rs-title></span></h6>' +
            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>' +
            '<div class="modal-body">' +
            '<p class="small text-muted mb-2" data-rs-text></p>' +
            '<div class="d-grid gap-2">' +
            '<button type="button" class="btn btn-outline-danger btn-sm text-start" data-rs="this"><i class="bi bi-1-circle"></i> Só esta</button>' +
            '<button type="button" class="btn btn-outline-danger btn-sm text-start" data-rs="following"><i class="bi bi-skip-forward"></i> Esta e as próximas</button>' +
            '<button type="button" class="btn btn-danger btn-sm text-start" data-rs="all"><i class="bi bi-trash"></i> Toda a série</button>' +
            '</div></div>' +
            '<div class="modal-footer py-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button></div>' +
            '</div></div>';
        document.body.appendChild(modalEl);
        modalEl.querySelectorAll('[data-rs]').forEach(function (btn) {
            btn.addEventListener('click', function () { finish(btn.getAttribute('data-rs')); });
        });
        modalEl.addEventListener('hidden.bs.modal', function () { finish(null); });
    }

    function finish(scope) {
        const r = resolver;
        resolver = null;
        if (scope && modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        if (r) r(scope);
    }

    window.askRecurrenceScope = function (opts) {
        opts = opts || {};
        const noun = opts.noun || 'item';
        const fem = opts.feminine === true;
        if (!modalEl) build();
        modalEl.querySelector('[data-rs-title]').textContent = 'Excluir ' + noun + ' recorrente';
        modalEl.querySelector('[data-rs-text]').textContent =
            (fem ? 'Esta ' : 'Este ') + noun + ' faz parte de uma série que se repete. O que você quer excluir?';
        modalEl.querySelector('[data-rs="this"]').innerHTML = '<i class="bi bi-1-circle"></i> ' + (fem ? 'Só esta' : 'Só este');
        modalEl.querySelector('[data-rs="following"]').innerHTML = '<i class="bi bi-skip-forward"></i> ' + (fem ? 'Esta e as próximas' : 'Este e os próximos');
        return new Promise(function (resolve) {
            if (resolver) resolver(null);
            resolver = resolve;
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    };
})();
