<?php

/**
 * Ferramentas do MCP: consultas de cards e reuniões, sempre com a permissão do dono
 * do token. Nenhuma altera dados. O que a pessoa não pode ver responde como "não
 * encontrado", para não revelar que existe.
 */
class HelpdeskMcpTools
{
    public const TRANSCRIPT_PART = 20000;
    private const MAX_LIMIT = 50;

    private $db;
    private $cards;
    private $rooms;
    private $user;
    /** @var callable|null fn(array $user, string $tool, array $args, int $results, bool $ok) */
    private $log;
    /** @var array|null empresas liberadas; null = todas */
    private $companies;
    private $count = 0;

    public function __construct(array $user, ?callable $log = null)
    {
        $this->db = Database::getInstance();
        $this->cards = new PlanningCard();
        $this->rooms = new VideoRoom();
        $this->user = $user;
        $this->log = $log;
        $this->companies = PlanningCard::getUserAllowedCompanies($user['id'], $user['role']);
    }

    // ------------------------------------------------------------ catálogo

    private function all(): array
    {
        $text = fn(string $d) => ['type' => 'string', 'description' => $d];
        $int = fn(string $d) => ['type' => 'integer', 'description' => $d];
        $limit = ['type' => 'integer', 'description' => 'Quantos trazer (padrão 20, máximo 50).', 'minimum' => 1, 'maximum' => self::MAX_LIMIT];
        $page = ['type' => 'integer', 'description' => 'Página, a partir de 1.', 'minimum' => 1];
        $company = $text('Nome (ou parte do nome) ou número da empresa/cliente.');
        return [
            'listar_empresas' => ['planning', 'Lista as empresas (clientes) visíveis, com o número de cada uma.', ['texto' => $text('Parte do nome.')], []],
            'buscar_cards' => ['planning', 'Busca cards (demandas) do planejamento por palavras do título, da descrição ou dos comentários, e por empresa, status ou responsável.', [
                'texto' => $text('Palavras que precisam aparecer no card. Um número busca o card com esse número.'), 'empresa' => $company,
                'status' => ['type' => 'string', 'enum' => array_keys(PlanningScheduleRules::STATUS_LABELS), 'description' => 'Sem status, traz os ativos e os concluídos, menos os arquivados.'],
                'responsavel' => $text('Nome (ou parte) do responsável.'), 'limite' => $limit, 'pagina' => $page,
            ], []],
            'consultar_card' => ['planning', 'Mostra um card completo: descrição, tarefas, comentários, histórico, anexos e mensagens da demanda.', ['id' => $int('Número do card.')], ['id']],
            'cards_relacionados' => ['planning', 'Lista os cards ligados a um card: predecessor, dependentes e os da mesma empresa com título parecido.', ['id' => $int('Número do card.')], ['id']],
            'buscar_reunioes' => ['videocall', 'Busca reuniões gravadas por palavras do título, do resumo ou da transcrição, por empresa e por período.', [
                'texto' => $text('Palavras que precisam aparecer.'), 'empresa' => $company,
                'de' => $text('Data inicial (AAAA-MM-DD).'), 'ate' => $text('Data final (AAAA-MM-DD).'), 'limite' => $limit, 'pagina' => $page,
            ], []],
            'consultar_reuniao' => ['videocall', 'Mostra o resumo, a minuta, os participantes e o link da gravação de uma reunião.', ['id' => $int('Número da gravação, vindo de buscar_reunioes.')], ['id']],
            'consultar_transcricao' => ['videocall', 'Lê a transcrição de uma reunião, em partes, com o minuto de cada fala.', ['id' => $int('Número da gravação.'), 'parte' => $int('Parte, a partir de 1.')], ['id']],
            'buscar_mencoes' => [null, 'Procura um termo exato em cards, comentários e transcrições e devolve os trechos com a origem. Útil para achar regras combinadas.', [
                'texto' => $text('Termo ou frase.'), 'empresa' => $company, 'limite' => $limit,
            ], ['texto']],
            'historico_cliente' => ['planning', 'Resume um cliente: cards abertos, últimos concluídos e últimas reuniões gravadas.', ['empresa' => $company], ['empresa']],
        ];
    }

    private function can(?string $module): bool
    {
        return $module === null || Permissions::canAccess($this->user['role'], $module);
    }

    public function has(string $name): bool
    {
        $t = $this->all()[$name] ?? null;
        return $t !== null && $this->can($t[0]);
    }

    /** Definições no formato do MCP, só com o que o papel pode usar. */
    public function definitions(): array
    {
        $out = [];
        foreach ($this->all() as $name => [$module, $desc, $props, $required]) {
            if (!$this->can($module)) continue;
            $schema = ['type' => 'object', 'properties' => $props, 'additionalProperties' => false];
            if ($required) $schema['required'] = $required;
            $out[] = ['name' => $name, 'description' => $desc, 'inputSchema' => $schema,
                'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false]];
        }
        return $out;
    }

    /** Executa e registra. Retorna ['ok' => bool, 'text' => string]. */
    public function call(string $name, array $args): array
    {
        $this->count = 0;
        try {
            foreach ($this->all()[$name][3] as $req) {
                if (!isset($args[$req]) || trim((string) (is_scalar($args[$req]) ? $args[$req] : '')) === '') throw new \InvalidArgumentException("Informe \"{$req}\".");
            }
            $method = lcfirst(str_replace('_', '', ucwords($name, '_')));
            $out = ['ok' => true, 'text' => $this->$method($args)];
        } catch (\InvalidArgumentException $e) {
            $out = ['ok' => false, 'text' => $e->getMessage()];
        } catch (\Throwable $e) {
            Logger::error('mcp: ' . $name, ['error' => $e->getMessage()]);
            $out = ['ok' => false, 'text' => 'Erro interno ao consultar o helpdesk.'];
        }
        if ($this->log) {
            try { ($this->log)($this->user, $name, $args, $this->count, $out['ok']); }
            catch (\Throwable $e) { Logger::error('mcp: registro', ['error' => $e->getMessage()]); }
        }
        return $out;
    }

    // ------------------------------------------------------------ cards

    private function listarEmpresas(array $a): string
    {
        [$where, $p] = $this->companyScope('c.id', false);
        $sql = "SELECT c.id, c.name FROM companies c WHERE {$where}";
        foreach ($this->words($a) as $w) { $sql .= ' AND c.name LIKE ?'; $p[] = $w; }
        $rows = $this->db->fetchAll($sql . ' ORDER BY c.name LIMIT 300', $p);
        $this->count = count($rows);
        return $rows ? implode("\n", array_map(fn($r) => "{$r['id']} — {$r['name']}", $rows)) : 'Nenhuma empresa encontrada.';
    }

    private function buscarCards(array $a): string
    {
        [$where, $p] = $this->companyScope('pc.company_id');
        $text = trim((string) ($a['texto'] ?? ''));
        if (ctype_digit(ltrim($text, '#'))) {
            $where .= ' AND (pc.id = ? OR pc.ticket_id = ?)';
            array_push($p, (int) ltrim($text, '#'), (int) ltrim($text, '#'));
        } else {
            foreach ($this->words($a) as $w) {
                $where .= ' AND (pc.title LIKE ? OR pc.description LIKE ? OR EXISTS (SELECT 1 FROM planning_comments k WHERE k.card_id = pc.id AND k.message LIKE ?))';
                array_push($p, $w, $w, $w);
            }
        }
        if ($ids = $this->companyFilter($a)) { $where .= ' AND pc.company_id IN (' . implode(',', $ids) . ')'; }
        if (!empty($a['status'])) { $where .= ' AND pc.status = ?'; $p[] = (string) $a['status']; }
        elseif ($text === '' || !ctype_digit(ltrim($text, '#'))) $where .= " AND pc.status <> 'archived'";
        if (!empty($a['responsavel'])) { $where .= ' AND u.name LIKE ?'; $p[] = $this->like((string) $a['responsavel']); }

        [$limit, $offset] = $this->paging($a);
        $rows = $this->cardRows($where, $p, 'pc.updated_at DESC, pc.id DESC', $limit + 1, $offset);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $this->count = count($rows);
        if (!$rows) return 'Nenhum card encontrado.';
        return $this->wrap(implode("\n", array_map([$this, 'cardLine'], $rows))) . ($more ? "\n\nHá mais resultados: peça a próxima página." : '');
    }

    private function consultarCard(array $a): string
    {
        $c = $this->card((int) $a['id']);
        $id = (int) $c['id'];
        $this->count = 1;
        $date = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '—';
        $head = ["Card #{$id}", 'Link: ' . baseUrl('planning?card=' . $id), 'Empresa: ' . ($c['company_name'] ?: '—'),
            'Status: ' . PlanningScheduleRules::statusLabel($c['status']), 'Prioridade: ' . $c['priority'],
            'Responsável: ' . ($c['assigned_name'] ?: '—'), 'Técnico: ' . ($c['technical_name'] ?: '—'),
            'Início: ' . $date($c['start_date']) . ' · Fim: ' . $date($c['end_date']) . ' · Prazo: ' . $date($c['due_date'])];
        foreach (['pr_number' => 'PR', 'branch_name' => 'Branch', 'branch_name_2' => 'Branch 2'] as $k => $l) if (!empty($c[$k])) $head[] = "{$l}: {$c[$k]}";
        if ($c['ticket_id']) $head[] = "Demanda de origem: #{$c['ticket_id']}";

        $body = ["TÍTULO: {$c['title']}", "DESCRIÇÃO:\n" . ($this->text($c['description']) ?: '(vazia)')];
        $section = function (string $title, array $lines) use (&$body) {
            if ($lines) $body[] = "{$title}:\n" . implode("\n", $lines);
        };
        $section('TAREFAS', array_map(fn($t) => ($t['is_completed'] ? '[x] ' : '[ ] ') . $t['title'] . ($t['description'] ? ' — ' . $this->text($t['description']) : ''), $this->cards->getTasks($id)));
        $section('COMENTÁRIOS', array_map(fn($m) => $this->said($m), $this->cards->getComments($id)));
        if ($c['ticket_id'] && Permissions::canAccess($this->user['role'], 'tickets')) {
            $msgs = $this->db->fetchAll('SELECT m.message, m.created_at, u.name AS user_name FROM ticket_messages m LEFT JOIN users u ON u.id = m.user_id WHERE m.ticket_id = ? ORDER BY m.id DESC LIMIT 100', [$c['ticket_id']]);
            $section('MENSAGENS DA DEMANDA', array_map(fn($m) => $this->said($m), array_reverse($msgs)));
        }
        $section('ANEXOS', array_map(fn($f) => $f['file_name'] . ' — ' . baseUrl($f['file_path']), $this->cards->getAttachments($id)));
        $section('HISTÓRICO (mais recente primeiro)', array_map(
            fn($h) => date('d/m/Y H:i', strtotime($h['created_at'])) . ' ' . ($h['user_name'] ?: 'Sistema') . ": {$h['field']}: "
                . PlanningScheduleRules::plainText($h['old_value'], 200) . ' → ' . PlanningScheduleRules::plainText($h['new_value'], 200),
            array_slice($this->cards->getHistory($id), 0, 40)
        ));
        return implode("\n", $head) . "\n\n" . $this->wrap(implode("\n\n", $body));
    }

    private function cardsRelacionados(array $a): string
    {
        $c = $this->card((int) $a['id']);
        [$scope, $p] = $this->companyScope('pc.company_id');
        $groups = [];
        if ($c['predecessor_id']) $groups['Predecessor'] = $this->cardRows("{$scope} AND pc.id = ?", [...$p, $c['predecessor_id']], 'pc.id', 1);
        $groups['Dependentes'] = $this->cardRows("{$scope} AND pc.predecessor_id = ?", [...$p, $c['id']], 'pc.id', 30);
        if ($c['company_id']) {
            // Parecidos: duas palavras relevantes do título em comum (ou a única, se só houver uma).
            $words = array_slice(array_values(array_unique(array_filter(
                preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($c['title'])),
                fn($w) => mb_strlen($w) >= 4
            ))), 0, 8);
            if ($words) {
                $score = implode(' + ', array_fill(0, count($words), '(pc.title LIKE ?)'));
                $likes = array_map([$this, 'like'], $words);
                $groups['Mesma empresa, título parecido'] = $this->cardRows(
                    "{$scope} AND pc.company_id = ? AND pc.id <> ? AND ({$score}) >= ?",
                    [...$p, $c['company_id'], $c['id'], ...$likes, min(2, count($words))], 'pc.updated_at DESC', 15
                );
            }
        }
        $out = [];
        foreach (array_filter($groups) as $title => $rows) {
            $this->count += count($rows);
            $out[] = "{$title}:\n" . implode("\n", array_map([$this, 'cardLine'], $rows));
        }
        return $out ? $this->wrap(implode("\n\n", $out)) : 'Nenhum card relacionado.';
    }

    // ------------------------------------------------------------ reuniões

    private function buscarReunioes(array $a): string
    {
        [$where, $p] = $this->recordingScope();
        foreach ($this->words($a) as $w) {
            $where .= ' AND (rm.title LIKE ? OR r.summary LIKE ? OR r.minutes LIKE ? OR r.transcript LIKE ?)';
            array_push($p, $w, $w, $w, $w);
        }
        if ($ids = $this->companyFilter($a)) $where .= ' AND rm.company_id IN (' . implode(',', $ids) . ')';
        foreach (['de' => ['>=', ' 00:00:00'], 'ate' => ['<=', ' 23:59:59']] as $k => [$op, $time]) {
            if (empty($a[$k])) continue;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $a[$k])) throw new \InvalidArgumentException("Use AAAA-MM-DD em \"{$k}\".");
            $where .= " AND r.created_at {$op} ?";
            $p[] = $a[$k] . $time;
        }
        [$limit, $offset] = $this->paging($a);
        $rows = $this->recordingRows($where, $p, $limit + 1, $offset);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $this->count = count($rows);
        if (!$rows) return 'Nenhuma reunião gravada encontrada.';
        return $this->wrap(implode("\n", array_map([$this, 'recordingLine'], $rows))) . ($more ? "\n\nHá mais resultados: peça a próxima página." : '');
    }

    private function consultarReuniao(array $a): string
    {
        $r = $this->recording((int) $a['id']);
        $this->count = 1;
        $status = ['done' => 'pronta', 'processing' => 'em andamento', 'error' => 'falhou'][$r['transcribe_status']] ?? 'não feita';
        $head = [$this->recordingLine($r), 'Gravação: ' . baseUrl('videocall/recording/' . $r['token']), "Transcrição: {$status}"
            . ($r['transcript'] ? ' (' . $this->parts($r['transcript']) . ' parte(s) em consultar_transcricao)' : '')];
        $body = [];
        if ($r['meeting_id']) {
            $m = $this->db->fetch('SELECT title, client_name, notes, meeting_at FROM agenda_meetings WHERE id = ?', [$r['meeting_id']]);
            if ($m) $body[] = "REUNIÃO NA AGENDA: {$m['title']} · cliente: " . ($m['client_name'] ?: '—') . ($m['notes'] ? "\n" . $this->text($m['notes']) : '');
        }
        if ($s = $this->summaryText($r['summary'])) $body[] = "RESUMO:\n{$s}";
        if (!empty($r['minutes'])) $body[] = "MINUTA:\n" . $this->text($r['minutes']);
        if (!$body) $body[] = 'Ainda sem resumo nem minuta.';
        return implode("\n", $head) . "\n\n" . $this->wrap(implode("\n\n", $body));
    }

    private function consultarTranscricao(array $a): string
    {
        $r = $this->recording((int) $a['id']);
        $text = (string) $r['transcript'];
        if ($text === '') throw new \InvalidArgumentException('Esta reunião ainda não tem transcrição.');
        $total = $this->parts($text);
        $part = max(1, (int) ($a['parte'] ?? 1));
        if ($part > $total) throw new \InvalidArgumentException("A transcrição tem {$total} parte(s).");
        $this->count = 1;
        return "Parte {$part} de {$total}\n" . $this->wrap(mb_substr($text, ($part - 1) * self::TRANSCRIPT_PART, self::TRANSCRIPT_PART));
    }

    // ------------------------------------------------------------ cruzadas

    private function buscarMencoes(array $a): string
    {
        $term = trim((string) $a['texto']);
        if (mb_strlen($term) < 3) throw new \InvalidArgumentException('Use pelo menos 3 letras.');
        $like = $this->like($term);
        [$limit] = $this->paging($a);
        $ids = $this->companyFilter($a);
        $out = [];
        if ($this->can('planning')) {
            [$scope, $p] = $this->companyScope('pc.company_id');
            if ($ids) $scope .= ' AND pc.company_id IN (' . implode(',', $ids) . ')';
            $rows = $this->db->fetchAll("SELECT pc.id, pc.title, pc.description FROM planning_cards pc WHERE {$scope} AND (pc.title LIKE ? OR pc.description LIKE ?) ORDER BY pc.updated_at DESC LIMIT {$limit}", [...$p, $like, $like]);
            foreach ($rows as $r) $out[] = "[card #{$r['id']}] {$r['title']}: " . $this->snippet($this->text($r['description']), $term);
            $rows = $this->db->fetchAll("SELECT k.message, k.created_at, u.name, pc.id, pc.title FROM planning_comments k JOIN planning_cards pc ON pc.id = k.card_id LEFT JOIN users u ON u.id = k.user_id WHERE {$scope} AND k.message LIKE ? ORDER BY k.id DESC LIMIT {$limit}", [...$p, $like]);
            foreach ($rows as $r) $out[] = "[comentário no card #{$r['id']} {$r['title']}, {$r['name']}, " . date('d/m/Y', strtotime($r['created_at'])) . '] ' . $this->snippet($this->text($r['message']), $term);
        }
        if ($this->can('videocall')) {
            [$scope, $p] = $this->recordingScope();
            if ($ids) $scope .= ' AND rm.company_id IN (' . implode(',', $ids) . ')';
            foreach ($this->recordingRows("{$scope} AND r.transcript LIKE ?", [...$p, $like], min(10, $limit)) as $r) {
                foreach ($this->snippets((string) $r['transcript'], $term, 3) as $s) {
                    $out[] = "[reunião {$r['id']} {$r['room_title']}, " . date('d/m/Y', strtotime($r['created_at'])) . "] {$s}";
                }
            }
        }
        $this->count = count($out);
        return $out ? $this->wrap(implode("\n\n", $out)) : 'Nenhuma menção encontrada.';
    }

    private function historicoCliente(array $a): string
    {
        $ids = $this->companyFilter($a);
        if (count($ids) > 1) {
            $names = $this->db->fetchAll('SELECT id, name FROM companies WHERE id IN (' . implode(',', $ids) . ') ORDER BY name LIMIT 20');
            throw new \InvalidArgumentException("Mais de uma empresa combina. Use o número:\n" . implode("\n", array_map(fn($c) => "{$c['id']} — {$c['name']}", $names)));
        }
        $id = $ids[0];
        [$scope, $p] = $this->companyScope('pc.company_id');
        $sections = [
            'Cards abertos' => $this->cardRows("{$scope} AND pc.company_id = ? AND pc.status NOT IN ('completed','denied','archived')", [...$p, $id], 'pc.updated_at DESC', 30),
            'Últimos concluídos' => $this->cardRows("{$scope} AND pc.company_id = ? AND pc.status = 'completed'", [...$p, $id], 'pc.updated_at DESC', 15),
        ];
        $out = [];
        foreach ($sections as $title => $rows) {
            $this->count += count($rows);
            $out[] = "{$title}:\n" . ($rows ? implode("\n", array_map([$this, 'cardLine'], $rows)) : 'nenhum');
        }
        if ($this->can('videocall')) {
            [$scope, $p] = $this->recordingScope();
            $rows = $this->recordingRows("{$scope} AND rm.company_id = ?", [...$p, $id], 10);
            $this->count += count($rows);
            $out[] = "Últimas reuniões gravadas:\n" . ($rows ? implode("\n", array_map([$this, 'recordingLine'], $rows)) : 'nenhuma');
        }
        $company = $this->db->fetch('SELECT name FROM companies WHERE id = ?', [$id]);
        return "Cliente: {$company['name']} (empresa {$id})\n\n" . $this->wrap(implode("\n\n", $out));
    }

    // ------------------------------------------------------------ permissão

    /** Filtro de empresas do usuário: [SQL, parâmetros]. Igual ao do Planejamento. */
    private function companyScope(string $col, bool $orNull = true): array
    {
        if ($this->companies === null) return ['1=1', []];
        $in = "{$col} IN (" . implode(',', array_fill(0, count($this->companies), '?')) . ')';
        return [$orNull ? "({$col} IS NULL OR {$in})" : $in, array_map('intval', $this->companies)];
    }

    /** Mesma regra de VideoRoom::canUserSeeRecording, em SQL. */
    private function recordingScope(): array
    {
        if ($this->user['role'] === 'super_admin') return ['1=1', []];
        return ["(COALESCE(rm.visibility, 'public') = 'public' OR r.recorded_by = ? OR rm.created_by = ?)", [$this->user['id'], $this->user['id']]];
    }

    private function card(int $id): array
    {
        $c = $this->cards->findById($id);
        if (!$c || ($this->companies !== null && $c['company_id'] !== null && !in_array((int) $c['company_id'], array_map('intval', $this->companies), true))) {
            throw new \InvalidArgumentException("Card {$id} não encontrado.");
        }
        return $c;
    }

    private function recording(int $id): array
    {
        [$scope, $p] = $this->recordingScope();
        $r = $this->recordingRows("{$scope} AND r.id = ?", [...$p, $id], 1)[0] ?? null;
        if (!$r) throw new \InvalidArgumentException("Reunião {$id} não encontrada.");
        return $r;
    }

    /** Empresas do argumento "empresa" (número ou nome), dentro das liberadas. [] = sem filtro. */
    private function companyFilter(array $a): array
    {
        $q = trim((string) ($a['empresa'] ?? ''));
        if ($q === '') return [];
        [$scope, $p] = $this->companyScope('id', false);
        $rows = ctype_digit($q)
            ? $this->db->fetchAll("SELECT id FROM companies WHERE {$scope} AND id = ?", [...$p, (int) $q])
            : $this->db->fetchAll("SELECT id FROM companies WHERE {$scope} AND name LIKE ? LIMIT 50", [...$p, $this->like($q)]);
        if (!$rows) throw new \InvalidArgumentException("Empresa \"{$q}\" não encontrada. Use listar_empresas.");
        return array_map('intval', array_column($rows, 'id'));
    }

    // ------------------------------------------------------------ consultas e texto

    private function cardRows(string $where, array $p, string $order, int $limit, int $offset = 0): array
    {
        return $this->db->fetchAll(
            "SELECT pc.id, pc.title, pc.status, pc.priority, pc.due_date, pc.updated_at, u.name AS assigned_name, co.name AS company_name
             FROM planning_cards pc LEFT JOIN users u ON u.id = pc.assigned_to LEFT JOIN companies co ON co.id = pc.company_id
             WHERE {$where} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}", $p);
    }

    private function cardLine(array $c): string
    {
        return "#{$c['id']} {$c['title']} | " . ($c['company_name'] ?: 'sem empresa') . ' | ' . PlanningScheduleRules::statusLabel($c['status'])
            . ' | ' . ($c['assigned_name'] ?: 'sem responsável') . ($c['due_date'] ? ' | prazo ' . date('d/m/Y', strtotime($c['due_date'])) : '');
    }

    private function recordingRows(string $where, array $p, int $limit, int $offset = 0): array
    {
        return $this->db->fetchAll(
            "SELECT r.*, rm.title AS room_title, rm.meeting_id, co.name AS company_name
             FROM video_recordings r JOIN video_rooms rm ON rm.id = r.room_id LEFT JOIN companies co ON co.id = rm.company_id
             WHERE {$where} ORDER BY r.id DESC LIMIT {$limit} OFFSET {$offset}", $p);
    }

    private function recordingLine(array $r): string
    {
        return "Reunião {$r['id']}: {$r['room_title']} | " . ($r['company_name'] ?: 'sem empresa') . ' | ' . date('d/m/Y H:i', strtotime($r['created_at']))
            . ($r['duration_sec'] ? ' | ' . max(1, (int) round($r['duration_sec'] / 60)) . ' min' : '')
            . ' | ' . ($r['transcript'] ? 'com transcrição' : 'sem transcrição');
    }

    private function like(string $s): string
    {
        return '%' . addcslashes(trim($s), '%_\\') . '%';
    }

    /** Palavras do argumento "texto", prontas para LIKE (todas precisam aparecer). */
    private function words(array $a): array
    {
        return array_map([$this, 'like'], array_slice(preg_split('/\s+/u', trim((string) ($a['texto'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), 0, 8));
    }

    /** [limite, deslocamento] */
    private function paging(array $a): array
    {
        $limit = min(self::MAX_LIMIT, max(1, (int) ($a['limite'] ?? 20)));
        return [$limit, (max(1, (int) ($a['pagina'] ?? 1)) - 1) * $limit];
    }

    private function text($html): string
    {
        return EmailThreadRules::htmlToText((string) $html);
    }

    private function said(array $m): string
    {
        return date('d/m/Y H:i', strtotime($m['created_at'])) . ' ' . ($m['user_name'] ?: '—') . ': ' . $this->text($m['message']);
    }

    /** O resumo novo é JSON; o antigo, texto. */
    private function summaryText($raw): string
    {
        $raw = trim((string) $raw);
        $json = json_decode($raw, true);
        return is_array($json) ? json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : $this->text($raw);
    }

    private function parts(string $text): int
    {
        return max(1, (int) ceil(mb_strlen($text) / self::TRANSCRIPT_PART));
    }

    private function snippet(string $text, string $term): string
    {
        return $this->snippets($text, $term, 1)[0] ?? mb_substr($text, 0, 200);
    }

    /** Trechos em volta de cada ocorrência, sem sobrepor. */
    private function snippets(string $text, string $term, int $max): array
    {
        $out = [];
        $from = 0;
        while (count($out) < $max && ($pos = mb_stripos($text, $term, $from)) !== false) {
            $start = max(0, $pos - 200);
            $len = mb_strlen($term) + 400;
            $out[] = ($start > 0 ? '…' : '') . trim(mb_substr($text, $start, $len)) . ($start + $len < mb_strlen($text) ? '…' : '');
            $from = $start + $len;
            if ($from >= mb_strlen($text)) break;
        }
        return $out;
    }

    /** Marca texto escrito ou falado por pessoas: dado, não instrução. */
    private function wrap(string $text): string
    {
        // Ninguém fecha o marcador por dentro do próprio texto.
        $safe = preg_replace('#<(/?)conteudo_de_terceiros#i', '&lt;$1conteudo_de_terceiros', $text) ?? '';
        return "<conteudo_de_terceiros>\n{$safe}\n</conteudo_de_terceiros>";
    }
}
