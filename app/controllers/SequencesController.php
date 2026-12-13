<?php

/**
 * CRM → Sequências de E-mail.
 * CRUD + editor visual + inscrição de leads + follow-up engine.
 *
 * Rotas (controller/metodo):
 *   sequences                    -> lista
 *   sequences/edit/{id}          -> editor visual (novo se id ausente)
 *   sequences/save               -> POST (cria/atualiza definição + grafo)
 *   sequences/delete/{id}        -> POST
 *   sequences/duplicate/{id}     -> POST (copia fluxo + configurações, sem os leads)
 *   sequences/scanBounces        -> POST (procura e-mails devolvidos e tira os leads das sequências)
 *   sequences/detail/{id}        -> JSON (participantes/stats)
 *   sequences/progress/{id}      -> JSON (acompanhamento legível do estado de cada lead)
 *   sequences/summary/{id}       -> JSON (resumo do WhatsApp: grupos, falhas e como resolver)
 *   sequences/requeue/{id}       -> POST (refaz o WhatsApp de quem ganhou telefone ou falhou por motivo já resolvido)
 *   sequences/addLeads           -> POST (inscreve leads por contact_ids[])
 *   sequences/removeLead         -> POST (participant_id)
 *   sequences/leadsForSelect      -> JSON (leads com e-mail, para o seletor)
 */
class SequencesController extends Controller
{
    private $roles = ['super_admin', 'comercial'];
    private $model;

    public function __construct()
    {
        $this->model = new EmailSequence();
    }

    public function index()
    {
        $this->requireRole($this->roles);
        $user = $this->currentUser();

        // Quebra-galho MANUAL: o seletor "Executar agora" desta aba lista as
        // CAMPANHAS de Prospecção Automática (Apollo). Ele imita o botão "Executar
        // campanha" da tela de Prospecção, porém disparado manualmente (sem cron):
        // faz a captação da campanha e depois avança a sequência ligada a ela.
        $campaigns = [];
        try {
            $campaigns = Database::getInstance()->fetchAll(
                "SELECT c.id, c.name, c.is_active, c.lead_source, c.sequence_id, s.name AS sequence_name
                 FROM apollo_campaigns c
                 LEFT JOIN email_sequences s ON c.sequence_id = s.id
                 ORDER BY c.is_active DESC, c.name ASC"
            );
        } catch (\Throwable $e) {
            $campaigns = [];
        }

        // Andamento real de cada sequência (WhatsApp enviados, esperando a vez, falhas...).
        $sequences = $this->model->all();
        $seqStats = [];
        foreach ($sequences as $s) {
            try {
                $st = SequenceStats::forSequence((int) $s['id']);
                $seqStats[(int) $s['id']] = $st + ['headline' => SequenceStats::headline($st), 'window' => SequenceStats::windowLabel($st['config'])];
            } catch (\Throwable $e) {
                Logger::error('SequencesController::index stats', ['sequence' => $s['id'], 'error' => $e->getMessage()]);
            }
        }

        $this->view('sequences/index', [
            'user' => $user,
            'sequences' => $sequences,
            'seqStats' => $seqStats,
            'campaigns' => $campaigns,
        ]);
    }

    /**
     * Resumo do andamento da sequência (números, motivos e dicas), em JSON.
     * GET sequences/summary/{id}
     */
    public function summary($id = null)
    {
        $this->requireRole($this->roles);
        if (!$id) $this->json(['error' => 'ID obrigatório'], 400);
        if (!$this->model->findById($id)) $this->json(['error' => 'Sequência não encontrada'], 404);
        $this->json($this->summaryPayload((int) $id));
    }

    /** Números + frase + dicas + janela de envio, no formato que as telas usam. */
    private function summaryPayload(int $id): array
    {
        $st = SequenceStats::forSequence($id);
        // Grupos (sem sobreposição) com nome e explicação, na ordem de exibição.
        $groups = [];
        foreach (SequenceBuckets::ORDER as $key) {
            $groups[] = [
                'key' => $key,
                'label' => SequenceBuckets::LABELS[$key],
                'help' => SequenceBuckets::HELP[$key],
                'count' => (int) ($st['buckets'][$key] ?? 0),
                'leads' => $st['bucket_leads'][$key] ?? [],
            ];
        }
        return [
            'stats' => $st,
            'groups' => $groups,
            'headline' => SequenceStats::headline($st),
            'hints' => SequenceStats::hints($st),
            'window' => SequenceStats::windowLabel($st['config']),
        ];
    }

    /**
     * REFAZER o WhatsApp de leads que continuam na sequência e não receberam a mensagem:
     *  - scope=phone_late: o WhatsApp foi pulado por falta de telefone e o telefone chegou depois;
     *  - scope=problem: o envio falhou por configuração/instabilidade que já foi resolvida.
     * Eles voltam para a fila e saem no ritmo normal (janela, intervalo e limite diário).
     * POST sequences/requeue/{id}  scope=phone_late|problem
     */
    public function requeue($id = null)
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        $seq = $this->model->findById($id);
        if (!$seq) $this->json(['error' => 'Sequência não encontrada'], 404);
        if (empty($seq['is_active'])) $this->json(['error' => 'A sequência está inativa. Ative-a antes de refazer os envios.'], 422);

        $scope = (string) ($_POST['scope'] ?? '');
        if (!in_array($scope, ['phone_late', 'problem'], true)) $this->json(['error' => 'Escolha o que refazer.'], 422);

        $ids = SequenceStats::requeueCandidates((int) $id, $scope);
        if (!$ids) $this->json(['error' => 'Nenhum lead para refazer agora.'], 422);

        $r = (new SequenceEngine())->requeueWhatsapp(
            $ids,
            $scope === 'phone_late' ? 'phone' : 'retry',
            $scope === 'phone_late' ? 'WhatsApp refeito manualmente: o telefone chegou depois.' : 'WhatsApp refeito manualmente depois de resolver o problema.'
        );
        $this->json([
            'success' => true,
            'requeued' => $r['requeued'],
            'skipped' => $r['skipped'],
            'message' => $r['requeued'] . ' lead(s) voltaram para a fila. Eles recebem no ritmo normal da sequência (intervalo entre envios, dias e horários permitidos).',
        ]);
    }

    public function edit($id = null)
    {
        $this->requireRole($this->roles);
        $user = $this->currentUser();
        $seq = $id ? $this->model->findById($id) : null;

        $db = Database::getInstance();
        $accounts = $db->fetchAll("SELECT id, email, display_name FROM email_accounts WHERE is_active = 1 ORDER BY email");
        // Instâncias de WhatsApp para a "conta de envio" de WhatsApp (espelha email_accounts).
        $whatsappInstances = $db->fetchAll("SELECT id, instance_name, display_name, connection_status FROM whatsapp_instances ORDER BY is_default DESC, display_name ASC");
        // Colunas de todos os boards (para o nó "mover card"), com board para agrupar
        $columns = $db->fetchAll(
            "SELECT col.id, col.name, col.board_id, b.name AS board_name
             FROM crm_columns col JOIN crm_boards b ON col.board_id = b.id
             WHERE b.is_active = 1 ORDER BY b.name, col.position"
        );
        // Etiquetas existentes no CRM (para o dropdown do bloco "tag")
        $labels = $db->fetchAll("SELECT id, name, color FROM whatsapp_labels ORDER BY name");

        // Outras sequências (bloco "Conexão de sequência" e destino após e-mail devolvido)
        $otherSeqs = $db->fetchAll(
            "SELECT id, name, COALESCE(channel_type, 'email') AS channel_type, is_active FROM email_sequences" . ($id ? " WHERE id <> " . (int)$id : "") . " ORDER BY name"
        );

        $this->view('sequences/edit', [
            'user' => $user,
            'sequence' => $seq,
            'accounts' => $accounts,
            'whatsappInstances' => $whatsappInstances,
            'columns' => $columns,
            'labels' => $labels,
            'sequencesList' => $otherSeqs,
        ]);
    }

    /**
     * Executa a sequência em MODO TESTE para um lead: roda o fluxo inteiro na hora
     * (pula esperas, ignora janela/limite) e registra as etapas nos logs.
     * POST sequences/runTest/{sequenceId}  body: contact_id (opcional; usa o 1º participante ativo se ausente)
     */
    public function runTest($sequenceId = null)
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$sequenceId) $this->json(['error' => 'Requisição inválida'], 400);
        @set_time_limit(120);

        $db = Database::getInstance();
        $seq = $this->model->findById($sequenceId);
        if (!$seq) $this->json(['error' => 'Sequência não encontrada'], 404);

        $engine = new SequenceEngine();
        $user = $this->currentUser();

        // Descobre o participante alvo: contact_id informado, ou o 1º da sequência.
        $contactId = !empty($_POST['contact_id']) ? intval($_POST['contact_id']) : null;
        $participant = null;
        if ($contactId) {
            $participant = $db->fetch("SELECT * FROM sequence_participants WHERE sequence_id = ? AND contact_id = ?", [$sequenceId, $contactId]);
            if (!$participant) {
                // Inscreve o contato para o teste
                $enroll = $engine->enroll($sequenceId, $contactId, $user['id']);
                if (empty($enroll['success'])) $this->json(['error' => $enroll['error'] ?? 'Não foi possível inscrever o lead.'], 400);
                $participant = $db->fetch("SELECT * FROM sequence_participants WHERE id = ?", [$enroll['participant_id']]);
            }
        } else {
            $participant = $db->fetch("SELECT * FROM sequence_participants WHERE sequence_id = ? ORDER BY id ASC LIMIT 1", [$sequenceId]);
        }

        if (!$participant) $this->json(['error' => 'Nenhum lead nesta sequência. Adicione um lead antes de testar.'], 400);

        $result = $engine->runTest($participant['id']);

        // Registra o teste no log de prospecção (aparece na aba "Logs de execução")
        try {
            $stepsTxt = [];
            foreach (($result['steps'] ?? []) as $s) {
                $stepsTxt[] = ($s['node'] ?? '?') . '→' . ($s['result'] ?? $s['error'] ?? '');
            }
            $final = $result['final'] ?? [];
            Database::getInstance()->insert('apollo_prospecting_log', [
                'campaign_id' => null,
                'contact_id' => $participant['contact_id'],
                'action' => 'test_run',
                'detail' => 'Teste manual da sequência "' . $seq['name'] . '". Status final: '
                    . ($final['status'] ?? '?') . ($final['stop_reason'] ? ' (' . $final['stop_reason'] . ')' : '')
                    . ($final['ab_variant'] ? ' | A/B: ' . $final['ab_variant'] : '')
                    . ' | Etapas: ' . implode(', ', $stepsTxt),
            ]);
        } catch (\Throwable $e) { /* silencioso */ }

        $this->json($result);
    }

    /**
     * DISPARO MANUAL (apenas para teste na BETA): processa AGORA os participantes
     * elegíveis, reutilizando exatamente o mesmo motor do cron
     * (SequenceEngine::processDue). NÃO duplica lógica, NÃO altera o cron nem o motor
     * — é só um gatilho manual equivalente ao passo de processamento do runSequences.
     * Em produção, o cron continua chamando /cron/runSequences normalmente.
     * POST sequences/runNow
     */
    public function runNow()
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        @set_time_limit(300);

        // Disparo MANUAL para o processo que o cron executaria, ESCOPADO À SEQUÊNCIA
        // selecionada. Reproduz os passos do cron, sem lógica paralela nem acelerada:
        //   1) Detecção de respostas → CronController::detectReplies (== /cron/runSequences)
        //   2) Avanço da sequência   → SequenceEngine::processDue (== /cron/runSequences)
        // O caminho por campanha Apollo (campaign_id) é OPCIONAL/legado: se enviado,
        // roda a captação antes; o uso normal do botão é por SEQUÊNCIA (sequence_id).
        $sequenceId = !empty($_POST['sequence_id']) ? intval($_POST['sequence_id']) : null;
        $campaignId = !empty($_POST['campaign_id']) ? intval($_POST['campaign_id']) : null;

        $out = ['success' => true];

        // 1) Captação da campanha (se uma campanha foi escolhida)
        if ($campaignId) {
            $db = Database::getInstance();
            $camp = $db->fetch("SELECT * FROM apollo_campaigns WHERE id = ?", [$campaignId]);
            if (!$camp) $this->json(['error' => 'Campanha não encontrada.'], 404);

            // Apollo só é obrigatório quando a fonte é Apollo (Meus Leads não consome API).
            if (($camp['lead_source'] ?? 'apollo') !== 'my_leads') {
                $apollo = new ApolloApi();
                if (!$apollo->isConfigured()) $this->json(['error' => 'Apollo não configurado.'], 400);
            }

            // DISPARO MANUAL (quebra-galho): imita EXATAMENTE o botão "Executar
            // campanha" da Prospecção Automática. Diferente do cron (runDueCampaign),
            // aqui forçamos a captação AGORA — ignorando a janela de horário e o
            // "pular por meta atingida" — usando runCampaign direto, com o mesmo
            // cálculo de alvo do botão da Prospecção (meta diária menos o já captado
            // hoje, com mínimo de 1). Assim o clique sempre capta, como esperado.
            $already = 0;
            try {
                $r = $db->fetch(
                    "SELECT COUNT(*) t FROM apollo_prospecting_log WHERE campaign_id=? AND action='enrolled' AND DATE(created_at)=CURDATE()",
                    [$campaignId]
                );
                $already = (int) ($r['t'] ?? 0);
            } catch (\Throwable $e) {}
            $target = max(1, (int) $camp['daily_target'] - $already);

            $prospecting = new ApolloProspectingService();
            $out['prospecting'] = $prospecting->runCampaign($camp, $target);

            // A campanha define qual sequência avançar em seguida.
            if (!$sequenceId && !empty($camp['sequence_id'])) {
                $sequenceId = (int) $camp['sequence_id'];
            }
            $out['scope'] = 'campanha #' . $campaignId . ($sequenceId ? (' + sequência #' . $sequenceId) : '');
        } else {
            $out['scope'] = $sequenceId ? ('sequência #' . $sequenceId) : 'todas as sequências';
        }

        // 2) Detecção de respostas (IMAP) — mesmo passo e método do cron, na MESMA
        // ordem do runSequences (detecta respostas ANTES de avançar, para interromper
        // follow-ups de quem já respondeu). Reutiliza CronController::detectReplies().
        try {
            $out['replies_detected'] = (new CronController())->detectReplies();
        } catch (\Throwable $e) {
            Logger::error('runNow detectReplies', ['error' => $e->getMessage()]);
            $out['replies_detected'] = 0;
            $out['replies_error'] = $e->getMessage();
        }

        // 3) Avanço da sequência (mesmo motor do cron). Escopado quando houver sequência.
        if ($sequenceId) {
            $seq = $this->model->findById($sequenceId);
            if (!$seq) $this->json(['error' => 'Sequência não encontrada.'], 404);
        }
        // Disparo MANUAL: força a execução ignorando APENAS a janela de horário/fim
        // de semana (manualForce=true), para que o clique do usuário execute o
        // primeiro bloco agora em vez de reagendar. Limite diário e demais regras
        // do motor permanecem. O cron continua chamando processDue sem esse flag.
        // O 4º argumento (&$details) coleta um resumo LEGÍVEL por participante para
        // que a resposta do disparo manual seja compreensível (não só contadores).
        $engine = new SequenceEngine();
        $details = [];
        $out['engine'] = $engine->processDue(200, $sequenceId, true, $details);
        $out['participants'] = $details;

        // Visão de acompanhamento pós-execução (estado atual de cada lead), quando
        // o disparo foi escopado a uma sequência — alimenta a tela "Acompanhar estado".
        if ($sequenceId) {
            $prog = $engine->progress($sequenceId);
            if (empty($prog['error'])) $out['progress'] = $prog;
        }

        // LOG (aparece no painel de logs do servidor): registra a ROTA do disparo
        // manual e o resultado agregado, para rastrear execuções e identificar erros.
        $eng = $out['engine'] ?? [];
        Logger::info('sequences/runNow disparo manual', [
            'route' => 'sequences/runNow',
            'user_id' => $this->currentUser()['id'] ?? null,
            'scope' => $out['scope'] ?? null,
            'sequence_id' => $sequenceId,
            'campaign_id' => $campaignId,
            'replies_detected' => $out['replies_detected'] ?? null,
            'engine' => [
                'processed' => $eng['processed'] ?? 0,
                'sent' => $eng['sent'] ?? 0,
                'skipped' => $eng['skipped'] ?? 0,
                'finished' => $eng['finished'] ?? 0,
                'errors' => $eng['errors'] ?? 0,
            ],
        ]);

        $this->json($out);
    }

    public function save()
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);

        $user = $this->currentUser();
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        if ($name === '') $this->json(['error' => 'Informe o nome da sequência.'], 400);

        // Valida o grafo JSON
        $graphRaw = $_POST['graph'] ?? '';
        $graph = json_decode($graphRaw, true);
        if ($graphRaw !== '' && $graph === null) $this->json(['error' => 'Grafo inválido.'], 400);

        $channelType = in_array($_POST['channel_type'] ?? '', ['email', 'whatsapp', 'mixed'], true)
            ? $_POST['channel_type'] : 'email';

        $data = [
            'name' => $name,
            'description' => trim($_POST['description'] ?? '') ?: null,
            'channel_type' => $channelType,
            'email_account_id' => !empty($_POST['email_account_id']) ? intval($_POST['email_account_id']) : null,
            'whatsapp_instance_id' => !empty($_POST['whatsapp_instance_id']) ? intval($_POST['whatsapp_instance_id']) : null,
            'graph' => $graphRaw !== '' ? json_encode($graph, JSON_UNESCAPED_UNICODE) : null,
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'daily_limit' => max(1, intval($_POST['daily_limit'] ?? 100)),
            'window_start' => $_POST['window_start'] ?? '08:00:00',
            'window_end' => $_POST['window_end'] ?? '18:00:00',
            'send_weekends' => !empty($_POST['send_weekends']) ? 1 : 0,
        ];
        // Intervalo variável entre WhatsApps (migration 175). Sem a coluna, não grava.
        if (array_key_exists('wa_gap_min_minutes', $_POST) && SchemaInfo::hasColumn('email_sequences', 'wa_gap_min_minutes')) {
            [$gapMin, $gapMax] = WhatsappPacingRules::normalize($_POST['wa_gap_min_minutes'], $_POST['wa_gap_max_minutes'] ?? null);
            $data['wa_gap_min_minutes'] = $gapMin;
            $data['wa_gap_max_minutes'] = $gapMax;
        }
        // Ritmo de envio de e-mail (migration 184). Sem a coluna, não grava.
        if (array_key_exists('email_batch_size', $_POST) && SchemaInfo::hasColumn('email_sequences', 'email_batch_size')) {
            [$bSize, $bInterval] = EmailPacingRules::normalize($_POST['email_batch_size'], $_POST['email_batch_interval_minutes'] ?? null);
            $data['email_batch_size'] = $bSize;
            $data['email_batch_interval_minutes'] = $bInterval;
        }
        // Destino quando o e-mail do lead voltar (migration 184): só mista/WhatsApp,
        // porque sequência só de e-mail não aceita lead com e-mail devolvido.
        if (array_key_exists('bounce_target_sequence_id', $_POST) && SchemaInfo::hasColumn('email_sequences', 'bounce_target_sequence_id')) {
            $target = (int) $_POST['bounce_target_sequence_id'];
            if ($target > 0) {
                if ($id && $target === $id) $this->json(['error' => 'A sequência de destino após e-mail devolvido não pode ser a própria sequência.'], 400);
                $t = Database::getInstance()->fetch("SELECT COALESCE(channel_type, 'email') AS channel_type FROM email_sequences WHERE id = ?", [$target]);
                if (!$t) $this->json(['error' => 'Sequência de destino após e-mail devolvido não encontrada.'], 400);
                if ($t['channel_type'] === 'email') $this->json(['error' => 'A sequência de destino após e-mail devolvido precisa ser mista ou de WhatsApp: uma sequência só de e-mail não aceita lead com e-mail devolvido.'], 400);
            }
            $data['bounce_target_sequence_id'] = $target > 0 ? $target : null;
        }
        // Lead respondeu → atividade "Responder o cliente" (migration 176).
        if (array_key_exists('reply_creates_activity', $_POST) && SchemaInfo::hasColumn('email_sequences', 'reply_creates_activity')) {
            $data['reply_creates_activity'] = !empty($_POST['reply_creates_activity']) ? 1 : 0;
        }

        // Trava: salvar um grafo sem os blocos onde há leads parados deixaria esses
        // leads sem caminho (bug do Fluxo 1 LRV). Exige confirmação explícita.
        if ($id && $graphRaw !== '' && empty($_POST['confirm_orphans'])) {
            $rows = Database::getInstance()->fetchAll(
                "SELECT current_node FROM sequence_participants
                 WHERE sequence_id = ? AND status IN ('active','paused') AND current_node IS NOT NULL",
                [$id]
            );
            $orphans = SequenceGraphRules::orphanedPositions(array_column($rows, 'current_node'), $graph);
            if ($orphans) {
                $total = array_sum($orphans);
                $this->json([
                    'error' => 'orphans',
                    'orphans_total' => $total,
                    'message' => $total . ' lead(s) estão parados em blocos que você removeu ou recolou. '
                        . 'Se salvar assim, eles ficam PAUSADOS (não recebem os próximos passos) até serem reposicionados. '
                        . 'Dica: para mover blocos, arraste em vez de recortar/colar.',
                ], 409);
            }
        }

        if ($id) {
            $this->model->update($id, $data);
        } else {
            $data['created_by'] = $user['id'];
            $id = $this->model->create($data);
        }
        $this->json(['success' => true, 'id' => $id]);
    }

    public function delete($id = null)
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        $this->model->delete($id);
        $this->json(['success' => true]);
    }

    /**
     * Revê as últimas mensagens das caixas de e-mail atrás de e-mails devolvidos
     * (endereço não existe) e tira esses leads das sequências.
     * super_admin: todas as caixas; comercial: as caixas vinculadas a ele.
     * POST sequences/scanBounces
     */
    public function scanBounces()
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        @set_time_limit(240);

        $user = $this->currentUser();
        $accModel = new EmailAccount();
        $accounts = ($user['role'] ?? '') === 'super_admin'
            ? array_filter($accModel->getAll(), fn($a) => !empty($a['is_active']))
            : $accModel->getByUser($user['id']);
        $accounts = array_values(array_filter($accounts, fn($a) => !empty($a['imap_host'])));
        if (!$accounts) $this->json(['error' => 'Nenhuma caixa de e-mail com recebimento (IMAP) configurado para você.'], 400);

        $r = (new EmailBounceScanner())->scan($accounts, 300);
        Logger::info('sequences/scanBounces', [
            'user_id' => $user['id'] ?? null, 'accounts' => $r['accounts'], 'checked' => $r['checked'],
            'bounces' => count($r['bounces']), 'errors' => count($r['errors']),
        ]);
        $this->json(['success' => true] + $r);
    }

    /**
     * Duplica a sequência inteira (fluxo + configurações). Os leads não vão junto.
     * POST sequences/duplicate/{id}
     */
    public function duplicate($id = null)
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        $newId = $this->model->duplicate((int) $id, $this->currentUser()['id'] ?? null);
        if (!$newId) $this->json(['error' => 'Sequência não encontrada'], 404);
        $copy = $this->model->findById($newId);
        $this->json(['success' => true, 'id' => $newId, 'name' => $copy['name'] ?? '']);
    }

    public function detail($id = null)
    {
        $this->requireRole($this->roles);
        if (!$id) $this->json(['error' => 'ID obrigatório'], 400);
        $seq = $this->model->findById($id);
        if (!$seq) $this->json(['error' => 'Sequência não encontrada'], 404);
        $seq['graph'] = json_decode($seq['graph'] ?? '{}', true);
        $this->json([
            'sequence' => $seq,
            'participants' => $this->model->participants($id),
            'stats' => $this->model->stats($id),
        ]);
    }

    /**
     * ACOMPANHAR ESTADO: visão legível do andamento de cada lead da sequência
     * (etapa atual, última etapa, próxima etapa, status e "aguardar até").
     * Somente leitura — usada pela tela de acompanhamento que atualiza sozinha.
     * GET sequences/progress/{id}
     */
    public function progress($id = null)
    {
        $this->requireRole($this->roles);
        if (!$id) $this->json(['error' => 'ID obrigatório'], 400);
        $seq = $this->model->findById($id);
        if (!$seq) $this->json(['error' => 'Sequência não encontrada'], 404);

        $data = (new SequenceEngine())->progress((int) $id);
        if (!empty($data['error'])) $this->json(['error' => $data['error']], 404);

        $stats = $this->model->stats($id);
        $this->json([
            'sequence' => $data['sequence'],
            'participants' => $data['participants'],
            'stats' => $stats,
            'summary' => $this->summaryPayload((int) $id),
            'server_now' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * TICK (auto-avanço pela tela): quebra-galho da BETA para substituir o cron
     * enquanto o "Acompanhar estado" está aberto. AVANÇA a sequência (processa os
     * participantes cujo tempo de espera já venceu) e devolve o estado atualizado,
     * no MESMO formato do progress(). É LEVE de propósito: usa só
     * SequenceEngine::processDue escopado a esta sequência — NÃO faz captação de
     * campanha nem detecção de respostas por IMAP (isso continua no runNow/cron).
     * Sem manualForce: respeita a janela de horário como o cron faria.
     * POST sequences/tick/{id}
     */
    public function tick($id = null)
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        @set_time_limit(120);

        $seq = $this->model->findById($id);
        if (!$seq) $this->json(['error' => 'Sequência não encontrada'], 404);

        // Avança APENAS esta sequência (mesmo motor do cron, sem forçar janela).
        $engine = new SequenceEngine();
        $engineStats = $engine->processDue(200, (int) $id);

        // Estado atualizado após o avanço (idêntico ao progress()).
        $data = $engine->progress((int) $id);
        if (!empty($data['error'])) $this->json(['error' => $data['error']], 404);

        $stats = $this->model->stats($id);
        $this->json([
            'sequence' => $data['sequence'],
            'participants' => $data['participants'],
            'stats' => $stats,
            'summary' => $this->summaryPayload((int) $id),
            'engine' => $engineStats,
            'server_now' => date('Y-m-d H:i:s'),
        ]);
    }

    public function addLeads()
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);

        $sequenceId = intval($_POST['sequence_id'] ?? 0);
        $ids = $_POST['contact_ids'] ?? [];
        if (is_string($ids)) $ids = array_filter(explode(',', $ids));
        if (!$sequenceId || empty($ids)) $this->json(['error' => 'Selecione a sequência e ao menos um lead.'], 400);

        $engine = new SequenceEngine();
        $user = $this->currentUser();
        $ok = 0; $errors = [];
        foreach ($ids as $cid) {
            $r = $engine->enroll($sequenceId, intval($cid), $user['id']);
            if (!empty($r['success'])) $ok++;
            elseif (!empty($r['error'])) $errors[] = $r['error'];
        }
        $this->json(['success' => true, 'enrolled' => $ok, 'errors' => array_values(array_unique($errors))]);
    }

    public function removeLead()
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);
        $participantId = intval($_POST['participant_id'] ?? 0);
        if (!$participantId) $this->json(['error' => 'ID obrigatório'], 400);

        $db = Database::getInstance();
        $p = $db->fetch("SELECT contact_id FROM sequence_participants WHERE id = ?", [$participantId]);
        $db->update('sequence_participants', [
            'status' => 'stopped', 'stop_reason' => 'manual', 'finished_at' => date('Y-m-d H:i:s'), 'next_run_at' => null,
        ], 'id = ?', [$participantId]);
        $this->json(['success' => true]);
    }

    /** Leads com e-mail cadastrado (para o seletor de inscrição). */
    public function leadsForSelect()
    {
        $this->requireRole($this->roles);
        $rows = Database::getInstance()->fetchAll(
            "SELECT id, COALESCE(contact_name, push_name) AS name, lead_email
             FROM whatsapp_contacts
             WHERE lead_email IS NOT NULL AND lead_email <> '' AND COALESCE(is_group,0)=0
               AND COALESCE(unsubscribed,0)=0 AND COALESCE(email_bounced,0)=0
             ORDER BY name ASC LIMIT 500"
        );
        $this->json(['leads' => $rows]);
    }

    // ============ Templates ============

    /** Lista de templates (JSON). GET sequences/templates?channel= */
    public function templates()
    {
        $this->requireRole($this->roles);
        $channel = in_array($_GET['channel'] ?? '', ['email', 'whatsapp', 'linkedin']) ? $_GET['channel'] : null;
        $this->json(['templates' => (new MessageTemplate())->all($channel)]);
    }

    /** Cria/atualiza um template. POST sequences/saveTemplate */
    public function saveTemplate()
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->json(['error' => 'Método inválido'], 405);

        $user = $this->currentUser();
        $id = intval($_POST['id'] ?? 0);
        // Mesma validação/limpeza da tela de Templates (prospection/templates).
        $data = MessageTemplate::normalizeInput($_POST);
        if (isset($data['error'])) $this->json(['error' => $data['error']], 400);
        $model = new MessageTemplate();
        if ($id) {
            $model->update($id, $data);
        } else {
            $data['created_by'] = $user['id'];
            $id = $model->create($data);
        }
        $this->json(['success' => true, 'id' => $id]);
    }

    /** Exclui um template. POST sequences/deleteTemplate/{id} */
    public function deleteTemplate($id = null)
    {
        $this->requireRole($this->roles);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$id) $this->json(['error' => 'Requisição inválida'], 400);
        (new MessageTemplate())->delete($id);
        $this->json(['success' => true]);
    }
}
