<?php
/**
 * Fixture do E2E "Atividades do dia + e-mails programados" (helper, não é teste).
 *
 *   php tests-e2e/sales-activities-fixture.php setup
 *       Cria: super_admin (senha aleatória); um lead dele numa sequência ativa
 *       que RESPONDE pelo WhatsApp (passa pelo motor de verdade, que cria a
 *       atividade "Responder o cliente"); uma atividade atrasada de ontem; uma
 *       reunião da Agenda hoje; uma conta de e-mail (IMAP) ligada ao usuário com
 *       uma sequência de e-mail e 3 leads com e-mail marcado para hoje
 *       (limite diário 2 → 2 hoje, 1 depois). Imprime JSON.
 *   php tests-e2e/sales-activities-fixture.php activities '<json>'
 *       JSON das atividades do usuário do teste.
 *   php tests-e2e/sales-activities-fixture.php teardown '<json>'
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
require_once APP_PATH . '/core/helpers.php';

$cmd = $argv[1] ?? '';

try {
    $db = Database::getInstance();

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $password = 'E2e!' . bin2hex(random_bytes(6));
        $email = "e2e_salesact_{$u}@example.test";
        $adminId = (int) $db->insert('users', [
            'name' => "E2E Atividades {$u}", 'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'super_admin', 'is_active' => 1,
        ]);
        $leadName = "Ana Retorno {$u}";
        $phone = '5599' . random_int(10000000, 99999999);
        $leadId = (int) $db->insert('whatsapp_contacts', [
            'remote_jid' => $phone . '@s.whatsapp.net', 'phone' => $phone,
            'contact_name' => $leadName, 'assigned_to' => $adminId,
        ]);
        $seqWa = (int) $db->insert('email_sequences', [
            'name' => "E2E Seq Resposta {$u}", 'graph' => json_encode(['start' => null, 'nodes' => []]),
            'is_active' => 1, 'channel_type' => 'whatsapp', 'created_by' => $adminId, 'reply_creates_activity' => 1,
        ]);
        $db->insert('sequence_participants', [
            'sequence_id' => $seqWa, 'contact_id' => $leadId, 'status' => 'active',
            'next_run_at' => date('Y-m-d H:i:s', time() + 86400), 'added_by' => $adminId,
        ]);
        // O lead responde pelo WhatsApp → o motor cria a atividade (caminho real).
        $db->insert('whatsapp_messages', [
            'contact_id' => $leadId, 'remote_jid' => $phone . '@s.whatsapp.net', 'message_id' => 'e2e_' . $u,
            'from_me' => 0, 'message_type' => 'text', 'message_text' => "Oi! Tenho interesse, pode me ligar? {$u}",
            'timestamp' => date('Y-m-d H:i:s', time() - 60),
        ]);
        (new SequenceEngine())->routeReplyToTriage($leadId, 'replied');

        // Atividade manual atrasada (ontem)
        (new SalesActivity())->create([
            'title' => "Ligar para confirmar proposta {$u}", 'activity_type' => 'call',
            'due_at' => date('Y-m-d', strtotime('-1 day')) . ' 10:00:00',
            'assigned_to' => $adminId, 'created_by' => $adminId,
        ]);
        // Reunião da Agenda hoje
        $meetingId = (int) $db->insert('agenda_meetings', [
            'title' => "Reunião E2E {$u}", 'assigned_to' => $adminId, 'created_by' => $adminId,
            'status' => 'agendada', 'meeting_at' => date('Y-m-d') . ' 15:00:00',
        ]);

        // Caixa de entrada: conta ligada ao usuário + sequência de e-mail com 3 leads para hoje
        $accountId = (int) $db->insert('email_accounts', [
            'email' => "e2e_inbox_{$u}@example.test", 'display_name' => "Caixa E2E {$u}",
            'smtp_host' => 'smtp.example.test', 'smtp_username' => 'x', 'smtp_password' => 'x',
            'imap_host' => '127.0.0.1', 'imap_port' => 1, 'is_active' => 1,
        ]);
        $db->insert('email_account_users', ['email_account_id' => $accountId, 'user_id' => $adminId]);
        $seqEmail = (int) $db->insert('email_sequences', [
            'name' => "E2E Seq Email {$u}", 'is_active' => 1, 'channel_type' => 'email', 'email_account_id' => $accountId,
            'daily_limit' => 2, 'window_start' => '00:00:00', 'window_end' => '23:59:59', 'send_weekends' => 1,
            'graph' => json_encode(['start' => 's1', 'nodes' => [
                ['id' => 's1', 'type' => 'send', 'data' => ['subject' => 'Oi', 'body' => 'Oi'], 'next' => 'e1'],
                ['id' => 'e1', 'type' => 'end'],
            ]]),
            'created_by' => $adminId,
        ]);
        $emailLeads = [];
        for ($i = 1; $i <= 3; $i++) {
            $cid = (int) $db->insert('whatsapp_contacts', [
                'remote_jid' => "lead_e2e_{$u}_{$i}@s.whatsapp.net", 'contact_name' => "Lead Email {$i} {$u}",
                'lead_email' => "lead{$i}_{$u}@example.test",
            ]);
            $emailLeads[] = $cid;
            // Marcado para o fim do dia (o cron local não roda; nada é enviado)
            $db->insert('sequence_participants', [
                'sequence_id' => $seqEmail, 'contact_id' => $cid, 'status' => 'active',
                'current_node' => 's1', 'next_run_at' => date('Y-m-d') . ' 23:58:00',
            ]);
        }

        echo json_encode([
            'u' => $u, 'leadId' => $leadId, 'leadName' => $leadName, 'seqWa' => $seqWa, 'seqEmail' => $seqEmail,
            'meetingId' => $meetingId, 'accountId' => $accountId, 'emailLeads' => $emailLeads,
            'admin' => ['id' => $adminId, 'email' => $email, 'password' => $password],
        ], JSON_UNESCAPED_UNICODE);
        exit(0);
    }

    $data = json_decode($argv[2] ?? '', true);
    if (!is_array($data)) throw new RuntimeException('json inválido');
    $adminId = (int) ($data['admin']['id'] ?? 0);

    if ($cmd === 'activities') {
        echo json_encode($db->fetchAll("SELECT id, title, activity_type, status, source, channel, contact_id, due_at, assigned_to, notes
            FROM sales_activities WHERE assigned_to = ? OR created_by = ? ORDER BY id", [$adminId, $adminId]), JSON_UNESCAPED_UNICODE);
        exit(0);
    }

    if ($cmd === 'teardown') {
        $u = preg_replace('/[^a-f0-9]/', '', (string) $data['u']);
        if ($u === '' || !$adminId) throw new RuntimeException('dados incompletos');
        $db->query("DELETE FROM sales_activities WHERE assigned_to = ? OR created_by = ?", [$adminId, $adminId]);
        $contacts = array_merge([(int) $data['leadId']], array_map('intval', $data['emailLeads'] ?? []));
        foreach ($contacts as $cid) {
            if (!$cid) continue;
            foreach (['sales_activities', 'lead_timeline', 'lead_score', 'prospecting_lead_outcome', 'prospecting_message_log', 'whatsapp_messages'] as $t) {
                try { $db->query("DELETE FROM {$t} WHERE contact_id = ?", [$cid]); } catch (Throwable $e) {}
            }
            try { $db->query("DELETE FROM sequence_executions WHERE participant_id IN (SELECT id FROM sequence_participants WHERE contact_id = ?)", [$cid]); } catch (Throwable $e) {}
            $db->query("DELETE FROM sequence_participants WHERE contact_id = ?", [$cid]);
            $db->delete('whatsapp_contacts', 'id = ?', [$cid]);
        }
        foreach (['seqWa', 'seqEmail'] as $k) if (!empty($data[$k])) $db->delete('email_sequences', 'id = ?', [(int) $data[$k]]);
        if (!empty($data['meetingId'])) $db->delete('agenda_meetings', 'id = ?', [(int) $data['meetingId']]);
        if (!empty($data['accountId'])) {
            $db->delete('email_account_users', 'email_account_id = ?', [(int) $data['accountId']]);
            $db->delete('email_accounts', 'id = ?', [(int) $data['accountId']]);
        }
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
