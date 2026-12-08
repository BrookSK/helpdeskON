<?php

use PHPUnit\Framework\TestCase;

class ZernioApiTest extends TestCase
{
    private array $calls = [];

    protected function tearDown(): void
    {
        ZernioApi::setTransport(null);
    }

    private function fake(array $responses): void
    {
        $this->calls = [];
        ZernioApi::setTransport(function ($method, $url, $headers, $body) use (&$responses) {
            $this->calls[] = compact('method', 'url', 'headers', 'body');
            $r = array_shift($responses) ?? ['http' => 500, 'body' => '{}'];
            return $r;
        });
    }

    public function testListAccountsPaginatesAndSendsBearer(): void
    {
        $this->fake([
            ['http' => 200, 'body' => json_encode(['data' => [['id' => 'a']], 'pagination' => ['nextCursor' => 'c2']])],
            ['http' => 200, 'body' => json_encode(['data' => [['id' => 'b']], 'pagination' => ['nextCursor' => null]])],
        ]);
        $r = (new ZernioApi('sk_test'))->listAccounts();
        $this->assertTrue($r['ok']);
        $this->assertCount(2, $r['data']);
        $this->assertCount(2, $this->calls);
        $this->assertContains('Authorization: Bearer sk_test', $this->calls[0]['headers']);
        $this->assertStringContainsString('cursor=c2', $this->calls[1]['url']);
    }

    public function testInvalidKeyGivesFriendlyError(): void
    {
        $this->fake([['http' => 401, 'body' => json_encode(['error' => ['message' => 'bad']])]]);
        $r = (new ZernioApi('sk_x'))->listAccounts();
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('inválida', $r['error']);
    }

    public function testEmptyKeyDoesNotCallNetwork(): void
    {
        $this->fake([]);
        $r = (new ZernioApi(''))->listAccounts();
        $this->assertFalse($r['ok']);
        $this->assertCount(0, $this->calls);
    }

    public function testCreatePostSendsIdempotencyKeyAndJson(): void
    {
        $this->fake([['http' => 201, 'body' => json_encode(['id' => 'p1', 'status' => 'scheduled'])]]);
        $r = (new ZernioApi('sk'))->createPost(['content' => 'x'], 'key-1');
        $this->assertTrue($r['ok']);
        $this->assertSame('p1', $r['data']['id']);
        $this->assertContains('Idempotency-Key: key-1', $this->calls[0]['headers']);
        $this->assertSame('{"content":"x"}', $this->calls[0]['body']);
        $this->assertStringEndsWith('/v2/posts', $this->calls[0]['url']);
    }

    public function testUploadMediaFlow(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zrn');
        file_put_contents($tmp, 'bytes');
        $this->fake([
            ['http' => 201, 'body' => json_encode(['id' => 'up1', 'uploadUrl' => 'https://s3/put', 'url' => 'https://cdn/a.jpg', 'expiresIn' => 60])],
            ['http' => 200, 'body' => ''],
            ['http' => 200, 'body' => json_encode(['url' => 'https://cdn/a.jpg'])],
        ]);
        $r = (new ZernioApi('sk'))->uploadMedia($tmp, 'image/jpeg', 'a.jpg');
        @unlink($tmp);
        $this->assertTrue($r['ok']);
        $this->assertSame('https://cdn/a.jpg', $r['data']['url']);
        $this->assertSame('PUT', $this->calls[1]['method']);
        $this->assertSame('bytes', $this->calls[1]['body']);
        $this->assertStringEndsWith('/media/uploads/up1/complete', $this->calls[2]['url']);
    }

    public function testUploadFailureOnPut(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zrn');
        file_put_contents($tmp, 'bytes');
        $this->fake([
            ['http' => 201, 'body' => json_encode(['id' => 'up1', 'uploadUrl' => 'https://s3/put', 'url' => 'https://cdn/a.jpg'])],
            ['http' => 403, 'body' => ''],
        ]);
        $r = (new ZernioApi('sk'))->uploadMedia($tmp, 'image/jpeg', 'a.jpg');
        @unlink($tmp);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('403', $r['error']);
    }
}
