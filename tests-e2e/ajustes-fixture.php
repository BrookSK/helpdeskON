<?php
/**
 * Fixture do E2E "Ajustes: Planejamento, Agenda, CRM e Dashboard Comercial" (helper, não é teste).
 *
 *   php tests-e2e/ajustes-fixture.php setup
 *       Cria no banco local: usuários (admin, desenvolvedor, analista, comercial, cliente),
 *       cards do Planejamento para AMANHÃ (com horário, sem horário e sobrepostos), uma
 *       reunião de amanhã 14:00 com admin + desenvolvedor, um card criado por cliente sem
 *       responsável/data, campanhas ativa/inativa, e-mails da captação creditados à
 *       comercial (conta de envio é do admin), e um lead com card, e-mail devolvido e
 *       sequência parada. Zera o Client ID/Secret do Google (guarda os originais).
 *   php tests-e2e/ajustes-fixture.php google on|off '<json>'   liga/desliga o Google de mentira
 *   php tests-e2e/ajustes-fixture.php triage '<json>'          dá responsável e data ao card do cliente
 *   php tests-e2e/ajustes-fixture.php series '<json>' <prefixo> lista cards "<prefixo>%" (datas)
 *   php tests-e2e/ajustes-fixture.php meetings '<json>' <prefixo> lista reuniões "<prefixo>%"
 *   php tests-e2e/ajustes-fixture.php contact '<json>'         mostra contato, card e participante
 *   php tests-e2e/ajustes-fixture.php teardown '<json>'        remove tudo e restaura o Google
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
// Configurações do banco LOCAL (cópia de produção) que o teste neutraliza para não disparar
// webhook/WhatsApp/e-mail reais nem depender do Google real. Os originais são restaurados no teardown.
const GOOGLE_KEYS = ['google_client_id', 'google_client_secret'];
const NEUTRALIZE = ['google_client_id' => '', 'google_client_secret' => '', 'webhook_enabled' => '0', 'smtp_host' => ''];

try {
    $db = Database::getInstance();

    if ($cmd === 'setup') {
        $u = bin2hex(random_bytes(4));
        $pw = 'E2e!' . bin2hex(random_bytes(6));
        $mk = function (string $name, string $role, ?int $company = null) use ($db, $u, $pw) {
            $email = 'e2e_' . strtolower(preg_replace('/\W/', '', $name)) . "_{$u}@example.test";
            $id = (int) $db->insert('users', [
                'name' => "{$name} E2E {$u}", 'email' => $email, 'password' => password_hash($pw, PASSWORD_DEFAULT),
                'role' => $role, 'is_active' => 1, 'company_id' => $company,
            ]);
            return ['id' => $id, 'email' => $email, 'password' => $pw, 'name' => "{$name} E2E {$u}"];
        };

        $companyId = (int) $db->insert('companies', ['name' => "Empresa E2E {$u}"]);
        $admin    = $mk('Lucas', 'super_admin');
        $narciso  = $mk('Narciso', 'developer');
        $outsider = $mk('Fora', 'analyst');
        $evelyn   = $mk('Evelyn', 'comercial');
        $client   = $mk('Cliente', 'client', $companyId);

        // ---- Planejamento: cards de amanhã ----
        $d = date('Y-m-d', strtotime('+1 day'));
        $card = function (string $title, array $over) use ($db, $admin, $companyId) {
            return (int) $db->insert('planning_cards', array_merge([
                'title' => $title, 'description' => '<p>x</p>', 'company_id' => $companyId, 'assigned_to' => $admin['id'],
                'created_by' => $admin['id'], 'priority' => 'medium', 'status' => 'open', 'position' => 0,
            ], $over));
        };
        $cards = [
            'manha'     => $card("Dev manhã {$u}", ['start_date' => "$d 09:00:00", 'end_date' => "$d 11:00:00"]),
            'sobreposto' => $card("Sobreposto {$u}", ['start_date' => "$d 09:30:00", 'end_date' => "$d 10:30:00"]),
            'prazo'     => $card("Prazo tarde {$u}", ['due_date' => "$d 18:00:00"]),
            'diaTodo'   => $card("Dia todo {$u}", ['start_date' => "$d 00:00:00", 'end_date' => "$d 00:00:00"]),
        ];
        // Card criado por cliente, sem responsável e sem data
        $clientCard = $card("Pedido do cliente {$u}", ['assigned_to' => null, 'created_by' => $client['id']]);

        // ---- Agenda: reunião de amanhã 14:00 (admin + desenvolvedor) ----
        $agenda = new AgendaMeeting();
        $meetingId = (int) $agenda->create([
            'title' => "Alinhamento E2E {$u}", 'meeting_type' => 'operacional', 'assigned_to' => $admin['id'],
            'created_by' => $admin['id'], 'urgency' => 'media', 'status' => 'agendada', 'meeting_at' => "$d 14:00:00", 'position' => 0,
        ]);
        $agenda->setParticipants($meetingId, [$admin['id'], $narciso['id']]);

        // ---- Prospecção: campanha ativa e inativa ----
        $base = [
            'lead_source' => 'apollo', 'daily_target' => 10, 'min_score' => 50, 'search_page' => 1,
            'window_start' => '00:00:00', 'window_end' => '23:59:59', 'days_of_week' => '1,2,3,4,5,6,7', 'created_by' => $admin['id'],
        ];
        $campActive   = (int) $db->insert('apollo_campaigns', ['name' => "E2E Campanha Ativa {$u}", 'is_active' => 1] + $base);
        $campInactive = (int) $db->insert('apollo_campaigns', ['name' => "E2E Campanha Inativa {$u}", 'is_active' => 0] + $base);

        // ---- Dashboard Comercial: e-mails da captação da Evelyn, conta de envio do admin ----
        $accountId = (int) $db->insert('email_accounts', [
            'email' => "conta_{$u}@example.test", 'smtp_host' => 'smtp.example.test', 'smtp_username' => 'x', 'smtp_password' => 'x', 'is_active' => 1,
        ]);
        $db->insert('email_account_users', ['email_account_id' => $accountId, 'user_id' => $admin['id']]);
        $seqId = (int) $db->insert('email_sequences', ['name' => "E2E Seq {$u}", 'graph' => '{}', 'is_active' => 1]);
        $contacts = [];
        $parts = [];
        for ($i = 0; $i < 3; $i++) {
            $cid = (int) $db->insert('whatsapp_contacts', [
                'remote_jid' => "lead_{$u}_{$i}@s.whatsapp.net", 'contact_name' => "Lead Captação {$i} {$u}",
                'lead_email' => "cap{$i}_{$u}@example.test", 'assigned_to' => $evelyn['id'],
            ]);
            $contacts[] = $cid;
            $pid = (int) $db->insert('sequence_participants', ['sequence_id' => $seqId, 'contact_id' => $cid, 'status' => 'active']);
            $parts[] = $pid;
            $db->insert('email_messages', [
                'contact_id' => $cid, 'email_account_id' => $accountId, 'direction' => 'outbound', 'origin' => 'sequence',
                'sequence_participant_id' => $pid, 'subject' => "Captação {$i} {$u}", 'track_token' => bin2hex(random_bytes(12)),
                'status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // ---- CRM: lead com card, e-mail devolvido e sequência parada por bounce ----
        $board = new CrmBoard();
        $boardId = (int) $board->create(['name' => "E2E Board {$u}", 'created_by' => $admin['id']]);
        $columnId = (int) $board->createColumn(['board_id' => $boardId, 'name' => 'Novo']);
        $leadId = (int) $db->insert('whatsapp_contacts', [
            'remote_jid' => "lead_card_{$u}@s.whatsapp.net", 'contact_name' => "Fulano de Tal {$u}",
            'phone' => '5599800' . substr((string) hexdec($u), 0, 5), 'lead_email' => "fulano@antigo{$u}.example.test",
            'assigned_to' => $admin['id'], 'email_bounced' => 1,
        ]);
        $leadCardId = (int) $board->createCard([
            'column_id' => $columnId, 'title' => "Fulano de Tal {$u}", 'contact_id' => $leadId,
            'created_by' => $admin['id'], 'assigned_to' => $admin['id'],
        ]);
        $bouncedPart = (int) $db->insert('sequence_participants', [
            'sequence_id' => $seqId, 'contact_id' => $leadId, 'status' => 'finished', 'stop_reason' => 'bounce',
            'current_node' => 'n2', 'finished_at' => date('Y-m-d H:i:s'),
        ]);

        // ---- Configurações: guarda o que existia e neutraliza (Google "não configurado", sem webhook/SMTP) ----
        $original = [];
        foreach (NEUTRALIZE as $k => $neutral) {
            $row = $db->fetch("SELECT setting_value FROM settings WHERE setting_key = ?", [$k]);
            $original[$k] = $row ? ['exists' => true, 'value' => $row['setting_value']] : ['exists' => false, 'value' => null];
            Config::set($k, $neutral);
        }

        echo json_encode([
            'u' => $u, 'day' => $d, 'companyId' => $companyId,
            'admin' => $admin, 'narciso' => $narciso, 'outsider' => $outsider, 'evelyn' => $evelyn, 'client' => $client,
            'cards' => $cards, 'clientCard' => $clientCard, 'meetingId' => $meetingId,
            'campActive' => $campActive, 'campInactive' => $campInactive,
            'accountId' => $accountId, 'seqId' => $seqId, 'contacts' => $contacts, 'parts' => $parts,
            'boardId' => $boardId, 'leadId' => $leadId, 'leadCardId' => $leadCardId, 'bouncedPart' => $bouncedPart,
            'googleOriginal' => $original,
        ]);
        exit(0);
    }

    $data = json_decode($argv[2] ?? '', true);

    if ($cmd === 'google') {
        $on = ($argv[3] ?? '') === 'on';
        foreach (GOOGLE_KEYS as $k) Config::set($k, $on ? 'e2e-' . $k : '');
        echo 'ok';
        exit(0);
    }

    if ($cmd === 'triage') {
        $db->update('planning_cards', [
            'assigned_to' => $data['admin']['id'], 'due_date' => date('Y-m-d 18:00:00', strtotime('+2 days')),
        ], 'id = ?', [$data['clientCard']]);
        echo 'ok';
        exit(0);
    }

    if ($cmd === 'series') {
        $prefix = (string) ($argv[3] ?? '');
        $rows = $db->fetchAll(
            "SELECT title, start_date, due_date, status, recurrence_group FROM planning_cards WHERE title LIKE ? ORDER BY COALESCE(start_date, due_date)",
            [$prefix . '%']
        );
        echo json_encode($rows);
        exit(0);
    }

    if ($cmd === 'meetings') {
        $prefix = (string) ($argv[3] ?? '');
        $rows = $db->fetchAll(
            "SELECT m.id, m.title, m.meeting_at, m.status, m.recurrence_group,
                    (SELECT COUNT(*) FROM agenda_meeting_participants p WHERE p.meeting_id = m.id) AS participants
             FROM agenda_meetings m WHERE m.title LIKE ? ORDER BY m.meeting_at",
            [$prefix . '%']
        );
        echo json_encode($rows);
        exit(0);
    }

    if ($cmd === 'contact') {
        echo json_encode([
            'contact' => $db->fetch("SELECT contact_name, phone, lead_email, email_bounced FROM whatsapp_contacts WHERE id = ?", [$data['leadId']]),
            'card' => $db->fetch("SELECT title, phone FROM crm_cards WHERE id = ?", [$data['leadCardId']]),
            'participant' => $db->fetch("SELECT status, stop_reason, current_node FROM sequence_participants WHERE id = ?", [$data['bouncedPart']]),
        ]);
        exit(0);
    }

    if ($cmd === 'teardown') {
        if (!is_array($data)) throw new RuntimeException('json inválido');
        $u = preg_replace('/[^a-f0-9]/', '', (string) $data['u']);
        if ($u === '') throw new RuntimeException('sem u');

        // Séries criadas pelos testes (títulos com o sufixo do fixture)
        foreach ($db->fetchAll("SELECT id FROM planning_cards WHERE title LIKE ?", ['%' . $u . '%']) as $r) {
            foreach (['planning_comments', 'planning_attachments', 'planning_tasks', 'planning_card_history'] as $t) {
                try { $db->delete($t, 'card_id = ?', [(int) $r['id']]); } catch (Throwable $e) {}
            }
            $db->delete('planning_cards', 'id = ?', [(int) $r['id']]);
        }
        foreach ($db->fetchAll("SELECT id FROM agenda_meetings WHERE title LIKE ?", ['%' . $u . '%']) as $r) {
            foreach (['agenda_meeting_participants', 'agenda_meeting_clients'] as $t) {
                try { $db->delete($t, 'meeting_id = ?', [(int) $r['id']]); } catch (Throwable $e) {}
            }
            try { $db->query("DELETE FROM video_rooms WHERE meeting_id = ?", [(int) $r['id']]); } catch (Throwable $e) {}
            $db->delete('agenda_meetings', 'id = ?', [(int) $r['id']]);
        }

        foreach ([(int) $data['campActive'], (int) $data['campInactive']] as $cid) {
            try { $db->delete('apollo_prospecting_log', 'campaign_id = ?', [$cid]); } catch (Throwable $e) {}
            $db->delete('apollo_campaigns', 'id = ?', [$cid]);
        }

        foreach (array_merge($data['contacts'], [$data['leadId']]) as $cid) {
            foreach (['email_events', 'email_messages', 'email_prospections', 'sequence_participants', 'lead_timeline', 'lead_score'] as $t) {
                try { $db->delete($t, 'contact_id = ?', [(int) $cid]); } catch (Throwable $e) {}
            }
            foreach ($db->fetchAll("SELECT id FROM crm_cards WHERE contact_id = ?", [(int) $cid]) as $c) {
                try { $db->delete('crm_card_activities', 'card_id = ?', [(int) $c['id']]); } catch (Throwable $e) {}
                $db->delete('crm_cards', 'id = ?', [(int) $c['id']]);
            }
            $db->delete('whatsapp_contacts', 'id = ?', [(int) $cid]);
        }
        $db->delete('email_sequences', 'id = ?', [(int) $data['seqId']]);
        try { $db->delete('email_account_users', 'email_account_id = ?', [(int) $data['accountId']]); } catch (Throwable $e) {}
        $db->delete('email_accounts', 'id = ?', [(int) $data['accountId']]);
        $db->delete('crm_columns', 'board_id = ?', [(int) $data['boardId']]);
        $db->delete('crm_boards', 'id = ?', [(int) $data['boardId']]);

        foreach (['admin', 'narciso', 'outsider', 'evelyn', 'client'] as $k) {
            $uid = (int) $data[$k]['id'];
            foreach (['notifications', 'user_activity_log', 'user_login_history', 'activity_logs', 'lead_timeline', 'user_google_accounts'] as $t) {
                try { $db->delete($t, 'user_id = ?', [$uid]); } catch (Throwable $e) {}
            }
            try { $db->delete('crm_card_activities', 'user_id = ?', [$uid]); } catch (Throwable $e) {}
            try { $db->delete('users', 'id = ?', [$uid]); } catch (Throwable $e) {}
        }
        $db->delete('companies', 'id = ?', [(int) $data['companyId']]);

        foreach ((array) ($data['googleOriginal'] ?? []) as $k => $o) {
            if (!empty($o['exists'])) Config::set($k, $o['value']);
            else $db->delete('settings', 'setting_key = ?', [$k]);
        }
        echo 'ok';
        exit(0);
    }

    throw new RuntimeException('comando desconhecido: ' . $cmd);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage());
    exit(1);
}
