<?php

/**
 * Comentários das redes pela Zernio: guarda os comentários (social_comments),
 * responde, oculta, manda DM e aplica as respostas automáticas.
 *
 * Trava de "uma resposta automática por comentário": social_comment_rule_runs tem
 * UNIQUE (comentário, ação). Quem consegue inserir a linha é quem envia; webhook e
 * cron podem trazer o mesmo comentário ao mesmo tempo sem responder duas vezes.
 */
class SocialCommentService
{
    private $db;
    private $accounts;
    private $connections;
    private $apis = [];
    private $rulesCache = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->accounts = new ZernioAccount();
        $this->connections = new ZernioConnection();
    }

    // ---------------------------------------------------------------- contas

    public function account(int $id): ?array
    {
        $a = $this->accounts->findById($id);
        return $a ?: null;
    }

    public function accountByRemote(string $zernioAccountId): ?array
    {
        $a = $this->db->fetch(
            "SELECT za.*, zc.name AS connection_name FROM zernio_accounts za
             JOIN zernio_connections zc ON zc.id = za.connection_id
             WHERE za.zernio_account_id = ? AND za.is_active = 1 AND zc.is_active = 1 LIMIT 1",
            [$zernioAccountId]
        );
        return $a ?: null;
    }

    private function api(array $acc): ?ZernioApi
    {
        $cid = (int) $acc['connection_id'];
        if (!array_key_exists($cid, $this->apis)) $this->apis[$cid] = $this->connections->apiFor($cid);
        return $this->apis[$cid];
    }

    // ---------------------------------------------------------------- guardar

    /**
     * Grava/atualiza um comentário. Não mexe no que o sistema fez (resposta, DM).
     *
     * @return array{row: array, is_new: bool}
     */
    public function upsert(int $accountId, array $row, string $source): array
    {
        $existing = $this->db->fetch("SELECT * FROM social_comments WHERE account_id = ? AND comment_id = ?", [$accountId, $row['comment_id']]);
        $fields = array_intersect_key($row, array_flip([
            'platform', 'post_id', 'parent_comment_id', 'author_id', 'author_name', 'author_username', 'author_picture',
            'is_owner', 'message', 'commented_at', 'is_hidden',
        ]));
        if ($existing) {
            // Campos vazios não apagam o que já sabemos (o webhook traz menos dados que a API).
            $upd = array_filter($fields, fn($v) => $v !== null && $v !== '');
            if ($upd) $this->db->update('social_comments', $upd, 'id = ?', [$existing['id']]);
            return ['row' => $this->find((int) $existing['id']), 'is_new' => false];
        }
        try {
            $id = (int) $this->db->insert('social_comments', $fields + ['account_id' => $accountId, 'comment_id' => (string) $row['comment_id'], 'source' => $source]);
            return ['row' => $this->find($id), 'is_new' => true];
        } catch (\Throwable $e) {
            // Corrida com outro processo (UNIQUE): já existe.
            $again = $this->db->fetch("SELECT id FROM social_comments WHERE account_id = ? AND comment_id = ?", [$accountId, $row['comment_id']]);
            if (!$again) throw $e;
            return ['row' => $this->find((int) $again['id']), 'is_new' => false];
        }
    }

    public function find(int $id): ?array
    {
        $r = $this->db->fetch("SELECT * FROM social_comments WHERE id = ?", [$id]);
        return $r ?: null;
    }

    // ---------------------------------------------------------------- ações

    /** Resposta pública a um comentário. */
    public function reply(int $rowId, string $text, ?int $userId): array
    {
        $c = $this->find($rowId);
        $text = trim($text);
        if (!$c) return ['ok' => false, 'error' => 'Comentário não encontrado.'];
        if ($text === '') return ['ok' => false, 'error' => 'Escreva a resposta.'];
        $acc = $this->account((int) $c['account_id']);
        $api = $acc ? $this->api($acc) : null;
        if (!$api) return ['ok' => false, 'error' => 'Conta Zernio indisponível.'];
        $res = $api->replyComment($c['post_id'], $acc['zernio_account_id'], $text, $c['comment_id'],
            'reply-' . $rowId . '-' . substr(sha1($text), 0, 12));
        if (!$res['ok']) return ['ok' => false, 'error' => $res['error'] ?: 'A rede recusou a resposta.'];
        $this->db->update('social_comments', ['replied_at' => date('Y-m-d H:i:s'), 'replied_by' => $userId, 'reply_text' => $text], 'id = ?', [$rowId]);
        return ['ok' => true, 'reply_id' => $res['data']['data']['commentId'] ?? null];
    }

    /** Mensagem direta ao autor do comentário (Instagram/Facebook, uma por comentário). */
    public function dm(int $rowId, string $text, ?int $userId): array
    {
        $c = $this->find($rowId);
        $text = trim($text);
        if (!$c) return ['ok' => false, 'error' => 'Comentário não encontrado.'];
        if ($text === '') return ['ok' => false, 'error' => 'Escreva a mensagem.'];
        if (!empty($c['dm_sent_at'])) return ['ok' => false, 'error' => 'Esta pessoa já recebeu a mensagem deste comentário (a rede só deixa uma).'];
        if (!SocialCommentRules::canDm((string) $c['platform'], $c['commented_at'])) {
            return ['ok' => false, 'error' => 'A mensagem direta só pode ser enviada no Instagram e no Facebook, até 7 dias depois do comentário.'];
        }
        $acc = $this->account((int) $c['account_id']);
        $api = $acc ? $this->api($acc) : null;
        if (!$api) return ['ok' => false, 'error' => 'Conta Zernio indisponível.'];
        $res = $api->privateReply($c['post_id'], $c['comment_id'], $acc['zernio_account_id'], $text);
        if (!$res['ok'] && !self::dmConsumed($res)) return ['ok' => false, 'error' => $res['error'] ?: 'A rede recusou a mensagem.'];
        // Quando a rede diz que a única DM do comentário já foi usada, marca para não tentar de novo.
        $this->db->update('social_comments', ['dm_sent_at' => date('Y-m-d H:i:s'), 'dm_by' => $userId, 'dm_text' => $res['ok'] ? $text : null], 'id = ?', [$rowId]);
        return $res['ok'] ? ['ok' => true] : ['ok' => false, 'error' => 'Esta pessoa já recebeu uma mensagem por este comentário.'];
    }

    private static function dmConsumed(array $res): bool
    {
        return !empty($res['data']['details']['privateReplyConsumed']);
    }

    public function setHidden(int $rowId, bool $hidden): array
    {
        $c = $this->find($rowId);
        if (!$c) return ['ok' => false, 'error' => 'Comentário não encontrado.'];
        $acc = $this->account((int) $c['account_id']);
        $api = $acc ? $this->api($acc) : null;
        if (!$api) return ['ok' => false, 'error' => 'Conta Zernio indisponível.'];
        $res = $api->setCommentHidden($c['post_id'], $c['comment_id'], $acc['zernio_account_id'], $hidden);
        if (!$res['ok']) return ['ok' => false, 'error' => $res['error'] ?: 'A rede não deixou ocultar este comentário.'];
        $this->db->update('social_comments', ['is_hidden' => $hidden ? 1 : 0], 'id = ?', [$rowId]);
        return ['ok' => true];
    }

    // ---------------------------------------------------------------- regras

    public function activeRules(): array
    {
        if ($this->rulesCache === null) {
            $this->rulesCache = $this->db->fetchAll("SELECT * FROM social_comment_rules WHERE is_active = 1 ORDER BY position, id");
        }
        return $this->rulesCache;
    }

    /**
     * Aplica a primeira regra que vale ao comentário (resposta e/ou DM), no máximo
     * uma vez por ação. Retorna o que foi feito (ou null se nenhuma regra valeu).
     */
    public function applyRules(array $c): ?array
    {
        $rule = SocialCommentRules::pickRule($this->activeRules(), $c);
        if (!$rule) return null;
        $acc = $this->account((int) $c['account_id']);
        $api = $acc ? $this->api($acc) : null;
        $done = ['rule_id' => (int) $rule['id'], 'reply' => null, 'dm' => null];

        $reply = trim((string) $rule['reply_text']);
        if ($reply !== '' && empty($c['replied_at']) && $this->claim((int) $rule['id'], (int) $c['id'], 'reply')) {
            $text = SocialCommentRules::render($reply, $c['author_name'] ?? null, $c['author_username'] ?? null);
            $res = $api ? $api->replyComment($c['post_id'], $acc['zernio_account_id'], $text, $c['comment_id'], 'auto-reply-' . $c['id'])
                        : ['ok' => false, 'error' => 'Conta Zernio indisponível.'];
            $this->finishRun((int) $c['id'], 'reply', $res, $text);
            if ($res['ok']) $this->db->update('social_comments', ['replied_at' => date('Y-m-d H:i:s'), 'replied_by' => null, 'reply_text' => $text], 'id = ?', [$c['id']]);
            $done['reply'] = $res['ok'] ? 'ok' : ($res['error'] ?: 'erro');
        }

        $dm = trim((string) $rule['dm_text']);
        if ($dm !== '' && empty($c['dm_sent_at']) && SocialCommentRules::canDm((string) $c['platform'], $c['commented_at'])
            && $this->claim((int) $rule['id'], (int) $c['id'], 'dm')) {
            $text = SocialCommentRules::render($dm, $c['author_name'] ?? null, $c['author_username'] ?? null);
            $res = $api ? $api->privateReply($c['post_id'], $c['comment_id'], $acc['zernio_account_id'], $text)
                        : ['ok' => false, 'error' => 'Conta Zernio indisponível.'];
            $this->finishRun((int) $c['id'], 'dm', $res, $text);
            if ($res['ok'] || self::dmConsumed($res)) $this->db->update('social_comments', ['dm_sent_at' => date('Y-m-d H:i:s'), 'dm_by' => null, 'dm_text' => $res['ok'] ? $text : null], 'id = ?', [$c['id']]);
            $done['dm'] = $res['ok'] ? 'ok' : ($res['error'] ?: 'erro');
        }
        return $done;
    }

    /** Reserva a ação para este comentário. false = alguém já fez (ou está fazendo). */
    private function claim(int $ruleId, int $rowId, string $action): bool
    {
        $st = $this->db->query(
            "INSERT IGNORE INTO social_comment_rule_runs (rule_id, comment_row_id, action, status) VALUES (?, ?, ?, 'pending')",
            [$ruleId, $rowId, $action]
        );
        return $st->rowCount() === 1;
    }

    private function finishRun(int $rowId, string $action, array $res, string $text): void
    {
        $this->db->query(
            "UPDATE social_comment_rule_runs SET status = ?, error = ?, text_sent = ? WHERE comment_row_id = ? AND action = ?",
            [$res['ok'] ? 'ok' : 'error', $res['ok'] ? null : mb_substr((string) ($res['error'] ?? 'erro'), 0, 500), $text, $rowId, $action]
        );
    }

    public function saveRule(array $in, ?int $userId, ?int $id = null): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        $keywords = trim((string) ($in['keywords'] ?? ''));
        $reply = trim((string) ($in['reply_text'] ?? ''));
        $dm = trim((string) ($in['dm_text'] ?? ''));
        $match = in_array($in['match_type'] ?? '', SocialCommentRules::MATCH_TYPES, true) ? $in['match_type'] : 'contains';
        $accountId = !empty($in['account_id']) ? (int) $in['account_id'] : null;
        if ($name === '') return ['ok' => false, 'error' => 'Dê um nome para a regra.'];
        if (!SocialCommentRules::keywords($keywords)) return ['ok' => false, 'error' => 'Informe ao menos uma palavra-chave.'];
        if ($reply === '' && $dm === '') return ['ok' => false, 'error' => 'Escreva a resposta pública, a mensagem direta ou as duas.'];
        if ($accountId && !$this->account($accountId)) return ['ok' => false, 'error' => 'Conta não encontrada.'];
        $data = ['name' => mb_substr($name, 0, 120), 'keywords' => mb_substr($keywords, 0, 500), 'match_type' => $match,
            'reply_text' => $reply ?: null, 'dm_text' => $dm ?: null, 'account_id' => $accountId,
            'is_active' => !empty($in['is_active']) ? 1 : 0];
        if ($id) {
            if (!$this->db->fetch("SELECT id FROM social_comment_rules WHERE id = ?", [$id])) return ['ok' => false, 'error' => 'Regra não encontrada.'];
            $this->db->update('social_comment_rules', $data, 'id = ?', [$id]);
        } else {
            $pos = (int) ($this->db->fetch("SELECT COALESCE(MAX(position), 0) + 1 AS p FROM social_comment_rules")['p'] ?? 1);
            $id = (int) $this->db->insert('social_comment_rules', $data + ['position' => $pos, 'created_by' => $userId, 'created_at' => date('Y-m-d H:i:s')]);
        }
        $this->rulesCache = null;
        return ['ok' => true, 'id' => $id];
    }

    // ---------------------------------------------------------------- entrada

    /** Evento comment.received: grava e aplica as regras. */
    public function ingestWebhook(array $payload): array
    {
        if (($payload['event'] ?? '') !== 'comment.received') return ['ok' => true, 'ignored' => 'evento'];
        $parsed = SocialCommentRules::fromWebhook($payload);
        if (!$parsed) return ['ok' => false, 'error' => 'evento sem comentário'];
        [$remoteId, $row] = $parsed;
        $acc = $this->accountByRemote($remoteId);
        if (!$acc) return ['ok' => true, 'ignored' => 'conta'];
        $saved = $this->upsert((int) $acc['id'], $row, 'webhook');
        $applied = $this->applyRules($saved['row']);
        return ['ok' => true, 'comment_row_id' => (int) $saved['row']['id'], 'applied' => $applied];
    }

    /**
     * Reserva do webhook (cron): busca os posts com comentários recentes de cada conta,
     * grava os comentários e aplica as regras.
     */
    public function syncRecent(int $hours = 48, int $maxPostsPerAccount = 15): array
    {
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - $hours * 3600);
        $stats = ['accounts' => 0, 'comments' => 0, 'new' => 0, 'auto' => 0, 'errors' => []];
        foreach ($this->accounts->all(true) as $acc) {
            $api = $this->api($acc);
            if (!$api) continue;
            $stats['accounts']++;
            $posts = $api->inboxPosts(['accountId' => $acc['zernio_account_id'], 'since' => $since, 'limit' => $maxPostsPerAccount, 'minComments' => 1]);
            if (!$posts['ok']) { $stats['errors'][] = ($acc['display_name'] ?: $acc['platform']) . ': ' . $posts['error']; continue; }
            foreach (array_slice((array) ($posts['data']['data'] ?? []), 0, $maxPostsPerAccount) as $p) {
                if (empty($p['id'])) continue;
                $res = $api->postComments((string) $p['id'], $acc['zernio_account_id']);
                if (!$res['ok']) { $stats['errors'][] = ($acc['display_name'] ?: $acc['platform']) . ': ' . $res['error']; continue; }
                foreach ((array) ($res['data']['comments'] ?? []) as $c) {
                    foreach (SocialCommentRules::fromApi((array) $c, (int) $acc['id'], (string) $acc['platform'], (string) $p['id']) as $row) {
                        $saved = $this->upsert((int) $acc['id'], $row, 'sync');
                        $stats['comments']++;
                        if ($saved['is_new']) {
                            $stats['new']++;
                            if ($this->applyRules($saved['row'])) $stats['auto']++;
                        }
                    }
                }
            }
        }
        return $stats;
    }

    // ---------------------------------------------------------------- tela

    /** Posts com comentários de uma conta (ao vivo na Zernio). */
    public function postsFor(array $acc, ?string $cursor = null): array
    {
        $api = $this->api($acc);
        if (!$api) return ['ok' => false, 'error' => 'Conta Zernio indisponível.', 'posts' => []];
        $res = $api->inboxPosts(['accountId' => $acc['zernio_account_id'], 'limit' => 30, 'cursor' => $cursor,
            'since' => gmdate('Y-m-d\TH:i:s\Z', strtotime('-90 days'))]);
        if (!$res['ok']) return ['ok' => false, 'error' => $res['error'], 'posts' => []];
        $posts = [];
        foreach ((array) ($res['data']['data'] ?? []) as $p) {
            if (empty($p['id'])) continue;
            $posts[] = [
                'id' => (string) $p['id'],
                'platform' => $p['platform'] ?? $acc['platform'],
                'content' => $p['content'] ?? '',
                'picture' => $p['picture'] ?? null,
                'permalink' => $p['permalink'] ?? null,
                'created_at' => SocialCommentRules::toLocal($p['createdTime'] ?? null),
                'comment_count' => (int) ($p['commentCount'] ?? 0),
                'like_count' => isset($p['likeCount']) ? (int) $p['likeCount'] : null,
            ];
        }
        usort($posts, fn($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
        return ['ok' => true, 'posts' => $posts, 'next_cursor' => $res['data']['pagination']['nextCursor'] ?? null];
    }

    /**
     * Comentários de um post (ao vivo), gravados para guardar quem respondeu, em conversa.
     * Não dispara regras (só webhook e cron disparam).
     */
    public function commentsFor(array $acc, string $postId): array
    {
        $api = $this->api($acc);
        if (!$api) return ['ok' => false, 'error' => 'Conta Zernio indisponível.', 'comments' => []];
        $res = $api->postComments($postId, $acc['zernio_account_id']);
        if (!$res['ok']) return ['ok' => false, 'error' => $res['error'], 'comments' => []];

        $flags = [];
        $ids = [];
        foreach ((array) ($res['data']['comments'] ?? []) as $c) {
            $c = (array) $c;
            foreach (SocialCommentRules::fromApi($c, (int) $acc['id'], (string) $acc['platform'], $postId) as $row) {
                $saved = $this->upsert((int) $acc['id'], $row, 'screen');
                $ids[$row['comment_id']] = (int) $saved['row']['id'];
            }
            $flags[(string) ($c['id'] ?? '')] = ['can_hide' => !empty($c['canHide']), 'can_reply' => !array_key_exists('canReply', $c) || !empty($c['canReply'])];
        }
        $local = [];
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            foreach ($this->db->fetchAll(
                "SELECT sc.*, ur.name AS replied_by_name, ud.name AS dm_by_name,
                        (SELECT r.name FROM social_comment_rule_runs rr JOIN social_comment_rules r ON r.id = rr.rule_id
                          WHERE rr.comment_row_id = sc.id AND rr.status = 'ok' ORDER BY rr.id LIMIT 1) AS rule_name
                 FROM social_comments sc
                 LEFT JOIN users ur ON ur.id = sc.replied_by
                 LEFT JOIN users ud ON ud.id = sc.dm_by
                 WHERE sc.id IN ($ph)", array_values($ids)) as $r) {
                $local[$r['comment_id']] = $r;
            }
        }

        $out = [];
        foreach ((array) ($res['data']['comments'] ?? []) as $c) {
            $c = (array) $c;
            $out[] = $this->shape($c, $local, $flags[(string) ($c['id'] ?? '')] ?? [], (string) $acc['platform']);
        }
        $post = (array) ($res['data']['post'] ?? []);
        return ['ok' => true, 'comments' => $out, 'post' => [
            'text' => $post['text'] ?? null, 'thumbnail' => $post['thumbnailUrl'] ?? null, 'permalink' => $post['permalink'] ?? null,
        ]];
    }

    private function shape(array $c, array $local, array $flags, string $platform): array
    {
        $l = $local[(string) ($c['id'] ?? '')] ?? [];
        $from = (array) ($c['from'] ?? []);
        $replies = [];
        foreach ((array) ($c['replies'] ?? []) as $r) $replies[] = $this->shape((array) $r, $local, ['can_hide' => !empty($r['canHide']), 'can_reply' => false], $platform);
        $at = SocialCommentRules::toLocal($c['createdTime'] ?? null);
        return [
            'row_id' => isset($l['id']) ? (int) $l['id'] : null,
            'id' => (string) ($c['id'] ?? ''),
            'message' => (string) ($c['message'] ?? ''),
            'created_at' => $at,
            'author' => ['name' => $from['name'] ?? null, 'username' => $from['username'] ?? null, 'picture' => $from['picture'] ?? null],
            'is_owner' => !empty($from['isOwner']),
            'is_hidden' => !empty($c['isHidden']),
            'like_count' => isset($c['likeCount']) ? (int) $c['likeCount'] : null,
            'can_reply' => $flags['can_reply'] ?? true,
            'can_hide' => $flags['can_hide'] ?? false,
            'can_dm' => empty($from['isOwner']) && empty($l['dm_sent_at']) && SocialCommentRules::canDm($platform, $at),
            'dm_platform' => in_array(strtolower($platform), SocialCommentRules::DM_PLATFORMS, true),
            'replied_at' => $l['replied_at'] ?? null,
            'replied_by' => $l['replied_by_name'] ?? null,
            'reply_text' => $l['reply_text'] ?? null,
            'auto' => !empty($l['replied_at']) && empty($l['replied_by']) || (!empty($l['dm_sent_at']) && empty($l['dm_by'])),
            'rule_name' => $l['rule_name'] ?? null,
            'dm_sent_at' => $l['dm_sent_at'] ?? null,
            'dm_by' => $l['dm_by_name'] ?? null,
            'replies' => $replies,
        ];
    }

    // ---------------------------------------------------------------- webhook

    /** Cadastra o webhook de comentários na Zernio para a conexão. */
    public function activateWebhook(int $connectionId, string $publicBase): array
    {
        $api = $this->connections->apiFor($connectionId);
        if (!$api) return ['ok' => false, 'error' => 'Conta Zernio não encontrada.'];
        $base = rtrim($publicBase, '/');
        if ($base === '' || preg_match('#//(localhost|127\.0\.0\.1)#', $base)) {
            return ['ok' => false, 'error' => 'Configure o endereço público do sistema (Configurações > URL pública) para a Zernio conseguir avisar.'];
        }
        $secret = bin2hex(random_bytes(24));
        $res = $api->createWebhook('helpdeskON - comentários', $base . '/zernio/webhook/' . $connectionId, ['comment.received'], $secret);
        if (!$res['ok']) return ['ok' => false, 'error' => $res['error'] ?: 'A Zernio não aceitou o webhook.'];
        $this->db->update('zernio_connections', [
            'webhook_id' => (string) ($res['data']['webhook']['_id'] ?? ''),
            'webhook_secret_enc' => CredentialCrypto::encrypt($secret),
            'webhook_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$connectionId]);
        return ['ok' => true];
    }

    public function webhookSecret(int $connectionId): ?string
    {
        $row = $this->db->fetch("SELECT webhook_secret_enc FROM zernio_connections WHERE id = ? AND is_active = 1", [$connectionId]);
        if (!$row || empty($row['webhook_secret_enc'])) return null;
        return CredentialCrypto::decrypt($row['webhook_secret_enc']) ?: null;
    }
}
