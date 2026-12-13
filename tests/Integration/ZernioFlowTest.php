<?php
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Database;
use MarketingItem;
use ZernioAccount;
use ZernioApi;
use ZernioConnection;
use ZernioPublisher;

/**
 * Fluxo Zernio contra helpdesk_on_test, com o transporte HTTP simulado
 * (nenhuma chamada real à Zernio).
 */
final class ZernioFlowTest extends TestCase
{
    private Database $db;
    private MarketingItem $items;
    private int $userId;
    private int $connId;
    private int $accId;
    private array $itemIds = [];
    private array $files = [];
    private array $calls = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') {
            $this->markTestSkipped('Banco de teste (helpdesk_on_test) não configurado.');
        }
        if (!defined('PUBLIC_PATH')) define('PUBLIC_PATH', BASE_PATH . '/public');
        $this->db = Database::getInstance();
        try {
            $this->db->fetch("SELECT 1 FROM zernio_accounts LIMIT 1");
        } catch (\Throwable $e) {
            $this->markTestSkipped('Rode tests/setup_test_db.php após aplicar a migration 183.');
        }
        $this->items = new MarketingItem();
        $uid = uniqid();
        $this->userId = (int)$this->db->insert('users', [
            'name' => "Mkt {$uid}", 'email' => "z_{$uid}@example.test",
            'password' => password_hash('x', PASSWORD_BCRYPT), 'role' => 'marketing',
        ]);
        $this->connId = (new ZernioConnection())->create('Zernio teste ' . $uid, 'sk_secret_' . $uid);
        $this->accId = (new ZernioAccount())->upsertRemote($this->connId, [
            'zernio_account_id' => 'acc_' . $uid, 'zernio_profile_id' => 'prof_1', 'platform' => 'instagram',
            'display_name' => 'Solutions', 'username' => 'solutions', 'is_active' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        ZernioApi::setTransport(null);
        foreach ($this->itemIds as $id) { try { $this->db->delete('marketing_items', 'id = ?', [$id]); } catch (\Throwable $e) {} }
        try { $this->db->delete('zernio_connections', 'id = ?', [$this->connId]); } catch (\Throwable $e) {}
        try { $this->db->delete('users', 'id = ?', [$this->userId]); } catch (\Throwable $e) {}
        foreach ($this->files as $f) { @unlink($f); }
    }

    private function fake(array $responses): void
    {
        $this->calls = [];
        ZernioApi::setTransport(function ($method, $url, $headers, $body) use (&$responses) {
            $this->calls[] = compact('method', 'url', 'headers', 'body');
            return array_shift($responses) ?? ['http' => 500, 'body' => '{}'];
        });
    }

    private function novoItem(array $o = []): int
    {
        $id = (int)$this->items->create(array_merge([
            'title' => 'Post Zernio', 'created_by' => $this->userId, 'assigned_to' => $this->userId,
            'status' => 'aprovado', 'zernio_account_id' => $this->accId, 'post_type' => 'image',
            'copy' => 'Legenda', 'scheduled_at' => '2099-01-01 10:00:00',
        ], $o));
        $this->itemIds[] = $id;
        return $id;
    }

    private function anexo(int $itemId, string $ext = 'jpg', string $type = 'image/jpeg'): void
    {
        $dir = PUBLIC_PATH . '/uploads/marketing';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $name = 'ztest_' . uniqid() . '.' . $ext;
        file_put_contents($dir . '/' . $name, 'fake');
        $this->files[] = $dir . '/' . $name;
        $this->items->addAttachment([
            'item_id' => $itemId, 'user_id' => $this->userId, 'file_name' => $name,
            'file_path' => 'uploads/marketing/' . $name, 'file_type' => $type, 'file_size' => 4,
        ]);
    }

    private function uploadOk(): array
    {
        return [
            ['http' => 201, 'body' => json_encode(['id' => 'up1', 'uploadUrl' => 'https://s3/put', 'url' => 'https://cdn/a.jpg'])],
            ['http' => 200, 'body' => ''],
            ['http' => 200, 'body' => json_encode(['url' => 'https://cdn/a.jpg'])],
        ];
    }

    public function testApiKeyIsEncryptedAtRestAndDecryptsForUse(): void
    {
        $row = (new ZernioConnection())->findById($this->connId);
        $this->assertStringNotContainsString('sk_secret_', $row['api_key_enc']);
        $this->assertNotNull((new ZernioConnection())->apiFor($this->connId));
    }

    public function testUpsertKeepsApprovalSetting(): void
    {
        $model = new ZernioAccount();
        $model->setRequiresApproval($this->accId, false);
        $acc = $model->findById($this->accId);
        $model->upsertRemote($this->connId, [
            'zernio_account_id' => $acc['zernio_account_id'], 'platform' => 'instagram', 'display_name' => 'Novo nome', 'is_active' => 1,
        ]);
        $after = $model->findById($this->accId);
        $this->assertSame('Novo nome', $after['display_name']);
        $this->assertSame(0, (int)$after['requires_approval']);
    }

    public function testScheduleSuccessMarksAgendado(): void
    {
        $id = $this->novoItem();
        $this->anexo($id);
        $this->fake(array_merge($this->uploadOk(), [
            ['http' => 201, 'body' => json_encode(['id' => 'post_9', 'status' => 'scheduled'])],
        ]));
        $r = ZernioPublisher::schedule($id, $this->userId);
        $this->assertTrue($r['ok'], (string)$r['error']);
        $item = $this->items->findById($id);
        $this->assertSame('agendado', $item['status']);
        $this->assertSame('post_9', $item['zernio_post_id']);
        $last = end($this->calls);
        $body = json_decode($last['body'], true);
        $this->assertSame('Legenda', $body['content']);
        $this->assertSame('https://cdn/a.jpg', $body['mediaItems'][0]['url']);
        $this->assertSame('2099-01-01T10:00:00-03:00', $body['scheduledFor']);
    }

    /** Change marketing-compositor-posts: Story do Instagram com contentType. */
    public function testStorySaiComoStory(): void
    {
        $id = $this->novoItem(['post_type' => 'story']);
        $this->anexo($id);
        $this->anexo($id, 'pdf', 'application/pdf'); // briefing anexado não é publicado
        $this->fake(array_merge($this->uploadOk(), [
            ['http' => 201, 'body' => json_encode(['id' => 'post_s', 'status' => 'scheduled'])],
        ]));
        $r = ZernioPublisher::schedule($id, $this->userId);
        $this->assertTrue($r['ok'], (string)$r['error']);
        $this->assertCount(4, $this->calls, 'um upload (3 chamadas) + criar post: o PDF não sobe');
        $body = json_decode(end($this->calls)['body'], true);
        $this->assertSame('story', $body['platforms'][0]['platformSpecificData']['contentType']);
        $this->assertCount(1, $body['mediaItems']);
    }

    /** Change marketing-compositor-posts: documento (PDF) do LinkedIn. */
    public function testDocumentoDoLinkedin(): void
    {
        $this->db->update('zernio_accounts', ['platform' => 'linkedin'], 'id = ?', [$this->accId]);
        $id = $this->novoItem(['post_type' => 'document', 'title' => 'Apresentação ON']);
        $this->anexo($id, 'pdf', 'application/pdf');
        $this->anexo($id); // arte anexada não entra no post de documento
        $this->fake(array_merge($this->uploadOk(), [
            ['http' => 201, 'body' => json_encode(['id' => 'post_d', 'status' => 'scheduled'])],
        ]));
        $r = ZernioPublisher::schedule($id, $this->userId);
        $this->assertTrue($r['ok'], (string)$r['error']);
        $start = json_decode($this->calls[0]['body'], true);
        $this->assertSame('application/pdf', $start['contentType']);
        $body = json_decode(end($this->calls)['body'], true);
        $this->assertSame('document', $body['mediaItems'][0]['type']);
        $this->assertSame('Apresentação ON', $body['platforms'][0]['platformSpecificData']['documentTitle']);
    }

    public function testScheduleApiErrorMarksFalhou(): void
    {
        $id = $this->novoItem();
        $this->anexo($id);
        $this->fake(array_merge($this->uploadOk(), [
            ['http' => 400, 'body' => json_encode(['error' => ['message' => 'Instagram exige mídia'] ])],
        ]));
        $r = ZernioPublisher::schedule($id, $this->userId);
        $this->assertFalse($r['ok']);
        $item = $this->items->findById($id);
        $this->assertSame('falhou', $item['status']);
        $this->assertStringContainsString('Instagram exige mídia', $item['zernio_error']);
    }

    public function testScheduleWithoutMediaFailsBeforeAnyHttpCall(): void
    {
        $id = $this->novoItem();
        $this->fake([]);
        $r = ZernioPublisher::schedule($id, $this->userId);
        $this->assertFalse($r['ok']);
        $this->assertCount(0, $this->calls);
        $this->assertSame('falhou', $this->items->findById($id)['status']);
    }

    public function testScheduleIgnoresItemsNotApproved(): void
    {
        $id = $this->novoItem(['status' => 'aguardando_aprovacao']);
        $this->fake([]);
        $r = ZernioPublisher::schedule($id, $this->userId);
        $this->assertFalse($r['ok']);
        $this->assertSame('aguardando_aprovacao', $this->items->findById($id)['status']);
    }

    public function testSyncStatusesMarksPublishedAndFailed(): void
    {
        $ok = $this->novoItem(['status' => 'agendado', 'zernio_post_id' => 'p_ok']);
        $bad = $this->novoItem(['status' => 'agendado', 'zernio_post_id' => 'p_bad']);
        $this->fake([
            ['http' => 200, 'body' => json_encode(['id' => 'p_ok', 'status' => 'published', 'platforms' => [['platformPostUrl' => 'https://ig/p/1']]])],
            ['http' => 200, 'body' => json_encode(['id' => 'p_bad', 'status' => 'failed', 'platforms' => [['error' => 'token expirado']]])],
        ]);
        $res = ZernioPublisher::syncStatuses();
        $this->assertGreaterThanOrEqual(2, $res['checked']);
        $this->assertSame('publicado', $this->items->findById($ok)['status']);
        $this->assertSame('https://ig/p/1', $this->items->findById($ok)['zernio_url']);
        $failed = $this->items->findById($bad);
        $this->assertSame('falhou', $failed['status']);
        $this->assertSame('token expirado', $failed['zernio_error']);
    }

    public function testCancelDeletesRemotePostAndClearsId(): void
    {
        $id = $this->novoItem(['status' => 'agendado', 'zernio_post_id' => 'p_x']);
        $this->fake([['http' => 200, 'body' => '{}']]);
        $r = ZernioPublisher::cancel($this->items->findById($id));
        $this->assertTrue($r['ok']);
        $this->assertSame('DELETE', $this->calls[0]['method']);
        $this->assertNull($this->items->findById($id)['zernio_post_id']);
    }

    public function testCancelFailureKeepsPostId(): void
    {
        $id = $this->novoItem(['status' => 'agendado', 'zernio_post_id' => 'p_y']);
        $this->fake([['http' => 500, 'body' => '{}']]);
        $r = ZernioPublisher::cancel($this->items->findById($id));
        $this->assertFalse($r['ok']);
        $this->assertSame('p_y', $this->items->findById($id)['zernio_post_id']);
    }

    public function testBoardHidesArchivedAndOldPublished(): void
    {
        $arq = $this->novoItem(['status' => 'arquivado']);
        $old = $this->novoItem(['status' => 'publicado', 'published_at' => date('Y-m-d H:i:s', strtotime('-90 days'))]);
        $new = $this->novoItem(['status' => 'publicado', 'published_at' => date('Y-m-d H:i:s')]);
        $ids = array_column($this->items->getBoard(), 'id');
        $this->assertNotContains((string)$arq, array_map('strval', $ids));
        $this->assertNotContains((string)$old, array_map('strval', $ids));
        $this->assertContains((string)$new, array_map('strval', $ids));
    }

    public function testReportRowsFilterByAccountAndPeriod(): void
    {
        $in = $this->novoItem(['approval_type' => 'dispensada', 'scheduled_at' => '2031-03-10 10:00:00']);
        $out = $this->novoItem(['scheduled_at' => '2031-05-10 10:00:00']);
        $rows = $this->items->getReportRows(['start' => '2031-03-01', 'end' => '2031-03-31', 'account_id' => $this->accId]);
        $ids = array_map('strval', array_column($rows, 'id'));
        $this->assertContains((string)$in, $ids);
        $this->assertNotContains((string)$out, $ids);
        $this->assertSame('Solutions', $rows[0]['zernio_account_name']);
    }
}
