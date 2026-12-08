<?php
/**
 * Um card do quadro do CRM. Usado na carga do quadro e no "Carregar mais"
 * (crm/columnCards), para o card ser igual nos dois casos.
 *
 * Espera: $card (linha de CrmBoard::getCards) e $contactLabels ([contact_id => int[]]).
 */
$displayName = $card['contact_name'] ?: $card['title'];
$tempColors = ['frio' => '#3b82f6', 'morno' => '#f59e0b', 'quente' => '#ef4444'];
// Card ligado a um lead: sem temperatura gravada vale a dos pontos (sem interação = frio).
$tempColor = !empty($card['contact_id'])
    ? ($tempColors[LeadTemperatureRules::effective($card['lead_temperature'] ?? null, isset($card['engagement_score']) ? (int) $card['engagement_score'] : null)] ?? null)
    : ($tempColors[$card['lead_temperature'] ?? ''] ?? null);
$outcome = $card['lead_outcome'] ?? 'open';
$prof = LeadOriginRules::profile([
    'lead_email' => $card['lead_email'] ?? null,
    'job_title' => $card['job_title'] ?? null,
    'company_name' => $card['company_name'] ?? null,
], [], $card['briefing_notes'] ?? null);
$roleLine = implode(' · ', array_filter([$prof['job_title'], $prof['company']]));
$originBadge = LeadOriginRules::originBadge($card['origin'] ?? null, $card['origin_detail'] ?? null);
$cardLabelIds = ($contactLabels ?? [])[(int) ($card['contact_id'] ?? 0)] ?? [];
if (!empty($card['label_id'])) $cardLabelIds[] = (int) $card['label_id'];
$searchText = mb_strtolower(implode(' ', array_filter([$displayName, $card['title'] ?? '', $card['phone'] ?? '', $card['contact_phone'] ?? '', $prof['email'] ?? '', $roleLine])));
?>
<div class="crm-card outcome-<?= $outcome ?>" data-card-id="<?= $card['id'] ?>" data-search="<?= escape($searchText) ?>" data-labels="<?= escape(implode(',', array_unique($cardLabelIds))) ?>" onclick="openCardDetail(<?= $card['id'] ?>)">
    <div class="crm-card-title">
        <?php if ($tempColor): ?>
        <span class="d-inline-block rounded-circle me-1 crm-temp-dot" style="width:8px;height:8px;background:<?= $tempColor ?>;" title="<?= escape(LeadTemperatureRules::explain($card['lead_temperature'], $card['engagement_score'] !== null ? (int) $card['engagement_score'] : null)) ?>"></span>
        <?php endif; ?>
        <?= escape($displayName) ?>
    </div>
    <?php if ($roleLine !== ''): ?>
    <div class="crm-card-role text-truncate" title="<?= escape($roleLine) ?>"><i class="bi bi-briefcase"></i> <?= escape($roleLine) ?></div>
    <?php endif; ?>
    <div class="d-flex gap-1 flex-wrap mb-1">
        <?php if ($originBadge): ?>
        <span class="badge crm-origin-badge" style="background:<?= $originBadge['color'] ?>;" title="<?= escape($originBadge['label']) ?>"><i class="bi bi-<?= $originBadge['icon'] ?>"></i> <?= escape($originBadge['short']) ?></span>
        <?php endif; ?>
        <?php if (!empty($card['label_name'])): ?>
        <span class="badge" style="background:<?= escape($card['label_color'] ?? '#6c757d') ?>;font-size:0.62rem;"><?= escape($card['label_name']) ?></span>
        <?php endif; ?>
        <?php if ($outcome === 'converted'): ?>
        <span class="badge bg-success" style="font-size:0.62rem;"><i class="bi bi-check-circle"></i> Convertido</span>
        <?php elseif ($outcome === 'lost'): ?>
        <span class="badge bg-danger" style="font-size:0.62rem;"><i class="bi bi-x-circle"></i> Perdido</span>
        <?php endif; ?>
        <?php if (!empty($card['follow_up_at'])): ?>
        <span class="badge bg-warning text-dark" style="font-size:0.62rem;"><i class="bi bi-clock"></i> Retomar <?= date('d/m', strtotime($card['follow_up_at'])) ?></span>
        <?php endif; ?>
        <?php if (!empty($card['in_recovery'])): ?>
        <span class="badge" style="font-size:0.62rem;background:#7e57c2;color:#fff;"><i class="bi bi-arrow-repeat"></i> Em recuperação</span>
        <?php endif; ?>
    </div>
    <?php if ($card['phone']): ?>
    <div class="crm-card-phone">
        <i class="bi bi-telephone"></i> <?= escape($card['phone']) ?>
    </div>
    <?php endif; ?>
    <?php if (!empty($prof['email'])): ?>
    <div class="crm-card-phone text-truncate" title="<?= escape($prof['email']) ?>">
        <i class="bi bi-envelope"></i> <?= escape($prof['email']) ?>
    </div>
    <?php endif; ?>
    <div class="crm-card-footer">
        <?php if (!empty($card['investment_range'])): ?>
        <span class="text-success fw-medium"><i class="bi bi-cash-coin"></i> <?= escape($card['investment_range']) ?></span>
        <?php elseif ($card['value']): ?>
        <span class="text-success fw-medium">R$ <?= number_format($card['value'], 2, ',', '.') ?></span>
        <?php else: ?>
        <span class="text-muted">Sem investimento</span>
        <?php endif; ?>
        <?php if ($card['assigned_name']): ?>
        <span class="text-muted"><i class="bi bi-person"></i> <?= escape($card['assigned_name']) ?></span>
        <?php endif; ?>
    </div>
</div>
