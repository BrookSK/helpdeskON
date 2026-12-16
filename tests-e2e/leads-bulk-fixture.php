<?php
/**
 * Fixture do E2E "Meus Leads: filtros e ações em massa + resumo das sequências" (helper, não é teste).
 *
 * Uso:
 *   php tests-e2e/leads-bulk-fixture.php setup
 *       Cria no banco local: um comercial, um super_admin, outra pessoa, uma conexão, um quadro de CRM
 *       (Novo / Contatado / Fechado), duas sequências, uma etiqueta e 8 leads (A..H). Imprime JSON.
 *   php tests-e2e/leads-bulk-fixture.php state '<json>'
 *       Imprime JSON {letra: {column, labels[], card}} com a etapa e as etiquetas atuais de cada lead.
 *   php tests-e2e/leads-bulk-fixture.php unsub '<json>' <letra> <1|0>
 *       Marca/desmarca o lead como descadastrado (unsubscribed).
 *   php tests-e2e/leads-bulk-fixture.php stop '<json>' <letra> <motivo|->
 *       Grava (ou limpa, com "-") o motivo da saída do lead na sequência.
 *   php tests-e2e/leads-bulk-fixture.php reset '<json>'
 *       Tira os cards e as etiquetas criados pelos testes (volta ao estado do setup).
 *   php tests-e2e/leads-bulk-fixture.php teardown '<json>'
 *       Remove tudo que o setup criou.
 *
 * Leads: A telefone+e-mail, seq1 ativa, WhatsApp enviado, card em Novo | B só telefone, seq1 finalizada, respondeu |
 *        C só e-mail, seq2 ativa, etiqueta | D sem contato | F de outra pessoa mas inscrito pelo comercial em seq2 |
 *        G de outra pessoa | H sem dono.
 */

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
date_default_timezone_set('America/Sao_Paulo');

spl_autoload_register(function ($class) {
    foreach (['core', 'controllers', 'models'] as $d) {
        $f = APP_PATH . "/{$d}/{$class}.php";
        if (is_file($f)) { require_once $f; return; }
    }
});

function lbUser(Database $db, string $u, string $kind, string $role): array
{
    $password = 'E2e!' . bin2hex(random_bytes(6));
    $email = "e2e_lb_{$kind}_{$u}@example.test";
    $name = "E2E Leads {$kind} {$u}";
    $id = (int) $db->insert('users', [
        'name' => $name, 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role, 'is_active' => 1,
    ]);
    return ['id' => $id, 'email' => $email, 'password' => $password, 'name' => $name];
}

$cmd = $argv[1] ?? '';

try {
    $db = Database::getInstance();
    $needsJson = in_array($cmd, ['state', 'part', 'unsub', 'stop', 'reset', 'teardown'], true);
    $fx = $needsJson ? json_decode($argv[2] ?? '', true) : null;
    if ($needsJson && !is_array($fx)) throw new RuntimeException('json inválido');

    if ($cmd === 'setup') {
        $u = 'lb' . bin2hex(random_bytes(3));
        $me = lbUser($db, $u, 'comercial', 'comercial');
        $admin = lbUser($db, $u, 'admin', 'super_admin');
        $other = lbUser($db, $u, 'outro', 'comercial');

        $inst = (int) $db->insert('whatsapp_instances', [
            'instance_name' => "e2e_lb_{$u}", 'display_name' => "E2E Conexão {$u}", 'api_url' => 'http://127.0.0.1:1', 'api_key' => 'x',
            'connection_status' => 'open',
        ]);
        $board = (int) $db->insert('crm_boards', ['name' => "E2E Quadro {$u}", 'created_by' => $admin['id']]);
        $cols = [];
        foreach (['Novo' => 0, 'Contatado' => 1, 'Fechado' => 2] as $n => $pos) {
            $cols[$n] = (int) $db->insert('crm_columns', ['board_id' => $board, 'name' => $n, 'position' => $pos]);
        }
        $graph = json_encode(['start' => 'w', 'nodes' => [['id' => 'w', 'type' => 'whatsapp', 'next' => 'e'], ['id' => 'e', 'type' => 'end']]]);
        // Colunas das migrations 138 e 139 só entram se existirem neste banco local.
        $hasInstanceCol = SchemaInfo::hasColumn('email_sequences', 'whatsapp_instance_id');
        $seqExtra = [];
        if ($hasInstanceCol) $seqExtra['whatsapp_instance_id'] = $inst;
        if (SchemaInfo::hasColumn('email_sequences', 'days_of_week')) $seqExtra['days_of_week'] = '1,2,3,4,5';
        $mkSeq = fn($n) => (int) $db->insert('email_sequences', $seqExtra + [
            'name' => "E2E Seq {$n} {$u}", 'channel_type' => 'whatsapp', 'graph' => $graph, 'is_active' => 1, 'daily_limit' => 80,
            'window_start' => '09:00:00', 'window_end' => '18:00:00', 'send_weekends' => 0,
            'created_by' => $admin['id'],
        ]);
        $seq1 = $mkSeq('Clínicas');
        $seq2 = $mkSeq('Engenharia');
        $label = (int) $db->insert('whatsapp_labels', ['name' => "E2E Etiqueta {$u}", 'color' => '#25d366', 'created_by' => $admin['id']]);

        $contacts = [];
        $mk = function (string $k, array $data) use ($db, $inst, $u, &$contacts) {
            $contacts[$k] = (int) $db->insert('whatsapp_contacts', $data + [
                'instance_id' => $inst, 'remote_jid' => "55{$k}{$u}@s.whatsapp.net", 'contact_name' => "E2E {$k} {$u}", 'is_group' => 0,
            ]);
        };
        $mk('A', ['phone' => '5511910000001', 'lead_email' => "a_{$u}@example.test", 'assigned_to' => $me['id']]);
        $mk('B', ['phone' => '5511910000002', 'assigned_to' => $me['id']]);
        $mk('C', ['lead_email' => "c_{$u}@example.test", 'assigned_to' => $me['id']]);
        $mk('D', ['assigned_to' => $me['id']]);
        $mk('F', ['phone' => '5511910000006', 'assigned_to' => $other['id']]);
        $mk('G', ['phone' => '5511910000007', 'assigned_to' => $other['id']]);
        $mk('H', ['phone' => '5511910000008']);

        $enroll = function (string $k, int $seq, string $status, int $by) use ($db, $contacts) {
            return (int) $db->insert('sequence_participants', [
                'sequence_id' => $seq, 'contact_id' => $contacts[$k], 'status' => $status, 'next_run_at' => date('Y-m-d H:i:s', time() + 3600), 'added_by' => $by,
            ]);
        };
        $msg = function (string $k, int $fromMe) use ($db, $contacts, $inst, $u) {
            $db->insert('whatsapp_messages', [
                'instance_id' => $inst, 'contact_id' => $contacts[$k], 'remote_jid' => "55{$k}{$u}@s.whatsapp.net", 'message_id' => uniqid('lb_'),
                'from_me' => $fromMe, 'message_type' => 'text', 'message_text' => 'Olá', 'timestamp' => date('Y-m-d H:i:s'),
            ]);
        };
        $pA = $enroll('A', $seq1, 'active', $me['id']);
        $pB = $enroll('B', $seq1, 'finished', $me['id']);
        $enroll('C', $seq2, 'active', $me['id']);
        $pF = $enroll('F', $seq2, 'active', $me['id']);
        // F: o WhatsApp foi pulado por falta de telefone, mas ele tem telefone agora ("ganhou telefone depois")
        $db->insert('sequence_executions', ['participant_id' => $pF, 'node_id' => 'w', 'node_type' => 'whatsapp', 'attempt' => 1, 'result' => 'skipped',
            'detail' => 'Lead sem telefone: bloco de WhatsApp pulado.', 'executed_at' => date('Y-m-d H:i:s', time() - 3600)]);
        $msg('A', 1); $msg('B', 1); $msg('B', 0);
        // WhatsApp de A "enviado" no registro da sequência (alimenta o resumo)
        $db->insert('sequence_executions', ['participant_id' => $pA, 'node_id' => 'w', 'node_type' => 'whatsapp', 'attempt' => 1, 'result' => 'done', 'detail' => null, 'executed_at' => date('Y-m-d H:i:s')]);
        $db->insert('sequence_executions', ['participant_id' => $pB, 'node_id' => 'w', 'node_type' => 'whatsapp', 'attempt' => 1, 'result' => 'done', 'detail' => null, 'executed_at' => date('Y-m-d H:i:s')]);

        $db->insert('whatsapp_contact_labels', ['contact_id' => $contacts['C'], 'label_id' => $label]);
        $db->insert('crm_cards', ['column_id' => $cols['Novo'], 'title' => 'E2E A', 'contact_id' => $contacts['A'], 'position' => 0]);

        echo json_encode([
            'u' => $u, 'me' => $me, 'admin' => $admin, 'other' => $other, 'inst' => $inst, 'board' => $board, 'cols' => $cols,
            'seq1' => $seq1, 'seq2' => $seq2, 'label' => $label, 'contacts' => $contacts, 'hasInstanceCol' => $hasInstanceCol,
        ]);
        exit(0);
    }

    if ($cmd === 'state') {
        $out = [];
        foreach ($fx['contacts'] as $k => $id) {
            $card = $db->fetch(
                "SELECT cc.id, col.name AS col, cc.lead_outcome FROM crm_cards cc JOIN crm_columns col ON col.id = cc.column_id WHERE cc.contact_id = ? ORDER BY cc.id DESC LIMIT 1", [$id]
            );
            $labels = array_column($db->fetchAll(
                "SELECT l.name FROM whatsapp_contact_labels cl JOIN whatsapp_labels l ON l.id = cl.label_id WHERE cl.contact_id = ? ORDER BY l.name", [$id]
            ), 'name');
            $out[$k] = ['column' => $card['col'] ?? null, 'outcome' => $card['lead_outcome'] ?? null, 'labels' => $labels];
        }
        echo json_encode($out);
        exit(0);
    }

    if ($cmd === 'unsub') {
        // Marca (1) ou desmarca (0) o lead $argv[3] como descadastrado.
        $db->update('whatsapp_contacts', ['unsubscribed' => ($argv[4] ?? '1') === '1' ? 1 : 0], 'id = ?', [(int) $fx['contacts'][$argv[3]]]);
        echo 'ok';
        exit(0);
    }

    if ($cmd === 'stop') {
        $reason = ($argv[4] ?? '-') === '-' ? null : $argv[4];
        $db->update('sequence_participants', ['stop_reason' => $reason], 'contact_id = ?', [(int) $fx['contacts'][$argv[3]]]);
        echo 'ok';
        exit(0);
    }

    if ($cmd === 'part') {
        // Situação do lead $argv[3] na sequência $argv[4] (1 ou 2): status, bloco atual e quantas vezes foi refeito.
        $seqId = (int) ($argv[4] === '2' ? $fx['seq2'] : $fx['seq1']);
        $p = $db->fetch("SELECT id, status, current_node, stop_reason FROM sequence_participants WHERE contact_id = ? AND sequence_id = ?", [(int) $fx['contacts'][$argv[3]], $seqId]);
        $p['requeued'] = (int) $db->fetch("SELECT COUNT(*) AS n FROM sequence_executions WHERE participant_id = ? AND result = 'requeued'", [(int) $p['id']])['n'];
        echo json_encode($p);
        exit(0);
    }

    if ($cmd === 'reset' || $cmd === 'teardown') {
        $ids = array_values($fx['contacts']);
        foreach ($ids as $id) {
            foreach (['lead_timeline', 'whatsapp_messages', 'whatsapp_contact_labels', 'crm_cards'] as $t) {
                if ($cmd === 'reset' && !in_array($t, ['crm_cards', 'whatsapp_contact_labels', 'lead_timeline'], true)) continue;
                try { $db->query("DELETE FROM {$t} WHERE contact_id = ?", [$id]); } catch (Throwable $e) {}
            }
        }
        if ($cmd === 'reset') {
            // Ninguém descadastrado (desfaz o teste de descadastro).
            foreach ($ids as $id) $db->update('whatsapp_contacts', ['unsubscribed' => 0], 'id = ?', [$id]);
            // F volta a "WhatsApp pulado por falta de telefone" (desfaz o "refazer" dos testes).
            $pF = $db->fetch("SELECT id FROM sequence_participants WHERE contact_id = ? AND sequence_id = ?", [(int) $fx['contacts']['F'], (int) $fx['seq2']]);
            if ($pF) {
                $db->delete('sequence_executions', 'participant_id = ?', [(int) $pF['id']]);
                $db->insert('sequence_executions', ['participant_id' => (int) $pF['id'], 'node_id' => 'w', 'node_type' => 'whatsapp', 'attempt' => 1, 'result' => 'skipped',
                    'detail' => 'Lead sem telefone: bloco de WhatsApp pulado.', 'executed_at' => date('Y-m-d H:i:s', time() - 3600)]);
                $db->update('sequence_participants', ['status' => 'active', 'current_node' => null, 'stop_reason' => null, 'finished_at' => null, 'next_run_at' => date('Y-m-d H:i:s', time() + 3600)], 'id = ?', [(int) $pF['id']]);
            }
            // Volta ao estado do setup: A com card em Novo e C com a etiqueta original.
            $db->insert('crm_cards', ['column_id' => (int) $fx['cols']['Novo'], 'title' => 'E2E A', 'contact_id' => (int) $fx['contacts']['A'], 'position' => 0]);
            $db->insert('whatsapp_contact_labels', ['contact_id' => (int) $fx['contacts']['C'], 'label_id' => (int) $fx['label']]);
            // Etiquetas criadas pelos testes
            foreach ($db->fetchAll("SELECT id FROM whatsapp_labels WHERE name LIKE ?", ['%' . $fx['u'] . '%']) as $l) {
                if ((int) $l['id'] === (int) $fx['label']) continue;
                $db->delete('whatsapp_contact_labels', 'label_id = ?', [(int) $l['id']]);
                $db->delete('whatsapp_labels', 'id = ?', [(int) $l['id']]);
            }
            echo 'ok';
            exit(0);
        }
        foreach ($ids as $id) {
            try { $db->query("DELETE FROM sequence_executions WHERE participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)", [$id]); } catch (Throwable $e) {}
            try { $db->delete('sequence_participants', 'contact_id = ?', [$id]); } catch (Throwable $e) {}
            try { $db->delete('whatsapp_contacts', 'id = ?', [$id]); } catch (Throwable $e) {}
        }
        foreach ($db->fetchAll("SELECT id FROM whatsapp_labels WHERE name LIKE ?", ['%' . $fx['u'] . '%']) as $l) {
            $db->delete('whatsapp_contact_labels', 'label_id = ?', [(int) $l['id']]);
            $db->delete('whatsapp_labels', 'id = ?', [(int) $l['id']]);
        }
        foreach ([$fx['seq1'], $fx['seq2']] as $s) $db->delete('email_sequences', 'id = ?', [(int) $s]);
        $db->query("DELETE FROM crm_cards WHERE column_id IN (SELECT id FROM crm_columns WHERE board_id = ?)", [(int) $fx['board']]);
        $db->delete('crm_columns', 'board_id = ?', [(int) $fx['board']]);
        $db->delete('crm_boards', 'id = ?', [(int) $fx['board']]);
        $db->delete('whatsapp_instances', 'id = ?', [(int) $fx['inst']]);
        foreach ([$fx['me'], $fx['admin'], $fx['other']] as $usr) {
            foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $table) {
                try { $db->delete($table, 'user_id = ?', [(int) $usr['id']]); } catch (Throwable $e) {}
            }
            $db->delete('users', 'id = ?', [(int) $usr['id']]);
        }
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
