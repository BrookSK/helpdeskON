<?php
// Layout da apresentação: capa escura e seções claras numa coluna central de 840px
// (modelo apresentacao-on-solutions.html). O conteúdo, os tipos de bloco e a ordem
// continuam vindo do editor; aqui só muda a forma de mostrar.
$brandName = 'ON Solutions';
$appName = htmlspecialchars($brandName, ENT_QUOTES);
$t = fn($text) => PresentationRules::linkify(htmlspecialchars(PresentationRules::applyVars((string)$text, $vars), ENT_QUOTES));
$p = fn($text) => nl2br($t($text));
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$emblem = asset('on-emblem.png') . '?v=2';

// Índice da capa: uma entrada por capítulo (Quem somos, O que fazemos, Clientes, Como fazemos).
$partOf = [];
$parts = [];
$seen = [];
foreach ($sections as $idx => $s) {
    if (in_array($s['type'], ['hero', 'divider', 'stats'], true)) continue;
    if (!preg_match('/^(Quem somos|O que fazemos|Clientes|Como fazemos)/iu', (string)$s['title'], $m)) continue;
    $key = mb_strtolower($m[1]);
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $partOf[$idx] = $m[1];
    $parts[] = ['idx' => $idx, 'title' => $m[1], 'subtitle' => ''];
}

// Ícones de linha (traço), no estilo do modelo.
$icons = [
    'check' => '<svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    'x'     => '<svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    'info'  => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>',
    'play'  => '<svg viewBox="0 0 16 16"><path d="M3 1.5v13l11-6.5z"/></svg>',
];
$pad = fn($n) => str_pad((string)$n, 2, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $appName ?> · Apresentação</title>
    <?php if ($fav = Config::get('app_favicon')): ?><link rel="icon" href="<?= baseUrl($fav) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <script>document.documentElement.className = 'js';</script>
    <style>
        :root {
            --teal: #0e8f7a; --teal-dark: #0a6f60; --teal-bright: #2fd1b0; --mint: #e8f6f2;
            --ink: #0c1f26; --muted: #51636a; --line: #d5e6e1;
            --night: #0b2a2e; --night-2: #0d3a3a; --on-night: #e9f5f2; --on-night-muted: #9fc3bb;
            --font: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
            --mono: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            color-scheme: light;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; -webkit-text-size-adjust: 100%; }
        body { margin: 0; background: #f6fbf9; color: var(--ink); font-family: var(--font); line-height: 1.55; }
        h1, h2, h3, h4, p, ul, ol { margin: 0; padding: 0; }
        ul, ol { list-style: none; }
        a { color: inherit; }
        main p a, main li a, main td a { color: var(--teal-dark); font-weight: 600; text-underline-offset: 3px; }
        :focus-visible { outline: 3px solid var(--teal-bright); outline-offset: 3px; }
        .container { max-width: 840px; margin: 0 auto; padding: 0 20px; }
        .preview-bar { background: #fff3cd; color: #7a5b00; text-align: center; padding: 8px; font-size: .85rem; position: relative; z-index: 2; }

        /* ---------- Capa ---------- */
        .logo-mark { width: 56px; height: 56px; flex: none; object-fit: contain; }
        .hero { position: relative; isolation: isolate; color: #fff; text-align: center; padding: 120px 20px 150px;
            background: linear-gradient(180deg, #06161b 0%, #09262b 45%, #0a5a52 80%, #0c8a73 100%); overflow: hidden; }
        .hero::before { content: ""; position: absolute; inset: 0; z-index: -1;
            background-image: linear-gradient(rgba(255,255,255,.045) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.045) 1px, transparent 1px);
            background-size: 48px 48px;
            -webkit-mask-image: linear-gradient(180deg, #000 0%, #000 45%, transparent 90%); mask-image: linear-gradient(180deg, #000 0%, #000 45%, transparent 90%); }
        .hero-inner { max-width: 640px; margin: 0 auto; }
        .brand { display: flex; align-items: center; justify-content: center; gap: 14px; margin-bottom: 20px; }
        .brand h1 { font-size: clamp(40px, 7vw, 60px); font-weight: 800; letter-spacing: -0.035em; line-height: 1; }
        .badge { display: inline-block; font-family: var(--mono); font-size: 12px; font-weight: 500; color: var(--teal-bright);
            border: 1px solid rgba(47,209,176,.5); background: rgba(47,209,176,.08); padding: 5px 14px; border-radius: 999px; margin-bottom: 22px; }
        .hero .lead { font-size: 17px; color: #dff2ed; margin-bottom: 16px; }
        .hero .desc { font-size: 15.5px; color: #bfe0d8; max-width: 52ch; margin: 0 auto 16px; }
        .hero .desc:last-of-type { margin-bottom: 40px; }
        .hero a { color: var(--teal-bright); }
        .index-label { font-family: var(--mono); font-size: 11px; letter-spacing: .18em; color: rgba(191,224,216,.7); margin-bottom: 12px; }
        .index { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; text-align: left; }
        .index a { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 10px; text-decoration: none; font-size: 14px; font-weight: 600; color: #fff;
            background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.09); transition: border-color .15s ease, background .15s ease; }
        .index a span { font-family: var(--mono); font-size: 12px; color: var(--teal-bright); }
        .index a:hover { border-color: rgba(47,209,176,.6); background: rgba(47,209,176,.08); }
        .scroll-cue { position: absolute; left: 50%; bottom: 28px; transform: translateX(-50%); width: 22px; height: 34px; border: 1.5px solid rgba(255,255,255,.35); border-radius: 12px; }
        .scroll-cue::after { content: ""; position: absolute; left: 50%; top: 7px; width: 3px; height: 7px; margin-left: -1.5px; border-radius: 2px; background: rgba(255,255,255,.55); animation: wheel 1.8s ease-in-out infinite; }
        @keyframes wheel { 0% { transform: translateY(0); opacity: 1; } 70% { transform: translateY(9px); opacity: 0; } 100% { transform: translateY(0); opacity: 0; } }

        /* ---------- Seções ---------- */
        .sec { position: relative; padding: 84px 0; scroll-margin-top: 16px; }
        .sec--soft { background: radial-gradient(520px 320px at 0% 20%, rgba(47,209,176,.14), transparent 70%), linear-gradient(180deg, #f6fbf9 0%, #eaf6f2 50%, #f6fbf9 100%); }
        .sec--glow { background: radial-gradient(520px 340px at 100% 70%, rgba(47,209,176,.14), transparent 70%), #f6fbf9; }
        .sec-head { margin-bottom: 32px; max-width: 640px; }
        .sec-num { display: block; font-family: var(--mono); font-size: 12px; font-weight: 600; color: var(--teal); margin-bottom: 6px; }
        .sec-head h2 { font-size: 28px; font-weight: 800; letter-spacing: -0.02em; line-height: 1.15; margin-bottom: 8px; text-wrap: balance; }
        .sec-head .tagline { color: var(--teal); font-size: 18px; font-weight: 600; margin-bottom: 12px; }
        .sec-head .sub { color: var(--muted); font-size: 16px; max-width: 60ch; }
        .sec-head .sub + .sub { margin-top: 10px; }
        .sec-head--split { margin-bottom: 28px; }

        /* Texto + vídeo (ex.: Quem somos) */
        .qs-top { display: grid; grid-template-columns: 1.05fr 1fr; gap: 40px; align-items: center; }
        .qs-top--single { grid-template-columns: 1fr; }
        .qs-lead { font-size: 19px; line-height: 1.5; font-weight: 500; color: var(--ink); margin-bottom: 14px; text-wrap: pretty; }
        .qs-body { font-size: 15.5px; color: var(--muted); }
        .qs-body + .qs-body { margin-top: 10px; }
        .qs-note { display: inline-flex; align-items: center; gap: 10px; margin-top: 22px; padding: 8px 16px 8px 8px; border-radius: 999px;
            background: var(--mint); border: 1px solid #b9ddd2; font-size: 14.5px; font-weight: 500; }
        .qs-note.is-long { border-radius: 16px; align-items: flex-start; padding: 12px 16px 12px 10px; }
        .qs-note .dot { flex: none; width: 28px; height: 28px; border-radius: 50%; background: var(--teal); display: grid; place-items: center; }
        .qs-note .dot svg { width: 15px; height: 15px; fill: none; stroke: #fff; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
        .video { display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; gap: 6px; aspect-ratio: 16 / 9; padding: 20px; border-radius: 18px;
            background: linear-gradient(145deg, #e8f6f2 0%, #d6efe7 100%); border: 1px solid #b9ddd2; box-shadow: 0 14px 34px rgba(14,143,122,.12); }
        .play { width: 52px; height: 52px; border-radius: 50%; background: var(--teal); display: grid; place-items: center; margin-bottom: 6px; box-shadow: 0 0 0 8px rgba(14,143,122,.14); }
        .play svg { width: 18px; height: 18px; fill: #fff; margin-left: 2px; }
        .video strong { font-size: 15px; }
        .video span { font-size: 12.5px; color: var(--muted); max-width: 36ch; }
        .inst-video { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 18px; background: #0b1a24; border: 1px solid #b9ddd2; box-shadow: 0 14px 34px rgba(14,143,122,.12); }

        /* Lista curta: cartões numerados */
        .pillars { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-top: 44px; }
        .sec-head + .pillars, .sec-head + .sides, .sec-head + .panel { margin-top: 0; }
        .pillars--2 { grid-template-columns: repeat(2, 1fr); }
        .pillars--1 { grid-template-columns: 1fr; }
        .pillar { position: relative; background: #fff; border: 1px solid var(--line); border-radius: 18px; padding: 22px 20px 20px; min-width: 0; }
        .pillar::before { content: ""; position: absolute; left: 20px; right: 20px; top: -1px; height: 3px; border-radius: 0 0 3px 3px; background: linear-gradient(90deg, var(--teal), var(--teal-bright)); }
        .pillar .ico { margin-bottom: 14px; }
        .pillar-n { position: absolute; top: 20px; right: 18px; font-family: var(--mono); font-size: 12px; font-weight: 600; color: #9ccfc3; }
        .pillar h3 { font-size: 16px; font-weight: 700; margin-bottom: 6px; padding-right: 26px; }
        .pillar p { font-size: 14px; color: var(--muted); }

        /* Indicadores */
        .stats-sec { position: relative; padding: 8px 0 84px; background: #f6fbf9; }
        .stats { display: grid; grid-template-columns: repeat(3, 1fr); border-radius: 22px; background: linear-gradient(135deg, #0f9a82 0%, #0a6b5c 100%); color: #fff; text-align: center; padding: 36px 12px; }
        .stat { padding: 4px 16px; min-width: 0; }
        .stat + .stat { border-left: 1px solid rgba(255,255,255,.22); }
        .stat b { display: block; font-size: clamp(36px, 6vw, 52px); font-weight: 800; letter-spacing: -0.03em; line-height: 1.1; font-variant-numeric: tabular-nums; }
        .stat span { font-size: 14.5px; color: rgba(255,255,255,.85); }
        .stats a { color: #fff; }

        /* Lista longa: dois painéis lado a lado */
        .sides { position: relative; display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
        .plus { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); width: 40px; height: 40px; border-radius: 50%; background: #fff; border: 1px solid var(--line);
            color: var(--teal); display: grid; place-items: center; font-size: 22px; font-weight: 600; line-height: 1; z-index: 2; box-shadow: 0 4px 14px rgba(12,31,38,.08); }
        .panel { display: flex; flex-direction: column; border-radius: 20px; padding: 28px 26px 24px; min-width: 0; }
        .panel--light { background: #fff; border: 1px solid var(--line); }
        .panel--dark { background: linear-gradient(160deg, var(--night) 0%, var(--night-2) 100%); color: var(--on-night); border: 1px solid transparent; }
        .panel--wide ul { display: grid; grid-template-columns: 1fr 1fr; column-gap: 28px; }
        .panel--wide .item:nth-child(2) { border-top: 0; }
        .item { display: grid; grid-template-columns: 40px 1fr; gap: 14px; align-items: start; padding: 14px 0; border-top: 1px solid var(--line); }
        .item:first-child { border-top: 0; }
        .panel--dark .item { border-top-color: rgba(255,255,255,.12); }
        .panel--dark .item:first-child { border-top: 0; }
        .ico { width: 40px; height: 40px; border-radius: 12px; background: var(--mint); color: var(--teal-dark); display: grid; place-items: center; }
        .panel--dark .ico { background: rgba(255,255,255,.09); color: #fff; }
        .ico svg { width: 20px; height: 20px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .ico--x { background: #fdecec; color: #c24141; }
        .item h4 { font-size: 16px; font-weight: 600; margin-bottom: 2px; }
        .item p { font-size: 14.5px; color: var(--muted); }
        .panel--dark .item p { color: var(--on-night-muted); }
        .panel--dark a { color: var(--teal-bright); }

        /* Botão */
        .btn { display: inline-block; padding: 12px 24px; border-radius: 999px; background: var(--teal); color: #fff; font-weight: 600; font-size: 15px; text-decoration: none;
            box-shadow: 0 8px 20px rgba(14,143,122,.25); transition: background .15s ease, transform .15s ease; }
        .btn:hover { background: var(--teal-dark); transform: translateY(-1px); }

        /* Clientes */
        .clients { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
        .client { display: flex; flex-direction: column; background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 18px 16px 16px; min-width: 0; }
        .client .logo { width: 52px; height: 52px; border-radius: 50%; border: 1px solid var(--line); background: #f4faf8; display: grid; place-items: center; overflow: hidden;
            font-size: 15px; font-weight: 800; color: var(--teal-dark); margin-bottom: 12px; }
        .client .logo img { width: 100%; height: 100%; object-fit: cover; }
        .client h3 { font-size: 15px; font-weight: 700; margin-bottom: 6px; }
        .client p { font-size: 13px; color: var(--muted); line-height: 1.5; }
        .metrics { margin-top: auto; padding-top: 12px; display: flex; flex-wrap: wrap; gap: 2px 10px; font-size: 12.5px; font-weight: 600; color: var(--teal-dark); }
        .client p.metrics { font-size: 12.5px; color: var(--teal-dark); }
        .metrics span:last-child { color: var(--muted); font-weight: 500; }
        .client--total { justify-content: center; align-items: center; text-align: center; color: #fff; background: linear-gradient(145deg, #0f9a82 0%, #0a6b5c 100%); border-color: transparent; }
        .client--total b { font-size: 40px; font-weight: 800; letter-spacing: -0.03em; line-height: 1.1; }
        .client--total span { font-size: 14px; color: rgba(255,255,255,.88); max-width: 14ch; }

        /* Etapas: linha do tempo */
        .steps { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; }
        .step { position: relative; min-width: 0; }
        .step-dot { position: relative; display: flex; align-items: center; margin-bottom: 14px; }
        .step-dot b { flex: none; width: 28px; height: 28px; border-radius: 50%; background: var(--teal); color: #fff; display: grid; place-items: center; font-family: var(--mono); font-size: 11px; font-weight: 600; z-index: 1; }
        .step-dot::after { content: ""; flex: 1; height: 1px; background: #9ccfc3; margin: 0 -20px 0 4px; }
        .step:last-child .step-dot::after { display: none; }
        .step h3 { font-size: 16px; font-weight: 700; margin-bottom: 6px; }
        .step p { font-size: 14px; color: var(--muted); }

        /* Etapas: índice em duas colunas */
        .tech { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 40px; }
        .tech-item { display: grid; grid-template-columns: 56px 1fr; gap: 12px; align-items: start; padding: 18px 0; border-top: 2px solid #cfe5df; min-width: 0; }
        .tech-item b { font-size: 34px; font-weight: 700; letter-spacing: -0.03em; line-height: 1; color: var(--teal); font-variant-numeric: tabular-nums; }
        .tech-item h3 { font-size: 16px; font-weight: 700; margin-bottom: 2px; }
        .tech-item p { font-size: 14.5px; color: var(--muted); }

        /* Tabelas */
        .table-wrap { overflow-x: auto; border: 1px solid var(--line); border-radius: 16px; background: #fff; }
        table { width: 100%; border-collapse: collapse; font-size: 14.5px; }
        th { text-align: left; padding: 14px 18px; font-family: var(--mono); font-size: 11px; letter-spacing: .12em; text-transform: uppercase; font-weight: 600; color: var(--teal-dark);
            background: var(--mint); border-bottom: 1px solid var(--line); white-space: nowrap; }
        td { padding: 14px 18px; border-top: 1px solid var(--line); vertical-align: top; color: var(--muted); }
        tbody tr:first-child td { border-top: none; }
        td:first-child { font-weight: 600; color: var(--ink); }
        table.cmp th:first-child { color: var(--muted); background: #f4f8f9; }
        table.cmp td:first-child { font-weight: 400; color: var(--muted); }
        table.cmp td:last-child { color: var(--ink); font-weight: 600; }

        /* Chamada final */
        .cta { position: relative; text-align: center; padding: 84px 0 96px; background: radial-gradient(520px 320px at 0% 80%, rgba(47,209,176,.14), transparent 70%), #f6fbf9; }
        .cta h2 { font-size: 24px; font-weight: 800; letter-spacing: -0.02em; margin-bottom: 10px; }
        .cta .cta-sub { color: var(--teal); font-size: 17px; font-weight: 500; margin: 0 auto 24px; max-width: 52ch; }
        .cta .cta-body { color: var(--muted); font-size: 15.5px; margin: 0 auto 24px; max-width: 60ch; }
        .contacts { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; text-align: left; margin: 0 auto 28px; max-width: 720px; }
        .contacts div { padding: 16px 18px; border: 1px solid var(--line); border-radius: 14px; background: #fff; font-weight: 600; color: var(--ink); min-width: 0; overflow-wrap: anywhere; }
        .contacts span { display: block; font-family: var(--mono); font-size: 11px; color: var(--teal); text-transform: uppercase; letter-spacing: .12em; margin-bottom: 6px; }

        /* Rodapé */
        footer { background: #fff; border-top: 1px solid var(--line); text-align: center; padding: 40px 20px 36px; }
        footer .logo-mark { width: 40px; height: 40px; margin: 0 auto 10px; display: block; }
        footer strong { display: block; font-size: 15px; font-weight: 700; }
        footer small { display: block; margin-top: 4px; font-size: 12.5px; color: var(--muted); }

        /* Entrada suave das seções */
        .js .reveal { opacity: 0; transform: translateY(20px); transition: opacity .6s ease, transform .6s ease; }
        .js .reveal.in { opacity: 1; transform: none; }

        /* Pré-visualização: seções ocultas */
        [data-hidden] > .container, [data-hidden] > .hero-inner { opacity: .3; }
        [data-hidden]::after { content: 'Oculta para o cliente'; position: absolute; top: 20px; right: 24px; background: #6b7088; color: #fff; font-size: .75rem; padding: 5px 12px; border-radius: 6px; }

        /* Responsivo */
        @media (max-width: 860px) {
            .sec { padding: 56px 0; }
            .qs-top { grid-template-columns: 1fr; gap: 28px; }
            .pillars, .pillars--2 { grid-template-columns: 1fr; margin-top: 32px; }
            .sides { grid-template-columns: 1fr; gap: 20px; }
            .plus { display: none; }
            .panel--wide ul { grid-template-columns: 1fr; }
            .panel--wide .item:nth-child(2) { border-top: 1px solid var(--line); }
            .clients { grid-template-columns: repeat(2, 1fr); }
            .steps { grid-template-columns: 1fr; gap: 0; }
            .step { padding: 0 0 22px 44px; }
            .step-dot { position: absolute; left: 0; top: 0; bottom: 0; flex-direction: column; margin: 0; }
            .step-dot::after { width: 1px; height: auto; flex: 1; margin: 4px 0 0; }
            .tech { grid-template-columns: 1fr; gap: 0; }
            .hero { padding: 88px 20px 120px; }
        }
        @media (max-width: 520px) {
            .index { grid-template-columns: 1fr; }
            .clients { grid-template-columns: 1fr; }
            .stats { grid-template-columns: 1fr; padding: 24px 12px; }
            .stat + .stat { border-left: 0; border-top: 1px solid rgba(255,255,255,.22); margin-top: 14px; padding-top: 18px; }
            .panel { padding: 22px 18px 18px; }
            th, td { padding: 12px 14px; }
        }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            .scroll-cue::after { animation: none; }
            .btn { transition: none; }
            .js .reveal { opacity: 1; transform: none; transition: none; }
        }
        @media print {
            .preview-bar, .scroll-cue { display: none; }
            .js .reveal { opacity: 1; transform: none; }
            /* PDF sem o vídeo: a seção volta a uma coluna. */
            .qs-video { display: none !important; }
            .qs-top { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php if ($isPreview): ?>
    <div class="preview-bar">Pré-visualização interna — <?= PresentationRules::isPublished($presentation) ? 'o link público está ativo.' : 'o link público ainda está desativado.' ?></div>
    <?php endif; ?>

    <?php
    $tone = 0;    // alterna os dois fundos claros do modelo
    $stepsN = 0;  // 1º bloco de etapas: linha do tempo; 2º: índice em duas colunas
    $heroDone = false;
    ?>
    <?php foreach ($sections as $idx => $s): ?>
        <?php if ($s['type'] === 'divider') continue; ?>
        <?php
        $hiddenAttr = empty($s['visible']) ? ' data-hidden="1"' : '';
        $items = $s['items'] ?? [];
        ?>

        <?php if ($s['type'] === 'hero'): $paras = PresentationLayout::paragraphs((string)$s['body']); $lead = array_shift($paras); ?>
        <header class="hero" id="sec-<?= (int)$idx ?>"<?= $hiddenAttr ?>>
            <div class="hero-inner">
                <div class="brand">
                    <img class="logo-mark" src="<?= $emblem ?>" alt="">
                    <h1><?= $t($s['title']) ?></h1>
                </div>
                <?php if ($s['subtitle'] !== ''): ?><span class="badge"><?= $t($s['subtitle']) ?></span><?php endif; ?>
                <?php if ($lead !== null): ?><p class="lead"><?= $p($lead) ?></p><?php endif; ?>
                <?php foreach ($paras as $para): ?><p class="desc"><?= $p($para) ?></p><?php endforeach; ?>
                <?php if ($parts): ?>
                <nav aria-label="Conteúdos">
                    <p class="index-label">CONTEÚDOS</p>
                    <div class="index"><?php foreach ($parts as $k => $part): ?><a href="#sec-<?= (int)$part['idx'] ?>"><span><?= $pad($k + 1) ?></span><?= $t($part['title']) ?></a><?php endforeach; ?></div>
                </nav>
                <?php endif; ?>
            </div>
            <div class="scroll-cue" aria-hidden="true"></div>
        </header>
        <?php if (!$heroDone): $heroDone = true; ?><main><?php endif; ?>
        <?php continue; endif; ?>

        <?php if (!$heroDone): $heroDone = true; ?><main><?php endif; ?>

        <?php if ($s['type'] === 'stats'): ?>
        <div class="stats-sec" id="sec-<?= (int)$idx ?>"<?= $hiddenAttr ?>>
            <div class="container reveal">
                <div class="stats" role="list" style="grid-template-columns:repeat(<?= max(1, min(4, count($items))) ?>, 1fr);">
                    <?php foreach ($items as $it): ?><div class="stat" role="listitem"><b><?= $t($it['title']) ?></b><span><?= $t($it['text']) ?></span></div><?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php continue; endif; ?>

        <?php
        $num = '';
        $title = (string)$s['title'];
        if (preg_match('/^(\d+)\.\s+(.+)$/u', $title, $m)) { $num = str_pad($m[1], 2, '0', STR_PAD_LEFT); $title = $m[2]; }
        $isCta = $s['type'] === 'cta';
        $bodyParas = PresentationLayout::paragraphs((string)$s['body']);

        // Vídeo institucional: texto à esquerda, vídeo (16:9) à direita.
        $video = in_array($s['type'], PresentationRules::VIDEO_TYPES, true) ? PresentationRules::safeVideo($s['video'] ?? '') : '';
        $videoSrc = $video !== '' ? preg_replace('#(?<!:)/{2,}#', '/', str_replace('\\', '/', baseUrl($video))) : '';
        // Sem vídeo ainda: o quadro reservado aparece só na pré-visualização interna;
        // o cliente nunca vê um espaço vazio.
        $videoSlot = $videoSrc === '' && $isPreview && PresentationRules::wantsVideoLayout($s);
        $split = $videoSrc !== '' || $videoSlot;

        $note = trim((string)($s['note'] ?? ''));
        $noteHtml = $note !== ''
            ? '<p class="qs-note' . (mb_strlen($note) > 90 || strpos($note, "\n") !== false ? ' is-long' : '') . '"><span class="dot" aria-hidden="true">' . $icons['info'] . '</span><span>' . $p($note) . '</span></p>'
            : '';
        $tid = 't-sec-' . (int)$idx;
        ?>

        <?php if ($isCta): ?>
        <section class="cta" id="sec-<?= (int)$idx ?>" aria-labelledby="<?= $tid ?>"<?= $hiddenAttr ?>>
            <div class="container reveal">
                <?php if ($title !== ''): ?><h2 id="<?= $tid ?>"><?= $t($title) ?></h2><?php endif; ?>
                <?php if ($s['subtitle'] !== ''): ?><p class="cta-sub"><?= $t($s['subtitle']) ?></p><?php endif; ?>
                <?php foreach ($bodyParas as $para): ?><p class="cta-body"><?= $p($para) ?></p><?php endforeach; ?>
                <?php if ($items): ?>
                <div class="contacts"><?php foreach ($items as $it): ?><div><span><?= $t($it['title']) ?></span><?= $t($it['text']) ?></div><?php endforeach; ?></div>
                <?php endif; ?>
                <?php
                $btnUrl = PresentationRules::safeLink($s['button_url'] ?? '');
                $btnText = trim((string)($s['button_text'] ?? ''));
                if ($btnUrl !== ''):
                    $btnExternal = preg_match('#^https?://#i', $btnUrl);
                ?>
                <a class="btn cta-btn" href="<?= $h($btnUrl) ?>"<?= $btnExternal ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= $t($btnText !== '' ? $btnText : 'Vamos conversar') ?></a>
                <?php endif; ?>
                <?= $noteHtml ?>
            </div>
        </section>
        <?php continue; endif; ?>

        <section class="sec <?= $tone++ % 2 === 0 ? 'sec--soft' : 'sec--glow' ?>" id="sec-<?= (int)$idx ?>" data-type="<?= $h($s['type']) ?>" aria-labelledby="<?= $tid ?>"<?= $hiddenAttr ?>>
            <div class="container reveal">
                <?php if ($split): $lead = array_shift($bodyParas); ?>
                <header class="sec-head sec-head--split">
                    <?php if ($num !== ''): ?><span class="sec-num"><?= $num ?></span><?php endif; ?>
                    <?php if ($title !== ''): ?><h2 id="<?= $tid ?>"><?= $t($title) ?></h2><?php endif; ?>
                    <?php if ($s['subtitle'] !== ''): ?><p class="tagline"><?= $t($s['subtitle']) ?></p><?php endif; ?>
                </header>
                <div class="qs-top">
                    <div>
                        <?php if ($lead !== null): ?><p class="qs-lead"><?= $p($lead) ?></p><?php endif; ?>
                        <?php foreach ($bodyParas as $para): ?><p class="qs-body"><?= $p($para) ?></p><?php endforeach; ?>
                        <?= $noteHtml ?>
                    </div>
                    <div class="qs-video">
                        <?php if ($videoSrc !== ''): ?>
                        <video class="inst-video" src="<?= $h($videoSrc) ?>" controls playsinline preload="metadata"></video>
                        <?php else: ?>
                        <div class="video" role="img" aria-label="Espaço reservado para o vídeo institucional">
                            <span class="play"><?= $icons['play'] ?></span>
                            <strong>Aqui vai ficar o vídeo institucional</strong>
                            <span>Vídeo na horizontal (16:9). Envie pela edição da apresentação, na seção “<?= $t($s['title']) ?>”.</span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php $noteHtml = ''; ?>
                <?php else: ?>
                <?php if ($num !== '' || $title !== '' || $s['subtitle'] !== '' || $bodyParas): ?>
                <header class="sec-head">
                    <?php if ($num !== ''): ?><span class="sec-num"><?= $num ?></span><?php endif; ?>
                    <?php if ($title !== ''): ?><h2 id="<?= $tid ?>"><?= $t($title) ?></h2><?php endif; ?>
                    <?php if ($s['subtitle'] !== ''): ?><p class="tagline"><?= $t($s['subtitle']) ?></p><?php endif; ?>
                    <?php foreach ($bodyParas as $para): ?><p class="sub"><?= $p($para) ?></p><?php endforeach; ?>
                </header>
                <?php endif; ?>
                <?php endif; ?>

                <?php if ($items): ?>
                    <?php if ($s['type'] === 'list' || $s['type'] === 'dont'):
                        $style = PresentationLayout::listStyle($s['type'], count($items));
                        $ico = $s['type'] === 'dont' ? '<span class="ico ico--x" aria-hidden="true">' . $icons['x'] . '</span>' : '<span class="ico" aria-hidden="true">' . $icons['check'] . '</span>';
                        $row = function (array $it) use ($t, $ico) {
                            return '<li class="item">' . $ico . '<div><h4>' . $t($it['title']) . '</h4>'
                                . ($it['text'] !== '' ? '<p>' . $t($it['text']) . '</p>' : '') . '</div></li>';
                        };
                    ?>
                        <?php if ($style === 'pillars'): ?>
                        <div class="pillars pillars--<?= count($items) ?>">
                            <?php foreach (array_values($items) as $k => $it): ?>
                            <article class="pillar">
                                <span class="pillar-n" aria-hidden="true"><?= $pad($k + 1) ?></span>
                                <?= $ico ?>
                                <h3><?= $t($it['title']) ?></h3>
                                <?php if ($it['text'] !== ''): ?><p><?= $t($it['text']) ?></p><?php endif; ?>
                            </article>
                            <?php endforeach; ?>
                        </div>
                        <?php elseif ($style === 'sides'): [$left, $right] = PresentationLayout::halves($items); ?>
                        <div class="sides">
                            <?php if ($right): ?><div class="plus" aria-hidden="true">+</div><?php endif; ?>
                            <article class="panel panel--light"><ul><?php foreach ($left as $it) echo $row($it); ?></ul></article>
                            <?php if ($right): ?><article class="panel panel--dark"><ul><?php foreach ($right as $it) echo $row($it); ?></ul></article><?php endif; ?>
                        </div>
                        <?php else: ?>
                        <article class="panel panel--light<?= count($items) > 3 ? ' panel--wide' : '' ?>"><ul><?php foreach ($items as $it) echo $row($it); ?></ul></article>
                        <?php endif; ?>

                    <?php elseif ($s['type'] === 'steps'): $stepsN++; ?>
                        <?php if ($stepsN % 2 === 1): ?>
                        <ol class="steps" style="grid-template-columns:repeat(<?= max(1, min(4, count($items))) ?>, 1fr);">
                            <?php foreach (array_values($items) as $k => $it): ?>
                            <li class="step">
                                <div class="step-dot"><b><?= $pad($k + 1) ?></b></div>
                                <?php if ($it['title'] !== ''): ?><h3><?= $t($it['title']) ?></h3><?php endif; ?>
                                <?php if ($it['text'] !== ''): ?><p><?= $p($it['text']) ?></p><?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ol>
                        <?php else: ?>
                        <ol class="tech">
                            <?php foreach (array_values($items) as $k => $it): ?>
                            <li class="tech-item"><b><?= $pad($k + 1) ?></b><div><?php if ($it['title'] !== ''): ?><h3><?= $t($it['title']) ?></h3><?php endif; ?><?php if ($it['text'] !== ''): ?><p><?= $p($it['text']) ?></p><?php endif; ?></div></li>
                            <?php endforeach; ?>
                        </ol>
                        <?php endif; ?>

                    <?php elseif ($s['type'] === 'cards'): ?>
                        <div class="clients">
                            <?php foreach ($items as $it):
                                $more = $it['title'] === '50+';
                                if ($more): ?>
                            <article class="client client--total"><b><?= $t($it['title']) ?></b><span><?= $p($it['text']) ?></span></article>
                                <?php continue; endif;
                                $img = PresentationRules::safeImage($it['image'] ?? '');
                                $imgSrc = $img !== '' ? preg_replace('#(?<!:)/{2,}#', '/', str_replace('\\', '/', baseUrl($img))) . '?v=6' : '';
                                $cp = PresentationLayout::cardParts((string)$it['text']);
                            ?>
                            <article class="client">
                                <span class="logo"<?= $imgSrc === '' ? ' aria-hidden="true"' : '' ?>><?php if ($imgSrc !== ''): ?><img src="<?= $h($imgSrc) ?>" alt="Logo <?= $h(PresentationRules::applyVars((string)$it['title'], $vars)) ?>"><?php else: ?><?= $h(PresentationLayout::initials(PresentationRules::applyVars((string)$it['title'], $vars))) ?><?php endif; ?></span>
                                <?php if ($it['title'] !== ''): ?><h3><?= $t($it['title']) ?></h3><?php endif; ?>
                                <?php if ($cp['text'] !== ''): ?><p><?= $p($cp['text']) ?></p><?php endif; ?>
                                <?php if ($cp['metrics']): ?><p class="metrics"><?php foreach ($cp['metrics'] as $mt): ?><span><?= $t($mt) ?></span><?php endforeach; ?></p><?php endif; ?>
                            </article>
                            <?php endforeach; ?>
                        </div>

                    <?php elseif ($s['type'] === 'table'): ?>
                        <?php $rows = array_map(fn($it) => array_merge([$it['title']], $it['text'] !== '' ? array_map('trim', explode('|', $it['text'])) : []), $items); $head = array_shift($rows); ?>
                        <div class="table-wrap"><table>
                            <thead><tr><?php foreach ($head as $c): ?><th><?= $t($c) ?></th><?php endforeach; ?></tr></thead>
                            <tbody><?php foreach ($rows as $r): ?><tr><?php foreach ($r as $c): ?><td><?= $t($c) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
                        </table></div>

                    <?php elseif ($s['type'] === 'compare'): ?>
                        <div class="table-wrap"><table class="cmp">
                            <thead><tr><th>O que o mercado oferece</th><th>O que nós entregamos</th></tr></thead>
                            <tbody><?php foreach ($items as $it): ?><tr><td><?= $t($it['title']) ?></td><td><?= $t($it['text']) ?></td></tr><?php endforeach; ?></tbody>
                        </table></div>
                    <?php endif; ?>
                <?php endif; ?>

                <?= $noteHtml ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if (!$heroDone): ?><main><?php endif; ?>
    </main>

    <footer>
        <img class="logo-mark" src="<?= $emblem ?>" alt="">
        <strong><?= $appName ?></strong>
        <small>© <?= date('Y') ?> <?= $appName ?></small>
    </footer>

    <script>
    (function () {
        var els = document.querySelectorAll('.reveal');
        if (!('IntersectionObserver' in window)) { els.forEach(function (el) { el.classList.add('in'); }); return; }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
        }, { rootMargin: '0px 0px -8% 0px' });
        els.forEach(function (el) { io.observe(el); });
    })();
    </script>
</body>
</html>
