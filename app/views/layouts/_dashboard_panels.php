<?php
/**
 * Visual dos dashboards em painéis (Dashboard Comercial e Dashboard CRM): estilos
 * e a linha padrão de painel. Incluir uma vez por página (require_once).
 *
 * Linha: rótulo (+ explicação opcional), barrinha opcional (0–100) e valor.
 * $subHtml já vem escapado por quem chama (pode ter <span data-metric>).
 */
if (!function_exists('cdRow')) {
    function cdRow(string $label, string $value, ?int $barPct = null, ?string $subHtml = null, string $metric = '', string $subClass = '', string $valueClass = ''): void
    {
        $m = $metric !== '' ? ' data-metric="' . escape($metric) . '"' : '';
        $zero = in_array($value, ['0', '0%', 'R$ 0,00'], true) ? ' is-zero' : '';
        echo '<div class="cd-row"><div class="cd-row-l"><div class="cd-row-t">' . escape($label) . '</div>'
            . ($subHtml !== null ? '<div class="cd-row-s ' . escape($subClass) . '">' . $subHtml . '</div>' : '') . '</div>'
            . ($barPct !== null ? '<div class="cd-bar" aria-hidden="true"><span style="width:' . max(0, min(100, $barPct)) . '%"></span></div>' : '')
            . '<div class="cd-row-v' . $zero . ($valueClass !== '' ? ' ' . escape($valueClass) : '') . '"' . $m . '>' . escape($value) . '</div></div>';
    }
}
?>
<style>
/* Dashboards em painéis: números em destaque, linhas limpas, fonte de cada bloco. */
.cd-title { font-weight: 700; color: #1f2937; letter-spacing: -.2px; }
.cd-subtitle { font-size: .82rem; color: #6b7280; margin-top: 2px; }
.cd-section { font-size: .78rem; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .4px; margin: 8px 0 10px; }
.cd-filters .cd-input { width: auto; min-width: 150px; height: 38px; border-radius: 8px; }
.cd-seg { display: inline-flex; flex-wrap: wrap; background: #e9edf2; border-radius: 10px; padding: 3px; gap: 2px; }
.cd-seg a { font-size: .78rem; font-weight: 600; color: #4b5563; text-decoration: none; padding: 7px 12px; border-radius: 8px; white-space: nowrap; }
.cd-seg a:hover { color: #111827; }
.cd-seg a.active { background: #fff; color: #0f766e; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
.cd-panel { background: #fff; border: 1px solid #e5e8ec; border-radius: 14px; padding: 18px 20px 14px; height: 100%; box-shadow: 0 1px 2px rgba(16,24,40,.03); }
.cd-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
.cd-h { margin: 0; font-weight: 700; color: #1f2937; font-size: .98rem; }
.cd-src { font-size: .72rem; color: #6b7280; }
.cd-toggle { border: 0; background: transparent; color: #6b7280; padding: 2px 6px; border-radius: 6px; }
.cd-toggle:hover { background: #f3f4f6; }
.cd-toggle i { display: inline-block; transition: transform .15s; }
.cd-toggle.collapsed i { transform: rotate(-90deg); }
.cd-hero { display: flex; align-items: baseline; flex-wrap: wrap; gap: 8px; padding: 12px 0 14px; border-bottom: 1px solid #eef0f3; }
.cd-hero-v { font-size: 2.3rem; font-weight: 800; color: #1f2937; line-height: 1; }
.cd-hero-v.is-money { font-size: 1.9rem; }
.cd-hero-v.is-zero { color: #9ca3af; }
.cd-hero-u { font-size: .95rem; color: #374151; font-weight: 500; }
.cd-hero-n { font-size: .72rem; color: #6b7280; }
.cd-hero-sub { flex-basis: 100%; font-size: .72rem; color: #6b7280; }
.cd-row { display: flex; align-items: center; gap: 14px; padding: 10px 0; border-bottom: 1px solid #eef0f3; }
.cd-row:last-child { border-bottom: 0; }
.cd-row-l { flex: 1; min-width: 0; }
.cd-row-t { font-size: .86rem; color: #374151; }
.cd-row-s { font-size: .7rem; color: #6b7280; }
.cd-bar { width: 64px; height: 5px; background: #e5e7eb; border-radius: 99px; overflow: hidden; flex-shrink: 0; }
.cd-bar span { display: block; height: 100%; background: #0f766e; border-radius: 99px; }
.cd-row-v { min-width: 48px; text-align: right; font-weight: 700; font-size: 1.02rem; color: #1f2937; font-variant-numeric: tabular-nums; white-space: nowrap; }
.cd-row-v.is-zero { color: #9ca3af; }
.cd-link { display: inline-block; margin-top: 10px; font-size: .78rem; font-weight: 600; color: #0f5e9c; }
.cd-card { border: 1px solid #e5e8ec; border-radius: 14px; overflow: hidden; box-shadow: 0 1px 2px rgba(16,24,40,.03); }
.cd-card .card-header { background: #fff; border-bottom: 1px solid #eef0f3; padding-top: .8rem; padding-bottom: .8rem; }
.cd-highlight .cd-hl-title { font-weight: 600; font-size: .9rem; color: #1f2937; }
@media (max-width: 575.98px) {
    .cd-filters .cd-input { min-width: 0; flex: 1 1 140px; }
    .cd-hero-v { font-size: 2rem; }
    .cd-hero-v.is-money { font-size: 1.5rem; }
}
</style>
