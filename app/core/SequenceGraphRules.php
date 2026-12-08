<?php

/**
 * Regras PURAS sobre o desenho (grafo) de uma sequência: o que pode fazer o lead
 * terminar antes do esperado. Usadas no "Acompanhar estado" para explicar onde os
 * leads terminaram e o que no fluxo levou a isso.
 *
 * O motor (SequenceEngine) encerra o lead ("Terminou a sequência") quando o próximo
 * bloco não existe: saída Sim/Não de uma condição sem ligação, ou bloco sem seta.
 * Blocos "Enviar e-mail" seguidos, sem "Aguardar" entre eles, saem juntos como um
 * e-mail só.
 *
 * Bloco REMOVIDO do fluxo (próximo id informado mas ausente no grafo) não é fim:
 * o motor pausa o lead (stop_reason = missing_node). Bug real (Fluxo 1 LRV): o
 * fluxo foi editado com leads no meio e eles eram encerrados como "concluída".
 */
final class SequenceGraphRules
{
    /** Blocos que se dividem em Sim/Não. */
    private const BRANCH_TYPES = ['condition', 'ai_agent'];
    /** Blocos que encerram de propósito (não precisam de próxima seta). */
    private const TERMINAL_TYPES = ['end'];

    public const GO = 'go';
    public const END = 'end';
    public const MISSING = 'missing';
    public const REASON_MISSING_NODE = 'missing_node';

    /**
     * Destino ao seguir para $nextId: sem próximo = fim natural; próximo
     * existente = segue; próximo informado mas ausente = bloco removido.
     * @param array $nodes mapa id => nó do grafo atual
     */
    public static function nextDecision($nextId, array $nodes): string
    {
        if ($nextId === null || $nextId === '') return self::END;
        return isset($nodes[(string) $nextId]) ? self::GO : self::MISSING;
    }

    /**
     * Conta, por bloco, quantos leads ficariam órfãos com o novo grafo.
     * @param array $positions current_node dos participantes ativos/pausados
     * @return array id do bloco => quantidade (só os que deixariam de existir)
     */
    public static function orphanedPositions(array $positions, ?array $newGraph): array
    {
        $ids = self::nodes($newGraph ?? []);
        $out = [];
        foreach ($positions as $nodeId) {
            if ($nodeId === null || $nodeId === '') continue; // ainda no início: usa o start
            $nodeId = (string) $nodeId;
            if (!isset($ids[$nodeId])) $out[$nodeId] = ($out[$nodeId] ?? 0) + 1;
        }
        return $out;
    }

    public static function missingNodeLabel(): string
    {
        return 'Pausado: o próximo bloco foi removido do fluxo. Reposicione o lead ou reinscreva-o.';
    }

    /** @return array<string,array> id => bloco */
    public static function nodes(array $graph): array
    {
        $out = [];
        foreach ($graph['nodes'] ?? [] as $n) {
            if (is_array($n) && isset($n['id'])) $out[(string) $n['id']] = $n;
        }
        return $out;
    }

    public static function startId(array $graph): ?string
    {
        $nodes = self::nodes($graph);
        if (!$nodes) return null;
        $s = isset($graph['start']) ? (string) $graph['start'] : '';
        return isset($nodes[$s]) ? $s : (string) array_key_first($nodes);
    }

    /** O bloco se divide em Sim/Não? (condição, agente de IA, IA no modo decisão) */
    public static function isBranch(array $node): bool
    {
        $type = (string) ($node['type'] ?? '');
        if (in_array($type, self::BRANCH_TYPES, true)) return true;
        return $type === 'ai' && (($node['data']['mode'] ?? '') === 'decision');
    }

    /** Ids dos blocos que o lead consegue alcançar a partir do início. */
    public static function reachable(array $graph): array
    {
        $nodes = self::nodes($graph);
        $start = self::startId($graph);
        if ($start === null) return [];
        $seen = [$start => true];
        $queue = [$start];
        while ($queue) {
            $id = array_shift($queue);
            foreach (['next', 'nextYes', 'nextNo', 'nextReply'] as $edge) {
                $to = $nodes[$id][$edge] ?? null;
                if ($to === null || $to === '' || !isset($nodes[(string) $to]) || isset($seen[(string) $to])) continue;
                $seen[(string) $to] = true;
                $queue[] = (string) $to;
            }
        }
        return array_keys($seen);
    }

    /**
     * Nome do bloco para a tela: "E-mail 3 — Assunto", "Condição — Se respondeu?".
     * @param array $steps EmailReportRules::stepMap (número de cada e-mail)
     */
    public static function label(array $node, array $steps = []): string
    {
        $id = (string) ($node['id'] ?? '');
        if (($node['type'] ?? '') === 'send') {
            $subj = trim((string) ($node['data']['subject'] ?? ''));
            $n = $steps[$id] ?? null;
            return ($n ? 'E-mail ' . $n : 'Enviar e-mail') . ($subj !== '' ? ' — ' . $subj : '');
        }
        return SequenceEngine::nodeDescribe($node);
    }

    /**
     * O que no desenho faz o lead terminar antes, ou receber menos e-mails do que blocos.
     * @return array<int,array{code:string,node_id:?string,text:string}>
     */
    public static function issues(array $graph): array
    {
        $nodes = self::nodes($graph);
        if (!$nodes) return [];
        $steps = EmailReportRules::stepMap($graph);
        $reach = array_flip(self::reachable($graph));
        $out = [];

        foreach ($nodes as $id => $n) {
            if (!isset($reach[$id])) continue;
            $name = self::label($n, $steps);
            if (self::isBranch($n)) {
                foreach (['nextYes' => 'Sim', 'nextNo' => 'Não'] as $edge => $word) {
                    $to = $n[$edge] ?? null;
                    if ($to === null || $to === '' || !isset($nodes[(string) $to])) {
                        $out[] = ['code' => 'open_branch', 'node_id' => $id,
                            'text' => 'A saída "' . $word . '" do bloco "' . $name . '" não leva a nenhum bloco: quem cair nela termina a sequência ali (e vai para "Sem resposta" no CRM).'];
                    }
                }
                continue;
            }
            // E-mail seguido de outro e-mail, sem "Aguardar" no meio: saem juntos.
            $next = $n['next'] ?? null;
            if (($n['type'] ?? '') === 'send' && $next !== null && ($nodes[(string) $next]['type'] ?? '') === 'send') {
                $out[] = ['code' => 'merged_emails', 'node_id' => $id,
                    'text' => '"' . $name . '" e "' . self::label($nodes[(string) $next], $steps) . '" estão ligados sem um "Aguardar" entre eles: saem juntos, como um e-mail só.'];
            }
        }

        $loose = [];
        foreach ($nodes as $id => $n) {
            if (!isset($reach[$id])) $loose[] = self::label($n, $steps);
        }
        if ($loose) {
            $out[] = ['code' => 'unreachable', 'node_id' => null,
                'text' => count($loose) . ' bloco(s) não estão ligados ao caminho do início e nunca rodam: ' . implode(', ', array_slice($loose, 0, 8)) . (count($loose) > 8 ? ' e mais ' . (count($loose) - 8) : '') . '.'];
        }

        // Nenhum bloco "Conectar a outra sequência" no caminho: ao terminar, o lead não
        // é levado para outra sequência (ex.: a de WhatsApp).
        $hasConnect = false;
        foreach (array_keys($reach) as $id) {
            if (($nodes[$id]['type'] ?? '') === 'connect') { $hasConnect = true; break; }
        }
        $last = self::lastOfMainPath($graph);
        if (!$hasConnect && $last !== null) {
            $out[] = ['code' => 'no_handoff', 'node_id' => $last,
                'text' => 'Não há bloco "Conectar a outra sequência" no fluxo: quem termina (o caminho principal acaba em "' . self::label($nodes[$last], $steps) . '") não é levado para outra sequência.'];
        }
        return $out;
    }

    /** Último bloco seguindo "next" (e "Não" nas divisões) a partir do início. */
    public static function lastOfMainPath(array $graph): ?string
    {
        $nodes = self::nodes($graph);
        $id = self::startId($graph);
        $seen = [];
        while ($id !== null && isset($nodes[$id]) && !isset($seen[$id])) {
            $seen[$id] = true;
            $n = $nodes[$id];
            $to = self::isBranch($n) ? ($n['nextNo'] ?? null) : ($n['next'] ?? null);
            if ($to === null || $to === '' || !isset($nodes[(string) $to])) return $id;
            $id = (string) $to;
        }
        return $id;
    }

    /**
     * Agrupa os leads que terminaram ("completed") por quantos e-mails receberam e em
     * qual bloco o caminho acabou.
     *
     * @param array $rows [['emails' => int, 'last_node' => ?string], ...]
     * @return array<int,array{count:int,emails:int,node_id:?string,last:string,why:?string}>
     */
    public static function endings(array $rows, array $graph): array
    {
        $nodes = self::nodes($graph);
        $steps = EmailReportRules::stepMap($graph);
        $groups = [];
        foreach ($rows as $r) {
            $emails = max(0, (int) ($r['emails'] ?? 0));
            $nodeId = isset($r['last_node']) && $r['last_node'] !== '' ? (string) $r['last_node'] : null;
            // E-mails agrupados gravam "n1,n2": vale o primeiro.
            if ($nodeId !== null && strpos($nodeId, ',') !== false) $nodeId = strtok($nodeId, ',');
            $key = $emails . '|' . $nodeId;
            if (!isset($groups[$key])) {
                $node = $nodeId !== null ? ($nodes[$nodeId] ?? null) : null;
                $groups[$key] = [
                    'count' => 0, 'emails' => $emails, 'node_id' => $nodeId,
                    'last' => $node ? self::label($node, $steps) : ($nodeId !== null ? 'Bloco que não existe mais no fluxo' : '—'),
                    'why' => $node ? self::whyEnded($node, $nodes) : null,
                ];
            }
            $groups[$key]['count']++;
        }
        usort($groups, fn($a, $b) => $b['count'] <=> $a['count']);
        return array_values($groups);
    }

    /** Por que o caminho acabou depois deste bloco (null quando é um fim normal). */
    private static function whyEnded(array $node, array $nodes): ?string
    {
        if (in_array($node['type'] ?? '', self::TERMINAL_TYPES, true)) return null;
        if (self::isBranch($node)) {
            $open = [];
            foreach (['nextYes' => 'Sim', 'nextNo' => 'Não'] as $edge => $word) {
                $to = $node[$edge] ?? null;
                if ($to === null || $to === '' || !isset($nodes[(string) $to])) $open[] = '"' . $word . '"';
            }
            return $open ? 'A saída ' . implode(' e ', $open) . ' deste bloco não leva a nenhum bloco.' : null;
        }
        $to = $node['next'] ?? null;
        if ($to === null || $to === '' || !isset($nodes[(string) $to])) return 'Este bloco não tem seta para um próximo bloco.';
        return null;
    }
}
