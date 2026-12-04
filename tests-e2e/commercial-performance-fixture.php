<?php
/**
 * Fixture do E2E "Performance Comercial bate com CRM/Sequências/Prospecção" (helper, não é teste).
 *
 *   php tests-e2e/commercial-performance-fixture.php setup
 *       Cria: super_admin (login), uma comercial (dona de 3 leads), 1 lead sem
 *       responsável, sequência, campanha e e-mails em 2 dias de 2031 (dias sem
 *       outros dados). Imprime JSON.
 *   php tests-e2e/commercial-performance-fixture.php teardown '<json>'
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
const D1 = '2031-06-10';
const D2 = '2031-06-11';

try {
    $db = Database::getInstance();

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_perfcom_{$u}@example.test";
        $adminId = (int) $db->insert('users', [
            'name' => "E2E Perf Admin {$u}", 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'super_admin', 'is_active' => 1,
        ]);
        $salesId = (int) $db->insert('users', [
            'name' => "E2E Perf Comercial {$u}", 'email' => "e2e_perfcom_sales_{$u}@example.test",
            'password' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'role' => 'comercial', 'is_active' => 1,
        ]);
        // Conta de envio sem dono: o e-mail do lead sem responsável não tem para quem ir.
        $accountId = (int) $db->insert('email_accounts', [
            'email' => "e2e_perf_{$u}@example.test", 'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 0,
        ]);
        $seqId = (int) $db->insert('email_sequences', ['name' => "E2E Seq Perf {$u}", 'graph' => '{}', 'is_active' => 0, 'created_by' => $adminId]);
        $campId = (int) $db->insert('apollo_campaigns', ['name' => "E2E Campanha Perf {$u}", 'is_active' => 0, 'sequence_id' => $seqId, 'created_by' => $adminId]);

        $contacts = [];
        // 3 leads da comercial + 1 sem responsável. Todos captados pela campanha no D1.
        foreach ([$salesId, $salesId, $salesId, null] as $i => $owner) {
            $cid = (int) $db->insert('whatsapp_contacts', [
                'remote_jid' => "lead_e2eperf_{$u}_{$i}@s.whatsapp.net", 'contact_name' => "Lead Perf {$u} {$i}",
                'lead_email' => "lead{$i}_{$u}@example.test", 'assigned_to' => $owner,
            ]);
            $contacts[] = $cid;
            $pid = (int) $db->insert('sequence_participants', [
                'sequence_id' => $seqId, 'contact_id' => $cid, 'status' => 'active', 'created_at' => D1 . ' 08:30:00',
            ]);
            $db->insert('apollo_prospecting_log', ['campaign_id' => $campId, 'contact_id' => $cid, 'action' => 'enrolled', 'created_at' => D1 . ' 08:00:00']);
            $db->insert('lead_timeline', ['contact_id' => $cid, 'event_type' => 'created', 'description' => 'Lead criado', 'created_at' => D1 . ' 08:00:00']);
            $mail = function ($at, array $extra = []) use ($db, $cid, $pid, $accountId, $u) {
                $db->insert('email_messages', array_merge([
                    'contact_id' => $cid, 'email_account_id' => $accountId, 'direction' => 'outbound', 'origin' => 'sequence',
                    'sequence_participant_id' => $pid, 'node_id' => 'e1', 'subject' => "Perf {$u}",
                    'track_token' => bin2hex(random_bytes(12)), 'status' => 'sent', 'sent_at' => $at,
                ], $extra));
            };
            // D1: um e-mail para cada lead (o lead 0 responde). D2: follow-up para os 2 primeiros.
            $mail(D1 . ' 09:0' . $i . ':00', $i === 0 ? ['replied_at' => D1 . ' 15:00:00'] : []);
            if ($i < 2) $mail(D2 . ' 09:0' . $i . ':00');
        }

        echo json_encode(['u' => $u, 'd1' => D1, 'd2' => D2, 'sequenceId' => $seqId, 'campaignId' => $campId, 'accountId' => $accountId,
            'salesId' => $salesId, 'contacts' => $contacts,
            'admin' => ['id' => $adminId, 'email' => $email, 'password' => $password]], JSON_UNESCAPED_UNICODE);
        exit(0);
    }

    if ($cmd === 'teardown') {
        $data = json_decode($argv[2] ?? '', true);
        if (!is_array($data) || empty($data['admin']['id'])) throw new RuntimeException('json inválido');
        foreach ($data['contacts'] ?? [] as $cid) {
            $cid = (int) $cid;
            foreach (['email_events', 'email_messages', 'lead_timeline', 'apollo_prospecting_log', 'sequence_participants'] as $t) {
                try { $db->query("DELETE FROM {$t} WHERE contact_id = ?", [$cid]); } catch (Throwable $e) {}
            }
            $db->delete('whatsapp_contacts', 'id = ?', [$cid]);
        }
        if (!empty($data['campaignId'])) $db->delete('apollo_campaigns', 'id = ?', [(int) $data['campaignId']]);
        if (!empty($data['sequenceId'])) $db->delete('email_sequences', 'id = ?', [(int) $data['sequenceId']]);
        if (!empty($data['accountId'])) $db->delete('email_accounts', 'id = ?', [(int) $data['accountId']]);
        foreach ([(int) $data['admin']['id'], (int) ($data['salesId'] ?? 0)] as $uid) {
            if ($uid <= 0) continue;
            foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs'] as $t) {
                try { $db->delete($t, 'user_id = ?', [$uid]); } catch (Throwable $e) {}
            }
            $db->delete('users', 'id = ?', [$uid]);
        }
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
