<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use CredentialCrypto;
use Database;
use SocialCommentService;
use SocialMetricsRules;
use SocialMetricsService;
use ZernioAccount;
use ZernioApi;
use ZernioConnection;
use ZernioController;

/**
 * Comentários/DMs/regras automáticas e Métricas Sociais pela Zernio, contra
 * helpdesk_on_test, com o HTTP da Zernio simulado (nenhuma chamada real).
 */
final class SocialCommentsZernioTest extends TestCase
{
    private Database $db;
    private int $userId;
    private int $connId;
    private int $accId;
    private string $remoteAcc;
    private string $uid;
    private array $ruleIds = [];
    private array $calls = [];
    /** @var callable */
    private $route;

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') {
            $this->markTestSkipped('Banco de teste (helpdesk_on_test) não configurado.');
        }
        $this->db = Database::getInstance();
        try {
            $this->db->fetch("SELECT 1 FROM social_comments LIMIT 1");
        } catch (\Throwable $e) {
            $this->markTestSkipped('Aplique a migration 185 no banco de teste.');
        }
        $this->uid = uniqid();
        $this->userId = (int) $this->db->insert('users', [
            'name' => "Mkt {$this->uid}", 'email' => "sc_{$this->uid}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'marketing',
        ]);
        $this->connId = (int) (new ZernioConnection())->create('Zernio comentários ' . $this->uid, 'sk_' . $this->uid);
        $this->remoteAcc = 'acc_' . $this->uid;
        $this->accId = (int) (new ZernioAccount())->upsertRemote($this->connId, [
            'zernio_account_id' => $this->remoteAcc, 'zernio_profile_id' => 'prof_' . $this->uid, 'platform' => 'instagram',
            'display_name' => 'Solutions', 'username' => 'solutions', 'is_active' => 1,
        ]);
        $this->route = fn() => ['http' => 500, 'body' => '{}'];
        $this->calls = [];
        ZernioApi::setTransport(function ($method, $url, $headers, $body) {
            $this->calls[] = compact('method', 'url', 'headers', 'body');
            return ($this->route)($method, $url, $body);
        });
    }

    protected function tearDown(): void
    {
        ZernioApi::setTransport(null);
        $ids = array_column($this->db->fetchAll("SELECT id FROM social_comments WHERE account_id = ?", [$this->accId]), 'id');
        foreach ($ids as $id) { $this->db->delete('social_comment_rule_runs', 'comment_row_id = ?', [$id]); }
        $this->db->delete('social_comments', 'account_id = ?', [$this->accId]);
        foreach ($this->ruleIds as $id) { $this->db->delete('social_comment_rules', 'id = ?', [$id]); }
        $this->db->query("DELETE FROM social_metrics_cache");
        $this->db->delete('zernio_accounts', 'connection_id = ?', [$this->connId]);
        $this->db->delete('zernio_connections', 'id = ?', [$this->connId]);
        $this->db->delete('users', 'id = ?', [$this->userId]);
    }

    // ---------------------------------------------------------------- ajudas

    private function rule(array $o = []): int
    {
        $id = (int) $this->db->insert('social_comment_rules', array_merge([
            'name' => 'Regra ' . $this->uid, 'keywords' => 'quero' . $this->uid, 'match_type' => 'contains',
            'reply_text' => 'Oi {nome}, te mandei no direct!', 'dm_text' => null, 'account_id' => $this->accId,
            'is_active' => 1, 'position' => -1000, 'created_by' => $this->userId, 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
        ], $o));
        $this->ruleIds[] = $id;
        return $id;
    }

    private function webhookPayload(string $commentId, string $text, ?string $isoAt = null): array
    {
        return [
            'event' => 'comment.received',
            'comment' => [
                'id' => $commentId, 'postId' => 'post_' . $this->uid, 'platformPostId' => 'ig_' . $this->uid, 'platform' => 'instagram',
                'text' => $text, 'createdAt' => $isoAt ?? gmdate('Y-m-d\TH:i:s\Z'), 'isReply' => false, 'parentCommentId' => null,
                'author' => ['id' => 'u1', 'username' => 'maria.silva', 'name' => 'Maria Silva', 'picture' => null, 'isOwnAccount' => false],
            ],
            'post' => ['id' => 'post_' . $this->uid, 'platformPostId' => 'ig_' . $this->uid, 'content' => 'Post', 'imageUrl' => null, 'permalink' => null],
            'account' => ['id' => $this->remoteAcc, 'accountId' => $this->remoteAcc, 'platform' => 'instagram', 'username' => 'solutions'],
        ];
    }

    private function okRoutes(): void
    {
        $this->route = function ($method, $url, $body) {
            if ($method === 'POST' && str_contains($url, '/private-reply')) return ['http' => 200, 'body' => '{"success":true}'];
            if ($method === 'POST' && str_contains($url, '/inbox/comments/')) return ['http' => 200, 'body' => '{"success":true,"data":{"commentId":"reply_1"}}'];
            return ['http' => 404, 'body' => '{"error":"não simulado"}'];
        };
    }

    private function callsTo(string $needle, string $method = 'POST'): array
    {
        return array_values(array_filter($this->calls, fn($c) => $c['method'] === $method && str_contains($c['url'], $needle)));
    }

    private function setSecret(string $secret): void
    {
        $this->db->update('zernio_connections', ['webhook_secret_enc' => CredentialCrypto::encrypt($secret)], 'id = ?', [$this->connId]);
    }

    // ---------------------------------------------------------------- webhook + regras

    public function testWebhookExigeAssinaturaERespondeSoUmaVez(): void
    {
        $this->setSecret('segredo_' . $this->uid);
        $this->rule();
        $this->okRoutes();
        $raw = json_encode($this->webhookPayload('c1_' . $this->uid, 'Eu QUERO' . $this->uid . ' por favor'));

        [$code] = ZernioController::handleWebhook($this->connId, $raw, 'assinatura-errada');
        $this->assertSame(401, $code);
        $this->assertSame([], $this->calls, 'Sem assinatura válida nada é chamado');

        $sig = hash_hmac('sha256', $raw, 'segredo_' . $this->uid);
        [$code, $body] = ZernioController::handleWebhook($this->connId, $raw, $sig);
        $this->assertSame(200, $code);
        $this->assertSame('ok', $body['applied']['reply']);
        $reply = $this->callsTo('/inbox/comments/post_' . $this->uid);
        $this->assertCount(1, $reply);
        $sent = json_decode($reply[0]['body'], true);
        $this->assertSame('Oi Maria, te mandei no direct!', $sent['message']);
        $this->assertSame('c1_' . $this->uid, $sent['commentId']);

        // A Zernio reenvia o mesmo aviso: não responde de novo.
        ZernioController::handleWebhook($this->connId, $raw, 'sha256=' . $sig);
        $this->assertCount(1, $this->callsTo('/inbox/comments/post_' . $this->uid));

        $row = $this->db->fetch("SELECT * FROM social_comments WHERE account_id = ? AND comment_id = ?", [$this->accId, 'c1_' . $this->uid]);
        $this->assertNotNull($row['replied_at']);
        $this->assertNull($row['replied_by'], 'Resposta automática fica sem usuário');
        $this->assertSame('webhook', $row['source']);
    }

    public function testCronEWebhookDoMesmoComentarioRespondemUmaVezSo(): void
    {
        $this->setSecret('s_' . $this->uid);
        $this->rule();
        $cid = 'c2_' . $this->uid;
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $this->route = function ($method, $url) use ($cid, $now) {
            if ($method === 'GET' && preg_match('#/inbox/comments\?#', $url)) {
                return ['http' => 200, 'body' => json_encode(['data' => [['id' => 'post_' . $this->uid, 'platform' => 'instagram', 'commentCount' => 1]], 'pagination' => ['hasMore' => false]])];
            }
            if ($method === 'GET' && str_contains($url, '/inbox/comments/post_')) {
                return ['http' => 200, 'body' => json_encode(['comments' => [[
                    'id' => $cid, 'message' => 'quero' . $this->uid, 'createdTime' => $now,
                    'from' => ['id' => 'u1', 'name' => 'Maria Silva', 'username' => 'maria.silva', 'isOwner' => false], 'replies' => [],
                ]]])];
            }
            if ($method === 'POST') return ['http' => 200, 'body' => '{"success":true}'];
            return ['http' => 404, 'body' => '{}'];
        };

        $stats = (new SocialCommentService())->syncRecent();
        $this->assertGreaterThanOrEqual(1, $stats['new']);
        $raw = json_encode($this->webhookPayload($cid, 'quero' . $this->uid));
        ZernioController::handleWebhook($this->connId, $raw, hash_hmac('sha256', $raw, 's_' . $this->uid));
        (new SocialCommentService())->syncRecent();

        $this->assertCount(1, $this->callsTo('/inbox/comments/post_' . $this->uid), 'Uma resposta, mesmo vindo pelo cron e pelo webhook');
        $runs = $this->db->fetchAll("SELECT rr.* FROM social_comment_rule_runs rr JOIN social_comments sc ON sc.id = rr.comment_row_id WHERE sc.comment_id = ?", [$cid]);
        $this->assertCount(1, $runs);
        $this->assertSame('ok', $runs[0]['status']);
    }

    public function testRegraComDmEComentarioAntigoIgnorado(): void
    {
        $this->rule(['reply_text' => null, 'dm_text' => 'Oi {nome}! Aqui está o link.', 'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours'))]);
        $this->okRoutes();
        $svc = new SocialCommentService();

        // Comentário de 3 horas atrás: anterior à regra, não recebe nada.
        $old = $svc->ingestWebhook($this->webhookPayload('old_' . $this->uid, 'quero' . $this->uid, gmdate('Y-m-d\TH:i:s\Z', time() - 3 * 3600)));
        $this->assertNull($old['applied']);

        $new = $svc->ingestWebhook($this->webhookPayload('new_' . $this->uid, 'quero' . $this->uid));
        $this->assertSame('ok', $new['applied']['dm']);
        $this->assertNull($new['applied']['reply']);
        $dm = $this->callsTo('/private-reply');
        $this->assertCount(1, $dm);
        $this->assertStringContainsString('/new_' . $this->uid . '/private-reply', $dm[0]['url']);
        $this->assertSame('Oi Maria! Aqui está o link.', json_decode($dm[0]['body'], true)['message']);
        $this->assertCount(0, $this->callsTo('/inbox/comments/post_' . $this->uid . '?'), 'Sem resposta pública');
    }

    public function testRegraDeOutraContaOuDesligadaNaoVale(): void
    {
        $this->rule(['is_active' => 0]);
        $this->rule(['account_id' => $this->accId + 100000]);
        $this->okRoutes();
        $res = (new SocialCommentService())->ingestWebhook($this->webhookPayload('c3_' . $this->uid, 'quero' . $this->uid));
        $this->assertNull($res['applied']);
        $this->assertSame([], $this->calls);
    }

    // ---------------------------------------------------------------- ações manuais

    public function testRespostaManualEDmGuardamQuemFez(): void
    {
        $this->okRoutes();
        $svc = new SocialCommentService();
        $row = $svc->upsert($this->accId, [
            'platform' => 'instagram', 'post_id' => 'post_' . $this->uid, 'comment_id' => 'c4_' . $this->uid,
            'author_name' => 'João', 'message' => 'Qual o preço?', 'commented_at' => date('Y-m-d H:i:s'),
        ], 'screen')['row'];

        $this->assertSame(['ok' => false, 'error' => 'Escreva a resposta.'], $svc->reply((int) $row['id'], '  ', $this->userId));
        $this->assertTrue($svc->reply((int) $row['id'], 'Te chamei no direct', $this->userId)['ok']);
        $this->assertTrue($svc->dm((int) $row['id'], 'Oi João, o preço é…', $this->userId)['ok']);
        $again = $svc->dm((int) $row['id'], 'De novo', $this->userId);
        $this->assertFalse($again['ok'], 'A rede só deixa uma DM por comentário');

        $saved = $svc->find((int) $row['id']);
        $this->assertSame($this->userId, (int) $saved['replied_by']);
        $this->assertSame($this->userId, (int) $saved['dm_by']);
        $this->assertSame('Te chamei no direct', $saved['reply_text']);
    }

    public function testDmRecusadaSemSerConsumidaPodeTentarDeNovo(): void
    {
        $this->route = fn() => ['http' => 500, 'body' => '{"error":"instabilidade"}'];
        $svc = new SocialCommentService();
        $row = $svc->upsert($this->accId, [
            'platform' => 'instagram', 'post_id' => 'post_' . $this->uid, 'comment_id' => 'c5_' . $this->uid,
            'message' => 'oi', 'commented_at' => date('Y-m-d H:i:s'),
        ], 'screen')['row'];
        $this->assertFalse($svc->dm((int) $row['id'], 'Oi', $this->userId)['ok']);
        $this->assertNull($svc->find((int) $row['id'])['dm_sent_at']);

        $this->route = fn() => ['http' => 400, 'body' => '{"error":"já enviada","details":{"privateReplyConsumed":true}}'];
        $this->assertFalse($svc->dm((int) $row['id'], 'Oi', $this->userId)['ok']);
        $this->assertNotNull($svc->find((int) $row['id'])['dm_sent_at'], 'DM gasta na rede fica marcada');
    }

    public function testDmForaDaJanelaOuEmRedeSemDmERecusada(): void
    {
        $this->okRoutes();
        $svc = new SocialCommentService();
        $old = $svc->upsert($this->accId, ['platform' => 'instagram', 'post_id' => 'p', 'comment_id' => 'c6_' . $this->uid,
            'message' => 'oi', 'commented_at' => date('Y-m-d H:i:s', strtotime('-8 days'))], 'screen')['row'];
        $this->assertFalse($svc->dm((int) $old['id'], 'Oi', $this->userId)['ok']);
        $li = $svc->upsert($this->accId, ['platform' => 'linkedin', 'post_id' => 'p', 'comment_id' => 'c7_' . $this->uid,
            'message' => 'oi', 'commented_at' => date('Y-m-d H:i:s')], 'screen')['row'];
        $this->assertFalse($svc->dm((int) $li['id'], 'Oi', $this->userId)['ok']);
        $this->assertSame([], $this->calls);
    }

    public function testSalvarRegraValida(): void
    {
        $svc = new SocialCommentService();
        $this->assertFalse($svc->saveRule(['name' => 'X', 'keywords' => ' , ', 'reply_text' => 'oi'], $this->userId)['ok']);
        $this->assertFalse($svc->saveRule(['name' => 'X', 'keywords' => 'oi'], $this->userId)['ok']);
        $res = $svc->saveRule(['name' => 'X ' . $this->uid, 'keywords' => 'oi', 'dm_text' => 'olá', 'is_active' => 1, 'match_type' => 'bobagem'], $this->userId);
        $this->assertTrue($res['ok']);
        $this->ruleIds[] = $res['id'];
        $r = $this->db->fetch("SELECT * FROM social_comment_rules WHERE id = ?", [$res['id']]);
        $this->assertSame('contains', $r['match_type']);
        $this->assertNull($r['account_id']);
        $this->assertSame($this->userId, (int) $r['created_by']);
    }

    // ---------------------------------------------------------------- métricas

    private function dashboardBody(): string
    {
        return json_encode([
            'totals' => ['impressions' => 1000, 'reach' => 600, 'likes' => 40, 'comments' => 5, 'shares' => 3, 'saves' => 2, 'clicks' => 7, 'views' => 300, 'engagementRate' => 5],
            'previousTotals' => ['impressions' => 800, 'reach' => 500, 'likes' => 25, 'comments' => 5, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0, 'engagementRate' => 3.75],
            'followers' => ['current' => 1200, 'gained' => 15, 'byAccount' => [['accountId' => $this->remoteAcc, 'current' => 1200, 'gained' => 15]]],
            'daily' => [['date' => date('Y-m-d'), 'impressions' => 100, 'reach' => 60, 'engagement' => 9, 'views' => 30, 'followersGained' => 2]],
            'topPosts' => [['postId' => 'zp_' . $this->uid, 'platform' => 'instagram', 'publishedAt' => gmdate('Y-m-d\TH:i:s\Z'), 'metrics' => ['likes' => 30, 'comments' => 4, 'reach' => 400]]],
            'dataAsOf' => date('Y-m-d'),
        ]);
    }

    public function testMetricasVemDaZernioComCacheEFresh(): void
    {
        $this->route = function ($method, $url) {
            if (str_contains($url, '/analytics/dashboard')) return ['http' => 200, 'body' => $this->dashboardBody()];
            if (str_contains($url, '/analytics?postId=')) return ['http' => 200, 'body' => json_encode(['content' => 'Legenda top', 'thumbnailUrl' => 'https://x/t.jpg', 'platformAnalytics' => [['platformPostUrl' => 'https://instagram.com/p/1']]])];
            return ['http' => 404, 'body' => '{}'];
        };
        $period = SocialMetricsRules::period(null, null, 7);
        $d = (new SocialMetricsService())->build($period, $this->accId);

        $this->assertSame([], $d['errors']);
        $this->assertEquals(600, $d['summary']['reach']);
        $this->assertEquals(50, $d['summary']['interactions']);
        $this->assertEquals(1200, $d['summary']['followers']);
        $this->assertEquals(15, $d['summary']['followers_gained']);
        $this->assertEquals(20.0, $d['deltas']['reach']);
        $this->assertCount(7, $d['daily']);
        $this->assertEquals(60, end($d['daily'])['reach']);
        $this->assertSame('Legenda top', $d['top_posts'][0]['content']);
        $this->assertSame('https://instagram.com/p/1', $d['top_posts'][0]['url']);
        $this->assertEquals(34, $d['top_posts'][0]['interactions']);
        $dash = $this->callsTo('/analytics/dashboard', 'GET');
        $this->assertCount(1, $dash);
        $this->assertStringContainsString('profileId=prof_' . $this->uid, $dash[0]['url']);
        $this->assertStringContainsString('platform=instagram', $dash[0]['url']);
        $this->assertStringContainsString('fromDate=' . $period['from'], $dash[0]['url']);

        // Dentro de 15 min: cache, sem chamar a Zernio.
        (new SocialMetricsService())->build($period, $this->accId);
        $this->assertCount(1, $this->callsTo('/analytics/dashboard', 'GET'));
        // "Atualizar agora": ignora o cache.
        (new SocialMetricsService())->build($period, $this->accId, true);
        $this->assertCount(2, $this->callsTo('/analytics/dashboard', 'GET'));
    }

    public function testMetricasComContaComErroAvisamESeguem(): void
    {
        $this->route = fn() => ['http' => 401, 'body' => '{"error":"Invalid API key"}'];
        $d = (new SocialMetricsService())->build(SocialMetricsRules::period(null, null, 14), $this->accId);
        $this->assertCount(1, $d['errors']);
        $this->assertStringContainsString('Solutions', $d['errors'][0]['message']);
        $this->assertNull($d['summary']['reach']);
        $this->assertNotNull($d['rows'][0]['error']);
        $this->assertCount(14, $d['daily']);
        // Erro não vai para o cache: a próxima consulta tenta de novo.
        (new SocialMetricsService())->build(SocialMetricsRules::period(null, null, 14), $this->accId);
        $this->assertCount(2, $this->callsTo('/analytics/dashboard', 'GET'));
    }
}
