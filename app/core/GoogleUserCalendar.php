<?php

/**
 * Google Agenda POR USUÁRIO (leitura).
 *
 * Cada pessoa clica em "Conectar Google Agenda", autoriza a própria conta e os
 * eventos dela aparecem no calendário do Planejamento. Diferente de
 * GoogleCalendarApi (conta única da empresa, que cria reuniões com Meet), aqui
 * cada usuário guarda o próprio refresh token (criptografado) e só lê.
 *
 * O botão só existe quando o administrador já informou o Client ID e o Client
 * Secret em Configurações (oauthConfigured()). Sem isso nada aparece.
 *
 * Os trechos sem rede (URL de autorização, normalização de evento, validação do
 * state) são estáticos e cobertos por teste unitário.
 */
class GoogleUserCalendar
{
    public const SCOPES = 'openid email https://www.googleapis.com/auth/calendar.readonly';
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/%s/events';
    private const TIMEOUT = 8;

    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ---------------------------------------------------------------- configuração

    /** Há Client ID e Client Secret cadastrados? Sem isso o botão não aparece. */
    public static function oauthConfigured(): bool
    {
        return trim((string) Config::get('google_client_id')) !== ''
            && trim((string) Config::get('google_client_secret')) !== '';
    }

    /** URL que precisa estar cadastrada no Google Cloud como "URI de redirecionamento". */
    public static function redirectUri(): string
    {
        $public = rtrim((string) Config::get('app_public_url'), '/');
        return ($public !== '' ? $public . '/' : baseUrl('')) . 'google/callback';
    }

    /** Situação para a tela: configurado? conectado? com qual e-mail? */
    public function statusFor(int $userId): array
    {
        $status = ['configured' => self::oauthConfigured(), 'connected' => false, 'email' => null, 'error' => null];
        if (!$status['configured']) return $status;
        $row = $this->row($userId);
        if ($row) {
            $status['connected'] = true;
            $status['email'] = $row['google_email'] ?? null;
            $status['error'] = $row['last_error'] ?? null;
        }
        return $status;
    }

    // ---------------------------------------------------------------- fluxo OAuth

    /** URL de autorização do Google (pura). */
    public static function buildAuthUrl(string $clientId, string $redirectUri, string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id'     => $clientId,
            'redirect_uri'  => $redirectUri,
            'response_type' => 'code',
            'scope'         => self::SCOPES,
            'access_type'   => 'offline',   // devolve o refresh token
            'prompt'        => 'consent',   // garante o refresh token em reconexões
            'state'         => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function authUrl(string $state): string
    {
        return self::buildAuthUrl((string) Config::get('google_client_id'), self::redirectUri(), $state);
    }

    /** O state devolvido pelo Google é o mesmo que guardamos na sessão? */
    public static function stateMatches($expected, $received): bool
    {
        return is_string($expected) && $expected !== '' && is_string($received) && hash_equals($expected, $received);
    }

    /**
     * Troca o code pelo token e grava a conexão do usuário.
     * @return array {success: bool, email?: string, error?: string}
     */
    public function connectWithCode(int $userId, string $code): array
    {
        if (!self::oauthConfigured()) return ['success' => false, 'error' => 'Google Agenda não está configurado.'];

        $resp = $this->post(self::TOKEN_URL, [
            'code'          => $code,
            'client_id'     => (string) Config::get('google_client_id'),
            'client_secret' => (string) Config::get('google_client_secret'),
            'redirect_uri'  => self::redirectUri(),
            'grant_type'    => 'authorization_code',
        ]);
        if (empty($resp['access_token'])) {
            return ['success' => false, 'error' => $resp['error_description'] ?? ($resp['error'] ?? 'O Google não aceitou a autorização.')];
        }

        $existing = $this->row($userId);
        $refresh = $resp['refresh_token'] ?? null;
        if (!$refresh && $existing && !empty($existing['refresh_token'])) {
            $refresh = CredentialCrypto::decrypt($existing['refresh_token']);
        }
        if (!$refresh) {
            return ['success' => false, 'error' => 'O Google não devolveu a permissão de acesso contínuo. Tente conectar de novo.'];
        }

        $email = self::emailFromIdToken($resp['id_token'] ?? '');
        $data = [
            'user_id'           => $userId,
            'google_email'      => $email,
            'refresh_token'     => CredentialCrypto::encrypt($refresh),
            'access_token'      => CredentialCrypto::encrypt($resp['access_token']),
            'access_expires_at' => date('Y-m-d H:i:s', time() + max(60, (int) ($resp['expires_in'] ?? 3600) - 60)),
            'connected_at'      => date('Y-m-d H:i:s'),
            'last_error'        => null,
        ];
        if ($existing) {
            $this->db->update('user_google_accounts', $data, 'user_id = ?', [$userId]);
        } else {
            $this->db->insert('user_google_accounts', $data);
        }
        return ['success' => true, 'email' => $email];
    }

    public function disconnect(int $userId): void
    {
        $row = $this->row($userId);
        if (!$row) return;
        // Revoga no Google (melhor esforço) e apaga o que guardamos.
        $refresh = CredentialCrypto::decrypt($row['refresh_token'] ?? '');
        if ($refresh) {
            try { $this->post('https://oauth2.googleapis.com/revoke', ['token' => $refresh]); } catch (\Throwable $e) { /* segue */ }
        }
        $this->db->delete('user_google_accounts', 'user_id = ?', [$userId]);
    }

    /** E-mail do id_token (JWT recebido direto do Google na troca do code). */
    public static function emailFromIdToken(string $idToken): ?string
    {
        $parts = explode('.', $idToken);
        if (count($parts) < 2) return null;
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $payload = $json ? json_decode($json, true) : null;
        $email = is_array($payload) ? ($payload['email'] ?? null) : null;
        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    // ---------------------------------------------------------------- eventos

    /**
     * Eventos do Google Agenda do usuário no período (datas no fuso do sistema).
     * Nunca lança erro: sem conexão ou com falha devolve lista vazia + motivo.
     *
     * @return array {connected: bool, events: array, error?: string}
     */
    public function eventsForUser(int $userId, string $start, string $end): array
    {
        if (!self::oauthConfigured()) return ['connected' => false, 'events' => []];
        $row = $this->row($userId);
        if (!$row) return ['connected' => false, 'events' => []];

        $token = $this->accessToken($row);
        if (!$token) {
            return ['connected' => true, 'events' => [], 'error' => 'Reconecte o Google Agenda: a autorização expirou ou foi revogada.'];
        }

        $calendarId = trim((string) ($row['calendar_id'] ?? '')) ?: 'primary';
        $url = sprintf(self::EVENTS_URL, rawurlencode($calendarId)) . '?' . http_build_query([
            'timeMin'      => self::toRfc3339($start),
            'timeMax'      => self::toRfc3339($end),
            'singleEvents' => 'true',
            'orderBy'      => 'startTime',
            'maxResults'   => 250,
        ], '', '&', PHP_QUERY_RFC3986);

        $data = $this->get($url, $token);
        if (isset($data['error'])) {
            $msg = is_array($data['error']) ? ($data['error']['message'] ?? 'Falha ao ler o Google Agenda.') : (string) $data['error'];
            $this->db->update('user_google_accounts', ['last_error' => mb_substr($msg, 0, 250)], 'user_id = ?', [$userId]);
            return ['connected' => true, 'events' => [], 'error' => $msg];
        }

        $events = [];
        foreach (($data['items'] ?? []) as $g) {
            $ev = self::normalizeEvent($g);
            if ($ev) $events[] = $ev;
        }
        return ['connected' => true, 'events' => $events];
    }

    /**
     * Evento do Google -> evento do Planejamento (puro). Devolve null para
     * eventos cancelados ou recusados pelo próprio usuário.
     *
     * @return array|null {id,title,all_day,start,end,start_date,end_date,location,html_link,meet_link}
     */
    public static function normalizeEvent(array $g, ?string $tz = null): ?array
    {
        if (($g['status'] ?? '') === 'cancelled') return null;
        foreach (($g['attendees'] ?? []) as $a) {
            if (!empty($a['self']) && ($a['responseStatus'] ?? '') === 'declined') return null;
        }
        $zone = new DateTimeZone($tz ?: date_default_timezone_get());

        $title = trim((string) ($g['summary'] ?? ''));
        $base = [
            'id'        => (string) ($g['id'] ?? ''),
            'title'     => $title !== '' ? $title : '(sem título)',
            'location'  => trim((string) ($g['location'] ?? '')),
            'html_link' => (string) ($g['htmlLink'] ?? ''),
            'meet_link' => (string) ($g['hangoutLink'] ?? ''),
        ];

        // Dia inteiro: start.date / end.date (fim EXCLUSIVO no Google).
        if (!empty($g['start']['date'])) {
            $startDate = (string) $g['start']['date'];
            $endExcl = (string) ($g['end']['date'] ?? $startDate);
            $endDate = date('Y-m-d', max(strtotime($startDate), strtotime($endExcl . ' -1 day')));
            return $base + [
                'all_day'    => true,
                'start'      => $startDate . ' 00:00:00',
                'end'        => $endDate . ' 23:59:59',
                'start_date' => $startDate,
                'end_date'   => $endDate,
            ];
        }
        if (empty($g['start']['dateTime'])) return null;

        try {
            $s = (new DateTime($g['start']['dateTime']))->setTimezone($zone);
            $e = (new DateTime($g['end']['dateTime'] ?? $g['start']['dateTime']))->setTimezone($zone);
        } catch (\Throwable $ex) {
            return null;
        }
        if ($e <= $s) $e = (clone $s)->modify('+30 minutes');
        return $base + [
            'all_day'    => false,
            'start'      => $s->format('Y-m-d H:i:s'),
            'end'        => $e->format('Y-m-d H:i:s'),
            'start_date' => $s->format('Y-m-d'),
            'end_date'   => $e->format('Y-m-d'),
        ];
    }

    /** 'Y-m-d H:i:s' (fuso do sistema) -> RFC 3339 com deslocamento. */
    public static function toRfc3339(string $local): string
    {
        return (new DateTime($local, new DateTimeZone(date_default_timezone_get())))->format('c');
    }

    // ---------------------------------------------------------------- interno

    private function row(int $userId)
    {
        try {
            return $this->db->fetch("SELECT * FROM user_google_accounts WHERE user_id = ?", [$userId]);
        } catch (\Throwable $e) {
            return null; // migration 177 ainda não aplicada
        }
    }

    /** Access token válido (renova com o refresh token quando venceu). */
    private function accessToken(array $row): ?string
    {
        if (!empty($row['access_token']) && !empty($row['access_expires_at']) && strtotime($row['access_expires_at']) > time()) {
            $t = CredentialCrypto::decrypt($row['access_token']);
            if ($t) return $t;
        }
        $refresh = CredentialCrypto::decrypt($row['refresh_token'] ?? '');
        if (!$refresh) return null;

        $resp = $this->post(self::TOKEN_URL, [
            'client_id'     => (string) Config::get('google_client_id'),
            'client_secret' => (string) Config::get('google_client_secret'),
            'refresh_token' => $refresh,
            'grant_type'    => 'refresh_token',
        ]);
        if (empty($resp['access_token'])) {
            $this->db->update('user_google_accounts', [
                'last_error' => mb_substr((string) ($resp['error_description'] ?? $resp['error'] ?? 'Falha ao renovar o acesso.'), 0, 250),
            ], 'user_id = ?', [$row['user_id']]);
            return null;
        }
        $this->db->update('user_google_accounts', [
            'access_token'      => CredentialCrypto::encrypt($resp['access_token']),
            'access_expires_at' => date('Y-m-d H:i:s', time() + max(60, (int) ($resp['expires_in'] ?? 3600) - 60)),
            'last_error'        => null,
        ], 'user_id = ?', [$row['user_id']]);
        return $resp['access_token'];
    }

    private function post(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        $data = is_string($resp) ? json_decode($resp, true) : null;
        return is_array($data) ? $data : [];
    }

    private function get(string $url, string $token): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
        ]);
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        $data = is_string($resp) ? json_decode($resp, true) : null;
        if (!is_array($data)) return ['error' => $err !== '' ? $err : 'Sem resposta do Google.'];
        return $data;
    }
}
