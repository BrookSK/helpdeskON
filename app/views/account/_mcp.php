<?php
/** Cartão "Claude Code (MCP)" de Minha Conta. Usa $mcp: tokens, recent e new (token recém-criado). */
$mcpUrl = baseUrl('mcp');
?>
<div class="col-12">
    <div class="card" id="mcp-card">
        <div class="card-header bg-white">
            <h6 class="mb-0"><i class="bi bi-plug"></i> Claude Code (MCP)</h6>
        </div>
        <div class="card-body">
            <p class="small text-muted">Deixa o Claude Code consultar os cards e as reuniões gravadas que você já pode ver. Ele só lê: não altera nada no helpdesk.</p>

            <?php if ($mcp['new']): ?>
            <?php
            $cmd = "claude mcp add --transport http --scope user helpdesk {$mcpUrl} --header \"X-Helpdesk-Token: {$mcp['new']}\"";
            $json = json_encode(['mcpServers' => ['helpdesk' => ['type' => 'http', 'url' => $mcpUrl, 'headers' => ['X-Helpdesk-Token' => $mcp['new']]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            ?>
            <div class="alert alert-warning small" id="mcp-new">
                <p class="mb-2"><strong>Copie agora: este token não aparece de novo.</strong> Trate como uma senha.</p>
                <label class="form-label mb-1" for="mcp-token">Token</label>
                <div class="input-group input-group-sm mb-2">
                    <input class="form-control font-monospace" id="mcp-token" readonly value="<?= escape($mcp['new']) ?>">
                    <button type="button" class="btn btn-outline-secondary" data-mcp-copy="mcp-token">Copiar</button>
                </div>
                <label class="form-label mb-1" for="mcp-cmd">Para instalar, rode no terminal</label>
                <div class="input-group input-group-sm mb-2">
                    <input class="form-control font-monospace" id="mcp-cmd" readonly value="<?= escape($cmd) ?>">
                    <button type="button" class="btn btn-outline-secondary" data-mcp-copy="mcp-cmd">Copiar</button>
                </div>
                <details>
                    <summary>Não tenho o comando <code>claude</code> no terminal</summary>
                    <p class="my-1">Salve isto como <code>.mcp.json</code> na pasta do projeto e reabra o Claude Code. Não envie esse arquivo para o Git, porque ele contém o token.</p>
                    <textarea class="form-control form-control-sm font-monospace" id="mcp-json" rows="10" readonly><?= escape($json) ?></textarea>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-mcp-copy="mcp-json">Copiar</button>
                </details>
            </div>
            <?php endif; ?>

            <?php if ($mcp['tokens']): ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle small">
                    <thead><tr><th>Nome</th><th>Final</th><th>Criado</th><th>Último uso</th><th>Validade</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($mcp['tokens'] as $t): $expired = $t['expires_at'] && strtotime($t['expires_at']) <= time(); ?>
                        <tr>
                            <td><?= escape($t['name']) ?></td>
                            <td class="font-monospace">…<?= escape($t['token_hint']) ?></td>
                            <td><?= date('d/m/Y', strtotime($t['created_at'])) ?></td>
                            <td><?= $t['last_used_at'] ? date('d/m/Y H:i', strtotime($t['last_used_at'])) : 'nunca' ?></td>
                            <td class="<?= $expired ? 'text-danger' : '' ?>"><?= $t['expires_at'] ? ($expired ? 'venceu em ' : 'até ') . date('d/m/Y', strtotime($t['expires_at'])) : 'sem prazo' ?></td>
                            <td class="text-end">
                                <form action="<?= baseUrl('account/revokeMcpToken') ?>" method="POST" onsubmit="return confirm('Revogar este token? O Claude Code que o usa perde o acesso na hora.')">
                                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Revogar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <form action="<?= baseUrl('account/createMcpToken') ?>" method="POST" class="row g-2 align-items-end">
                <div class="col-sm-5">
                    <label class="form-label small mb-1" for="mcp-name">Nome do token</label>
                    <input type="text" class="form-control form-control-sm" id="mcp-name" name="name" maxlength="80" placeholder="Ex.: notebook do trabalho" required>
                </div>
                <div class="col-sm-3">
                    <label class="form-label small mb-1" for="mcp-days">Validade</label>
                    <select class="form-select form-select-sm" id="mcp-days" name="days">
                        <option value="90">90 dias</option>
                        <option value="365">1 ano</option>
                        <option value="0">Sem prazo</option>
                    </select>
                </div>
                <div class="col-sm-4"><button type="submit" class="btn btn-sm btn-primary">Criar token</button></div>
            </form>

            <?php if ($mcp['recent']): ?>
            <details class="mt-3">
                <summary class="small">Últimas consultas</summary>
                <ul class="list-unstyled small mt-2 mb-0" id="mcp-recent">
                    <?php foreach ($mcp['recent'] as $l): ?>
                    <li class="border-bottom py-1 text-break">
                        <span class="text-muted"><?= date('d/m/Y H:i', strtotime($l['created_at'])) ?></span>
                        <code><?= escape($l['tool']) ?></code> <?= escape($l['arguments'] === '[]' ? '' : $l['arguments']) ?>
                        <span class="text-muted">· <?= $l['status'] === 'ok' ? (int) $l['results'] . ' resultado(s)' : 'sem resultado' ?> · <?= escape($l['token_name'] ?? '') ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </details>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
document.getElementById('mcp-card').addEventListener('click', function (e) {
    var b = e.target.closest('[data-mcp-copy]');
    if (!b) return;
    var el = document.getElementById(b.dataset.mcpCopy);
    el.select();
    var done = function () { b.textContent = 'Copiado'; setTimeout(function () { b.textContent = 'Copiar'; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(el.value).then(done, function () { document.execCommand('copy'); done(); });
    else { document.execCommand('copy'); done(); }
});
</script>
