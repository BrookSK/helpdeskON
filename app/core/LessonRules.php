<?php

/**
 * Regras puras (sem banco/HTTP) da área de AULAS: extensões aceitas, id do envio em partes,
 * tamanho da parte, link externo e tipo do arquivo para o streaming.
 */
class LessonRules
{
    public const ALLOWED_EXTENSIONS = [
        'mp4', 'm4v', 'mov', 'mkv', 'webm', 'avi', 'mp3', 'm4a', 'wav',
        'pdf', 'ppt', 'pptx', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'zip',
        'jpg', 'jpeg', 'png',
    ];

    /** Tamanho máximo de cada parte enviada (o servidor limita o upload a ~10 MB por requisição). */
    public const MAX_CHUNK_BYTES = 8 * 1024 * 1024;

    /** Teto de partes por arquivo (8 MB x 1000 = ~8 GB). */
    public const MAX_CHUNKS = 1000;

    private const MIME = [
        'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'mkv' => 'video/x-matroska',
        'webm' => 'video/webm', 'avi' => 'video/x-msvideo', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4',
        'wav' => 'audio/wav', 'pdf' => 'application/pdf', 'zip' => 'application/zip', 'txt' => 'text/plain',
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
    ];

    public static function extension(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    public static function isAllowedFile(string $name): bool
    {
        return in_array(self::extension($name), self::ALLOWED_EXTENSIONS, true);
    }

    /** Id do envio em partes gerado pelo navegador: só hexadecimal, 16 a 64 caracteres. */
    public static function isValidUploadId($id): bool
    {
        return is_string($id) && (bool) preg_match('/^[a-f0-9]{16,64}$/', $id);
    }

    public static function mimeFor(string $name): string
    {
        return self::MIME[self::extension($name)] ?? 'application/octet-stream';
    }

    public static function isInlineType(string $name): bool
    {
        return (bool) preg_match('#^(video|audio|image)/|^application/pdf$#', self::mimeFor($name));
    }

    /** Só http(s); devolve a URL limpa ou null. */
    public static function normalizeLink($url): ?string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || strlen($url) > 1000 || !preg_match('#^https?://#i', $url)) return null;
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    public static function formatSize(int $bytes): string
    {
        if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
        if ($bytes >= 1048576) return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        return number_format(max($bytes, 0) / 1024, 0, ',', '.') . ' KB';
    }

    /**
     * Intervalo de um cabeçalho "Range: bytes=a-b". Devolve [início, fim] ou null (sem intervalo)
     * ou false (inválido: responder 416).
     */
    public static function parseRange(?string $header, int $size)
    {
        if ($header === null || $header === '') return null;
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $m) || ($m[1] === '' && $m[2] === '')) return false;
        if ($m[1] === '') {
            $len = (int) $m[2];
            if ($len <= 0) return false;
            return [max($size - $len, 0), $size - 1];
        }
        $start = (int) $m[1];
        $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
        if ($start >= $size || $start > $end) return false;
        return [$start, $end];
    }
}
