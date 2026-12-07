<?php
/**
 * Fixture do E2E "Relatório de e-mails do Dashboard CRM" (helper, não é teste).
 *
 *   php tests-e2e/email-report-fixture.php setup
 *       Cria: super_admin (senha aleatória), uma sequência com E-mail 1 e E-mail 2,
 *       uma campanha, 6 leads da campanha e e-mails enviados em 2 dias de 2031
 *       (dias sem outros dados): aberturas, uma resposta, um devolvido.
 *       Imprime JSON.
 *   php tests-e2e/email-report-fixture.php teardown '<json>'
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

$cmd = $argv[1] ?? '';
const D1 = '2031-04-10';
const D2 = '2031-04-11';

try {
    $db = Database::getInstance();

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_emailrep_{$u}@example.test";
        $adminId = (int) $db->insert('users', [
            'name' => "E2E Relatório {$u}", 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'super_admin', 'is_active' => 1,
        ]);
        $accountId = (int) $db->insert('email_accounts', [
            'email' => "e2e_rep_{$u}@example.test", 'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 0, 'created_by' => $adminId,
        ]);
        $graph = ['start' => 'e1', 'nodes' => [
            ['id' => 'e1', 'type' => 'send', 'data' => ['subject' => "Apresentação {$u} · {{primeiro_nome}}"], 'next' => 'w1'],
            ['id' => 'w1', 'type' => 'wait', 'data' => ['amount' => 1, 'unit' => 'days'], 'next' => 'e2'],
            ['id' => 'e2', 'type' => 'send', 'data' => ['subject' => "Retomando {$u}"], 'next' => 'fim'],
            ['id' => 'fim', 'type' => 'end'],
        ]];
        $seqId = (int) $db->insert('email_sequences', ['name' => "E2E Seq Relatório {$u}", 'graph' => json_encode($graph, JSON_UNESCAPED_UNICODE), 'is_active' => 0, 'created_by' => $adminId]);
        $campId = (int) $db->insert('apollo_campaigns', ['name' => "E2E Campanha Relatório {$u}", 'is_active' => 0, 'sequence_id' => $seqId, 'created_by' => $adminId]);

        // WhatsApp dos mesmos leads (cards de WhatsApp do dashboard)
        $instId = (int) $db->insert('whatsapp_instances', [
            'instance_name' => "e2e_rep_{$u}", 'api_url' => 'http://127.0.0.1:1', 'api_key' => 'x', 'connection_status' => 'open',
        ]);
        $wa = function (int $cid, int $fromMe, string $at, ?string $sender) use ($db, $instId) {
            $db->insert('whatsapp_messages', [
                'instance_id' => $instId, 'contact_id' => $cid, 'remote_jid' => "e2erep{$cid}@s.whatsapp.net", 'message_id' => uniqid('e2erep_'),
                'from_me' => $fromMe, 'message_type' => 'text', 'message_text' => 'Olá', 'sender_name' => $sender, 'timestamp' => $at,
            ]);
        };

        $contacts = [];
        foreach (['Ana', 'Bia', 'Caio', 'Duda', 'Eva', 'Fabi'] as $i => $n) {
            $cid = (int) $db->insert('whatsapp_contacts', [
                'remote_jid' => "lead_e2erep_{$u}_{$i}@s.whatsapp.net", 'contact_name' => "{$n} Relatório {$u}",
                'lead_email' => strtolower($n) . "_{$u}@example.test",
            ]);
            $contacts[] = $cid;
            $pid = (int) $db->insert('sequence_participants', ['sequence_id' => $seqId, 'contact_id' => $cid, 'status' => 'finished']);
            $db->insert('apollo_prospecting_log', ['campaign_id' => $campId, 'contact_id' => $cid, 'action' => 'enrolled', 'created_at' => D1 . ' 08:00:00']);
            $db->insert('lead_timeline', ['contact_id' => $cid, 'event_type' => 'created', 'description' => 'Lead criado', 'created_at' => D1 . ' 08:00:00']);
            $mail = function ($node, $at, array $extra = []) use ($db, $cid, $pid, $accountId, $n, $u) {
                return (int) $db->insert('email_messages', array_merge([
                    'contact_id' => $cid, 'email_account_id' => $accountId, 'direction' => 'outbound', 'origin' => 'sequence',
                    'sequence_participant_id' => $pid, 'node_id' => $node,
                    'subject' => $node === 'e1' ? "Apresentação {$u} · {$n}" : "Retomando {$u}",
                    'track_token' => bin2hex(random_bytes(12)), 'status' => 'sent', 'sent_at' => $at,
                ], $extra));
            };
            // Dia 1: E-mail 1 para os 6 (4 abrem; Ana responde; Fabi devolvido)
            $m1 = $mail('e1', D1 . ' 09:0' . $i . ':00', $i < 4 ? ['first_open_at' => D1 . ' 12:00:00'] + ($i === 0 ? ['replied_at' => D1 . ' 14:00:00'] : []) : []);
            if ($i === 5) $db->insert('email_events', ['message_id' => $m1, 'contact_id' => $cid, 'event_type' => 'bounce']);
            // Dia 2: E-mail 2 (follow-up) para 5 (todos abrem, Bia responde)
            if ($i < 5) $mail('e2', D2 . ' 09:0' . $i . ':00', ['first_open_at' => D2 . ' 10:00:00'] + ($i === 1 ? ['replied_at' => D2 . ' 11:00:00'] : []));

            // WhatsApp: Ana..Duda pela sequência; Eva pela equipe; Fabi só aviso interno + falha.
            // Ana responde no dia 1, Bia no dia 2; Caio recebe um follow-up no dia 2.
            if ($i < 4) $wa($cid, 1, D1 . ' 09:1' . $i . ':00', 'Prospecção');
            if ($i === 4) $wa($cid, 1, D1 . ' 10:00:00', 'E2E Equipe');
            if ($i === 5) {
                $wa($cid, 1, D1 . ' 10:30:00', 'Sistema');
                $db->insert('sequence_executions', ['participant_id' => $pid, 'node_id' => 'wa', 'node_type' => 'whatsapp', 'attempt' => 1,
                    'result' => 'failed', 'detail' => 'Número sem WhatsApp', 'executed_at' => D1 . ' 10:30:00']);
            }
            if ($i === 0) $wa($cid, 0, D1 . ' 13:00:00', null);
            if ($i === 1) $wa($cid, 0, D2 . ' 08:30:00', null);
            if ($i === 2) $wa($cid, 1, D2 . ' 09:30:00', 'Prospecção');
        }

        echo json_encode(['u' => $u, 'd1' => D1, 'd2' => D2, 'sequenceId' => $seqId, 'campaignId' => $campId, 'accountId' => $accountId, 'instanceId' => $instId,
            'contacts' => $contacts, 'admin' => ['id' => $adminId, 'email' => $email, 'password' => $password]], JSON_UNESCAPED_UNICODE);
        exit(0);
    }

    if ($cmd === 'teardown') {
        $data = json_decode($argv[2] ?? '', true);
        if (!is_array($data) || empty($data['admin']['id'])) throw new RuntimeException('json inválido');
        foreach ($data['contacts'] ?? [] as $cid) {
            $cid = (int) $cid;
            foreach (['email_events', 'email_messages', 'whatsapp_messages', 'lead_timeline', 'apollo_prospecting_log', 'sequence_participants'] as $t) {
                try { $db->query("DELETE FROM {$t} WHERE contact_id = ?", [$cid]); } catch (Throwable $e) {}
            }
            $db->delete('whatsapp_contacts', 'id = ?', [$cid]);
        }
        if (!empty($data['campaignId'])) $db->delete('apollo_campaigns', 'id = ?', [(int) $data['campaignId']]);
        if (!empty($data['sequenceId'])) $db->delete('email_sequences', 'id = ?', [(int) $data['sequenceId']]);
        if (!empty($data['accountId'])) $db->delete('email_accounts', 'id = ?', [(int) $data['accountId']]);
        if (!empty($data['instanceId'])) $db->delete('whatsapp_instances', 'id = ?', [(int) $data['instanceId']]);
        $adminId = (int) $data['admin']['id'];
        foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $t) {
            try { $db->delete($t, 'user_id = ?', [$adminId]); } catch (Throwable $e) {}
        }
        $db->delete('users', 'id = ?', [$adminId]);
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
