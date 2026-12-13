<?php

/**
 * Regras puras da tela "Meus Leads" (CRM): filtros, páginas e o que cada filtro significa.
 * O SQL de cada filtro fica em WhatsappContact::getManagedLeads(); aqui só se lê e
 * valida o que veio do formulário, para a tela e a ação em massa usarem o MESMO filtro.
 *
 * "Tem WhatsApp" = tem telefone cadastrado. O sistema só confirma que o número tem
 * conta no WhatsApp na hora de enviar; a coluna "WhatsApp" da lista mostra quem já
 * recebeu mensagem (enviada) e quem respondeu.
 */
final class LeadListRules
{
    public const PAGE_SIZE = 200;
    /** Teto de leads numa ação em massa "todos do filtro". */
    public const BULK_MAX = 2000;

    /** Canais de contato (por dados cadastrados). */
    public const CHANNELS = [
        'phone'      => 'Tem WhatsApp (telefone)',
        'no_phone'   => 'Sem telefone',
        'both'       => 'Telefone e e-mail',
        'phone_only' => 'Só telefone',
        'email_only' => 'Só e-mail',
        'none'       => 'Sem telefone e sem e-mail',
    ];

    /** Situação do lead dentro de uma sequência. */
    public const SEQ_STATUS = [
        'active'   => 'Ativo (em andamento)',
        'finished' => 'Finalizado',
        'stopped'  => 'Interrompido',
        'paused'   => 'Pausado',
        'failed'   => 'Com falha',
    ];

    /** Mensagens de WhatsApp (conversa de verdade no chat). */
    public const WA_STATES = [
        'sent'     => 'WhatsApp já enviado',
        'not_sent' => 'WhatsApp ainda não enviado',
        'replied'  => 'Respondeu no WhatsApp',
        'failed'   => 'Envio falhou (problema)',
        'skipped'  => 'WhatsApp pulado por falta de telefone',
    ];

    /**
     * Por que o lead saiu da sequência (sequence_participants.stop_reason). Com este
     * filtro a lista mostra descadastrados e não descadastrados juntos: quem saiu por
     * e-mail inválido segue "ativo" e quem saiu por "sem interesse" pode estar nas duas
     * abas. Arquivados continuam só na aba Arquivados.
     */
    public const STOP_REASONS = [
        'bounce'       => 'E-mail voltou (inválido ou recusado)',
        'unsubscribed' => 'Pediu para sair / sem interesse',
        'completed'    => 'Terminou a sequência',
        'replied'      => 'Respondeu',
        'email_failed' => 'E-mail não saiu (várias tentativas)',
        'no_email'     => 'Sem e-mail',
        'connected'    => 'Foi para outra sequência',
        'removed'      => 'Retirado da sequência',
        'manual'       => 'Interrompido manualmente',
        'error'        => 'Erro na execução',
    ];

    /** Ações em massa aceitas. */
    public const BULK_ACTIONS = ['move_stage', 'add_label', 'remove_label', 'set_temperature', 'move_sequence', 'delete'];

    /** Temperaturas da ação em massa ('auto' = volta a ser calculada pelos pontos). */
    public const BULK_TEMPERATURES = ['frio' => 'Frio', 'morno' => 'Morno', 'quente' => 'Quente', 'auto' => 'Automática (pelos pontos)'];

    /** Palavra que a pessoa digita para confirmar a exclusão em massa. */
    public const DELETE_CONFIRM = 'EXCLUIR';

    /**
     * Lê os filtros do GET/POST. Valores inválidos viram "sem filtro".
     *
     * @param array $in  $_GET (ou $_POST na ação em massa)
     * @return array{search:string,temperature:string,source:string,channel:string,sequence:string,seq_status:string,wa:string,column:string,label:string,owner:string,page:int}
     */
    public static function parse(array $in): array
    {
        $temps = ['frio', 'morno', 'quente'];
        $temperature = (string)($in['temperature'] ?? '');

        return [
            'search'      => trim((string)($in['q'] ?? ($in['search'] ?? ''))),
            'temperature' => in_array($temperature, $temps, true) ? $temperature : '',
            'source'      => preg_match('/^[a-z0-9_]{1,40}$/', (string)($in['source'] ?? '')) ? (string)$in['source'] : '',
            'channel'     => array_key_exists((string)($in['channel'] ?? ''), self::CHANNELS) ? (string)$in['channel'] : '',
            'sequence'    => self::idOr((string)($in['sequence'] ?? ''), ['any', 'none']),
            'seq_status'  => array_key_exists((string)($in['seq_status'] ?? ''), self::SEQ_STATUS) ? (string)$in['seq_status'] : '',
            'wa'          => array_key_exists((string)($in['wa'] ?? ''), self::WA_STATES) ? (string)$in['wa'] : '',
            'stop'        => array_key_exists((string)($in['stop'] ?? ''), self::STOP_REASONS) ? (string)$in['stop'] : '',
            'column'      => self::idOr((string)($in['column'] ?? ''), ['none']),
            'label'       => self::idOr((string)($in['label'] ?? ''), ['none']),
            'owner'       => self::idOr((string)($in['owner'] ?? ''), ['none']),
            'page'        => max(1, (int)($in['page'] ?? 1)),
        ];
    }

    /**
     * Aba da lista. As três abas não se sobrepõem:
     *   'active'       — não arquivados e não descadastrados (o que conta como lead ativo);
     *   'unsubscribed' — não arquivados, descadastrados (unsubscribed=1);
     *   'archived'     — arquivados no CRM (descadastrados ou não).
     * "archived" vence se vierem os dois parâmetros.
     */
    public static function view(array $in): string
    {
        if (!empty($in['archived'])) return 'archived';
        if (!empty($in['unsubscribed'])) return 'unsubscribed';
        return 'active';
    }

    /** Número inteiro positivo (como texto) ou uma das palavras permitidas; senão vazio. */
    private static function idOr(string $v, array $words): string
    {
        $v = trim($v);
        if (in_array($v, $words, true)) return $v;
        return (ctype_digit($v) && (int)$v > 0) ? (string)(int)$v : '';
    }

    /** Há algum filtro além da busca/aba (para mostrar "Limpar")? */
    public static function hasAny(array $f): bool
    {
        foreach (['search', 'temperature', 'source', 'channel', 'sequence', 'seq_status', 'wa', 'stop', 'column', 'label', 'owner'] as $k) {
            if (($f[$k] ?? '') !== '') return true;
        }
        return false;
    }

    /** Parâmetros de URL só com os filtros preenchidos (para paginar/trocar de aba mantendo o filtro). */
    public static function toQuery(array $f, bool $withPage = false): array
    {
        $q = [];
        $map = ['search' => 'q', 'temperature' => 'temperature', 'source' => 'source', 'channel' => 'channel',
                'sequence' => 'sequence', 'seq_status' => 'seq_status', 'wa' => 'wa', 'stop' => 'stop', 'column' => 'column',
                'label' => 'label', 'owner' => 'owner'];
        foreach ($map as $k => $param) {
            if (($f[$k] ?? '') !== '') $q[$param] = $f[$k];
        }
        if ($withPage && ($f['page'] ?? 1) > 1) $q['page'] = (int)$f['page'];
        return $q;
    }

    /** Páginas: total de páginas, página corrigida e deslocamento. */
    public static function paginate(int $total, int $page, int $size = self::PAGE_SIZE): array
    {
        $size = max(1, $size);
        $pages = max(1, (int)ceil($total / $size));
        $page = min(max(1, $page), $pages);
        return ['pages' => $pages, 'page' => $page, 'offset' => ($page - 1) * $size, 'limit' => $size,
                'from' => $total === 0 ? 0 : ($page - 1) * $size + 1, 'to' => min($total, $page * $size)];
    }

    /**
     * Valida uma ação em massa.
     *
     * @return array{ok:bool,error:?string}
     */
    public static function validateBulk(string $action, array $in): array
    {
        if (!in_array($action, self::BULK_ACTIONS, true)) {
            return ['ok' => false, 'error' => 'Ação inválida.'];
        }
        if ($action === 'move_stage') {
            if (!ctype_digit((string)($in['column_id'] ?? '')) || (int)$in['column_id'] <= 0) {
                return ['ok' => false, 'error' => 'Escolha a etapa do CRM.'];
            }
        } elseif ($action === 'set_temperature') {
            if (!array_key_exists((string)($in['temperature'] ?? ''), self::BULK_TEMPERATURES)) {
                return ['ok' => false, 'error' => 'Escolha a temperatura.'];
            }
        } elseif ($action === 'move_sequence') {
            if (!ctype_digit((string)($in['sequence_id'] ?? '')) || (int)$in['sequence_id'] <= 0) {
                return ['ok' => false, 'error' => 'Escolha a sequência.'];
            }
        } elseif ($action === 'delete') {
            if (trim((string)($in['confirm'] ?? '')) !== self::DELETE_CONFIRM) {
                return ['ok' => false, 'error' => 'Para excluir, digite ' . self::DELETE_CONFIRM . ' para confirmar.'];
            }
        } else {
            $hasId = ctype_digit((string)($in['label_id'] ?? '')) && (int)$in['label_id'] > 0;
            $name = trim((string)($in['label_name'] ?? ''));
            if (!$hasId && ($action === 'remove_label' || $name === '')) {
                return ['ok' => false, 'error' => 'Escolha a etiqueta.'];
            }
            if (mb_strlen($name) > 80) return ['ok' => false, 'error' => 'O nome da etiqueta pode ter no máximo 80 caracteres.'];
        }
        return ['ok' => true, 'error' => null];
    }

    /**
     * Quais leads a ação atinge: ids marcados na tela ou "todos os do filtro".
     *
     * @return array{mode:string, ids:int[]}  mode = 'ids' | 'filter'
     */
    public static function bulkTarget(array $in): array
    {
        if (!empty($in['all_filtered'])) return ['mode' => 'filter', 'ids' => []];
        $raw = $in['ids'] ?? [];
        if (!is_array($raw)) $raw = explode(',', (string)$raw);
        $ids = [];
        foreach ($raw as $r) {
            $r = trim((string)$r);
            if (ctype_digit($r) && (int)$r > 0 && !in_array((int)$r, $ids, true)) $ids[] = (int)$r;
        }
        return ['mode' => 'ids', 'ids' => array_slice($ids, 0, self::BULK_MAX)];
    }
}
