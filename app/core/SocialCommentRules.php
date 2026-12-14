<?php

/**
 * Comentários das redes pela Zernio (regras puras): leitura dos dados da API e do
 * webhook, escolha da regra de resposta automática, texto com {nome}, quando a
 * DM é permitida e assinatura do webhook.
 */
final class SocialCommentRules
{
    /** Redes com mensagem direta ao autor do comentário (resposta privada). */
    public const DM_PLATFORMS = ['instagram', 'facebook'];
    /** A resposta privada só vale até 7 dias depois do comentário. */
    public const DM_WINDOW_DAYS = 7;
    public const MATCH_TYPES = ['contains', 'exact'];

    /** Minúsculas, sem acento, só letras/números separados por um espaço. */
    public static function normalize(?string $text): string
    {
        $t = mb_strtolower((string) $text, 'UTF-8');
        $t = strtr($t, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);
        $t = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t);
        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /** Palavras-chave da regra, normalizadas (separadas por vírgula ou quebra de linha). */
    public static function keywords(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/[,\n;]+/', (string) $raw) as $k) {
            $n = self::normalize($k);
            if ($n !== '') $out[$n] = $n;
        }
        return array_values($out);
    }

    /** O texto bate com a regra? contains = palavra/frase inteira; exact = comentário igual. */
    public static function matches(array $rule, ?string $text): bool
    {
        $norm = self::normalize($text);
        if ($norm === '') return false;
        $type = in_array($rule['match_type'] ?? '', self::MATCH_TYPES, true) ? $rule['match_type'] : 'contains';
        foreach (self::keywords($rule['keywords'] ?? '') as $kw) {
            if ($type === 'exact' ? $norm === $kw : str_contains(' ' . $norm . ' ', ' ' . $kw . ' ')) return true;
        }
        return false;
    }

    /**
     * Primeira regra que vale para o comentário: ativa, da conta (ou de todas),
     * criada antes do comentário, e com texto que bate. Comentário da própria conta: nenhuma.
     *
     * @param array $comment account_id, message, is_owner, commented_at
     */
    public static function pickRule(array $rules, array $comment): ?array
    {
        if (!empty($comment['is_owner'])) return null;
        usort($rules, fn($a, $b) => [(int) ($a['position'] ?? 0), (int) $a['id']] <=> [(int) ($b['position'] ?? 0), (int) $b['id']]);
        $at = (string) ($comment['commented_at'] ?? '');
        foreach ($rules as $r) {
            if (empty($r['is_active'])) continue;
            if (!empty($r['account_id']) && (int) $r['account_id'] !== (int) $comment['account_id']) continue;
            // Só comentários feitos depois da regra: nunca responde o passado.
            if ($at === '' || $at < (string) $r['created_at']) continue;
            if (trim((string) ($r['reply_text'] ?? '')) === '' && trim((string) ($r['dm_text'] ?? '')) === '') continue;
            if (self::matches($r, $comment['message'] ?? '')) return $r;
        }
        return null;
    }

    /** Troca {nome} pelo primeiro nome do autor (ou @usuário). Sem nome, tira o marcador sem deixar ", !". */
    public static function render(string $template, ?string $name, ?string $username = null): string
    {
        $first = trim(explode(' ', trim((string) $name))[0] ?? '');
        if ($first === '' && trim((string) $username) !== '') $first = '@' . ltrim(trim((string) $username), '@');
        if ($first === '') {
            $template = preg_replace('/[ \t]*,?[ \t]*\{nome\}/u', '', $template);
        }
        $out = str_replace('{nome}', $first, $template);
        return trim(preg_replace('/[ \t]{2,}/', ' ', $out));
    }

    /** Dá para mandar DM a este comentário? (rede com resposta privada e dentro de 7 dias) */
    public static function canDm(string $platform, ?string $commentedAt, ?int $nowTs = null): bool
    {
        if (!in_array(strtolower($platform), self::DM_PLATFORMS, true)) return false;
        if (!$commentedAt) return false;
        $ts = strtotime($commentedAt);
        return $ts !== false && (($nowTs ?? time()) - $ts) <= self::DM_WINDOW_DAYS * 86400;
    }

    /** Data da API (ISO 8601, UTC) para o horário local do sistema. */
    public static function toLocal(?string $iso): ?string
    {
        if (!$iso) return null;
        $ts = strtotime($iso);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    /**
     * Comentário da API (GET /v1/inbox/comments/{postId}) → linha de social_comments.
     * Inclui as respostas aninhadas (achatadas, com parent_comment_id).
     *
     * @return array[] linhas
     */
    public static function fromApi(array $c, int $accountId, string $platform, string $postId, ?string $parentId = null): array
    {
        if (empty($c['id'])) return [];
        $from = is_array($c['from'] ?? null) ? $c['from'] : [];
        $rows = [[
            'account_id' => $accountId,
            'platform' => strtolower((string) ($c['platform'] ?? $platform)),
            'post_id' => $postId,
            'comment_id' => (string) $c['id'],
            'parent_comment_id' => $parentId ?? (!empty($c['parentId']) ? (string) $c['parentId'] : null),
            'author_id' => isset($from['id']) ? (string) $from['id'] : null,
            'author_name' => $from['name'] ?? null,
            'author_username' => $from['username'] ?? null,
            'author_picture' => $from['picture'] ?? null,
            'is_owner' => !empty($from['isOwner']) ? 1 : 0,
            'message' => (string) ($c['message'] ?? ''),
            'commented_at' => self::toLocal($c['createdTime'] ?? null),
            'is_hidden' => !empty($c['isHidden']) ? 1 : 0,
        ]];
        foreach ((array) ($c['replies'] ?? []) as $r) {
            if (is_array($r)) $rows = array_merge($rows, self::fromApi($r, $accountId, $platform, $postId, (string) $c['id']));
        }
        return $rows;
    }

    /**
     * Evento comment.received → [zernioAccountId, linha]. null se faltar o essencial.
     */
    public static function fromWebhook(array $payload): ?array
    {
        $c = $payload['comment'] ?? null;
        $acc = $payload['account'] ?? null;
        if (!is_array($c) || !is_array($acc) || empty($c['id'])) return null;
        $zernioAccountId = (string) ($acc['accountId'] ?? $acc['id'] ?? '');
        if ($zernioAccountId === '') return null;
        $post = is_array($payload['post'] ?? null) ? $payload['post'] : [];
        $postId = (string) ($c['postId'] ?? '') ?: (string) ($c['platformPostId'] ?? '') ?: (string) ($post['platformPostId'] ?? $post['id'] ?? '');
        if ($postId === '') return null;
        $author = is_array($c['author'] ?? null) ? $c['author'] : [];
        return [$zernioAccountId, [
            'platform' => strtolower((string) ($c['platform'] ?? $acc['platform'] ?? '')),
            'post_id' => $postId,
            'comment_id' => (string) $c['id'],
            'parent_comment_id' => !empty($c['parentCommentId']) ? (string) $c['parentCommentId'] : null,
            'author_id' => isset($author['id']) ? (string) $author['id'] : null,
            'author_name' => $author['name'] ?? null,
            'author_username' => $author['username'] ?? null,
            'author_picture' => $author['picture'] ?? null,
            'is_owner' => !empty($author['isOwnAccount']) ? 1 : 0,
            'message' => (string) ($c['text'] ?? ''),
            'commented_at' => self::toLocal($c['createdAt'] ?? ($payload['timestamp'] ?? null)),
        ]];
    }

    /** Assinatura do webhook: HMAC-SHA256 (hex) do corpo cru com o segredo. */
    public static function signatureValid(string $rawBody, ?string $secret, ?string $header): bool
    {
        $secret = (string) $secret;
        $sig = strtolower(trim((string) $header));
        if (str_starts_with($sig, 'sha256=')) $sig = substr($sig, 7);
        if ($secret === '' || $sig === '') return false;
        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $sig);
    }
}
