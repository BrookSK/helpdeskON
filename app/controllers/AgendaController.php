<?php

class AgendaController extends Controller
{
    // Autorização centralizada em Permissions (módulos 'agenda' e
    // 'performance_comercial'), via Controller::requireModule().
    private $model;
    private $contactModel;

    public function __construct()
    {
        $this->model = new AgendaMeeting();
        $this->contactModel = new WhatsappContact();
    }

    // Página principal — Kanban + Calendário
    public function index()
    {
        $this->requireModule('agenda');
        $user = $this->currentUser();

        $filters = [];
        // Comercial vê só suas reuniões; super_admin e marketing veem tudo
        if ($user['role'] === 'comercial' && empty($_GET['show_all'])) {
            $filters['assigned_to'] = $user['id'];
        }

        $grouped = $this->model->getGroupedByStatus($filters);

        $userModel = new User();
        $team = $userModel->getByRoles(['super_admin', 'comercial', 'marketing']);
        $leads = $this->contactModel->getLeadsForSelect();

        // Empresas já cadastradas (para seleção Empresa → Contato na reunião).
        // Reutiliza o relacionamento existente companies → users (users.company_id).
        $companies = (new Company())->getAll();

        // Todos os usuários internos (exceto clientes) para o multi-select de participantes
        $allInternalRoles = ['super_admin', 'attendant', 'developer', 'analyst', 'comercial', 'marketing', 'whatsapp_agent'];
        $participants = $userModel->getGroupedByRole($allInternalRoles);

        $this->view('agenda/index', [
            'user' => $user,
            'grouped' => $grouped,
            'team' => $team,
            'leads' => $leads,
            'companies' => $companies,
            'participants' => $participants,
            'isAdmin' => $user['role'] === 'super_admin',
            'googleCalendar' => (new GoogleUserCalendar())->statusFor((int) $user['id']),
        ]);
    }

    // API: reuniões para o calendário (JSON)
    public function calendar()
    {
        $this->requireModule('agenda');
        $user = $this->currentUser();

        $start = ($_GET['start'] ?? date('Y-m-01')) . ' 00:00:00';
        $end = ($_GET['end'] ?? date('Y-m-t')) . ' 23:59:59';

        $filters = [];
        if ($user['role'] === 'comercial' && empty($_GET['show_all'])) {
            $filters['assigned_to'] = $user['id'];
        }

        $meetings = $this->model->getForCalendar($start, $end, $filters);
        $events = array_map(function ($m) {
            return [
                'id' => $m['id'],
                'title' => $m['title'],
                'meeting_at' => $m['meeting_at'],
                'status' => $m['status'],
                'urgency' => $m['urgency'],
                'temperature' => $m['temperature'],
                'assigned_name' => $m['assigned_name'] ?? 'Sem responsável',
                'client' => $m['crm_contact_name'] ?? $m['client_name'],
            ];
        }, $meetings);

        $this->json(['events' => $events]);
    }

    // API: obter uma reunião + briefing do cliente
    public function get($id = null)
    {
        $this->requireModule('agenda');
        if (!$id) $this->json(['error' => 'ID não informado'], 400);

        $meeting = $this->model->findById($id);
        if (!$meeting) $this->json(['error' => 'Reunião não encontrada'], 404);

        $briefing = null;
        if (!empty($meeting['contact_id'])) {
            $briefing = $this->contactModel->getBriefing($meeting['contact_id']);
        }
        $meeting['briefing'] = $briefing;
        $meeting['participants'] = $this->model->getParticipants($id);
        // Clientes da reunião (N por reunião). O front repopula as linhas do modal.
        $meeting['clients'] = $this->model->getClients($id);
        // Série: alguma reunião dela tem evento no Google? (para perguntar ao excluir a série)
        $meeting['series_has_google'] = false;
        foreach ($this->model->getSeries($meeting['recurrence_group'] ?? null) as $s) {
            if (!empty($s['google_event_id'])) { $meeting['series_has_google'] = true; break; }
        }

        // Link para a ata: token da gravação mais recente com ata gerada para esta reunião.
        $minutesToken = $this->model->getLatestMinutesToken($id);
        $meeting['minutes_url'] = $minutesToken
            ? (rtrim((string) Config::get('app_public_url'), '/') ?: rtrim(baseUrl(''), '/')) . '/videocall/watch/' . $minutesToken
            : null;

        $this->json(['meeting' => $meeting]);
    }

    // API: contatos vinculados a uma empresa (para o fluxo Empresa → Contato).
    // Reutiliza o relacionamento existente companies → users (users.company_id),
    // via Company::getUsers(). Não cria/duplica contatos nem novos vínculos.
    public function companyContacts($companyId = null)
    {
        $this->requireModule('agenda');
        if (!$companyId) $this->json(['error' => 'Empresa não informada'], 400);

        $users = (new Company())->getUsers(intval($companyId));
        $contacts = array_map(function ($u) {
            return [
                'id'    => (int)$u['id'],
                'name'  => $u['name'],
                'email' => $u['email'] ?? null,
                'phone' => $u['phone'] ?? null,
            ];
        }, $users);

        $this->json(['contacts' => $contacts]);
    }

    // API: briefing de um lead (ao selecionar o cliente no formulário)
    public function briefing($contactId = null)
    {
        $this->requireModule('agenda');
        if (!$contactId) $this->json(['error' => 'ID não informado'], 400);
        $contact = $this->contactModel->findById($contactId);
        $briefing = $this->contactModel->getBriefing($contactId);
        $this->json(['contact' => $contact, 'briefing' => $briefing]);
    }

    // API: criar reunião
    public function create()
    {
        $this->requireModule('agenda');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);

        $user = $this->currentUser();
        $title = trim($_POST['title'] ?? '');
        if ($title === '') $this->json(['error' => 'Título obrigatório'], 400);

        // Tipo da reunião: comercial (fluxo atual), operacional (alinhamento de equipe),
        // externo (convidados que NÃO fazem parte do sistema — demanda #210) ou
        // interno (uso interno da empresa / eventos externos como participante — demanda #141).
        $meetingType = AgendaRules::normalizeMeetingType($_POST['meeting_type'] ?? '');
        // 'interno' tem exatamente o mesmo comportamento de 'operacional':
        // sem cliente CRM, sem briefing, sem fluxo Google — apenas participantes internos.
        $isOperational = $meetingType === 'operacional' || $meetingType === 'interno';
        $isExternal = $meetingType === 'externo';

        // Clientes da reunião comercial (N por reunião). Mantém retrocompat com
        // os campos escalares antigos (contact_id / client_name/phone/email),
        // tratados como UM cliente quando os arrays client_*[] não vierem.
        $clients = [];
        if (!$isOperational && !$isExternal) {
            // Garante a tabela de clientes múltiplos (idempotente).
            $this->ensureMeetingClientsSchema();
            $clients = $this->parseClients();
        }

        $contactId = !empty($_POST['contact_id']) ? intval($_POST['contact_id']) : null;

        // Cliente novo (manual): cria o lead no CRM para ficar disponível depois (só reunião comercial)
        if (!$isOperational && !$isExternal && !$contactId && !empty($_POST['new_client_name'])) {
            $contactId = $this->contactModel->createManualLead(
                trim($_POST['new_client_name']),
                trim($_POST['new_client_phone'] ?? ''),
                $user['id']
            );
            // Reflete o lead recém-criado na lista de clientes (vira o principal).
            array_unshift($clients, [
                'contact_id' => $contactId,
                'name'  => trim($_POST['new_client_name']),
                'email' => '',
                'phone' => preg_replace('/\D/', '', trim($_POST['new_client_phone'] ?? '')),
            ]);
        }

        // O cliente PRINCIPAL (posição 0) preenche os campos escalares da reunião,
        // preservando todo o comportamento existente (Kanban, briefing, conversão,
        // evento Google). Os demais clientes só recebem notificação e entram na sala.
        // IMPORTANTE: o modal envia client_name[]/phone[]/email[] como ARRAYS; aqui
        // reduzimos os campos escalares do $_POST ao cliente principal (string), de
        // modo que o restante do fluxo (montagem de $data) continue lendo escalares.
        if (!empty($clients)) {
            // E-mail digitado no formulário completa o principal que veio sem e-mail.
            $typedEmail = is_array($_POST['client_email'] ?? null) ? '' : trim((string) ($_POST['client_email'] ?? ''));
            if ($clients[0]['email'] === '' && filter_var($typedEmail, FILTER_VALIDATE_EMAIL)) $clients[0]['email'] = $typedEmail;
            $primary = $clients[0];
            if (!$contactId && $primary['contact_id']) $contactId = (int) $primary['contact_id'];
            $_POST['client_name']  = (string) $primary['name'];
            $_POST['client_phone'] = (string) $primary['phone'];
            $_POST['client_email'] = $primary['email'];
        } else {
            // Sem lista de clientes: garante que os escalares não sejam arrays.
            foreach (['client_name', 'client_phone', 'client_email'] as $k) {
                if (is_array($_POST[$k] ?? null)) $_POST[$k] = '';
            }
        }

        // Em reunião comercial o cliente pode vir do CRM (contact_id) ou de uma empresa
        // (Empresa → Contato), que preenche client_name/phone/email como snapshot.
        $hasClientSnapshot = trim((string) ($_POST['client_name'] ?? '')) !== '';
        if (!$isOperational && !$isExternal && !$contactId && !$hasClientSnapshot && empty($clients)) {
            $this->json(['error' => 'Selecione um cliente ou cadastre um novo.'], 400);
        }

        // Convite externo: valida os dados dos convidados externos informados.
        $externalGuests = [];
        if ($isExternal) {
            // Garante que as colunas/enum do convite externo existam (idempotente).
            $this->ensureExternalInviteSchema();
            $externalGuests = $this->parseExternalGuests();
            if (empty($externalGuests)) {
                $this->json(['error' => 'Informe ao menos um convidado externo (nome + e-mail ou telefone).'], 400);
            }
        }

        // Sala de vídeo do sistema (nativa): quando o usuário escolhe usar a sala
        // de vídeo interna (video_conference=1), qualquer tipo de reunião pode ter
        // uma sala vinculada. É ortogonal ao Meet do Google.
        // Opção de reunião escolhida no modal: '' (Nenhuma), 'meet' ou 'room'.
        // A regra pura normaliza (e deduz pelo link em modais antigos).
        $postedMeetLink = trim((string) ($_POST['meet_link'] ?? ''));
        $meetingMode = AgendaRules::resolveMeetingMode(
            $_POST['meeting_mode'] ?? '',
            $postedMeetLink,
            VideoRoomRules::isNativeRoomLink($postedMeetLink)
        );
        // Opção "Sala de vídeo do sistema" sem link no POST (sala privada não
        // criada, criação ainda em andamento ou com falha): o servidor cria a
        // sala aqui para o convite nunca sair sem o link de entrada.
        $useVideoRoom = !empty($_POST['use_video_room'])
            || (($_POST['video_conference'] ?? '') === 'system')
            || AgendaRules::needsSystemRoomLink($meetingMode, $postedMeetLink);

        // Gravação automática: respeita a escolha do agendamento para qualquer tipo
        // (na reunião comercial o modal já vem marcado na sala do sistema).
        $autoRecord = AgendaRules::normalizeAutoRecord($_POST['auto_record'] ?? 0);

        $data = [
            'title' => $title,
            'meeting_type' => $meetingType,
            'contact_id' => $contactId,
            'client_name' => trim($_POST['client_name'] ?? '') ?: (trim($_POST['new_client_name'] ?? '') ?: null),
            'client_phone' => trim($_POST['client_phone'] ?? '') ?: (trim($_POST['new_client_phone'] ?? '') ?: null),
            'assigned_to' => !empty($_POST['assigned_to']) ? intval($_POST['assigned_to']) : $user['id'],
            'created_by' => $user['id'],
            'urgency' => AgendaRules::normalizeUrgency($_POST['urgency'] ?? ''),
            'temperature' => AgendaRules::normalizeTemperature($_POST['temperature'] ?? ''),
            'status' => AgendaRules::normalizeStatus($_POST['status'] ?? ''),
            'meeting_at' => AgendaRules::normalizeMeetingAt($_POST['meeting_at'] ?? ''),
            'notes' => trim($_POST['notes'] ?? '') ?: null,
            'auto_record' => $autoRecord,
        ];

        // Reunião operacional: sem cliente CRM, briefing ou e-mail do cliente.
        // Mantém título, notas (descrição), data/horário, participantes e o link do Meet (se gerado).
        if ($isOperational) {
            $data['contact_id'] = null;
            $data['client_name'] = null;
            $data['client_phone'] = null;
            $data['client_email'] = null;
            $data['temperature'] = null;
            $data['closed_by'] = null;
            // Preserva o link do Meet gerado no modal, se houver
            $preEventId = trim($_POST['google_event_id'] ?? '') ?: null;
            $preMeetLink = trim($_POST['meet_link'] ?? '') ?: null;
            if ($preEventId) $data['google_event_id'] = $preEventId;
            if ($preMeetLink) $data['meet_link'] = $preMeetLink;
        } elseif ($isExternal) {
            // Convite externo: sem cliente CRM/briefing. Guarda os convidados externos
            // (JSON), a preferência "Registrar agendamento" e o link do Meet (se gerado).
            $data['contact_id'] = null;
            $data['client_name'] = null;
            $data['client_phone'] = null;
            $data['client_email'] = null;
            $data['temperature'] = null;
            $data['closed_by'] = null;
            // O responsável é sempre o próprio criador: garante que NENHUMA mensagem
            // (nem o aviso interno do "responsável") seja disparada para terceiros.
            // As mensagens saem apenas para quem foi incluído: convidados externos +
            // participantes selecionados no modal.
            $data['assigned_to'] = $user['id'];
            $data['external_guests'] = json_encode($externalGuests, JSON_UNESCAPED_UNICODE);
            $data['register_google'] = !empty($_POST['register_google']) ? 1 : 0;
            // Preserva o link do Meet gerado no modal, se houver
            $preEventId = trim($_POST['google_event_id'] ?? '') ?: null;
            $preMeetLink = trim($_POST['meet_link'] ?? '') ?: null;
            if ($preEventId) $data['google_event_id'] = $preEventId;
            if ($preMeetLink) $data['meet_link'] = $preMeetLink;
        } else {
            // Se convertida, salva quem fechou
            if ($data['status'] === 'convertida' && !empty($_POST['closed_by'])) {
                $data['closed_by'] = intval($_POST['closed_by']);
            }

            $data['client_email'] = trim($_POST['client_email'] ?? '') ?: null;
            // Se o link do Meet já foi gerado no modal, reaproveita (evita criar evento duplicado)
            $preEventId = trim($_POST['google_event_id'] ?? '') ?: null;
            $preMeetLink = trim($_POST['meet_link'] ?? '') ?: null;
            if ($preEventId) $data['google_event_id'] = $preEventId;
            if ($preMeetLink) $data['meet_link'] = $preMeetLink;
        }

        // Defesa em profundidade: reunião NOVA não pode ser agendada no passado.
        // (Na edição — método update — permitimos data retroativa para registro.)
        if (!empty($data['meeting_at']) && strtotime($data['meeting_at']) < time()) {
            $this->json(['error' => 'A data e o horário da reunião não podem estar no passado.'], 400);
        }

        // Recorrência ("Repetir"): valida antes de criar a reunião.
        $recParsed = RecurrenceRules::parse($_POST);
        if ($recParsed['error']) {
            $this->json(['error' => $recParsed['error']], 400);
        }
        $recConfig = $recParsed['config'];
        if ($recConfig && empty($data['meeting_at'])) {
            $this->json(['error' => 'Informe a data e o horário da reunião para repetir.'], 400);
        }

        try {
            $id = $this->model->create($data);
        } catch (\Throwable $e) {
            // Causa mais comum: migration 115 (colunas do convite externo / valor
            // 'externo' do enum meeting_type) ainda não aplicada no banco.
            $hint = '';
            if ($isExternal) {
                $hint = ' Verifique se a migration 115_agenda_external_invite.sql foi executada no banco.';
            }
            $this->json(['error' => 'Não foi possível salvar a reunião: ' . $e->getMessage() . $hint], 500);
        }

        // Salva participantes da equipe
        $participantIds = array_filter(array_map('intval', $_POST['participants'] ?? []));
        if (!empty($participantIds)) {
            $this->model->setParticipants($id, $participantIds);
        }

        // Salva os clientes da reunião (comercial, N por reunião).
        if (!empty($clients)) {
            try { $this->model->setClients($id, $clients); } catch (\Throwable $e) { /* schema garantido acima */ }
        }

        // Sala de vídeo do sistema (nativa): cria e vincula à reunião quando pedido.
        // Ortogonal ao Meet: a reunião pode ter os dois. Não interrompe o fluxo se falhar.
        if ($useVideoRoom) {
            $this->createSystemVideoRoom($id, $user, $participantIds, $autoRecord);
        }

        // Propaga auto_record para a sala de vídeo ativa vinculada à reunião.
        // Cobre o caso em que a sala foi criada antes do save (via generateVideoRoom
        // no modal) e ficou com auto_record = 0 no banco.
        if ($autoRecord || $useVideoRoom) {
            try {
                Database::getInstance()->query(
                    "UPDATE video_rooms SET auto_record = ? WHERE meeting_id = ? AND status = 'active'",
                    [$autoRecord, (int) $id]
                );
            } catch (\Throwable $e) { /* ignora — não interrompe o fluxo */ }
        }

        // Salva/atualiza o briefing do cliente (só reunião comercial com contato vinculado)
        if (!$isOperational && $contactId) {
            $this->saveBriefingFromPost($contactId, $user['id']);
        }

        // Notifica o responsável se for outra pessoa
        if ($data['assigned_to'] && $data['assigned_to'] != $user['id']) {
            $this->notify($data['assigned_to'], 'Nova reunião na agenda', "{$user['name']} agendou \"{$title}\" com você.");
        }

        $invite = null;
        if ($isOperational) {
            // Reunião operacional: notifica os participantes por WhatsApp + e-mail
            $this->notifyParticipants($id);
        } elseif ($isExternal) {
            $this->prepareExternalGoogleLink($id);
            $this->notifyExternalGuests($id);
            $this->notifyParticipants($id);
        } elseif (!empty($data['meeting_at'])) {
            // $meetingMode foi resolvido no início (mesma regra, mesmo link do POST).
            // Só cria evento no Google quando a opção é "Google Meet" e ainda
            // não há evento. Para "Sala de vídeo do sistema" ou "Nenhuma" não
            // gera Meet (nem sobrescreve o link da sala). Em qualquer caso o
            // método envia os convites (e-mail/WhatsApp) com o link existente.
            $createGoogleEvent = AgendaRules::shouldCreateGoogleEvent($meetingMode, $preEventId);
            $invite = AgendaRules::inviteSummary($this->createGoogleEventAndInvites($id, $createGoogleEvent));
            $this->notifyParticipants($id);
        }

        // Sincroniza meeting_id e auto_record na sala nativa se o link já existia
        // (sala criada antes do save via modal — meeting_id ficava NULL).
        $this->syncNativeRoomLink($id, $autoRecord);

        // Demais ocorrências da série (convites saem só para a primeira).
        $recurrenceCount = 1;
        if ($recConfig) {
            $recurrenceCount = $this->createRecurringMeetings((int) $id, $recConfig, $participantIds, $clients);
        }

        $this->json(['success' => true, 'meeting' => $this->model->findById($id), 'recurrence_count' => $recurrenceCount, 'invite' => $invite]);
    }

    /**
     * Gera as repetições de uma reunião recém-criada. Cada ocorrência é uma
     * reunião independente (mesmo recurrence_group), com os mesmos participantes,
     * clientes e link. Sem convites/notificações: o convite sai só para a primeira.
     * Retorna o total da série (a primeira inclusive).
     */
    private function createRecurringMeetings(int $firstId, array $config, array $participantIds, array $clients): int
    {
        $first = $this->model->findById($firstId);
        if (!$first || empty($first['meeting_at'])) return 1;

        $hasGroup = SchemaInfo::hasColumn('agenda_meetings', 'recurrence_group');
        $group = RecurrenceRules::newGroup();
        if ($hasGroup) $this->model->update($firstId, ['recurrence_group' => $group]);

        $copyFields = ['title', 'meeting_type', 'contact_id', 'client_name', 'client_phone', 'client_email',
                       'assigned_to', 'created_by', 'urgency', 'temperature', 'notes', 'auto_record',
                       'external_guests', 'register_google', 'meet_link'];
        $dates = RecurrenceRules::occurrences($first['meeting_at'], $config);
        $total = 1;
        foreach (array_slice($dates, 1) as $occurrence) {
            $copy = [];
            foreach ($copyFields as $f) {
                if (array_key_exists($f, $first)) $copy[$f] = $first[$f];
            }
            $copy['status'] = 'agendada';
            $copy['meeting_at'] = $occurrence;
            $copy['position'] = 0;
            if ($hasGroup) $copy['recurrence_group'] = $group;
            try {
                $newId = $this->model->create($copy);
                if (!empty($participantIds)) $this->model->setParticipants($newId, $participantIds);
                if (!empty($clients)) $this->model->setClients($newId, $clients);
                $total++;
            } catch (\Throwable $e) {
                Logger::exception($e, ['ctx' => 'agenda/recurrence', 'meeting' => $firstId]);
                break;
            }
        }
        return $total;
    }

    /**
     * Notifica os participantes internos de uma reunião (operacional) por WhatsApp e e-mail.
     * Retorna um resumo com as quantidades enviadas.
     */
    private function notifyParticipants($meetingId)
    {
        $meeting = $this->model->findById($meetingId);
        if (!$meeting) return ['email' => 0, 'whatsapp' => 0];

        $participants = $this->model->getParticipantContacts($meetingId);
        if (empty($participants)) return ['email' => 0, 'whatsapp' => 0];

        $whenFmt = !empty($meeting['meeting_at'])
            ? date('d/m/Y \à\s H:i', strtotime($meeting['meeting_at']))
            : 'a definir';
        $desc = trim($meeting['notes'] ?? '');
        $meetLink = trim($meeting['meet_link'] ?? '');
        $calendarLink = trim($meeting['google_calendar_link'] ?? '');
        // Rótulo do botão conforme o tipo de link (Google Meet real x sala de vídeo do sistema).
        $meetLabel = VideoRoomRules::meetingButtonLabel($meetLink);

        $sentEmail = 0;
        $sentWhats = 0;

        foreach ($participants as $p) {
            // E-mail
            if (!empty($p['email'])) {
                $emailBody = Mailer::template(
                    'Convite de Reunião',
                    "<p>Olá, <strong>" . htmlspecialchars($p['name']) . "</strong>!</p>
                     <p>Você foi incluído em uma reunião:</p>
                     <p style='margin:6px 0;'><strong>Assunto:</strong> " . htmlspecialchars($meeting['title']) . "</p>
                     <p style='margin:6px 0;'><strong>Data:</strong> {$whenFmt}</p>"
                     . ($desc !== '' ? "<p style='margin:6px 0;'><strong>Descrição:</strong> " . nl2br(htmlspecialchars($desc)) . "</p>" : "")
                     . ($meetLink !== '' ? "<p style='text-align:center;margin:24px 0 8px;'>
                            <a href='{$meetLink}' style='background:#00BFA6;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;'>
                                {$meetLabel}
                            </a></p>
                            <p style='font-size:0.8rem;color:#888;word-break:break-all;text-align:center;'>Link: {$meetLink}</p>" : "")
                     . ($calendarLink !== '' ? "<p style='text-align:center;margin:16px 0 8px;'>
                            <a href='{$calendarLink}' style='background:#4285F4;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;'>
                                Adicionar ao Google Agenda
                            </a></p>
                            <p style='font-size:0.8rem;color:#888;text-align:center;'>Salve este compromisso na sua agenda com um clique.</p>" : "")
                     . "<p>Nos vemos lá!</p>"
                );
                try {
                    if (Mailer::send($p['email'], 'Convite de Reunião — ' . $meeting['title'], $emailBody)) $sentEmail++;
                } catch (\Throwable $e) { /* ignora */ }
            }

            // WhatsApp
            if (!empty($p['phone'])) {
                $dateFmt = !empty($meeting['meeting_at']) ? date('d/m/Y', strtotime($meeting['meeting_at'])) : 'a definir';
                $timeFmt = !empty($meeting['meeting_at']) ? date('H\hi', strtotime($meeting['meeting_at'])) : 'a definir';
                // Saudação personalizada: primeiro nome do destinatário (fallback "equipe").
                $greetName = trim(explode(' ', trim((string)($p['name'] ?? '')))[0] ?? '');
                if ($greetName === '') $greetName = 'equipe';
                $waMsg = "📅 *Reunião agendada*\n\n"
                    . "Olá, {$greetName}! 👋\n\n"
                    . "A reunião *{$meeting['title']}* está confirmada.\n\n"
                    . "📅 *Data:* {$dateFmt}\n"
                    . "🕐 *Horário:* {$timeFmt}"
                    // Links em linha própria (sem texto grudado) para ficarem tocáveis.
                    . ($meetLink !== '' ? "\n\n🔗 *Link da reunião:*\n{$meetLink}" : "")
                    . ($calendarLink !== '' ? "\n\n🗓️ *Adicionar ao Google Agenda:*\n{$calendarLink}" : "")
                    . "\n\nContamos com a participação de todos os envolvidos.";
                try {
                    if (WhatsappNotifier::sendToPhone($p['phone'], $waMsg, $p['name'])) $sentWhats++;
                } catch (\Throwable $e) { /* ignora */ }
            }
        }

        try {
            $this->model->update($meetingId, ['notifications_sent_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) { /* ignora */ }

        return ['email' => $sentEmail, 'whatsapp' => $sentWhats];
    }

    // ===================================================================
    // Convite externo 
    // ===================================================================

    /**
     * Auto-correção de schema para o convite externo (equivalente à migration
     * 115_agenda_external_invite.sql). Cria apenas o que estiver faltando, usando
     * o mesmo padrão de checagem via information_schema já usado no projeto
     * (ex.: CrmController::ensureCampaignSchema). Idempotente e silencioso: falhas
     * são logadas, mas não interrompem o fluxo. Assim o convite externo funciona
     * mesmo que a migration ainda não tenha sido rodada manualmente no banco.
     */
    private function ensureExternalInviteSchema()
    {
        $db = Database::getInstance();

        // 1) Garante o valor 'externo' no ENUM meeting_type.
        try {
            $col = $db->fetch(
                "SELECT COLUMN_TYPE ct FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agenda_meetings' AND COLUMN_NAME = 'meeting_type'"
            );
            if ($col && strpos((string)$col['ct'], "'externo'") === false) {
                $db->query("ALTER TABLE agenda_meetings
                    MODIFY COLUMN meeting_type ENUM('comercial','operacional','externo','interno') NOT NULL DEFAULT 'comercial'");
                if (class_exists('Logger')) Logger::info('ensureExternalInviteSchema: enum meeting_type atualizado');
            }
        } catch (\Throwable $e) {
            if (class_exists('Logger')) Logger::error('ensureExternalInviteSchema enum falhou', ['error' => $e->getMessage()]);
        }

        // 2) Colunas novas => definição do ADD COLUMN se faltarem.
        $columns = [
            'external_guests'      => "ADD COLUMN external_guests LONGTEXT NULL",
            'register_google'      => "ADD COLUMN register_google TINYINT(1) NOT NULL DEFAULT 0",
            'google_calendar_link' => "ADD COLUMN google_calendar_link VARCHAR(1000) NULL",
        ];
        foreach ($columns as $name => $ddl) {
            try {
                $exists = $db->fetch(
                    "SELECT 1 FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agenda_meetings' AND COLUMN_NAME = ?",
                    [$name]
                );
                if (!$exists) {
                    // Nome de coluna vem de uma lista fixa (não do usuário) — sem risco de injeção.
                    $db->query("ALTER TABLE agenda_meetings {$ddl}");
                    if (class_exists('Logger')) Logger::info('ensureExternalInviteSchema: coluna criada', ['column' => $name]);
                }
            } catch (\Throwable $e) {
                if (class_exists('Logger')) Logger::error('ensureExternalInviteSchema falhou', ['column' => $name, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Lê e sanitiza os convidados externos enviados no formulário.
     * Aceita arrays paralelos (external_name[], external_email[], external_phone[]).
     * Cada convidado precisa de nome e (e-mail OU telefone) para ser válido.
     *
     * @return array Lista de ['name'=>, 'email'=>, 'phone'=>]
     */
    private function parseExternalGuests()
    {
        return AgendaRules::parseExternalGuests(
            $_POST['external_name']  ?? [],
            $_POST['external_email'] ?? [],
            $_POST['external_phone'] ?? []
        );
    }

    /**
     * Lê e sanitiza a lista de CLIENTES de uma reunião comercial.
     *
     * Aceita arrays paralelos (client_contact_id[], client_name[],
     * client_email[], client_phone[]) vindos do modal. Para retrocompat com
     * versões antigas do modal (um único cliente em campos escalares), cai nos
     * campos contact_id / client_name / client_phone / client_email quando os
     * arrays não vierem.
     *
     * @return array Lista normalizada por AgendaRules::parseClients.
     */
    private function parseClients()
    {
        $hasArray = isset($_POST['client_name']) && is_array($_POST['client_name'])
            || isset($_POST['client_contact_id']) && is_array($_POST['client_contact_id'])
            || isset($_POST['client_email']) && is_array($_POST['client_email'])
            || isset($_POST['client_phone']) && is_array($_POST['client_phone']);

        if ($hasArray) {
            return AgendaRules::parseClients(
                $_POST['client_contact_id'] ?? [],
                $_POST['client_name']       ?? [],
                $_POST['client_email']      ?? [],
                $_POST['client_phone']      ?? []
            );
        }

        // Retrocompat: um único cliente nos campos escalares.
        return AgendaRules::parseClients(
            [$_POST['contact_id']   ?? ''],
            [$_POST['client_name']  ?? ''],
            [$_POST['client_email'] ?? ''],
            [$_POST['client_phone'] ?? '']
        );
    }

    /**
     * Auto-correção de schema para os clientes múltiplos da reunião (equivalente
     * à migration 162_agenda_meeting_clients.sql). Cria a tabela se faltar, com
     * o mesmo padrão idempotente/silencioso já usado em ensureExternalInviteSchema.
     */
    private function ensureMeetingClientsSchema()
    {
        $db = Database::getInstance();
        try {
            $exists = $db->fetch(
                "SELECT 1 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agenda_meeting_clients'"
            );
            if ($exists) return;
            $db->query(
                "CREATE TABLE IF NOT EXISTS agenda_meeting_clients (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    meeting_id INT NOT NULL,
                    contact_id INT NULL,
                    client_name VARCHAR(255) NULL,
                    client_phone VARCHAR(50) NULL,
                    client_email VARCHAR(255) NULL,
                    position INT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (meeting_id) REFERENCES agenda_meetings(id) ON DELETE CASCADE,
                    FOREIGN KEY (contact_id) REFERENCES whatsapp_contacts(id) ON DELETE SET NULL,
                    KEY idx_meeting (meeting_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            if (class_exists('Logger')) Logger::info('ensureMeetingClientsSchema: tabela criada');
        } catch (\Throwable $e) {
            if (class_exists('Logger')) Logger::error('ensureMeetingClientsSchema falhou', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Decodifica os convidados externos persistidos (coluna external_guests em JSON).
     */
    private function decodeExternalGuests($meeting)
    {
        $raw = $meeting['external_guests'] ?? '';
        if (empty($raw)) return [];
        $list = json_decode($raw, true);
        return is_array($list) ? $list : [];
    }

    /**
     * "Registrar agendamento": gera o link para o cliente adicionar o evento ao
     * próprio Google Agenda e o persiste. Não depende da integração OAuth do
     * Google — é um link de template público. Só gera quando a opção foi marcada
     * e há data/horário definidos.
     */
    private function prepareExternalGoogleLink($meetingId)
    {
        $meeting = $this->model->findById($meetingId);
        if (!$meeting) return null;

        if (empty($meeting['register_google']) || empty($meeting['meeting_at'])) {
            return $meeting['google_calendar_link'] ?? null;
        }

        $desc = trim($meeting['notes'] ?? '');
        $meetLink = trim($meeting['meet_link'] ?? '');
        if ($meetLink !== '') {
            $desc = trim($desc . "\n\nLink da reunião: " . $meetLink);
        }

        $link = GoogleCalendarApi::templateLink([
            'title' => $meeting['title'],
            'description' => $desc,
            'start' => $meeting['meeting_at'],
            'durationMin' => 60,
            'timezone' => 'America/Sao_Paulo',
        ]);

        if ($link) {
            try { $this->model->update($meetingId, ['google_calendar_link' => $link]); } catch (\Throwable $e) { /* ignora */ }
        }
        return $link;
    }

    /**
     * Envia o convite padronizado (e-mail + WhatsApp) aos convidados externos,
     * incluindo — quando disponível — o link do Meet e o link para registrar o
     * agendamento no Google Agenda do próprio cliente.
     *
     * @return array ['email'=>N, 'whatsapp'=>N]
     */
    private function notifyExternalGuests($meetingId)
    {
        $meeting = $this->model->findById($meetingId);
        if (!$meeting) return ['email' => 0, 'whatsapp' => 0];

        $guests = $this->decodeExternalGuests($meeting);
        if (empty($guests)) return ['email' => 0, 'whatsapp' => 0];

        $whenFmt = !empty($meeting['meeting_at'])
            ? date('d/m/Y \à\s H:i', strtotime($meeting['meeting_at']))
            : 'a definir';
        $desc = trim($meeting['notes'] ?? '');
        $meetLink = trim($meeting['meet_link'] ?? '');
        $calendarLink = trim($meeting['google_calendar_link'] ?? '');
        // Rótulo do botão conforme o tipo de link (Google Meet real x sala de vídeo do sistema).
        $meetLabel = VideoRoomRules::meetingButtonLabel($meetLink);

        $sentEmail = 0;
        $sentWhats = 0;

        foreach ($guests as $g) {
            $name  = trim($g['name'] ?? '') ?: 'Convidado';
            $email = trim($g['email'] ?? '');
            $phone = preg_replace('/\D/', '', trim($g['phone'] ?? ''));

            // ----- E-mail padronizado -----
            if ($email !== '') {
                $emailBody = Mailer::template(
                    'Convite de Reunião',
                    "<p>Olá, <strong>" . htmlspecialchars($name) . "</strong>!</p>
                     <p>Você está sendo convidado(a) para uma reunião:</p>
                     <p style='margin:6px 0;'><strong>Assunto:</strong> " . htmlspecialchars($meeting['title']) . "</p>
                     <p style='margin:6px 0;'><strong>Data:</strong> {$whenFmt}</p>"
                     . ($desc !== '' ? "<p style='margin:6px 0;'><strong>Descrição:</strong> " . nl2br(htmlspecialchars($desc)) . "</p>" : "")
                     . ($meetLink !== '' ? "<p style='text-align:center;margin:24px 0 8px;'>
                            <a href='{$meetLink}' style='background:#00BFA6;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;'>
                                {$meetLabel}
                            </a></p>
                            <p style='font-size:0.8rem;color:#888;word-break:break-all;text-align:center;'>Link: {$meetLink}</p>" : "")
                     . ($calendarLink !== '' ? "<p style='text-align:center;margin:16px 0 8px;'>
                            <a href='{$calendarLink}' style='background:#4285F4;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;'>
                                Adicionar ao Google Agenda
                            </a></p>
                            <p style='font-size:0.8rem;color:#888;text-align:center;'>Salve este compromisso na sua agenda com um clique.</p>" : "")
                     . "<p>Nos vemos lá!</p>"
                );
                try {
                    if (Mailer::send($email, 'Convite de Reunião — ' . $meeting['title'], $emailBody)) $sentEmail++;
                } catch (\Throwable $e) { /* ignora */ }
            }

            // ----- WhatsApp padronizado -----
            if ($phone !== '') {
                $dateFmt = !empty($meeting['meeting_at']) ? date('d/m/Y', strtotime($meeting['meeting_at'])) : 'a definir';
                $timeFmt = !empty($meeting['meeting_at']) ? date('H\hi', strtotime($meeting['meeting_at'])) : 'a definir';
                $waMsg = "📅 *Convite de Reunião*\n\n"
                    . "Olá, " . $name . "! 👋\n\n"
                    . "Você está sendo convidado(a) para a reunião *{$meeting['title']}*.\n\n"
                    . "📅 *Data:* {$dateFmt}\n"
                    . "🕐 *Horário:* {$timeFmt}"
                    // Links em linha própria (sem texto grudado) para o WhatsApp
                    // reconhecê-los como link tocável mesmo quando são longos.
                    . ($meetLink !== '' ? "\n\n🔗 *Link da reunião:*\n{$meetLink}" : "")
                    . ($calendarLink !== '' ? "\n\n🗓️ *Adicionar ao Google Agenda:*\n{$calendarLink}" : "")
                    . "\n\nContamos com a sua presença!";
                try {
                    if (WhatsappNotifier::sendToPhone($phone, $waMsg, $name)) $sentWhats++;
                } catch (\Throwable $e) { /* ignora */ }
            }
        }

        try {
            $this->model->update($meetingId, ['notifications_sent_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) { /* ignora */ }

        return ['email' => $sentEmail, 'whatsapp' => $sentWhats];
    }

    /**
     * API: reenvia as notificações (WhatsApp + e-mail) aos participantes da reunião.
     * Para reuniões comerciais reaproveita o fluxo de convites (Google/Meet + cliente).
     */
    public function resendNotifications($id = null)
    {
        $this->requireModule('agenda');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);

        $meeting = $this->model->findById($id);
        if (!$meeting) $this->json(['error' => 'Reunião não encontrada'], 404);

        // Sala do sistema vinculada mas sem meet_link: recupera o link antes de reenviar.
        $this->fillMeetLinkFromLinkedRoom($id);

        $type = $meeting['meeting_type'] ?? 'comercial';
        // 'interno' compartilha o mesmo fluxo de notificação de 'operacional'.
        if ($type === 'operacional' || $type === 'interno') {
            $result = $this->notifyParticipants($id);
            $this->json([
                'success' => true,
                'message' => "Notificações reenviadas: {$result['email']} e-mail(s), {$result['whatsapp']} WhatsApp.",
            ]);
        } elseif ($type === 'externo') {
            // Convite externo: regenera o link do Google Agenda (se aplicável) e
            // reenvia o convite aos convidados externos + participantes envolvidos.
            $this->prepareExternalGoogleLink($id);
            $result = $this->notifyExternalGuests($id);
            $this->notifyParticipants($id);
            $this->json([
                'success' => true,
                'message' => "Convites reenviados: {$result['email']} e-mail(s), {$result['whatsapp']} WhatsApp.",
            ]);
        } else {
            // Reunião comercial: reenvia convites sem recriar o evento no Google
            if (empty($meeting['meeting_at'])) $this->json(['error' => 'Informe a data e o horário da reunião antes de enviar o convite.'], 422);
            $invite = AgendaRules::inviteSummary($this->createGoogleEventAndInvites($id, false));
            $this->json(['success' => true, 'invite' => $invite,
                'message' => ($invite['ok'] ? "Convites reenviados.\n" : "Nem todos os convites foram enviados.\n") . $invite['text']]);
        }
    }

    /**
     * Cria o evento no Google Agenda (com Meet), salva o link e envia os convites
     * por e-mail (super admin + cliente) e WhatsApp (cliente).
     * @return array resultado por cliente (ver AgendaRules::inviteSummary)
     */
    private function createGoogleEventAndInvites($meetingId, $createEvent = true)
    {
        $meeting = $this->model->findById($meetingId);
        if (!$meeting) return [];

        $clientName = $meeting['crm_contact_name'] ?? $meeting['client_name'] ?? 'Cliente';
        $clientEmail = ($meeting['client_email'] ?? '') ?: ($meeting['crm_contact_email'] ?? null);
        $clientPhone = $meeting['crm_contact_phone'] ?? $meeting['client_phone'] ?? null;
        $meetingAt = $meeting['meeting_at'];

        // Clientes da reunião (N por reunião). Se a tabela estiver vazia (reunião
        // antiga ou criada sem clientes múltiplos), cai no cliente escalar único.
        $clients = [];
        try { $clients = $this->model->getClientContacts($meetingId); } catch (\Throwable $e) { $clients = []; }
        if (empty($clients)) {
            $clients = [[
                'contact_id' => $meeting['contact_id'] !== null ? (int) $meeting['contact_id'] : null,
                'name'  => trim((string) $clientName),
                'email' => trim((string) ($clientEmail ?? '')),
                'phone' => preg_replace('/\D/', '', trim((string) ($clientPhone ?? ''))),
                'jid'   => '',
            ]];
        }
        // E-mails de todos os clientes (para os attendees do evento Google).
        $clientEmails = array_values(array_filter(array_map(fn($c) => trim((string) $c['email']), $clients)));

        // E-mail do super admin (primeiro super_admin ativo)
        $db = Database::getInstance();
        $admin = $db->fetch("SELECT name, email FROM users WHERE role = 'super_admin' AND is_active = 1 AND email <> '' ORDER BY id ASC LIMIT 1");
        $adminEmail = $admin['email'] ?? null;

        // Reaproveita o link já gerado (no modal), se houver
        $meetLink = $meeting['meet_link'] ?? null;

        // Emails dos participantes internos da reunião
        $participantEmails = $this->model->getParticipantEmails($meetingId);

        // 1) Cria o evento no Google (se configurado e ainda não criado)
        $google = new GoogleCalendarApi();
        if ($createEvent && empty($meeting['google_event_id']) && $google->isConfigured()) {
            $attendees = array_values(array_unique(array_filter(
                array_merge([$adminEmail], $clientEmails, $participantEmails)
            )));
            $res = $google->createEvent([
                'title' => 'Reunião: ' . $meeting['title'],
                'description' => "Reunião comercial com {$clientName}." . ($meeting['notes'] ? "\n\n" . $meeting['notes'] : ''),
                'start' => $meetingAt,
                'durationMin' => 60,
                'timezone' => 'America/Sao_Paulo',
                'attendees' => $attendees,
            ]);
            if (!empty($res['success'])) {
                $meetLink = $res['meet_link'];
                $this->model->update($meetingId, [
                    'google_event_id' => $res['event_id'],
                    'meet_link' => $meetLink,
                ]);
            }
        }

        $whenFmt = date('d/m/Y \à\s H:i', strtotime($meetingAt));
        // Rótulo do botão conforme o tipo de link (Google Meet real x sala de vídeo do sistema).
        $meetLabel = VideoRoomRules::meetingButtonLabel($meetLink);

        // 2) E-mail personalizado (super admin + cliente)
        $emailBody = Mailer::template(
            'Convite de Reunião',
            "<p>Olá!</p>
             <p>Uma reunião foi agendada:</p>
             <p style='margin:6px 0;'><strong>Assunto:</strong> " . htmlspecialchars($meeting['title']) . "</p>
             <p style='margin:6px 0;'><strong>Cliente:</strong> " . htmlspecialchars($clientName) . "</p>
             <p style='margin:6px 0;'><strong>Data:</strong> {$whenFmt}</p>"
             . ($meetLink ? "<p style='text-align:center;margin:24px 0;'>
                    <a href='{$meetLink}' style='background:#00BFA6;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;display:inline-block;'>
                        {$meetLabel}
                    </a></p>
                    <p style='font-size:0.8rem;color:#888;word-break:break-all;'>Link: {$meetLink}</p>" : "")
             . "<p>Nos vemos lá!</p>"
        );
        // E-mail: super admin + TODOS os clientes (deduplicados).
        $emailRecipients = array_values(array_unique(array_filter(
            array_merge([$adminEmail], $clientEmails)
        )));
        $emailResults = [];
        foreach ($emailRecipients as $to) {
            $emailResults[$to] = $this->deliverInviteEmail($to, 'Convite de Reunião — ' . $meeting['title'], $emailBody);
        }

        // 3) WhatsApp para CADA cliente com telefone.
        $dateFmt = date('d/m/Y', strtotime($meetingAt));
        $timeFmt = date('H\hi', strtotime($meetingAt));
        $phoneResults = [];
        $results = [];
        foreach ($clients as $c) {
            $name = trim((string) $c['name']) ?: $clientName;
            $email = trim((string) $c['email']);
            $phone = preg_replace('/\D/', '', (string) $c['phone']);
            $emailError = $email === '' ? 'cliente sem e-mail cadastrado' : $emailResults[$email];
            $results[] = [
                'name' => $name,
                'email' => ['sent' => $emailError === '', 'to' => $email, 'reason' => $emailError],
                'whatsapp' => ['sent' => false, 'to' => $phone, 'reason' => 'cliente sem telefone cadastrado'],
            ];
            $i = count($results) - 1;
            if ($phone === '') continue;
            if (isset($phoneResults[$phone])) {
                $results[$i]['whatsapp'] = $phoneResults[$phone];
                continue;
            }
            $waMsg = "Olá, tudo bem?\n\n"
                . "Eu sou a Carla e faço parte da equipe da ON Solutions.\n"
                . "Estou entrando em contato para informar que sua reunião {$meeting['title']} está confirmada.\n\n"
                . "Será um prazer contar com a sua presença.\n\n"
                . "📅 Data: {$dateFmt}\n"
                . "🕐 Horário: {$timeFmt}"
                . ($meetLink ? "\n\n🔗 Link da reunião:\n{$meetLink}" : "");
            $waError = $this->deliverInviteWhatsapp($phone, $waMsg, $name, (string) ($c['jid'] ?? ''));
            $phoneResults[$phone] = $results[$i]['whatsapp'] = ['sent' => $waError === '', 'to' => $phone, 'reason' => $waError];
        }
        foreach ($results as $r) {
            if ($r['email']['sent'] && $r['whatsapp']['sent']) continue;
            Logger::warning('agenda: convite não chegou a todos os canais do cliente', ['meeting' => $meetingId,
                'email' => $r['email']['reason'], 'whatsapp' => $r['whatsapp']['reason']]);
        }
        return $results;
    }

    /** Envia o convite por e-mail. @return string '' = enviado; senão, o motivo */
    protected function deliverInviteEmail(string $to, string $subject, string $body): string
    {
        try {
            return Mailer::send($to, $subject, $body) ? '' : (Mailer::lastError() ?: 'falha no envio');
        } catch (\Throwable $e) {
            Logger::exception($e, ['ctx' => 'agenda/convite-email']);
            return 'falha no envio';
        }
    }

    /** Envia o convite por WhatsApp. @return string '' = enviado; senão, o motivo */
    protected function deliverInviteWhatsapp(string $phone, string $message, string $name, string $jid): string
    {
        try {
            return WhatsappNotifier::sendToPhone($phone, $message, $name, $jid ?: null) ? '' : (WhatsappNotifier::lastError() ?: 'falha no envio');
        } catch (\Throwable $e) {
            Logger::exception($e, ['ctx' => 'agenda/convite-whatsapp']);
            return 'falha no envio';
        }
    }

    // API: atualizar reunião
    public function update($id = null)
    {
        $this->requireModule('agenda');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);

        $meeting = $this->model->findById($id);
        if (!$meeting) $this->json(['error' => 'Reunião não encontrada'], 404);

        $user = $this->currentUser();
        $meetingType = $meeting['meeting_type'] ?? 'comercial';
        // 'interno' tem exatamente o mesmo comportamento de 'operacional' na edição.
        $isOperational = $meetingType === 'operacional' || $meetingType === 'interno';
        $isExternal = $meetingType === 'externo';
        $data = [];
        if (isset($_POST['title'])) $data['title'] = trim($_POST['title']);
        if (isset($_POST['assigned_to'])) $data['assigned_to'] = $_POST['assigned_to'] ?: null;
        if (isset($_POST['urgency']) && in_array($_POST['urgency'], AgendaRules::URGENCIES)) $data['urgency'] = $_POST['urgency'];
        if (isset($_POST['temperature'])) $data['temperature'] = AgendaRules::normalizeTemperature($_POST['temperature']);
        if (isset($_POST['status']) && AgendaRules::isValidStatus($_POST['status'])) $data['status'] = $_POST['status'];
        if (isset($_POST['meeting_at'])) $data['meeting_at'] = AgendaRules::normalizeMeetingAt($_POST['meeting_at']);
        if (isset($_POST['notes'])) $data['notes'] = trim($_POST['notes']) ?: null;
        // client_email escalar: o modal também envia client_email[] (array) para a
        // lista de clientes; aqui tratamos apenas o escalar (string). Quando vier
        // como array, a sincronização do e-mail principal ocorre em setClients abaixo.
        if (isset($_POST['client_email']) && !is_array($_POST['client_email'])) {
            $data['client_email'] = trim($_POST['client_email']) ?: null;
        }

        // auto_record: respeita a escolha do formulário para qualquer tipo.
        if (isset($_POST['auto_record'])) {
            $data['auto_record'] = AgendaRules::normalizeAutoRecord($_POST['auto_record']);
        }

        // Se convertida, salva quem fechou; se saiu de convertida, limpa
        if (isset($data['status'])) {
            if ($data['status'] === 'convertida' && !empty($_POST['closed_by'])) {
                $data['closed_by'] = intval($_POST['closed_by']);
            } elseif ($data['status'] !== 'convertida') {
                $data['closed_by'] = null;
            }
        }

        if (!empty($data)) $this->model->update($id, $data);

        // Propaga auto_record para a sala de vídeo ativa vinculada — garante
        // sincronia mesmo quando a sala foi criada antes do save da reunião.
        if (isset($data['auto_record'])) {
            try {
                Database::getInstance()->query(
                    "UPDATE video_rooms SET auto_record = ? WHERE meeting_id = ? AND status = 'active'",
                    [(int) $data['auto_record'], (int) $id]
                );
            } catch (\Throwable $e) { /* ignora */ }
        }

        // Atualiza participantes da equipe
        if (isset($_POST['participants'])) {
            $participantIds = array_filter(array_map('intval', $_POST['participants']));
            $this->model->setParticipants($id, $participantIds);
        }

        // Opção "Sala de vídeo do sistema" na edição: a sala criada no modal fica
        // vinculada por meeting_id, mas o link não é salvo aqui. Garante a sala
        // (reusa a vinculada ou cria) e o meet_link antes de qualquer reenvio.
        $currentLink = trim((string) ($meeting['meet_link'] ?? ''));
        $editMode = AgendaRules::resolveMeetingMode(
            $_POST['meeting_mode'] ?? '',
            $currentLink,
            VideoRoomRules::isNativeRoomLink($currentLink)
        );
        if (AgendaRules::needsSystemRoomLink($editMode, $currentLink)) {
            $editParticipantIds = array_map(fn($p) => (int) $p['id'], $this->model->getParticipants($id));
            $editAutoRecord = (int) ($data['auto_record'] ?? AgendaRules::normalizeAutoRecord($meeting['auto_record'] ?? 0));
            $this->createSystemVideoRoom($id, $user, $editParticipantIds, $editAutoRecord);
        }

        // Reunião comercial: atualiza os clientes múltiplos quando o modal os enviou.
        // O cliente principal (posição 0) também reflete no client_email escalar
        // (já tratado acima via $_POST['client_email'], quando enviado).
        if (!$isOperational && !$isExternal
            && (isset($_POST['client_contact_id']) || (isset($_POST['client_name']) && is_array($_POST['client_name'])))) {
            $this->ensureMeetingClientsSchema();
            $clients = $this->parseClients();
            if (!empty($clients)) {
                try { $this->model->setClients($id, $clients); } catch (\Throwable $e) { /* schema garantido */ }
                // Mantém os campos escalares sincronizados com o cliente principal.
                $primary = $clients[0];
                $escalar = [];
                if ($primary['contact_id']) $escalar['contact_id'] = (int) $primary['contact_id'];
                if ($primary['name']  !== '') $escalar['client_name']  = $primary['name'];
                if ($primary['phone'] !== '') $escalar['client_phone'] = $primary['phone'];
                if (is_array($_POST['client_email'] ?? null)) $escalar['client_email'] = $primary['email'] ?: null;
                elseif ($primary['email'] !== '') $escalar['client_email'] = $primary['email'];
                if (!empty($escalar)) { try { $this->model->update($id, $escalar); } catch (\Throwable $e) {} }
            }
        }

        // Reunião operacional: não mexe em briefing/Google. Só (re)notifica participantes
        // quando o usuário pediu explicitamente (checkbox de reenvio).
        if ($isOperational) {
            if (!empty($_POST['resend_notifications'])) {
                $this->notifyParticipants($id);
            }
            // Sincroniza a sala nativa com o auto_record atualizado.
            $autoRecordUpdated = (int)($data['auto_record'] ?? AgendaRules::normalizeAutoRecord($meeting['auto_record'] ?? 0));
            $this->syncNativeRoomLink($id, $autoRecordUpdated);
            $this->json(['success' => true, 'meeting' => $this->model->findById($id)]);
            return;
        }

        // Convite externo: atualiza os convidados externos e a preferência de
        // registro no Google Agenda; não usa briefing nem o fluxo comercial.
        if ($isExternal) {
            // Garante que as colunas/enum do convite externo existam (idempotente).
            $this->ensureExternalInviteSchema();
            if (isset($_POST['external_name']) || isset($_POST['external_email']) || isset($_POST['external_phone'])) {
                $guests = $this->parseExternalGuests();
                // Uma reunião externa precisa manter ao menos um convidado válido.
                // Se o usuário enviou os campos mas nenhum é válido, é erro (não
                // deixa esvaziar silenciosamente, como no create).
                if (empty($guests)) {
                    $this->json(['error' => 'Informe ao menos um convidado externo (nome + e-mail ou telefone).'], 400);
                }
                $this->model->update($id, ['external_guests' => json_encode($guests, JSON_UNESCAPED_UNICODE)]);
            }
            if (isset($_POST['register_google'])) {
                $this->model->update($id, ['register_google' => !empty($_POST['register_google']) ? 1 : 0]);
            }
            // (Re)gera o link do Google Agenda conforme a preferência atual.
            $this->prepareExternalGoogleLink($id);
            if (!empty($_POST['resend_notifications'])) {
                $this->notifyExternalGuests($id);
                $this->notifyParticipants($id);
            }
            $this->json(['success' => true, 'meeting' => $this->model->findById($id)]);
            return;
        }

        // Atualiza o briefing do cliente vinculado
        if (!empty($meeting['contact_id'])) {
            $this->saveBriefingFromPost($meeting['contact_id'], $user['id']);
        }

        // Se mudou a data e já existe evento no Google, atualiza o horário
        if (isset($data['meeting_at']) && !empty($meeting['google_event_id'])) {
            try {
                $g = new GoogleCalendarApi();
                if ($g->isConfigured()) $g->updateEventTime($meeting['google_event_id'], $data['meeting_at'], 60);
            } catch (\Throwable $e) { /* ignora */ }
        }
        // Se não havia evento e agora tem data, cria (e envia convites).
        // Mesma regra do create: só gera Meet quando a opção é "Google Meet".
        // Para a SALA DE VÍDEO do sistema (meet_link = /videocall/room/...) ou
        // "Nenhuma", não cria evento Google nem sobrescreve o link da sala.
        $existingLink = $meeting['meet_link'] ?? '';
        $linkIsNativeRoom = VideoRoomRules::isNativeRoomLink($existingLink);
        $meetingMode = AgendaRules::resolveMeetingMode($_POST['meeting_mode'] ?? '', $existingLink, $linkIsNativeRoom);
        $invite = null;
        if (!empty($data['meeting_at'])
            && AgendaRules::shouldCreateGoogleEvent($meetingMode, $meeting['google_event_id'] ?? '')) {
            $invite = AgendaRules::inviteSummary($this->createGoogleEventAndInvites($id));
        }

        // Se o status mudou para "cancelada" e há evento no Google, remove o evento se solicitado
        if (isset($data['status']) && $data['status'] === 'cancelada' && !empty($meeting['google_event_id'])) {
            if (!empty($_POST['delete_google_event'])) {
                $notify = !empty($_POST['notify_participants']);
                try {
                    $g = new GoogleCalendarApi();
                    if ($g->isConfigured()) {
                        $g->deleteEvent($meeting['google_event_id'], $notify);
                    }
                    $this->model->update($id, ['google_event_id' => null, 'meet_link' => null]);
                } catch (\Throwable $e) { /* ignora */ }
            }
        }

        $this->json(['success' => true, 'meeting' => $this->model->findById($id), 'invite' => $invite]);
    }

    // API: verifica se a integração Google está configurada/funcionando
    public function googleStatus()
    {
        $this->requireModule('agenda');
        $google = new GoogleCalendarApi();
        $this->json(['configured' => $google->isConfigured()]);
    }

    // Dashboard de Performance Comercial
    public function dashboard()
    {
        $this->requireModule('performance_comercial');
        $user = $this->currentUser();

        // Filtros de período (padrão: mês atual)
        $startDate = $_GET['start'] ?? date('Y-m-01');
        $endDate = $_GET['end'] ?? date('Y-m-t');

        // Se for comercial, vê apenas os próprios dados
        $filterUserId = null;
        if ($user['role'] !== 'super_admin') {
            // Apenas super_admin vê todos; demais veem só o próprio
            $filterUserId = $user['id'];
        } elseif (!empty($_GET['user_id'])) {
            $filterUserId = intval($_GET['user_id']);
        }

        // Métricas de reuniões por usuário
        $meetingStats = $this->model->getPerformanceStats($startDate, $endDate, $filterUserId);
        $uniqueContacts = $this->model->getUniqueContactsByUser($startDate, $endDate, $filterUserId);

        // Métricas de mensagens WhatsApp
        $msgModel = new WhatsappMessage();
        $messageStats = $msgModel->getMessageStatsByUser($startDate, $endDate, $filterUserId);
        $responseStats = $msgModel->getContactResponseStats($startDate, $endDate, $filterUserId);

        // Métricas de e-mail: por RESPONSÁVEL (dono do lead), a mesma fonte do
        // Dashboard CRM. Antes só contava o espelho do histórico, creditado ao
        // dono da conta de envio, o que subcontava a captação automática e
        // creditava o envio a quem só tem a conta de e-mail.
        // E-mail sem responsável fica no user_id 0 e entra na linha "Outros".
        $emailModel = new EmailProspection();
        $emailStats = $emailModel->getStatsByOwner($startDate, $endDate, $filterUserId);

        // Leads da prospecção, nas mesmas fontes das telas Prospecção automática,
        // Sequências e Dashboard CRM (ver ProspectingMetrics).
        $prospMetrics = new ProspectingMetrics();
        $leadsCaptured = $prospMetrics->leadsCaptured($startDate, $endDate, $filterUserId);
        $seqEnrolled = $prospMetrics->seqEnrollments($startDate, $endDate, $filterUserId);
        $leadsNew = $prospMetrics->leadsNew($startDate, $endDate, $filterUserId);

        // Métricas de fechamento (próprio vs terceiros)
        $closingStats = $this->model->getClosingStats($startDate, $endDate, $filterUserId);

        // Lista de usuários comerciais (para filtro no admin)
        $userModel = new User();
        $comerciais = $userModel->getByRoles(CommercialDashboardRules::FILTER_ROLES);

        // Administradores/equipe técnica só entram no comparativo quando pedido.
        $includeTeam = $user['role'] === 'super_admin' && !empty($_GET['incluir_equipe']);

        // Monta dados consolidados por usuário para a tabela comparativa.
        // Inclui TODAS as fontes no union (inclusive closingStats e uniqueContacts),
        // senão um usuário que só fechou negócios para outros (closed_for_others)
        // ou só tem contatos únicos sumiria da tabela e o crédito seria perdido.
        $tableData = [];
        $allUserIds = array_unique(array_merge(
            array_keys($meetingStats),
            array_keys($messageStats),
            array_keys($responseStats),
            array_keys($emailStats),
            array_keys($closingStats),
            array_keys($uniqueContacts),
            array_keys($leadsCaptured),
            array_keys($seqEnrolled),
            array_keys($leadsNew)
        ));
        // user_id 0 = sem responsável: não é uma pessoa, entra só na linha "Outros".
        $allUserIds = array_values(array_filter($allUserIds, fn($id) => (int) $id > 0));
        $unownedRow = [
            'user_id' => CommercialDashboardRules::OTHERS_ID,
            'emails_sent' => $emailStats[0]['sent'] ?? 0,
            'emails_sent_sequence' => $emailStats[0]['sent_sequence'] ?? 0,
            'emails_sent_manual' => $emailStats[0]['sent_manual'] ?? 0,
            'emails_untracked' => $emailStats[0]['untracked'] ?? 0,
            'emails_replied' => $emailStats[0]['replied'] ?? 0,
            'emails_failed' => $emailStats[0]['failed'] ?? 0,
            'emails_total' => $emailStats[0]['total'] ?? 0,
            'emails_unique_contacts' => $emailStats[0]['unique_contacts'] ?? 0,
            'leads_captured' => $leadsCaptured[0] ?? 0,
            'seq_enrolled' => $seqEnrolled[0] ?? 0,
            'leads_new' => $leadsNew[0] ?? 0,
        ];

        // Buscar nomes de todos os usuários envolvidos para evitar "Usuário #ID"
        $userNames = [];
        $userRoles = [];
        if (!empty($allUserIds)) {
            $db = Database::getInstance();
            $placeholders = implode(',', array_fill(0, count($allUserIds), '?'));
            $nameRows = $db->fetchAll("SELECT id, name, role FROM users WHERE id IN ($placeholders)", array_values($allUserIds));
            foreach ($nameRows as $nr) {
                $userNames[$nr['id']] = $nr['name'];
                $userRoles[(int) $nr['id']] = $nr['role'];
            }
        }

        foreach ($allUserIds as $uid) {
            $ms = $meetingStats[$uid] ?? [];
            $msg = $messageStats[$uid] ?? ['sent' => 0, 'received' => 0, 'contacts_messaged' => 0];
            $resp = $responseStats[$uid] ?? ['contacted' => 0, 'replied' => 0, 'no_reply' => 0];
            $em = ($emailStats[$uid] ?? []) + ['sent' => 0, 'sent_sequence' => 0, 'sent_manual' => 0, 'untracked' => 0,
                'replied' => 0, 'failed' => 0, 'total' => 0, 'unique_contacts' => 0];
            $cl = $closingStats[$uid] ?? ['closed_self' => 0, 'closed_by_others' => 0, 'closed_for_others' => 0];
            $tableData[] = [
                'user_id' => $uid,
                'user_name' => $ms['user_name'] ?? $userNames[$uid] ?? 'Usuário #' . $uid,
                'total_meetings' => $ms['total'] ?? 0,
                'agendada' => ($ms['agendada'] ?? 0) + ($ms['a_agendar'] ?? 0),
                'confirmada' => $ms['confirmada'] ?? 0,
                'realizada' => $ms['realizada'] ?? 0,
                'convertida' => $ms['convertida'] ?? 0,
                'remarcada' => $ms['remarcada'] ?? 0,
                'cancelada' => $ms['cancelada'] ?? 0,
                'closed_self' => $cl['closed_self'],
                'closed_by_others' => $cl['closed_by_others'],
                'closed_for_others' => $cl['closed_for_others'],
                'unique_contacts' => $uniqueContacts[$uid] ?? 0,
                'messages_sent' => $msg['sent'],
                'messages_received' => $msg['received'],
                'contacts_messaged' => $msg['contacts_messaged'],
                'contacts_contacted' => $resp['contacted'],
                'contacts_replied' => $resp['replied'],
                'contacts_no_reply' => $resp['no_reply'],
                'emails_sent' => $em['sent'],
                'emails_sent_sequence' => $em['sent_sequence'],
                'emails_sent_manual' => $em['sent_manual'],
                'emails_untracked' => $em['untracked'],
                'emails_replied' => $em['replied'],
                'emails_failed' => $em['failed'],
                'emails_total' => $em['total'],
                'emails_unique_contacts' => $em['unique_contacts'],
                'leads_captured' => $leadsCaptured[$uid] ?? 0,
                'seq_enrolled' => $seqEnrolled[$uid] ?? 0,
                'leads_new' => $leadsNew[$uid] ?? 0,
            ];
        }

        // Só a equipe comercial (ou a pessoa escolhida no filtro) aparece por nome.
        // O resto (administradores, equipe técnica, sem responsável) vira a linha
        // "Outros", para o total fechar com o Dashboard CRM, Sequências e Prospecção.
        $allRows = array_merge($tableData, [$unownedRow]);
        $tableData = CommercialDashboardRules::visibleRows($tableData, $userRoles, $filterUserId, $includeTeam);
        $othersRow = CommercialDashboardRules::othersRow($allRows, $tableData, $filterUserId);
        $totals = CommercialDashboardRules::totals($tableData, $othersRow);

        // Ordena por total de conversões (desc)
        usort($tableData, fn($a, $b) => $b['convertida'] <=> $a['convertida']);

        // Série mensal (gráfico) — cobre o período filtrado (mínimo 6 meses para
        // manter a leitura de tendência) e as mesmas pessoas da tabela.
        $trendMonths = $this->monthsBetween($startDate, $endDate);
        $trend = $this->model->getMonthlyTrend(
            max(6, $trendMonths), $filterUserId, $endDate,
            $filterUserId ? null : CommercialDashboardRules::visibleUserIds($tableData)
        );

        // Blocos do Dashboard CRM nesta mesma tela (leads, valores, e-mails, WhatsApp),
        // da mesma pessoa do filtro: os leads em que ela é a responsável (OwnerScope).
        // Sem pessoa (admin vendo a equipe), são todos os leads, como no total com "Outros".
        (new CrmBoard())->processFollowUps(); // como ao abrir o Dashboard CRM
        $crmOwnerId = $filterUserId ? (int) $filterUserId : null;
        $crmPeriod = CommercialDashboardRules::crmPeriod((string) $startDate, (string) $endDate, date('Y-m-d'));
        $crm = (new CrmDashboardReport())->build($crmOwnerId, $crmPeriod);

        $this->view('agenda/dashboard', [
            'crm' => $crm,
            'user' => $user,
            'tableData' => $tableData,
            'othersRow' => $othersRow,
            'totals' => $totals,
            'trend' => $trend,
            'comerciais' => $comerciais,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'filterUserId' => $filterUserId,
            'isAdmin' => $user['role'] === 'super_admin',
            'includeTeam' => $includeTeam,
            'periodPresets' => CommercialDashboardRules::periodPresets(),
        ]);
    }

    // API: gerar o link do Google Meet ANTES de salvar (garante o link)
    public function generateMeet()
    {
        $this->requireModule('agenda');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);

        $google = new GoogleCalendarApi();
        if (!$google->isConfigured()) {
            $this->json(['error' => 'Google Agenda não configurado. Adicione as credenciais em Configurações.'], 400);
        }

        $title = trim($_POST['title'] ?? '') ?: 'Reunião';
        $meetingAt = !empty($_POST['meeting_at']) ? str_replace('T', ' ', $_POST['meeting_at']) : null;
        if (!$meetingAt) $this->json(['error' => 'Informe a data e o horário da reunião.'], 400);

        $user = $this->currentUser();
        $db = Database::getInstance();
        $admin = $db->fetch("SELECT email FROM users WHERE role = 'super_admin' AND is_active = 1 AND email <> '' ORDER BY id ASC LIMIT 1");
        $attendees = array_filter([$admin['email'] ?? null, trim($_POST['client_email'] ?? '')]);

        // Emails dos participantes selecionados no modal
        $participantIds = array_filter(array_map('intval', $_POST['participants'] ?? []));
        if (!empty($participantIds)) {
            $userModel = new User();
            foreach ($participantIds as $pid) {
                $pu = $userModel->findById($pid);
                if (!empty($pu['email'])) $attendees[] = $pu['email'];
            }
        }
        $attendees = array_values(array_unique(array_filter($attendees)));

        $res = $google->createEvent([
            'title' => 'Reunião: ' . $title,
            'description' => trim($_POST['notes'] ?? ''),
            'start' => $meetingAt,
            'durationMin' => 60,
            'timezone' => 'America/Sao_Paulo',
            'attendees' => $attendees,
        ]);

        if (empty($res['success'])) {
            $this->json(['error' => $res['error'] ?? 'Falha ao gerar o link do Meet.'], 400);
        }

        // Se estiver editando uma reunião existente, já vincula o evento
        $meetingId = !empty($_POST['meeting_id']) ? intval($_POST['meeting_id']) : null;
        if ($meetingId && $this->model->findById($meetingId)) {
            $this->model->update($meetingId, ['google_event_id' => $res['event_id'], 'meet_link' => $res['meet_link']]);
        }

        $this->json([
            'success' => true,
            'event_id' => $res['event_id'],
            'meet_link' => $res['meet_link'],
            'html_link' => $res['html_link'] ?? null,
        ]);
    }

    // API: mudar status (drag-and-drop no Kanban)
    public function updateStatus($id = null)
    {
        $this->requireModule('agenda');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);

        $status = $_POST['status'] ?? '';
        if (!in_array($status, AgendaMeeting::$statuses)) $this->json(['error' => 'Status inválido'], 400);

        // Valida a existência da reunião (evita "sucesso" falso para ID inexistente).
        $meeting = $this->model->findById($id);
        if (!$meeting) $this->json(['error' => 'Reunião não encontrada'], 404);

        // Não permite arrastar para "convertida" sem informar quem fechou — deve usar o modal
        if ($status === 'convertida') {
            $this->json(['error' => 'Para marcar como convertida, abra a reunião e informe quem fechou o negócio.'], 400);
        }

        $this->model->updateStatus($id, $status, intval($_POST['position'] ?? 0));
        $this->json(['success' => true]);
    }

    // API: excluir reunião
    public function delete($id = null)
    {
        $this->requireModule('agenda');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);

        $meeting = $this->model->findById($id);
        if (!$meeting) $this->json(['error' => 'Reunião não encontrada'], 404);

        // Reunião de série: "this" (só esta), "following" (esta e as próximas) ou "all".
        $series = $this->model->getSeries($meeting['recurrence_group'] ?? null);
        $ids = RecurrenceSeriesRules::scopeIds($series, (int) $id, (string) ($_POST['scope'] ?? 'this'));
        $googleIds = [];
        foreach ($series as $s) $googleIds[(int) $s['id']] = $s['google_event_id'] ?? null;
        $googleIds[(int) $id] = $meeting['google_event_id'] ?? null;

        // Se há evento no Google Calendar e o usuário pediu para remover (vale para cada reunião excluída)
        if (!empty($_POST['delete_google_event'])) {
            $notify = !empty($_POST['notify_participants']);
            $google = null;
            foreach ($ids as $meetingId) {
                $eventId = $googleIds[$meetingId] ?? null;
                if (empty($eventId)) continue;
                try {
                    $google = $google ?? new GoogleCalendarApi();
                    if ($google->isConfigured()) {
                        $google->deleteEvent($eventId, $notify);
                    }
                } catch (\Throwable $e) { /* ignora erro na remoção do evento */ }
            }
        }

        foreach ($ids as $meetingId) {
            $this->model->delete($meetingId);
        }
        $this->json(['success' => true, 'deleted' => count($ids)]);
    }

    // ===================================================================
    // Sala de vídeo do sistema (nativa) vinculada à reunião
    // ===================================================================

    /**
     * Cria uma sala de vídeo do sistema (video_rooms) vinculada à reunião, se
     * ainda não houver uma sala ativa vinculada. Reaproveita o mesmo model usado
     * pela videochamada (VideoRoom), com link público por token.
     *
     * Regras:
     *  - visibility: 'public' (entra pelo link) ou 'private' (entrada aprovada).
     *  - Em sala privada, o criador e os participantes internos viram admins.
     *  - Salva o link público em agenda_meetings.meet_link quando ainda não há um
     *    link de Meet definido, para a reunião ter um "link de entrada".
     *
     * @return array|null Dados da sala criada (ou existente), ou null em falha.
     */
    private function createSystemVideoRoom($meetingId, $user, array $participantIds = [], int $autoRecord = 0)
    {
        try {
            $meeting = $this->model->findById($meetingId);
            if (!$meeting) return null;

            $videoModel = new VideoRoom();

            // Evita duplicar: se já há sala ativa vinculada a esta reunião, reusa
            // (e garante que o link dela esteja em meet_link, se ainda vazio).
            $existing = Database::getInstance()->fetch(
                "SELECT * FROM video_rooms WHERE meeting_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1",
                [$meetingId]
            );
            if ($existing) {
                $this->fillMeetLinkFromRoom($meeting, $existing['token']);
                return $existing;
            }

            $visibility = AgendaRules::normalizeVideoVisibility($_POST['video_visibility'] ?? 'public');
            $max = AgendaRules::clampVideoMaxParticipants($_POST['video_max_participants'] ?? 15);
            $allowPresentation = (($_POST['video_allow_presentation'] ?? '1') === '0') ? 0 : 1;
            // Gravação automática: usa o campo da sala quando enviado; senão, a
            // escolha da reunião recebida pelo chamador.
            $autoRecord = VideoRoomRules::normalizeAutoRecord($_POST['video_auto_record'] ?? $autoRecord);

            $token = $videoModel->create([
                'title' => $meeting['title'],
                'created_by' => $user['id'],
                'company_id' => $this->activeCompanyId(),
                'meeting_id' => (int) $meetingId,
                'max_participants' => $max,
                'allow_recording' => 1,
                'auto_record' => $autoRecord,
                'allow_presentation' => $allowPresentation,
                'status' => 'active',
                'visibility' => $visibility,
                'expires_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
            ]);

            $room = $videoModel->findByToken($token);
            if (!$room) return null;

            // Sala privada: criador + participantes internos + administradores
            // escolhidos no modal (video_admins[]) são administradores.
            if ($visibility === 'private') {
                // Participantes e video_admins vêm do formulário: passam por
                // internalUserIds, para cliente nunca virar administrador.
                $adminIds = $this->internalUserIds(array_merge($participantIds, (array) ($_POST['video_admins'] ?? [])));
                $adminIds[] = (int) $user['id'];
                $adminIds = array_values(array_unique(array_filter(array_map('intval', $adminIds))));
                $videoModel->setAdmins($room['id'], $adminIds);
            }

            // Se a reunião ainda não tem um link de entrada (Meet), usa o link da sala.
            $this->fillMeetLinkFromRoom($meeting, $token);

            return $room;
        } catch (\Throwable $e) {
            if (class_exists('Logger')) {
                Logger::error('createSystemVideoRoom falhou', ['meeting_id' => $meetingId, 'error' => $e->getMessage()]);
            }
            return null;
        }
    }

    /**
     * Filtra uma lista de ids vinda do formulário para apenas usuários internos
     * existentes (os mesmos papéis oferecidos no modal). Ids de cliente ou
     * inexistentes são descartados.
     *
     * @return int[]
     */
    private function internalUserIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) return [];
        $roles = ['super_admin', 'attendant', 'developer', 'analyst', 'comercial', 'marketing', 'whatsapp_agent'];
        $rows = Database::getInstance()->fetchAll(
            'SELECT id FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
            . ' AND role IN (' . implode(',', array_fill(0, count($roles), '?')) . ')',
            array_merge($ids, $roles)
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /**
     * Grava em meet_link a URL pública da sala (token) quando a reunião ainda
     * não tem link de entrada. Nunca sobrescreve um link existente.
     */
    private function fillMeetLinkFromRoom(array $meeting, $token)
    {
        if (!empty($meeting['meet_link']) || empty($token)) return;
        $publicUrl = rtrim((string) Config::get('app_public_url'), '/') ?: rtrim(baseUrl(''), '/');
        try {
            $this->model->update($meeting['id'], ['meet_link' => $publicUrl . '/videocall/room/' . $token]);
        } catch (\Throwable $e) { /* ignora */ }
    }

    /**
     * Reunião sem link de entrada, mas com sala do sistema ativa já vinculada
     * (meeting_id): recupera o link dessa sala para meet_link. Não cria sala.
     * Usado antes de (re)enviar convites, para não mandá-los sem o link.
     */
    private function fillMeetLinkFromLinkedRoom($meetingId)
    {
        try {
            $meeting = $this->model->findById($meetingId);
            if (!$meeting || !empty($meeting['meet_link'])) return;
            $room = Database::getInstance()->fetch(
                "SELECT token FROM video_rooms WHERE meeting_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1",
                [(int) $meetingId]
            );
            if ($room) $this->fillMeetLinkFromRoom($meeting, $room['token']);
        } catch (\Throwable $e) { /* ignora: não interrompe o envio */ }
    }

    // API: cria (ou recupera) a sala de vídeo do sistema para uma reunião existente.
    public function videoRoom($id = null)
    {
        $this->requireModule('agenda');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);

        $meeting = $this->model->findById($id);
        if (!$meeting) $this->json(['error' => 'Reunião não encontrada'], 404);

        $user = $this->currentUser();
        $participantIds = array_map(fn($p) => (int) $p['id'], $this->model->getParticipants($id));

        // Propaga auto_record da reunião para a sala (caso ainda não exista sala).
        $autoRecord = AgendaRules::normalizeAutoRecord($meeting['auto_record'] ?? 0);
        $room = $this->createSystemVideoRoom($id, $user, $participantIds, $autoRecord);
        if (!$room) $this->json(['error' => 'Não foi possível criar a sala de vídeo.'], 500);

        $publicUrl = rtrim((string) Config::get('app_public_url'), '/') ?: rtrim(baseUrl(''), '/');
        $this->json([
            'success' => true,
            'token' => $room['token'],
            'url' => $publicUrl . '/videocall/room/' . $room['token'],
            'visibility' => $room['visibility'] ?? 'public',
        ]);
    }

    // ===== Helpers =====

    /**
     * Se o meet_link da reunião aponta para uma sala nativa do sistema,
     * garante que essa sala tenha meeting_id e auto_record sincronizados.
     * Cobre o caso em que a sala foi criada no modal antes do save da reunião
     * (ficando com meeting_id = NULL e auto_record = 0 no banco).
     */
    private function syncNativeRoomLink($meetingId, $autoRecord)
    {
        try {
            $meeting = $this->model->findById($meetingId);
            if (!$meeting || empty($meeting['meet_link'])) return;
            if (!VideoRoomRules::isNativeRoomLink($meeting['meet_link'])) return;

            // Extrai o token do link: /videocall/room/{token}
            if (!preg_match('#/videocall/room/([A-Za-z0-9]+)#', $meeting['meet_link'], $m)) return;
            $token = $m[1];

            Database::getInstance()->query(
                "UPDATE video_rooms SET meeting_id = ?, auto_record = ? WHERE token = ?",
                [(int) $meetingId, (int) $autoRecord, $token]
            );
        } catch (\Throwable $e) { /* ignora — não interrompe o fluxo */ }
    }

    private function saveBriefingFromPost($contactId, $userId)    {
        // Só grava se algum campo de briefing foi enviado
        $keys = ['need', 'main_pain', 'current_solution', 'expected_goal', 'urgency', 'investment_range',
                 'decision_level', 'lead_temperature', 'lead_source', 'main_objection', 'next_step', 'notes'];
        $data = [];
        foreach ($keys as $k) {
            if (isset($_POST['bf_' . $k])) $data[$k] = trim($_POST['bf_' . $k]) ?: null;
        }
        if (empty($data)) return;
        // lead_temperature precisa ser válido ou null
        if (isset($data['lead_temperature']) && !in_array($data['lead_temperature'], ['frio','morno','quente'])) {
            $data['lead_temperature'] = null;
        }
        $this->contactModel->saveBriefing($contactId, $data, $userId);
    }

    private function notify($userId, $title, $message)
    {
        try {
            Database::getInstance()->insert('notifications', [
                'user_id' => $userId, 'title' => $title, 'message' => $message, 'type' => 'system',
            ]);
        } catch (\Throwable $e) { /* ignora */ }
    }

    /**
     * Quantidade de meses (inclusivos) entre duas datas Y-m-d. Usado para o
     * gráfico de tendência cobrir o período filtrado. Retorna ao menos 1.
     */
    private function monthsBetween($startDate, $endDate)
    {
        $s = strtotime((string) $startDate);
        $e = strtotime((string) $endDate);
        if (!$s || !$e || $e < $s) {
            return 1;
        }
        $months = (int) date('Y', $e) * 12 + (int) date('n', $e)
                - ((int) date('Y', $s) * 12 + (int) date('n', $s)) + 1;
        return max(1, $months);
    }
}
