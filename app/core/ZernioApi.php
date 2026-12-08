<?php

/**
 * Cliente da API Zernio (https://docs.zernio.com). Uma instância por conta Zernio
 * (cada conta tem sua própria API key).
 *
 * Retorno padrão de todas as chamadas: ['ok' => bool, 'http' => int, 'data' => array, 'error' => ?string].
 * O transporte HTTP é substituível (setTransport) para testes sem rede.
 */
class ZernioApi
{
    public const BASE_V2 = 'https://api.zernio.com/v2';
    public const BASE_V1 = 'https://zernio.com/api/v1';

    private $apiKey;
    private static $transport = null;

    public function __construct(string $apiKey)
    {
        $this->apiKey = trim($apiKey);
    }

    /** callable(method, url, headers[], body|null): ['http' => int, 'body' => string] */
    public static function setTransport(?callable $t): void
    {
        self::$transport = $t;
    }

    public function hasKey(): bool
    {
        return $this->apiKey !== '';
    }

    public function listAccounts(): array
    {
        $all = [];
        $cursor = null;
        for ($i = 0; $i < 10; $i++) {
            $q = ['limit' => 100];
            if ($cursor) $q['cursor'] = $cursor;
            $r = $this->request('GET', self::BASE_V2 . '/accounts?' . http_build_query($q));
            if (!$r['ok']) return $r;
            foreach (($r['data']['data'] ?? []) as $a) $all[] = $a;
            $cursor = $r['data']['pagination']['nextCursor'] ?? null;
            if (!$cursor) break;
        }
        return ['ok' => true, 'http' => 200, 'data' => $all, 'error' => null];
    }

    /** Envia um arquivo local e devolve a URL pública. */
    public function uploadMedia(string $path, string $mime, string $filename): array
    {
        $start = $this->request('POST', self::BASE_V2 . '/media/uploads',
            ['filename' => $filename, 'contentType' => $mime, 'size' => @filesize($path) ?: null],
            ['Idempotency-Key: ' . self::uuid()]);
        if (!$start['ok']) return $start;
        $uploadUrl = $start['data']['uploadUrl'] ?? null;
        $publicUrl = $start['data']['url'] ?? null;
        $uploadId = $start['data']['id'] ?? null;
        if (!$uploadUrl || !$publicUrl || !$uploadId) {
            return ['ok' => false, 'http' => $start['http'], 'data' => [], 'error' => 'Resposta de upload inesperada da Zernio.'];
        }
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'Não foi possível ler o arquivo ' . $filename];
        }
        $put = $this->raw('PUT', $uploadUrl, ['Content-Type: ' . $mime], $bytes);
        if ($put['http'] < 200 || $put['http'] >= 300) {
            return ['ok' => false, 'http' => $put['http'], 'data' => [], 'error' => 'Falha ao enviar o arquivo à Zernio (HTTP ' . $put['http'] . ').'];
        }
        $done = $this->request('POST', self::BASE_V2 . '/media/uploads/' . rawurlencode($uploadId) . '/complete', new \stdClass());
        if (!$done['ok']) return $done;
        return ['ok' => true, 'http' => 200, 'data' => ['url' => $done['data']['url'] ?? $publicUrl], 'error' => null];
    }

    public function createPost(array $payload, string $idempotencyKey): array
    {
        return $this->request('POST', self::BASE_V2 . '/posts', $payload, ['Idempotency-Key: ' . $idempotencyKey]);
    }

    public function deletePost(string $postId): array
    {
        return $this->request('DELETE', self::BASE_V2 . '/posts/' . rawurlencode($postId));
    }

    public function getPost(string $postId): array
    {
        return $this->request('GET', self::BASE_V2 . '/posts/' . rawurlencode($postId));
    }

    /** Resumo de métricas (API v1 de analytics). $platform opcional. */
    public function analyticsDashboard(string $profileId, string $from, string $to, ?string $platform = null): array
    {
        $q = ['profileId' => $profileId, 'fromDate' => $from, 'toDate' => $to, 'compare' => 'previous_period'];
        if ($platform) $q['platform'] = $platform;
        return $this->request('GET', self::BASE_V1 . '/analytics/dashboard?' . http_build_query($q));
    }

    // ----------------------------------------------------------------

    private function request(string $method, string $url, $body = null, array $extraHeaders = []): array
    {
        if (!$this->hasKey()) {
            return ['ok' => false, 'http' => 0, 'data' => [], 'error' => 'API key da Zernio não configurada.'];
        }
        $headers = array_merge([
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json',
        ], $extraHeaders);
        $payload = null;
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($body);
        }
        $res = $this->raw($method, $url, $headers, $payload);
        $data = json_decode((string)$res['body'], true);
        if (!is_array($data)) $data = [];
        $ok = $res['http'] >= 200 && $res['http'] < 300;
        $err = null;
        if (!$ok) {
            $e = $data['error'] ?? null;
            $err = is_array($e) ? ($e['message'] ?? 'Erro na API Zernio') : (is_string($e) ? $e : ($res['http'] ? 'Erro na API Zernio (HTTP ' . $res['http'] . ')' : 'Sem conexão com a Zernio'));
            if ($res['http'] === 401) $err = 'API key da Zernio inválida ou revogada.';
        }
        return ['ok' => $ok, 'http' => $res['http'], 'data' => $data, 'error' => $err];
    }

    private function raw(string $method, string $url, array $headers, ?string $body): array
    {
        if (self::$transport) {
            return (self::$transport)($method, $url, $headers, $body);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $out = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['http' => $http, 'body' => $out === false ? '' : $out];
    }

    public static function uuid(): string
    {
        $d = random_bytes(16);
        $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
        $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
    }
}
