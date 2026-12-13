<?php

/**
 * Ajusta a proporção de um vídeo para o formato da rede (ex.: 16:9 → 9:16 do Reel)
 * com FFmpeg. Dois modos:
 *  - fill: preenche o quadro e corta o excesso (posição do corte por fx/fy, 0..1);
 *  - fit:  encaixa o vídeo inteiro e completa com bordas pretas.
 * Sai em MP4 (H.264 + AAC, faststart), aceito por todas as redes.
 *
 * A montagem do comando é pura (testável); run() executa.
 */
final class VideoReframer
{
    public static function available(): bool
    {
        return RecordingMedia::ffmpegBin() !== null;
    }

    /** Filtro de vídeo do FFmpeg para o tamanho e o modo pedidos. */
    public static function filter(int $w, int $h, string $fit = 'fill', float $fx = 0.5, float $fy = 0.5): string
    {
        $w = max(2, $w - $w % 2);
        $h = max(2, $h - $h % 2);
        if ($fit === 'fit') {
            return "scale={$w}:{$h}:force_original_aspect_ratio=decrease,"
                . "pad={$w}:{$h}:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1";
        }
        $fx = self::clamp01($fx);
        $fy = self::clamp01($fy);
        return "scale={$w}:{$h}:force_original_aspect_ratio=increase,"
            . "crop={$w}:{$h}:(in_w-{$w})*{$fx}:(in_h-{$h})*{$fy},setsar=1";
    }

    public static function command(string $bin, string $in, string $out, int $w, int $h, string $fit = 'fill', float $fx = 0.5, float $fy = 0.5): string
    {
        // 'ffmpeg' do PATH vai sem aspas (como em RecordingMedia); caminho, com aspas.
        return self::build($bin === 'ffmpeg' ? 'ffmpeg' : escapeshellarg($bin), $in, $out, $w, $h, $fit, $fx, $fy);
    }

    /**
     * Gera o vídeo ajustado em $out.
     * @return array{ok: bool, error: ?string}
     */
    public static function run(string $in, string $out, int $w, int $h, string $fit = 'fill', float $fx = 0.5, float $fy = 0.5): array
    {
        $bin = RecordingMedia::ffmpegBin();
        if ($bin === null) return ['ok' => false, 'error' => 'O servidor não tem FFmpeg para ajustar vídeos.'];
        if (!is_file($in)) return ['ok' => false, 'error' => 'Vídeo não encontrado no servidor.'];
        @set_time_limit(600);
        @unlink($out);
        $log = RecordingMedia::runShell(self::command($bin, $in, $out, $w, $h, $fit, $fx, $fy));
        if (!is_file($out) || filesize($out) < 1024) {
            Logger::error('VideoReframer', ['in' => basename($in), 'log' => mb_substr((string) $log, -1500)]);
            @unlink($out);
            return ['ok' => false, 'error' => 'Não foi possível ajustar o vídeo.'];
        }
        return ['ok' => true, 'error' => null];
    }

    private static function build(string $bin, string $in, string $out, int $w, int $h, string $fit, float $fx, float $fy): string
    {
        return $bin . ' -y -hide_banner -loglevel error -i ' . escapeshellarg($in)
            . ' -vf ' . escapeshellarg(self::filter($w, $h, $fit, $fx, $fy))
            . ' -c:v libx264 -preset veryfast -crf 23 -pix_fmt yuv420p -r 30'
            . ' -c:a aac -b:a 128k -movflags +faststart ' . escapeshellarg($out);
    }

    private static function clamp01(float $v): float
    {
        return round(max(0.0, min(1.0, $v)), 3);
    }
}
