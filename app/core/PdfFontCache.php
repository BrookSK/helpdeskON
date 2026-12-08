<?php

/**
 * Pasta de cache de fontes do dompdf (métricas + cópia das fontes @font-face).
 *
 * Fica dentro do projeto (storage/dompdf-fonts), como as travas do cron: no Plesk
 * o /tmp muda conforme o processo (HTTP, SSH, tarefa agendada) e pode ser limpo
 * pela metade. Um cache pela metade (lista de fontes apontando para arquivo que
 * sumiu) gera PDF com a fonte quebrada: letras espaçadas e texto saindo da caixa.
 *
 * A subpasta muda com a versão do dompdf e com as fontes do projeto, e uma lista
 * de fontes com arquivo faltando é descartada para o dompdf montar de novo.
 */
class PdfFontCache
{
    public const INDEX = 'installed-fonts.json';

    /** Chave da subpasta: versão do dompdf/php-font-lib + tamanho e data das fontes. */
    public static function key(string $libVersions, array $fontFiles): string
    {
        $sig = [$libVersions];
        foreach ($fontFiles as $path => $stat) {
            $sig[] = basename((string) $path) . ':' . (int) ($stat['size'] ?? 0) . ':' . (int) ($stat['mtime'] ?? 0);
        }
        sort($sig);
        return substr(md5(implode('|', $sig)), 0, 12);
    }

    /**
     * Entradas da lista de fontes cujo arquivo de fonte ou de métricas não existe mais.
     * @param array $installed conteúdo decodificado de installed-fonts.json
     * @param callable $exists fn(string $path): bool
     * @return string[] caminhos-base (sem extensão) quebrados
     */
    public static function brokenEntries(array $installed, string $dir, callable $exists): array
    {
        $broken = [];
        foreach ($installed as $styles) {
            if (!is_array($styles)) continue;
            foreach ($styles as $base) {
                if (!is_string($base) || $base === '') continue;
                $base = (string) preg_replace('/\.(ttf|otf|ufm|afm)$/i', '', $base);
                // O dompdf grava o caminho sem extensão, às vezes relativo à pasta do cache.
                $candidates = [$base, rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . basename($base)];
                $ok = false;
                foreach ($candidates as $c) {
                    $font = $exists($c . '.ttf') || $exists($c . '.otf') || $exists($c);
                    $metrics = $exists($c . '.ufm') || $exists($c . '.ufm.json') || $exists($c . '.afm');
                    if ($font && $metrics) { $ok = true; break; }
                }
                if (!$ok) $broken[] = $base;
            }
        }
        return $broken;
    }

    /** Pasta pronta para o dompdf, ou null quando não dá para gravar (usa o padrão do dompdf). */
    public static function dir(string $chroot): ?string
    {
        $versions = '';
        if (class_exists('\\Composer\\InstalledVersions')) {
            foreach (['dompdf/dompdf', 'dompdf/php-font-lib', 'phenx/php-font-lib'] as $pkg) {
                try {
                    if (\Composer\InstalledVersions::isInstalled($pkg)) $versions .= $pkg . '@' . \Composer\InstalledVersions::getVersion($pkg) . ';';
                } catch (\Throwable $e) { /* pacote ausente */ }
            }
        }
        $fonts = [];
        foreach (glob(rtrim($chroot, '/\\') . '/assets/fonts/*/*.ttf') ?: [] as $f) {
            $fonts[$f] = ['size' => @filesize($f), 'mtime' => @filemtime($f)];
        }

        $roots = [];
        if (defined('BASE_PATH')) $roots[] = BASE_PATH . '/storage/dompdf-fonts';
        $roots[] = rtrim(sys_get_temp_dir(), '/\\') . '/dompdf-fonts';
        foreach ($roots as $root) {
            $dir = $root . '/' . self::key($versions, $fonts);
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            if (!is_dir($dir) || !is_writable($dir)) continue;
            self::repair($dir);
            return $dir;
        }
        return null;
    }

    /** Descarta a lista de fontes quando ela aponta para arquivo que sumiu. */
    public static function repair(string $dir): void
    {
        $index = $dir . '/' . self::INDEX;
        if (!is_file($index)) return;
        $installed = json_decode((string) @file_get_contents($index), true);
        $broken = is_array($installed) ? self::brokenEntries($installed, $dir, fn($p) => is_file($p) && filesize($p) > 0) : ['?'];
        if (!$broken) return;
        @unlink($index);
        Logger::error('dompdf: cache de fontes incompleto, montando de novo', ['dir' => $dir, 'broken' => array_slice($broken, 0, 5)]);
    }
}
