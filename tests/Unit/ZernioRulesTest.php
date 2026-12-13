<?php

use PHPUnit\Framework\TestCase;

class ZernioRulesTest extends TestCase
{
    public function testNormalizeType(): void
    {
        $this->assertSame('video', ZernioRules::normalizeType('video'));
        $this->assertSame('image', ZernioRules::normalizeType('xxx'));
        $this->assertSame('image', ZernioRules::normalizeType(null));
    }

    public function testValidateMediaImage(): void
    {
        $img = ['kind' => 'image'];
        $vid = ['kind' => 'video'];
        $this->assertNull(ZernioRules::validateMedia('image', [$img]));
        $this->assertNotNull(ZernioRules::validateMedia('image', []));
        $this->assertNotNull(ZernioRules::validateMedia('image', [$img, $img]));
        $this->assertNotNull(ZernioRules::validateMedia('image', [$vid]));
    }

    public function testValidateMediaCarousel(): void
    {
        $img = ['kind' => 'image'];
        $this->assertNotNull(ZernioRules::validateMedia('carousel', [$img]));
        $this->assertNull(ZernioRules::validateMedia('carousel', [$img, $img]));
        $this->assertNull(ZernioRules::validateMedia('carousel', array_fill(0, 20, $img)));
        $this->assertNotNull(ZernioRules::validateMedia('carousel', array_fill(0, 21, $img)));
        $this->assertNull(ZernioRules::validateMedia('carousel', [$img, ['kind' => 'video']]));
    }

    public function testValidateMediaVideo(): void
    {
        $this->assertNull(ZernioRules::validateMedia('video', [['kind' => 'video']]));
        $this->assertNotNull(ZernioRules::validateMedia('video', []));
        $this->assertNotNull(ZernioRules::validateMedia('video', [['kind' => 'video'], ['kind' => 'video']]));
        $this->assertNotNull(ZernioRules::validateMedia('video', [['kind' => 'video'], ['kind' => 'image']]));
        $this->assertNotNull(ZernioRules::validateMedia('video', [['kind' => 'image']]));
    }

    public function testMediaKind(): void
    {
        $this->assertSame('image', ZernioRules::mediaKind('a.PNG', null));
        $this->assertSame('image', ZernioRules::mediaKind('arquivo', 'image/jpeg'));
        $this->assertSame('video', ZernioRules::mediaKind('a.mp4', null));
        $this->assertSame('video', ZernioRules::mediaKind('x', 'video/quicktime'));
        $this->assertNull(ZernioRules::mediaKind('a.pdf', 'application/pdf'));
    }

    public function testToIsoUsesBrasiliaOffset(): void
    {
        $this->assertSame('2030-05-10T09:30:00-03:00', ZernioRules::toIso('2030-05-10 09:30:00'));
        $this->assertSame('2030-05-10T09:30:00-03:00', ZernioRules::toIso('2030-05-10T09:30'));
        $this->assertNull(ZernioRules::toIso(null));
        $this->assertNull(ZernioRules::toIso('lixo'));
    }

    public function testBuildPayloadFutureIsScheduled(): void
    {
        $item = ['post_type' => 'image', 'copy' => 'Legenda', 'scheduled_at' => '2099-01-01 10:00:00'];
        $acc = ['platform' => 'instagram', 'zernio_account_id' => 'acc1'];
        $p = ZernioRules::buildPayload($item, $acc, [['kind' => 'image', 'url' => 'https://x/a.jpg']]);
        $this->assertSame('Legenda', $p['content']);
        $this->assertSame('2099-01-01T10:00:00-03:00', $p['scheduledFor']);
        $this->assertArrayNotHasKey('publishNow', $p);
        $this->assertSame([['type' => 'image', 'url' => 'https://x/a.jpg']], $p['mediaItems']);
        $this->assertSame([['platform' => 'instagram', 'accountId' => 'acc1']], $p['platforms']);
    }

    public function testBuildPayloadPastPublishesNowAndVideoOnInstagram(): void
    {
        $item = ['post_type' => 'video', 'copy' => '', 'scheduled_at' => '2000-01-01 10:00:00'];
        $acc = ['platform' => 'instagram', 'zernio_account_id' => 'acc1'];
        $p = ZernioRules::buildPayload($item, $acc, [['kind' => 'video', 'url' => 'https://x/a.mp4']]);
        $this->assertTrue($p['publishNow']);
        $this->assertArrayNotHasKey('scheduledFor', $p);
        $this->assertSame('video', $p['mediaItems'][0]['type']);
        $this->assertSame(['shareToFeed' => true], $p['platforms'][0]['platformSpecificData']);
    }

    public function testRequiresApproval(): void
    {
        $this->assertTrue(ZernioRules::requiresApproval(null));
        $this->assertTrue(ZernioRules::requiresApproval(['requires_approval' => 1]));
        $this->assertFalse(ZernioRules::requiresApproval(['requires_approval' => 0]));
    }

    public function testMapRemoteStatus(): void
    {
        $this->assertSame('publicado', ZernioRules::mapRemoteStatus('published'));
        $this->assertSame('falhou', ZernioRules::mapRemoteStatus('failed'));
        $this->assertSame('falhou', ZernioRules::mapRemoteStatus('partial'));
        $this->assertSame('agendado', ZernioRules::mapRemoteStatus('scheduled'));
        $this->assertNull(ZernioRules::mapRemoteStatus('draft'));
        $this->assertNull(ZernioRules::mapRemoteStatus(null));
    }

    public function testCanArchiveOnlyPendingStatuses(): void
    {
        foreach (['rascunho', 'ideia', 'em_producao', 'aguardando_aprovacao', 'rejeitado'] as $s) {
            $this->assertTrue(ZernioRules::canArchive($s), $s);
        }
        foreach (['aprovado', 'agendado', 'publicado', 'falhou', 'arquivado'] as $s) {
            $this->assertFalse(ZernioRules::canArchive($s), $s);
        }
    }

    public function testCanSchedule(): void
    {
        $this->assertTrue(ZernioRules::canSchedule(['zernio_account_id' => 3, 'status' => 'aprovado']));
        $this->assertTrue(ZernioRules::canSchedule(['zernio_account_id' => 3, 'status' => 'falhou']));
        $this->assertFalse(ZernioRules::canSchedule(['zernio_account_id' => 3, 'status' => 'agendado']));
        $this->assertFalse(ZernioRules::canSchedule(['zernio_account_id' => null, 'status' => 'aprovado']));
    }

    public function testReportBucket(): void
    {
        $this->assertSame('rejeitado', ZernioRules::reportBucket(['status' => 'rejeitado', 'approval_type' => 'manual']));
        $this->assertSame('ajustes', ZernioRules::reportBucket(['status' => 'em_producao', 'review_notes' => 'trocar arte']));
        $this->assertSame('dispensada', ZernioRules::reportBucket(['status' => 'agendado', 'approval_type' => 'dispensada']));
        $this->assertSame('aprovado_massa', ZernioRules::reportBucket(['status' => 'publicado', 'approval_type' => 'massa']));
        $this->assertSame('aprovado_manual', ZernioRules::reportBucket(['status' => 'aprovado', 'approval_type' => 'manual']));
        $this->assertSame('pendente', ZernioRules::reportBucket(['status' => 'aguardando_aprovacao']));
        $this->assertSame('outro', ZernioRules::reportBucket(['status' => 'rascunho']));
        $this->assertSame('outro', ZernioRules::reportBucket(['status' => 'em_producao', 'review_notes' => '  ']));
    }

    public function testNormalizeRemoteAccount(): void
    {
        $n = ZernioRules::normalizeRemoteAccount([
            'id' => 'a1', 'platform' => 'Instagram', 'username' => 'solutions', 'displayName' => 'Solutions',
            'profileId' => ['id' => 'p9'],
        ]);
        $this->assertSame('a1', $n['zernio_account_id']);
        $this->assertSame('p9', $n['zernio_profile_id']);
        $this->assertSame('instagram', $n['platform']);
        $this->assertSame('Solutions', $n['display_name']);
        $this->assertSame(1, $n['is_active']);
        $this->assertNull(ZernioRules::normalizeRemoteAccount(['platform' => 'x']));
        $off = ZernioRules::normalizeRemoteAccount(['id' => 'b', 'platform' => 'linkedin', 'isActive' => false]);
        $this->assertSame(0, $off['is_active']);
    }

    public function testSyncAllMetricsNaoPodeSerChamadoPelaUrl(): void
    {
        $this->assertTrue(\Router::isInternal('ZernioController', 'syncAllMetrics'));
        $this->assertTrue(\Router::isInternal('ZernioController', 'SYNCALLMETRICS'));
        $this->assertFalse(\Router::isInternal('ZernioController', 'syncMetrics'));
    }

    public function testTiposNovosValidamMidia(): void
    {
        $img = ['kind' => 'image']; $vid = ['kind' => 'video']; $doc = ['kind' => 'document'];
        $this->assertNull(ZernioRules::validateMedia('story', [$img]));
        $this->assertNull(ZernioRules::validateMedia('story', [$vid]));
        $this->assertNotNull(ZernioRules::validateMedia('story', [$img, $img]));
        $this->assertNull(ZernioRules::validateMedia('reel', [$vid]));
        $this->assertNotNull(ZernioRules::validateMedia('reel', [$img]));
        $this->assertNull(ZernioRules::validateMedia('short', [$vid]));
        $this->assertNull(ZernioRules::validateMedia('document', [$doc]));
        $this->assertNotNull(ZernioRules::validateMedia('document', [$img]));
        $this->assertSame('story', ZernioRules::normalizeType('story'));
        $this->assertSame('image', ZernioRules::normalizeType('banner'));
    }

    public function testSoAMidiaQueOTipoPublica(): void
    {
        $atts = [
            ['id' => 1, 'file_name' => 'briefing.pdf', 'file_type' => 'application/pdf'],
            ['id' => 2, 'file_name' => 'arte.jpg', 'file_type' => 'image/jpeg'],
            ['id' => 3, 'file_name' => 'notas.txt', 'file_type' => 'text/plain'],
        ];
        $this->assertSame([2], array_map(fn($m) => $m['att']['id'], ZernioRules::selectMedia('image', $atts)), 'PDF de briefing não vai no post de imagem');
        $this->assertSame([1], array_map(fn($m) => $m['att']['id'], ZernioRules::selectMedia('document', $atts)));
        $this->assertSame('document', ZernioRules::attachmentKind('deck.PPTX', null));
        $this->assertNull(ZernioRules::mediaKind('a.pdf', 'application/pdf'), 'mediaKind continua sem documento');
    }

    public function testPayloadPorFormato(): void
    {
        $ig = ['platform' => 'instagram', 'zernio_account_id' => 'ig1'];
        $img = [['kind' => 'image', 'url' => 'https://cdn/x.jpg']];
        $vid = [['kind' => 'video', 'url' => 'https://cdn/v.mp4']];

        $p = ZernioRules::buildPayload(['post_type' => 'story', 'copy' => 'oi'], $ig, $img);
        $this->assertSame(['contentType' => 'story'], $p['platforms'][0]['platformSpecificData']);

        $p = ZernioRules::buildPayload(['post_type' => 'reel'], $ig, $vid);
        $this->assertSame(['shareToFeed' => true], $p['platforms'][0]['platformSpecificData']);

        $p = ZernioRules::buildPayload(['post_type' => 'image'], $ig, $img);
        $this->assertArrayNotHasKey('platformSpecificData', $p['platforms'][0]);

        $yt = ['platform' => 'youtube', 'zernio_account_id' => 'yt1'];
        $p = ZernioRules::buildPayload(['post_type' => 'short', 'title' => str_repeat('a', 120)], $yt, $vid);
        $this->assertSame(100, mb_strlen($p['platforms'][0]['platformSpecificData']['title']));

        $li = ['platform' => 'linkedin', 'zernio_account_id' => 'li1'];
        $p = ZernioRules::buildPayload(['post_type' => 'document', 'title' => 'Apresentação ON'], $li, [['kind' => 'document', 'url' => 'https://cdn/d.pdf']]);
        $this->assertSame('document', $p['mediaItems'][0]['type']);
        $this->assertSame('Apresentação ON', $p['platforms'][0]['platformSpecificData']['documentTitle']);
    }

    public function testNewStatusesAreValidInMarketingRules(): void
    {
        $this->assertTrue(MarketingRules::isValidStatus('falhou'));
        $this->assertTrue(MarketingRules::isValidStatus('arquivado'));
        $this->assertFalse(MarketingRules::canSetStatus('marketing', 'falhou'));
        $this->assertFalse(MarketingRules::canSetStatus('marketing', 'arquivado'));
        $this->assertTrue(MarketingRules::isMediaAttachment('v.mp4', null));
        $this->assertTrue(MarketingRules::isMediaAttachment('a.png', null));
        $this->assertFalse(MarketingRules::isMediaAttachment('a.pdf', 'application/pdf'));
    }
}
