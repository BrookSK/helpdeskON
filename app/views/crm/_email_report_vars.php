<?php
/**
 * Dashboard CRM → variáveis e formatadores do relatório de e-mails do período.
 * Usado por _email_report.php, _email_report_filter.php e _email_report_leaders.php.
 * Espera: $period (EmailReportRules::period) e $emailReport (EmailReport::build) ou null.
 */
$rep = $emailReport ?? null;
$t = $rep['totals'] ?? null;
$pct = fn($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ''), '0'), ',') . '%';
$num = fn($v) => number_format((int) $v, 0, ',', '.');
// "1 resposta" / "2 respostas"
$qty = fn($v, $one, $many) => $num($v) . ' ' . ((int) $v === 1 ? $one : $many);
$wd = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
$dayLabel = function ($d) use ($wd) {
    $ts = strtotime($d);
    $lbl = $wd[(int) date('w', $ts)] . ', ' . date('d/m', $ts);
    if ($d === date('Y-m-d')) $lbl = 'Hoje · ' . $lbl;
    elseif ($d === date('Y-m-d', strtotime('-1 day'))) $lbl = 'Ontem · ' . $lbl;
    return $lbl;
};
$leader = $rep['leaders'] ?? [];
// O filtro fica no topo da tela: trocar o período recarrega a tela do começo,
// mantendo a pessoa escolhida.
$ownerId = $ownerId ?? null;
$periodUrl = fn($key) => baseUrl('crm/dashboard?' . http_build_query(array_filter(['period' => $key, 'user_id' => $ownerId ?: null])));
?>
