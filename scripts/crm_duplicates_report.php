<?php
/**
 * Relatório de leads/cards DUPLICADOS no CRM. SOMENTE LEITURA: não altera,
 * não junta e não apaga nada.
 *
 * Verifica:
 *   1) o mesmo lead (contato) com mais de um card;
 *   2) a mesma pessoa cadastrada como contatos diferentes (mesmo telefone, pelos
 *      últimos 8 dígitos, ou mesmo e-mail). Acontece, por exemplo, quando a
 *      sequência envia WhatsApp por outra conta e a resposta abre outra conversa.
 *
 * Uso (na raiz do projeto, no servidor do ambiente que quer verificar):
 *   php scripts/crm_duplicates_report.php
 *   php scripts/crm_duplicates_report.php --csv=storage/duplicados.csv
 *
 * O banco é o do ambiente detectado por config/database.php (no servidor de
 * produção, a branch main = produção).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Somente via linha de comando.\n"); }

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
date_default_timezone_set('America/Sao_Paulo');
spl_autoload_register(function ($class) {
    foreach (['/core/', '/models/'] as $dir) {
        $f = APP_PATH . $dir . $class . '.php';
        if (file_exists($f)) { require_once $f; return; }
    }
});

$csvPath = null;
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--csv=') === 0) $csvPath = substr($arg, 6);
}

$db = Database::getInstance();
$csv = [];
$csv[] = ['tipo', 'grupo', 'contato_id', 'nome', 'telefone', 'email', 'conta_whatsapp', 'jid', 'cards', 'mensagens', 'card_id', 'quadro', 'coluna', 'desfecho', 'card_criado_em'];

// ---------- 1) Mesmo contato com mais de um card ----------
$multi = $db->fetchAll(
    "SELECT c.id card_id, c.contact_id, c.created_at, c.lead_outcome, col.name col_name, b.name board_name,
            wc.contact_name, wc.phone, wc.lead_email
     FROM crm_cards c
     JOIN (SELECT contact_id FROM crm_cards WHERE contact_id IS NOT NULL GROUP BY contact_id HAVING COUNT(*) > 1) d
       ON d.contact_id = c.contact_id
     LEFT JOIN crm_columns col ON col.id = c.column_id
     LEFT JOIN crm_boards b ON b.id = col.board_id
     LEFT JOIN whatsapp_contacts wc ON wc.id = c.contact_id
     ORDER BY c.contact_id, c.id"
);
$byContact = [];
foreach ($multi as $r) $byContact[(int) $r['contact_id']][] = $r;

echo "=== 1) Lead com mais de um card: " . count($byContact) . " lead(s), " . count($multi) . " card(s) ===\n";
foreach ($byContact as $cid => $cards) {
    $f = $cards[0];
    echo sprintf("\nLead #%d  %s  | tel %s | %s\n", $cid, $f['contact_name'] ?: '(sem nome)', $f['phone'] ?: '-', $f['lead_email'] ?: '-');
    foreach ($cards as $c) {
        echo sprintf("   card #%d  %s > %s  | desfecho %s | criado %s\n",
            $c['card_id'], $c['board_name'] ?: '?', $c['col_name'] ?: '?', $c['lead_outcome'] ?: '-', $c['created_at']);
        $csv[] = ['mesmo_lead_varios_cards', $cid, $cid, $f['contact_name'], $f['phone'], $f['lead_email'], '', '', count($cards), '',
                  $c['card_id'], $c['board_name'], $c['col_name'], $c['lead_outcome'], $c['created_at']];
    }
}

// ---------- 2) Mesma pessoa em contatos diferentes ----------
$contacts = $db->fetchAll(
    "SELECT wc.id, wc.instance_id, wc.remote_jid, wc.phone, wc.lead_email, wc.contact_name, wc.created_at,
            wi.instance_name
     FROM whatsapp_contacts wc
     LEFT JOIN whatsapp_instances wi ON wi.id = wc.instance_id
     WHERE COALESCE(wc.is_group, 0) = 0
       AND wc.remote_jid NOT LIKE 'merged\\_%'
       AND wc.remote_jid NOT LIKE '%@g.us'"
);
$byId = [];
foreach ($contacts as $c) $byId[(int) $c['id']] = $c;
$groups = CrmDuplicateRules::groupDuplicates($contacts);

$cardCount = [];
$msgCount = [];
$ids = array_merge([], ...($groups ?: [[]]));
foreach (array_chunk($ids, 500) as $chunk) {
    $ph = implode(',', array_fill(0, count($chunk), '?'));
    foreach ($db->fetchAll("SELECT contact_id, COUNT(*) n FROM crm_cards WHERE contact_id IN ($ph) GROUP BY contact_id", $chunk) as $r) {
        $cardCount[(int) $r['contact_id']] = (int) $r['n'];
    }
    foreach ($db->fetchAll("SELECT contact_id, COUNT(*) n FROM whatsapp_messages WHERE contact_id IN ($ph) GROUP BY contact_id", $chunk) as $r) {
        $msgCount[(int) $r['contact_id']] = (int) $r['n'];
    }
}

$withCards = 0;
foreach ($groups as $g) {
    $total = 0;
    foreach ($g as $id) $total += $cardCount[$id] ?? 0;
    if ($total > 1) $withCards++;
}
echo "\n\n=== 2) Mesma pessoa em contatos diferentes: " . count($groups) . " grupo(s); "
   . $withCards . " com mais de um card no total ===\n";
foreach ($groups as $n => $g) {
    $total = 0;
    foreach ($g as $id) $total += $cardCount[$id] ?? 0;
    echo sprintf("\nGrupo %d%s\n", $n + 1, $total > 1 ? "  [CARDS DUPLICADOS: $total]" : '');
    foreach ($g as $id) {
        $c = $byId[$id];
        echo sprintf("   contato #%d  %s | tel %s | %s | conta %s | jid %s | cards %d | msgs %d | criado %s\n",
            $id, $c['contact_name'] ?: '(sem nome)', $c['phone'] ?: '-', $c['lead_email'] ?: '-',
            $c['instance_name'] ?: ('#' . $c['instance_id']), $c['remote_jid'],
            $cardCount[$id] ?? 0, $msgCount[$id] ?? 0, $c['created_at']);
        $csv[] = ['mesma_pessoa_varios_contatos', $n + 1, $id, $c['contact_name'], $c['phone'], $c['lead_email'],
                  $c['instance_name'] ?: $c['instance_id'], $c['remote_jid'], $cardCount[$id] ?? 0, $msgCount[$id] ?? 0, '', '', '', '', ''];
    }
}

if ($csvPath) {
    $fh = fopen($csvPath, 'w');
    if (!$fh) { fwrite(STDERR, "Não foi possível gravar $csvPath\n"); exit(1); }
    fwrite($fh, "\xEF\xBB\xBF"); // BOM para o Excel abrir acentos
    foreach ($csv as $line) fputcsv($fh, $line, ';');
    fclose($fh);
    echo "\nCSV gravado em $csvPath\n";
}
echo "\nNada foi alterado no banco.\n";
