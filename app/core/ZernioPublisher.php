<?php

/**
 * Envia itens aprovados do Marketing para a Zernio (upload de mídia + criação do
 * post agendado) e sincroniza o status de publicação.
 */
class ZernioPublisher
{
    /**
     * Agenda o item na Zernio. Atualiza status/campos do item e o histórico.
     * Retorna ['ok' => bool, 'error' => ?string].
     */
    public static function schedule(int $itemId, ?int $actorId = null): array
    {
        $items = new MarketingItem();
        $item = $items->findById($itemId);
        if (!$item) return ['ok' => false, 'error' => 'Item não encontrado.'];
        if (!ZernioRules::canSchedule($item)) {
            return ['ok' => false, 'error' => 'Item sem conta Zernio ou fora do status aprovado.'];
        }
        $account = (new ZernioAccount())->findById($item['zernio_account_id']);
        if (!$account) return self::fail($items, $item, $actorId, 'Conta Zernio do item não existe mais.');
        $api = (new ZernioConnection())->apiFor($account['connection_id']);
        if (!$api) return self::fail($items, $item, $actorId, 'API key da conta Zernio indisponível.');

        // Mídias anexadas que o tipo publica, na ordem de envio.
        $type = ZernioRules::normalizeType($item['post_type'] ?? 'image');
        $media = ZernioRules::selectMedia($type, $items->getAttachments($itemId));
        $err = ZernioRules::validateMedia($type, $media);
        if ($err) return self::fail($items, $item, $actorId, $err);

        $urls = [];
        foreach ($media as $m) {
            $att = $m['att'];
            $full = PUBLIC_PATH . '/' . ltrim($att['file_path'], '/');
            if (!is_file($full)) return self::fail($items, $item, $actorId, 'Arquivo não encontrado no servidor: ' . $att['file_name']);
            $mime = $att['file_type'] ?: ['video' => 'video/mp4', 'document' => 'application/pdf'][$m['kind']] ?? 'image/jpeg';
            $up = $api->uploadMedia($full, $mime, $att['file_name']);
            if (!$up['ok']) return self::fail($items, $item, $actorId, $up['error'] ?: 'Falha no upload de mídia.');
            $urls[] = ['kind' => $m['kind'], 'url' => $up['data']['url']];
        }

        $payload = ZernioRules::buildPayload($item, $account, $urls);
        $res = $api->createPost($payload, 'helpdeskon-mkt-' . $itemId . '-' . substr(md5(json_encode($payload)), 0, 12));
        if (!$res['ok']) return self::fail($items, $item, $actorId, $res['error'] ?: 'Erro ao criar post na Zernio.');

        $post = $res['data']['post'] ?? $res['data'];
        $postId = $post['id'] ?? ($post['_id'] ?? null);

        // O envio roda em segundo plano: se alguém pediu ajustes, rejeitou ou excluiu o
        // item nesse meio-tempo, o post não pode ir ao ar.
        if (!self::stillApproved($items, $itemId)) {
            if ($postId) $api->deletePost($postId);
            return ['ok' => false, 'error' => 'O item mudou de situação durante o envio; o agendamento foi cancelado.', 'cancelled' => true];
        }
        $remote = ZernioRules::mapRemoteStatus($post['status'] ?? 'scheduled') ?? 'agendado';
        $update = [
            'status' => $remote === 'falhou' ? 'falhou' : $remote,
            'zernio_post_id' => $postId,
            'zernio_status' => $post['status'] ?? 'scheduled',
            'zernio_error' => null,
        ];
        if ($remote === 'publicado') $update['published_at'] = date('Y-m-d H:i:s');
        $items->update($itemId, $update);
        $items->addHistory($itemId, $actorId, 'scheduled', 'Enviado à Zernio (' . ($account['display_name'] ?: $account['platform']) . ').');
        return ['ok' => true, 'error' => null];
    }

    /**
     * Cancela na Zernio o post ainda não publicado de um item (antes de devolver
     * para aprovação/ajustes). Item sem post na Zernio: ok. Retorna ['ok','error'].
     */
    public static function cancel(array $item): array
    {
        if (empty($item['zernio_post_id']) || empty($item['zernio_account_id'])) return ['ok' => true, 'error' => null];
        $account = (new ZernioAccount())->findById($item['zernio_account_id']);
        $api = $account ? (new ZernioConnection())->apiFor($account['connection_id']) : null;
        if (!$api) return ['ok' => false, 'error' => 'API key da conta Zernio indisponível para cancelar o agendamento.'];
        $res = $api->deletePost($item['zernio_post_id']);
        // 404 = já não existe na Zernio, o objetivo (não publicar) está cumprido.
        if (!$res['ok'] && $res['http'] !== 404) return ['ok' => false, 'error' => $res['error'] ?: 'Falha ao cancelar na Zernio.'];
        (new MarketingItem())->update($item['id'], ['zernio_post_id' => null, 'zernio_status' => null, 'zernio_url' => null]);
        return ['ok' => true, 'error' => null];
    }

    private static function stillApproved(MarketingItem $items, int $id): bool
    {
        $now = $items->findById($id);
        return $now && in_array($now['status'], ['aprovado', 'falhou'], true);
    }

    private static function fail(MarketingItem $items, array $item, ?int $actorId, string $msg): array
    {
        if (!self::stillApproved($items, (int) $item['id'])) return ['ok' => false, 'error' => $msg, 'cancelled' => true];
        $items->update($item['id'], ['status' => 'falhou', 'zernio_error' => mb_substr($msg, 0, 1000)]);
        $items->addHistory($item['id'], $actorId, 'failed', $msg);
        return ['ok' => false, 'error' => $msg];
    }

    /** Consulta a Zernio para itens agendados e atualiza publicado/falhou. Retorna contagem. */
    public static function syncStatuses(): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll(
            "SELECT mi.id, mi.zernio_post_id, mi.title, mi.assigned_to, za.connection_id
             FROM marketing_items mi JOIN zernio_accounts za ON za.id = mi.zernio_account_id
             WHERE mi.status = 'agendado' AND mi.zernio_post_id IS NOT NULL LIMIT 100"
        );
        $items = new MarketingItem();
        $conn = new ZernioConnection();
        $apis = [];
        $published = 0; $failed = 0;
        foreach ($rows as $r) {
            $cid = $r['connection_id'];
            if (!array_key_exists($cid, $apis)) $apis[$cid] = $conn->apiFor($cid);
            if (!$apis[$cid]) continue;
            $res = $apis[$cid]->getPost($r['zernio_post_id']);
            if (!$res['ok']) continue;
            $post = $res['data']['post'] ?? $res['data'];
            $remote = $post['status'] ?? null;
            $new = ZernioRules::mapRemoteStatus($remote);
            if ($new === 'publicado') {
                $url = $post['platforms'][0]['platformPostUrl'] ?? null;
                $items->update($r['id'], ['status' => 'publicado', 'zernio_status' => $remote, 'zernio_url' => $url, 'published_at' => date('Y-m-d H:i:s')]);
                $items->addHistory($r['id'], null, 'published', 'Publicado pela Zernio.');
                $published++;
            } elseif ($new === 'falhou') {
                $msg = $post['platforms'][0]['error'] ?? ($post['error'] ?? 'A Zernio não conseguiu publicar.');
                if (is_array($msg)) $msg = $msg['message'] ?? json_encode($msg);
                $items->update($r['id'], ['status' => 'falhou', 'zernio_status' => $remote, 'zernio_error' => mb_substr((string)$msg, 0, 1000)]);
                $items->addHistory($r['id'], null, 'failed', (string)$msg);
                if ($r['assigned_to']) {
                    try {
                        $db->insert('notifications', ['user_id' => $r['assigned_to'], 'title' => 'Falha ao publicar', 'message' => "A publicação \"{$r['title']}\" falhou na Zernio: {$msg}", 'type' => 'system']);
                    } catch (\Throwable $e) { /* ignora */ }
                }
                $failed++;
            }
        }
        return ['checked' => count($rows), 'published' => $published, 'failed' => $failed];
    }
}
