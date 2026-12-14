<?php

/**
 * Métricas Sociais vindas 100% da Zernio.
 *
 * Uma consulta ao dashboard da Zernio por perfil+rede (é como a Zernio soma),
 * com cache de 15 min em social_metrics_cache. Monta o resumo do período, a
 * série dia a dia, a tabela por conta, os destaques e os avisos de erro.
 */
class SocialMetricsService
{
    public const TTL = 900;
    public const TOP_POSTS = 5;

    private $db;
    private $accounts;
    private $connections;
    /** @var array<int,?ZernioApi> */
    private $apis = [];
    private $oldestFetch = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->accounts = new ZernioAccount();
        $this->connections = new ZernioConnection();
    }

    /**
     * @param array $period saída de SocialMetricsRules::period
     */
    public function build(array $period, ?int $accountId = null, bool $fresh = false): array
    {
        $all = $this->accounts->all(true);
        $selected = $accountId ? array_values(array_filter($all, fn($a) => (int) $a['id'] === $accountId)) : $all;

        // Agrupa por conexão + perfil + rede (uma consulta por grupo).
        $groups = [];
        $errors = [];
        foreach ($selected as $acc) {
            if (empty($acc['zernio_profile_id'])) {
                $errors[] = ['account_id' => (int) $acc['id'], 'message' => $this->label($acc) . ': conta sem perfil na Zernio. Sincronize as contas em Marketing.'];
                continue;
            }
            $gk = $acc['connection_id'] . '|' . $acc['zernio_profile_id'] . '|' . $acc['platform'];
            $groups[$gk]['accounts'][] = $acc;
            $groups[$gk]['connection_id'] = (int) $acc['connection_id'];
            $groups[$gk]['profile_id'] = (string) $acc['zernio_profile_id'];
            $groups[$gk]['platform'] = (string) $acc['platform'];
        }

        $rows = [];
        $curTotals = [];
        $prevTotals = [];
        $dailyLists = [];
        $top = [];
        $dataAsOf = null;
        foreach ($groups as $gk => $g) {
            $res = $this->dashboard($g, $period, $fresh);
            $shared = count($g['accounts']) > 1;
            if (!$res['ok']) {
                foreach ($g['accounts'] as $acc) {
                    $errors[] = ['account_id' => (int) $acc['id'], 'message' => $this->label($acc) . ': ' . ($res['error'] ?: 'a Zernio não respondeu.')];
                    $rows[] = $this->row($acc, null, null, null, $res['error'] ?: 'Sem resposta da Zernio');
                }
                continue;
            }
            $d = $res['data'];
            $curTotals[] = (array) ($d['totals'] ?? []);
            $prevTotals[] = (array) ($d['previousTotals'] ?? []);
            $dailyLists[] = (array) ($d['daily'] ?? []);
            if (!empty($d['dataAsOf']) && ($dataAsOf === null || $d['dataAsOf'] < $dataAsOf)) $dataAsOf = $d['dataAsOf'];

            $byAccount = (array) ($d['followers']['byAccount'] ?? []);
            foreach ($g['accounts'] as $acc) {
                $followers = null; $gained = null;
                foreach ($byAccount as $f) {
                    if ((string) ($f['accountId'] ?? '') === (string) $acc['zernio_account_id']) {
                        $followers = $f['current'] ?? null; $gained = $f['gained'] ?? null;
                    }
                }
                if ($followers === null && !$shared) {
                    $followers = $d['followers']['current'] ?? null;
                    $gained = $d['followers']['gained'] ?? null;
                }
                $rows[] = $this->row($acc, $followers, $gained, (array) ($d['totals'] ?? []), null, $shared);
            }
            foreach ((array) ($d['topPosts'] ?? []) as $p) {
                if (!is_array($p) || empty($p['postId'])) continue;
                $p['_group'] = $gk;
                $p['_account'] = $g['accounts'][0];
                $top[] = $p;
            }
        }

        $cur = SocialMetricsRules::sumTotals($curTotals);
        $prev = SocialMetricsRules::sumTotals($prevTotals);
        $followers = null; $gained = null;
        foreach ($rows as $r) {
            if ($r['followers'] !== null) $followers = ($followers ?? 0) + (float) $r['followers'];
            if ($r['followers_gained'] !== null) $gained = ($gained ?? 0) + (float) $r['followers_gained'];
        }
        $deltas = [];
        foreach (['reach', 'impressions', 'views', 'interactions', 'engagementRate', 'likes', 'comments', 'shares', 'saves', 'clicks'] as $k) {
            $deltas[$k] = $curTotals ? SocialMetricsRules::delta($cur[$k] ?? null, $prev[$k] ?? null) : null;
        }

        return [
            'period' => $period,
            'compare_label' => SocialMetricsRules::compareLabel((int) $period['days']),
            'accounts' => array_map(fn($a) => $this->accountOption($a), $all),
            'selected_account' => $accountId,
            'rows' => $rows,
            'summary' => $cur + ['followers' => $followers, 'followers_gained' => $gained],
            'previous' => $prev,
            'deltas' => $deltas,
            'daily' => SocialMetricsRules::mergeDaily($dailyLists, $period['from'], $period['to']),
            'top_posts' => $this->topPosts($top, $groups, $fresh),
            'errors' => $errors,
            'fetched_at' => $this->oldestFetch,
            'data_as_of' => $dataAsOf,
            'has_accounts' => (bool) $all,
        ];
    }

    private function label(array $acc): string
    {
        return ($acc['display_name'] ?: ($acc['username'] ?: ucfirst((string) $acc['platform']))) . ' (' . ucfirst((string) $acc['platform']) . ')';
    }

    private function accountOption(array $a): array
    {
        return ['id' => (int) $a['id'], 'name' => $a['display_name'] ?: ($a['username'] ?: ucfirst((string) $a['platform'])),
            'username' => $a['username'], 'platform' => $a['platform'], 'avatar' => $a['avatar'], 'connection' => $a['connection_name'] ?? null];
    }

    private function row(array $acc, $followers, $gained, ?array $totals, ?string $error, bool $shared = false): array
    {
        $t = $totals ? SocialMetricsRules::sumTotals([$totals]) : null;
        return $this->accountOption($acc) + [
            'followers' => $followers !== null ? (float) $followers : null,
            'followers_gained' => $gained !== null ? (float) $gained : null,
            'reach' => $t['reach'] ?? null,
            'impressions' => $t['impressions'] ?? null,
            'views' => $t['views'] ?? null,
            'interactions' => $t['interactions'] ?? null,
            'engagementRate' => $t['engagementRate'] ?? null,
            'shared' => $shared,
            'error' => $error,
        ];
    }

    private function api(int $connectionId): ?ZernioApi
    {
        if (!array_key_exists($connectionId, $this->apis)) $this->apis[$connectionId] = $this->connections->apiFor($connectionId);
        return $this->apis[$connectionId];
    }

    private function dashboard(array $g, array $period, bool $fresh): array
    {
        $key = implode('|', ['dash', $g['connection_id'], $g['profile_id'], $g['platform'], $period['from'], $period['to']]);
        return $this->cached($key, $fresh, function () use ($g, $period) {
            $api = $this->api($g['connection_id']);
            if (!$api) return ['ok' => false, 'data' => [], 'error' => 'API key da conta Zernio não pode ser lida.'];
            return $api->analyticsDashboard($g['profile_id'], $period['from'], $period['to'], $g['platform'], self::TOP_POSTS);
        });
    }

    /** Melhores publicações (por interações), com legenda/miniatura/link quando a Zernio informa. */
    private function topPosts(array $top, array $groups, bool $fresh): array
    {
        foreach ($top as &$p) $p['_score'] = (float) (SocialMetricsRules::interactions((array) ($p['metrics'] ?? [])) ?? 0);
        unset($p);
        usort($top, fn($a, $b) => $b['_score'] <=> $a['_score']);
        $top = array_slice($top, 0, self::TOP_POSTS);

        $out = [];
        foreach ($top as $p) {
            $g = $groups[$p['_group']];
            $postId = (string) $p['postId'];
            $info = ['content' => null, 'thumbnail' => null, 'url' => null, 'title' => null];
            try {
                $item = $this->db->fetch("SELECT id, title FROM marketing_items WHERE zernio_post_id = ? LIMIT 1", [$postId]);
                if ($item) $info['title'] = $item['title'];
            } catch (\Throwable $e) { /* coluna ausente: segue sem título */ }
            $res = $this->cached('post|' . $g['connection_id'] . '|' . $postId, $fresh, function () use ($g, $postId) {
                $api = $this->api($g['connection_id']);
                return $api ? $api->postAnalytics($postId) : ['ok' => false, 'data' => [], 'error' => null];
            });
            if ($res['ok']) {
                $d = $res['data'];
                $info['content'] = $d['content'] ?? null;
                $info['thumbnail'] = $d['thumbnailUrl'] ?? ($d['mediaItems'][0]['url'] ?? null);
                foreach ((array) ($d['platformAnalytics'] ?? []) as $pa) {
                    if (!empty($pa['platformPostUrl'])) { $info['url'] = $pa['platformPostUrl']; break; }
                }
            }
            $m = (array) ($p['metrics'] ?? []);
            $out[] = $info + [
                'post_id' => $postId,
                'platform' => $p['platform'] ?? $g['platform'],
                'published_at' => !empty($p['publishedAt']) ? SocialCommentRules::toLocal($p['publishedAt']) : null,
                'account' => $this->accountOption($p['_account']),
                'metrics' => $m,
                'interactions' => SocialMetricsRules::interactions($m),
            ];
        }
        return $out;
    }

    /** Resposta da Zernio com cache (só guarda sucesso). */
    private function cached(string $key, bool $fresh, callable $fetch): array
    {
        $hash = 'z:' . sha1($key);
        if (!$fresh) {
            try {
                $row = $this->db->fetch("SELECT payload, fetched_at FROM social_metrics_cache WHERE cache_key = ?", [$hash]);
                if ($row && strtotime($row['fetched_at']) >= time() - self::TTL) {
                    $this->noteFetch($row['fetched_at']);
                    return ['ok' => true, 'data' => json_decode($row['payload'], true) ?: [], 'error' => null];
                }
            } catch (\Throwable $e) { /* sem tabela de cache: busca direto */ }
        }
        $res = $fetch();
        if (!empty($res['ok'])) {
            $now = date('Y-m-d H:i:s');
            $this->noteFetch($now);
            try {
                $this->db->query(
                    "INSERT INTO social_metrics_cache (cache_key, payload, fetched_at) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at)",
                    [$hash, json_encode($res['data']), $now]
                );
            } catch (\Throwable $e) { /* cache é opcional */ }
        }
        return ['ok' => !empty($res['ok']), 'data' => (array) ($res['data'] ?? []), 'error' => $res['error'] ?? null];
    }

    private function noteFetch(string $at): void
    {
        if ($this->oldestFetch === null || $at < $this->oldestFetch) $this->oldestFetch = $at;
    }
}
