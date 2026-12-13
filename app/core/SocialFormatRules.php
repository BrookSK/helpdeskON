<?php

/**
 * Formatos de publicação por rede social (pura, sem banco).
 *
 * Cada formato diz qual `post_type` do item usa, que mídia aceita, quantas,
 * em que tamanhos (a primeira proporção é a padrão) e os limites de vídeo.
 * A mesma tabela vai para o navegador (tela de nova publicação) e valida no
 * servidor. Tamanhos e limites seguem a documentação da Zernio por rede.
 */
final class SocialFormatRules
{
    private const IMG_4_5 = ['key' => '4:5', 'label' => 'Retrato 4:5', 'w' => 1080, 'h' => 1350];
    private const IMG_1_1 = ['key' => '1:1', 'label' => 'Quadrado 1:1', 'w' => 1080, 'h' => 1080];
    private const IMG_191 = ['key' => '1.91:1', 'label' => 'Paisagem 1.91:1', 'w' => 1200, 'h' => 627];
    private const V_9_16 = ['key' => '9:16', 'label' => 'Vertical 9:16', 'w' => 1080, 'h' => 1920];
    private const V_16_9 = ['key' => '16:9', 'label' => 'Horizontal 16:9', 'w' => 1920, 'h' => 1080];

    /** Limites de legenda por rede (caracteres). */
    public const CAPTION_LIMITS = [
        'instagram' => 2200, 'facebook' => 63206, 'linkedin' => 3000, 'youtube' => 5000,
        'tiktok' => 2200, 'twitter' => 280, 'x' => 280, 'threads' => 500, 'pinterest' => 500, 'bluesky' => 300,
    ];

    /** Legenda visível antes do "mais" no feed (aproximado, para a prévia). */
    public const CAPTION_FOLD = ['instagram' => 125, 'facebook' => 240, 'linkedin' => 210, 'tiktok' => 80, 'youtube' => 100];

    /**
     * Formatos de uma rede. Chave do formato → definição.
     * media: image | video | image_or_video | document
     * aspects: [] = mantém a mídia como está (sem ajuste)
     */
    public static function formatsFor(string $platform): array
    {
        $p = strtolower($platform);
        switch ($p) {
            case 'instagram':
                return [
                    'feed' => self::f('Feed', 'image', 'image', 1, 1, [self::IMG_4_5, self::IMG_1_1, self::IMG_191], null, 8),
                    'carousel' => self::f('Carrossel', 'carousel', 'image_or_video', 2, 20, [self::IMG_4_5, self::IMG_1_1], ['min' => 3, 'max' => 60, 'mb' => 300], 8),
                    'story' => self::f('Story', 'story', 'image_or_video', 1, 1, [self::V_9_16], ['min' => 1, 'max' => 60, 'mb' => 100], 8, false),
                    'reel' => self::f('Reel', 'reel', 'video', 1, 1, [self::V_9_16], ['min' => 3, 'max' => 900, 'mb' => 300]),
                ];
            case 'facebook':
                return [
                    'feed' => self::f('Feed', 'image', 'image', 1, 1, [self::IMG_4_5, self::IMG_1_1, self::IMG_191], null, 10),
                    'carousel' => self::f('Várias imagens', 'carousel', 'image_or_video', 2, 10, [self::IMG_1_1, self::IMG_4_5], ['min' => 1, 'max' => 240 * 60, 'mb' => 200], 10),
                    'video' => self::f('Vídeo', 'video', 'video', 1, 1, [], ['min' => 1, 'max' => 240 * 60, 'mb' => 200]),
                ];
            case 'linkedin':
                return [
                    'image' => self::f('Imagem', 'image', 'image', 1, 1, [self::IMG_191, self::IMG_1_1, self::IMG_4_5], null, 8),
                    'carousel' => self::f('Várias imagens', 'carousel', 'image', 2, 20, [self::IMG_1_1, self::IMG_4_5, self::IMG_191], null, 8),
                    'video' => self::f('Vídeo', 'video', 'video', 1, 1, [], ['min' => 3, 'max' => 600, 'mb' => 200]),
                    'document' => self::f('Documento (PDF)', 'document', 'document', 1, 1, [], null, 100),
                ];
            case 'youtube':
                return [
                    'video' => self::f('Vídeo', 'video', 'video', 1, 1, [self::V_16_9], ['min' => 1, 'max' => 12 * 3600, 'mb' => 200]),
                    'short' => self::f('Short', 'short', 'video', 1, 1, [self::V_9_16], ['min' => 1, 'max' => 180, 'mb' => 200]),
                ];
            case 'tiktok':
                return [
                    'video' => self::f('Vídeo', 'video', 'video', 1, 1, [self::V_9_16], ['min' => 3, 'max' => 600, 'mb' => 200]),
                ];
            default:
                return [
                    'image' => self::f('Imagem', 'image', 'image', 1, 1, [], null, 20),
                    'carousel' => self::f('Carrossel', 'carousel', 'image_or_video', 2, 20, [], ['min' => 1, 'max' => 3600, 'mb' => 200], 20),
                    'video' => self::f('Vídeo', 'video', 'video', 1, 1, [], ['min' => 1, 'max' => 3600, 'mb' => 200]),
                ];
        }
    }

    /** Formato padrão da rede (o primeiro). */
    public static function defaultFormat(string $platform): string
    {
        return (string) array_key_first(self::formatsFor($platform));
    }

    /** Definição de um formato, ou null. */
    public static function get(string $platform, string $format): ?array
    {
        return self::formatsFor($platform)[$format] ?? null;
    }

    /** Formato a partir do post_type gravado no item (para o pop-up de edição). */
    public static function formatForPostType(string $platform, string $postType): ?string
    {
        foreach (self::formatsFor($platform) as $key => $f) {
            if ($f['post_type'] === $postType) return $key;
        }
        return null;
    }

    public static function captionLimit(string $platform): ?int
    {
        return self::CAPTION_LIMITS[strtolower($platform)] ?? null;
    }

    /**
     * Confere as mídias para o formato.
     * $media: lista de ['kind' => image|video|document, 'width'?, 'height'?, 'duration'? (s), 'size'? (bytes)]
     * @return array{errors: string[], warnings: string[], needs_reframe: int[]} índices de vídeo com proporção errada
     */
    public static function validate(string $platform, string $format, array $media): array
    {
        $out = ['errors' => [], 'warnings' => [], 'needs_reframe' => []];
        $f = self::get($platform, $format);
        if (!$f) {
            $out['errors'][] = 'Formato inválido para esta rede.';
            return $out;
        }
        $n = count($media);
        if ($n < $f['min_count']) {
            $out['errors'][] = $f['min_count'] === 1 ? "{$f['label']} precisa de uma mídia." : "{$f['label']} precisa de pelo menos {$f['min_count']} mídias.";
        }
        if ($n > $f['max_count']) {
            $out['errors'][] = $f['max_count'] === 1 ? "{$f['label']} aceita só uma mídia." : "{$f['label']} aceita no máximo {$f['max_count']} mídias.";
        }
        foreach (array_values($media) as $i => $m) {
            $kind = $m['kind'] ?? null;
            $pos = $n > 1 ? ' (mídia ' . ($i + 1) . ')' : '';
            if (!self::accepts($f['media'], $kind)) {
                $out['errors'][] = $f['label'] . ' não aceita ' . self::kindLabel($kind) . $pos . '.';
                continue;
            }
            $size = (int) ($m['size'] ?? 0);
            if ($kind === 'image' && $f['image_mb'] && $size > $f['image_mb'] * 1048576) {
                // A imagem é recortada e recomprimida antes do envio; só avisa.
                $out['warnings'][] = "Imagem acima de {$f['image_mb']} MB{$pos}: será recomprimida.";
            }
            if ($kind === 'document' && $size > $f['image_mb'] * 1048576) {
                $out['errors'][] = "Documento acima de {$f['image_mb']} MB.";
            }
            if ($kind === 'video' && $f['video']) {
                $d = isset($m['duration']) ? (float) $m['duration'] : null;
                if ($d !== null && $d < $f['video']['min']) $out['errors'][] = "{$f['label']}: vídeo precisa ter pelo menos {$f['video']['min']} s{$pos}.";
                if ($d !== null && $d > $f['video']['max']) $out['errors'][] = "{$f['label']}: vídeo pode ter no máximo " . self::duration($f['video']['max']) . "{$pos}.";
                if ($size > $f['video']['mb'] * 1048576) $out['errors'][] = "{$f['label']}: vídeo pode ter no máximo {$f['video']['mb']} MB{$pos}.";
                if ($f['aspects'] && !empty($m['width']) && !empty($m['height'])
                    && !self::aspectMatches((int) $m['width'], (int) $m['height'], $f['aspects'][0])) {
                    $out['needs_reframe'][] = $i;
                }
            }
        }
        return $out;
    }

    /** A proporção da mídia bate com a do formato (tolerância de 3%)? */
    public static function aspectMatches(int $w, int $h, array $aspect): bool
    {
        if ($w <= 0 || $h <= 0) return true;
        $a = $w / $h;
        $t = $aspect['w'] / $aspect['h'];
        return abs($a - $t) / $t <= 0.03;
    }

    /** Tudo o que o navegador precisa, por rede. */
    public static function catalog(array $platforms): array
    {
        $out = [];
        foreach (array_unique(array_map('strtolower', $platforms)) as $p) {
            $out[$p] = [
                'formats' => self::formatsFor($p),
                'caption_limit' => self::captionLimit($p),
                'caption_fold' => self::CAPTION_FOLD[$p] ?? 150,
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------------

    private static function f(string $label, string $postType, string $media, int $min, int $max, array $aspects, ?array $video, ?int $imageMb = null, bool $showsCaption = true): array
    {
        return [
            'label' => $label, 'post_type' => $postType, 'media' => $media,
            'min_count' => $min, 'max_count' => $max, 'aspects' => $aspects,
            'video' => $video, 'image_mb' => $imageMb, 'shows_caption' => $showsCaption,
        ];
    }

    private static function accepts(string $media, ?string $kind): bool
    {
        switch ($media) {
            case 'image': return $kind === 'image';
            case 'video': return $kind === 'video';
            case 'image_or_video': return $kind === 'image' || $kind === 'video';
            case 'document': return $kind === 'document';
        }
        return false;
    }

    private static function kindLabel(?string $kind): string
    {
        return ['image' => 'imagem', 'video' => 'vídeo', 'document' => 'documento'][$kind] ?? 'este tipo de arquivo';
    }

    private static function duration(int $s): string
    {
        if ($s < 120) return "{$s} s";
        if ($s < 3600) return intdiv($s, 60) . ' min';
        return intdiv($s, 3600) . ' h';
    }
}
