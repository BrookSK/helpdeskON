<?php
/**
 * Painel "Prospecção" do lead: o que já foi feito (WhatsApp/e-mail), em que
 * sequência ele está, trocar/remover sequência e etiquetas (tags).
 * Uso: loadLeadEngagement('id-do-container', contactId).
 * Incluído no card do board e no modal de "Meus leads".
 */
if (!defined('LEAD_ENGAGEMENT_INCLUDED')):
define('LEAD_ENGAGEMENT_INCLUDED', true);
?>
<script>
const LE_STATUS = { active: ['Ativa', 'success'], paused: ['Pausada', 'warning'], finished: ['Encerrada', 'secondary'] };
const LE_REASON = { completed: 'concluiu todos os passos', moved: 'trocado de sequência', removed: 'removido manualmente', unsubscribed: 'sem interesse/descadastrado', bounce: 'e-mail inválido', no_email: 'sem e-mail', no_account: 'conta de envio inativa', replied: 'respondeu', connected: 'conectado' };
const LE_CHANNEL = { email: 'E-mail', whatsapp: 'WhatsApp', mixed: 'Misto' };

function leEsc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }

function leadPost(url, data) {
    const fd = new FormData();
    Object.keys(data).forEach(k => fd.append(k, data[k]));
    return fetch(BASE + url, { method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest'} }).then(r => r.json());
}

function loadLeadEngagement(containerId, contactId) {
    const box = document.getElementById(containerId);
    if (!box) return;
    if (!contactId) { box.innerHTML = '<div class="text-muted small">Este card não tem lead vinculado.</div>'; return; }
    box.innerHTML = '<div class="text-muted small py-3 text-center">Carregando...</div>';
    fetch(BASE + 'crm/leadEngagement/' + contactId, { headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json()).then(d => {
            if (d.error) { box.innerHTML = '<div class="text-danger small">' + leEsc(d.error) + '</div>'; return; }
            const st = d.stats || {};
            const parts = (d.participations || []).map(p => {
                const s = LE_STATUS[p.status] || [p.status, 'secondary'];
                const reason = p.status === 'finished' && p.stop_reason ? ' · ' + leEsc(LE_REASON[p.stop_reason] || p.stop_reason) : '';
                const rm = (p.status === 'active' || p.status === 'paused')
                    ? `<button class="btn btn-sm btn-link text-danger p-0 ms-2" onclick="leRemoveSeq('${containerId}',${contactId},${p.sequence_id})">Tirar da sequência</button>` : '';
                return `<div class="d-flex align-items-center justify-content-between border rounded px-2 py-1 mb-1 small">
                    <span><span class="badge bg-${s[1]} me-1">${s[0]}</span>${leEsc(p.name)} <span class="text-muted">(${leEsc(LE_CHANNEL[p.channel_type] || p.channel_type || 'E-mail')})</span>${reason}</span>${rm}</div>`;
            }).join('') || '<div class="text-muted small mb-1">Nunca entrou em sequência.</div>';
            const seqOpts = (d.sequences || []).map(s => `<option value="${s.id}">${leEsc(s.name)} (${leEsc(LE_CHANNEL[s.channel_type] || 'E-mail')})</option>`).join('');
            const mine = new Set((d.labels || []).map(l => String(l.id)));
            const chips = (d.labels || []).map(l => `<span class="badge me-1 mb-1" style="background:${leEsc(l.color || '#6c757d')}">${leEsc(l.name)}
                <a href="#" class="text-white ms-1" title="Remover" onclick="leToggleLabel(event,'${containerId}',${contactId},${l.id},'remove')">&times;</a></span>`).join('') || '<span class="text-muted small">Sem tags.</span>';
            const labelOpts = (d.all_labels || []).filter(l => !mine.has(String(l.id))).map(l => `<option value="${l.id}">${leEsc(l.name)}</option>`).join('');
            box.innerHTML = `
                <div class="d-flex flex-wrap gap-2 mb-3 small">
                    <span class="badge bg-light text-dark border"><i class="bi bi-whatsapp text-success"></i> ${st.whatsapp_sent || 0} enviados · ${st.whatsapp_received || 0} recebidos</span>
                    <span class="badge bg-light text-dark border"><i class="bi bi-envelope text-primary"></i> ${st.email_sent || 0} enviados · ${st.email_received || 0} respostas</span>
                </div>
                <label class="form-label small fw-medium mb-1"><i class="bi bi-diagram-3"></i> Sequências</label>
                ${parts}
                <div class="d-flex gap-1 mt-2 mb-3">
                    <select id="${containerId}-seq" class="form-select form-select-sm"><option value="">Escolha a sequência...</option>${seqOpts}</select>
                    <button class="btn btn-sm btn-primary text-nowrap" onclick="leMoveSeq('${containerId}',${contactId})"><i class="bi bi-arrow-left-right"></i> Colocar / trocar</button>
                </div>
                <small class="text-muted d-block mb-3" style="font-size:0.7rem;">Ao colocar numa sequência, o lead sai da sequência atual do mesmo canal (não recebe as duas).</small>
                <label class="form-label small fw-medium mb-1"><i class="bi bi-tags"></i> Tags</label>
                <div class="mb-2">${chips}</div>
                <div class="d-flex gap-1">
                    <select id="${containerId}-label" class="form-select form-select-sm"><option value="">Adicionar tag existente...</option>${labelOpts}</select>
                    <button class="btn btn-sm btn-outline-primary" onclick="leAddLabel('${containerId}',${contactId})"><i class="bi bi-plus"></i></button>
                </div>
                <div class="d-flex gap-1 mt-1">
                    <input id="${containerId}-newlabel" class="form-control form-control-sm" placeholder="Ou crie uma tag nova (ex.: Sem interesse no momento)">
                    <button class="btn btn-sm btn-outline-success text-nowrap" onclick="leCreateLabel('${containerId}',${contactId})">Criar e adicionar</button>
                </div>`;
        });
}

function leMoveSeq(cid, contactId) {
    const seq = document.getElementById(cid + '-seq').value;
    if (!seq) { alert('Escolha a sequência.'); return; }
    leadPost('crm/moveLeadSequence/' + contactId, { sequence_id: seq }).then(d => {
        if (d.error) { alert(d.error); return; }
        loadLeadEngagement(cid, contactId);
    });
}
function leRemoveSeq(cid, contactId, seqId) {
    if (!confirm('Tirar o lead desta sequência? Ele para de receber os próximos passos.')) return;
    leadPost('crm/removeLeadSequence/' + contactId, { sequence_id: seqId }).then(d => {
        if (d.error) { alert(d.error); return; }
        loadLeadEngagement(cid, contactId);
    });
}
function leToggleLabel(ev, cid, contactId, labelId, action) {
    if (ev) ev.preventDefault();
    leadPost('whatsapp/toggleLabel', { contact_id: contactId, label_id: labelId, action: action }).then(d => {
        if (d.error) { alert(d.error); return; }
        loadLeadEngagement(cid, contactId);
    });
}
function leAddLabel(cid, contactId) {
    const id = document.getElementById(cid + '-label').value;
    if (!id) return;
    leToggleLabel(null, cid, contactId, id, 'add');
}
function leCreateLabel(cid, contactId) {
    const name = document.getElementById(cid + '-newlabel').value.trim();
    if (!name) return;
    leadPost('whatsapp/createLabel', { name: name, color: '#6c757d' }).then(d => {
        const id = d.id || d.label_id || (d.label && d.label.id);
        if (d.error || !id) { alert(d.error || 'Não foi possível criar a tag.'); return; }
        leToggleLabel(null, cid, contactId, id, 'add');
    });
}
</script>
<?php endif; ?>
