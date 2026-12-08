<?php

/**
 * Regras puras (sem banco/HTTP) da integração Zernio com o módulo de Marketing:
 * tipos de post, montagem do payload, decisão de aprovação, mapeamento de status
 * remoto e classificação para o relatório.
 */
class ZernioRules
{
    public const TYPES = ['image', 'carousel', 'video'];

    public const TYPE_LABELS = [
        'image' => 'Post (imagem)',
        'carousel' => 'Carrossel',
        'video' => 'Vídeo',
    ];

    /** Tipos de aprovação gravados no item. */
    public const APPROVAL_MANUAL = 'manual';
    public const APPROVAL_BULK = 'massa';
    public const APPROVAL_WAIVED = 'dispensada';

    public const APPROVAL_LABELS = [
        'manual' => 'Aprovado manualmente',
        'massa' => 'Aprovado em massa',
        'dispensada' => 'Sem aprovação (conta dispensada)',
    ];

    /** Status que podem ser arquivados em massa (itens ainda não aprovados). */
    public const ARCHIVABLE_STATUSES = ['rascunho', 'ideia', 'em_producao', 'aguardando_aprovacao', 'rejeitado'];

    public static function normalizeType($type): string
    {
        return in_array($type, self::TYPES, true) ? $type : 'image';
    }

    /**
     * Valida a mídia para o tipo escolhido. $media = lista de ['kind' => image|video].
     * Retorna mensagem de erro ou null se válido.
     */
    public static function validateMedia(string $type, array $media): ?string
    {
        $images = 0; $videos = 0;
        foreach ($media as $m) {
            if (($m['kind'] ?? '') === 'video') $videos++;
            elseif (($m['kind'] ?? '') === 'image') $images++;
        }
        switch ($type) {
            case 'image':
                if ($images < 1) return 'Post de imagem exige uma imagem anexada.';
                if ($images + $videos > 1) return 'Post de imagem aceita apenas uma mídia. Use Carrossel para várias.';
                return null;
            case 'carousel':
                if ($images + $videos < 2) return 'Carrossel exige ao menos 2 mídias anexadas.';
                if ($images + $videos > 20) return 'Carrossel aceita no máximo 20 mídias.';
                return null;
            case 'video':
                if ($videos !== 1) return 'Post de vídeo exige exatamente um vídeo anexado.';
                if ($images > 0) return 'Post de vídeo não aceita imagens junto. Use apenas o vídeo.';
                return null;
        }
        return 'Tipo de post inválido.';
    }

    /** Classifica o anexo como image|video|null a partir do nome/MIME. */
    public static function mediaKind(?string $fileName, ?string $fileType): ?string
    {
        if (MarketingRules::isImageAttachment($fileName, $fileType)) return 'image';
        if ($fileType && strpos($fileType, 'video/') === 0) return 'video';
        if ($fileName && preg_match('/\.(mp4|mov|m4v|webm|avi|mpe?g)$/i', $fileName)) return 'video';
        return null;
    }

    /** Converte "Y-m-d H:i[:s]" de Brasília para ISO 8601 com offset. */
    public static function toIso(?string $local, string $tz = 'America/Sao_Paulo'): ?string
    {
        if (!$local) return null;
        try {
            $dt = new DateTime(str_replace('T', ' ', $local), new DateTimeZone($tz));
            return $dt->format('Y-m-d\TH:i:sP');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Monta o corpo de POST /v2/posts.
     * $mediaUrls: URLs públicas já enviadas à Zernio, em ordem.
     */
    public static function buildPayload(array $item, array $account, array $mediaUrls, string $tz = 'America/Sao_Paulo'): array
    {
        $type = self::normalizeType($item['post_type'] ?? 'image');
        $items = [];
        foreach ($mediaUrls as $m) {
            $items[] = ['type' => $m['kind'] === 'video' ? 'video' : 'image', 'url' => $m['url']];
        }
        $payload = [
            'content' => (string)($item['copy'] ?? ''),
            'mediaItems' => $items,
            'platforms' => [[
                'platform' => $account['platform'],
                'accountId' => $account['zernio_account_id'],
            ]],
            'timezone' => $tz,
        ];
        $iso = self::toIso($item['scheduled_at'] ?? null, $tz);
        if ($iso && strtotime($iso) > time()) {
            $payload['scheduledFor'] = $iso;
        } else {
            $payload['publishNow'] = true;
        }
        if ($type === 'video' && $account['platform'] === 'instagram') {
            // Vídeo único no Instagram vira Reel; também aparece no feed.
            $payload['platforms'][0]['platformSpecificData'] = ['shareToFeed' => true];
        }
        return $payload;
    }

    /** O destino exige aprovação? Conta sem registro exige por segurança. */
    public static function requiresApproval(?array $account): bool
    {
        if (!$account) return true;
        return !empty($account['requires_approval']);
    }

    /** Tipo de aprovação gravado conforme a origem da ação. */
    public static function approvalType(bool $bulk): string
    {
        return $bulk ? self::APPROVAL_BULK : self::APPROVAL_MANUAL;
    }

    /** Mapeia o status do post na Zernio para o status do item. null = sem mudança. */
    public static function mapRemoteStatus(?string $remote): ?string
    {
        switch (strtolower((string)$remote)) {
            case 'published': return 'publicado';
            case 'failed': return 'falhou';
            case 'partial': return 'falhou';
            case 'scheduled':
            case 'publishing':
            case 'queued': return 'agendado';
            default: return null;
        }
    }

    /** O item pode ser arquivado? */
    public static function canArchive(string $status): bool
    {
        return in_array($status, self::ARCHIVABLE_STATUSES, true);
    }

    /** O item (aprovado/falhou) pode ser enviado à Zernio? */
    public static function canSchedule(array $item): bool
    {
        return !empty($item['zernio_account_id'])
            && in_array($item['status'] ?? '', ['aprovado', 'falhou'], true);
    }

    /**
     * Categoria do relatório de aprovação.
     * aprovado_manual | aprovado_massa | dispensada | rejeitado | ajustes | pendente | outro
     */
    public static function reportBucket(array $item): string
    {
        $status = $item['status'] ?? '';
        $type = $item['approval_type'] ?? null;
        if ($status === 'rejeitado') return 'rejeitado';
        if ($status === 'em_producao' && trim((string)($item['review_notes'] ?? '')) !== '') return 'ajustes';
        if ($type === self::APPROVAL_WAIVED) return 'dispensada';
        if ($type === self::APPROVAL_BULK) return 'aprovado_massa';
        if ($type === self::APPROVAL_MANUAL) return 'aprovado_manual';
        if ($status === 'aguardando_aprovacao') return 'pendente';
        return 'outro';
    }

    public static function bucketLabel(string $bucket): string
    {
        $map = [
            'aprovado_manual' => 'Aprovado manualmente',
            'aprovado_massa' => 'Aprovado em massa',
            'dispensada' => 'Sem aprovação (conta dispensada)',
            'rejeitado' => 'Rejeitado',
            'ajustes' => 'Precisa de ajuste',
            'pendente' => 'Aguardando aprovação',
            'outro' => 'Em andamento',
        ];
        return $map[$bucket] ?? $bucket;
    }

    /** Extrai do retorno da Zernio os campos que usamos de uma conta. */
    public static function normalizeRemoteAccount(array $a): ?array
    {
        $id = $a['id'] ?? ($a['_id'] ?? null);
        $platform = $a['platform'] ?? null;
        if (!$id || !$platform) return null;
        $profile = $a['profileId'] ?? ($a['profile'] ?? null);
        if (is_array($profile)) $profile = $profile['id'] ?? ($profile['_id'] ?? null);
        return [
            'zernio_account_id' => (string)$id,
            'zernio_profile_id' => $profile ? (string)$profile : null,
            'platform' => strtolower((string)$platform),
            'display_name' => $a['displayName'] ?? ($a['name'] ?? ($a['username'] ?? null)),
            'username' => $a['username'] ?? null,
            'avatar' => $a['profilePicture'] ?? ($a['avatar'] ?? ($a['picture'] ?? null)),
            'is_active' => (($a['isActive'] ?? true) === false || ($a['status'] ?? '') === 'disconnected') ? 0 : 1,
        ];
    }
}
