<?php
/**
 * Regra pura: integridade entre o grafo da sequência e a posição dos leads.
 *
 * Bug real (Fluxo 1 LRV): o fluxo foi editado com leads no meio da cadência;
 * blocos foram removidos/recolados (colar gera ids novos) e os leads que
 * apontavam para os ids antigos eram encerrados como "concluída" em silêncio,
 * indo para "Sem resposta" no CRM após 2–3 e-mails.
 *
 * Regra: só é fim de sequência quando NÃO há próximo bloco. Próximo bloco
 * informado mas ausente no grafo = bloco removido → o lead fica pausado
 * (stop_reason = missing_node), nunca é dado como concluído.
 */
final class SequenceGraphRules
{
    public const GO = 'go';
    public const END = 'end';
    public const MISSING = 'missing';

    public const REASON_MISSING_NODE = 'missing_node';

    /**
     * Decide o destino ao seguir para $nextId.
     * @param array $nodes mapa id => nó do grafo atual
     */
    public static function nextDecision($nextId, array $nodes): string
    {
        if ($nextId === null || $nextId === '') return self::END;
        return isset($nodes[(string) $nextId]) ? self::GO : self::MISSING;
    }

    /** Ids presentes no grafo (decodificado). */
    public static function nodeIds(?array $graph): array
    {
        $ids = [];
        foreach (($graph['nodes'] ?? []) as $n) {
            if (isset($n['id']) && $n['id'] !== '') $ids[(string) $n['id']] = true;
        }
        return $ids;
    }

    /**
     * Conta, por bloco, quantos leads ficariam órfãos com o novo grafo.
     * @param array $positions lista de current_node dos participantes ativos/pausados
     * @return array id do bloco => quantidade (só os que deixariam de existir)
     */
    public static function orphanedPositions(array $positions, ?array $newGraph): array
    {
        $ids = self::nodeIds($newGraph);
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
}
