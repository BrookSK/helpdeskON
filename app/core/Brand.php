<?php
/**
 * Marca usada em tudo o que é comercial e institucional (e-mails, assinatura,
 * layout, propostas, contratos, apresentações). Fonte única, configurada em
 * Configurações → Marca. Padrão: ON Solutions Brasil.
 *
 * Classe pura: os valores vêm de um array de settings injetado no construtor
 * (Brand::current() usa as settings salvas). Campo vazio = valor padrão.
 *
 * IMPORTANTE: não usa app_name. app_name é o "Nome do Sistema" e também entra
 * na chave de criptografia das senhas SMTP (EmailAccount::getEncryptionKey)
 * quando não há email_encryption_key; trocar a marca não pode mexer nisso.
 */
class Brand
{
    public const DEFAULT_NAME = 'ON Solutions Brasil';
    public const DEFAULT_SITE = 'www.onsolutionsbrasil.com.br';
    public const DEFAULT_DOMAIN = 'onsolutionsbrasil.com.br';
    public const DEFAULT_CONTACT_EMAIL = 'contato@onsolutionsbrasil.com.br';
    public const DEFAULT_TAGLINE = 'Soluções inteligentes para transformar processos e negócios.';
    public const DEFAULT_SPECIALTIES = 'Tecnologia • Desenvolvimento • Automação';

    /** Assinatura/layout dos e-mails comerciais: sempre a da marca, ou a do domínio do remetente. */
    public const SIGNATURE_BRAND = 'brand';
    public const SIGNATURE_DOMAIN = 'domain';
    public const SIGNATURE_MODES = [self::SIGNATURE_BRAND, self::SIGNATURE_DOMAIN];

    /** Chaves de settings da marca (todas novas; nenhuma é app_name). */
    public const KEYS = [
        'brand_name', 'brand_site', 'brand_domain', 'brand_contact_email',
        'brand_tagline', 'brand_specialties', 'email_signature_mode', 'commercial_email_account_id',
    ];

    private array $s;

    public function __construct(array $settings = [])
    {
        $this->s = $settings;
    }

    /** Marca a partir das settings salvas. Sem banco: valores padrão. */
    public static function current(): self
    {
        try {
            return new self((array) (Config::getAll() ?: []));
        } catch (\Throwable $e) {
            return new self([]);
        }
    }

    private function get(string $key, string $default): string
    {
        $v = trim((string) ($this->s[$key] ?? ''));
        return $v !== '' ? $v : $default;
    }

    public function name(): string { return $this->get('brand_name', self::DEFAULT_NAME); }
    public function tagline(): string { return $this->get('brand_tagline', self::DEFAULT_TAGLINE); }
    public function specialties(): string { return $this->get('brand_specialties', self::DEFAULT_SPECIALTIES); }
    public function contactEmail(): string { return $this->get('brand_contact_email', self::DEFAULT_CONTACT_EMAIL); }

    /** Site sem protocolo, para exibir (www.exemplo.com.br). */
    public function site(): string
    {
        return self::normalizeSite($this->get('brand_site', self::DEFAULT_SITE)) ?: self::DEFAULT_SITE;
    }

    /** Site com https://, para links. */
    public function siteUrl(): string
    {
        return 'https://' . $this->site();
    }

    /** Domínio dos e-mails da marca (onsolutionsbrasil.com.br). */
    public function domain(): string
    {
        return self::normalizeDomain($this->get('brand_domain', self::DEFAULT_DOMAIN)) ?: self::DEFAULT_DOMAIN;
    }

    /** brand (padrão) ou domain. */
    public function signatureMode(): string
    {
        $m = strtolower(trim((string) ($this->s['email_signature_mode'] ?? '')));
        return in_array($m, self::SIGNATURE_MODES, true) ? $m : self::SIGNATURE_BRAND;
    }

    /** Conta de e-mail comercial padrão (settings), ou null. */
    public function commercialAccountId(): ?int
    {
        $id = (int) ($this->s['commercial_email_account_id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    /** Caminho da logo (a do sistema, app_logo). Vazio quando não há. */
    public function logoPath(): string
    {
        return trim((string) ($this->s['app_logo'] ?? ''));
    }

    /**
     * URL absoluta da logo, ou '' sem logo.
     * @param callable|null $toUrl converte caminho relativo em URL (padrão: baseUrl)
     */
    public function logoUrl(?callable $toUrl = null): string
    {
        $path = $this->logoPath();
        if ($path === '') return '';
        if (stripos($path, 'http') === 0) return $path;
        if ($toUrl) return (string) $toUrl($path);
        return function_exists('baseUrl') ? baseUrl($path) : $path;
    }

    /** Rodapé dos e-mails: "ON Solutions Brasil © 2026". */
    public function footerText(?int $year = null): string
    {
        return $this->name() . ' © ' . ($year ?: (int) date('Y'));
    }

    /**
     * Marca em texto (sem logo): primeira palavra destacada, resto em seguida.
     * "ON Solutions Brasil" → ['ON', 'SOLUTIONS BRASIL'].
     *
     * @return array{0:string,1:string}
     */
    public function wordmark(): array
    {
        $parts = preg_split('/\s+/u', mb_strtoupper($this->name()), 2);
        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    /** O e-mail é do domínio da marca? */
    public function isBrandEmail(?string $email): bool
    {
        return EmailSenderRules::domainOf($email) === $this->domain();
    }

    // ---- normalização (tela de Configurações) ----

    public static function normalizeDomain(?string $v): string
    {
        $v = strtolower(trim((string) $v));
        if (strpos($v, '@') !== false) $v = substr(strrchr($v, '@'), 1);
        $v = preg_replace('#^[a-z]+://#', '', $v);
        $v = preg_replace('#^www\.#', '', $v);
        $v = rtrim(explode('/', $v)[0], '.');
        return preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $v) ? $v : '';
    }

    public static function normalizeSite(?string $v): string
    {
        $v = trim((string) $v);
        $v = preg_replace('#^[a-z]+://#i', '', $v);
        $v = rtrim($v, '/');
        return preg_match('#^[A-Za-z0-9.-]+\.[A-Za-z]{2,}(/[^\s<>"\']*)?$#', $v) ? $v : '';
    }

    /**
     * Valores da seção Marca vindos do formulário, prontos para salvar.
     * Inválido vira '' (= padrão) e entra em errors[].
     *
     * @param array $in $_POST
     * @param int[] $activeAccountIds contas ativas (para validar a conta comercial)
     * @return array{values:array<string,string>,errors:string[]}
     */
    public static function normalizeInput(array $in, array $activeAccountIds = []): array
    {
        $values = [];
        $errors = [];
        $text = function ($k, $max) use ($in) {
            $v = trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? '')));
            return mb_substr($v, 0, $max);
        };

        if (array_key_exists('brand_name', $in)) $values['brand_name'] = $text('brand_name', 120);
        if (array_key_exists('brand_tagline', $in)) $values['brand_tagline'] = $text('brand_tagline', 200);
        if (array_key_exists('brand_specialties', $in)) $values['brand_specialties'] = $text('brand_specialties', 200);

        if (array_key_exists('brand_site', $in)) {
            $raw = trim((string) $in['brand_site']);
            $values['brand_site'] = self::normalizeSite($raw);
            if ($raw !== '' && $values['brand_site'] === '') $errors[] = 'Site da marca inválido.';
        }
        if (array_key_exists('brand_domain', $in)) {
            $raw = trim((string) $in['brand_domain']);
            $values['brand_domain'] = self::normalizeDomain($raw);
            if ($raw !== '' && $values['brand_domain'] === '') $errors[] = 'Domínio da marca inválido.';
        }
        if (array_key_exists('brand_contact_email', $in)) {
            $raw = trim((string) $in['brand_contact_email']);
            $values['brand_contact_email'] = filter_var($raw, FILTER_VALIDATE_EMAIL) ? strtolower($raw) : '';
            if ($raw !== '' && $values['brand_contact_email'] === '') $errors[] = 'E-mail de contato da marca inválido.';
        }
        if (array_key_exists('email_signature_mode', $in)) {
            $m = (string) $in['email_signature_mode'];
            $values['email_signature_mode'] = in_array($m, self::SIGNATURE_MODES, true) ? $m : self::SIGNATURE_BRAND;
        }
        if (array_key_exists('commercial_email_account_id', $in)) {
            $id = (int) $in['commercial_email_account_id'];
            $ok = $id > 0 && in_array($id, array_map('intval', $activeAccountIds), true);
            $values['commercial_email_account_id'] = $ok ? (string) $id : '';
            if ($id > 0 && !$ok) $errors[] = 'Conta comercial padrão inválida ou inativa.';
        }
        return ['values' => $values, 'errors' => $errors];
    }
}
