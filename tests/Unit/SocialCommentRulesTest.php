<?php

use PHPUnit\Framework\TestCase;

/** Comentários: regra de resposta automática, {nome}, DM e assinatura do webhook. */
final class SocialCommentRulesTest extends TestCase
{
    private function rule(array $over = []): array
    {
        return $over + ['id' => 1, 'keywords' => 'olá, quero saber', 'match_type' => 'contains', 'reply_text' => 'Oi, {nome}!',
            'dm_text' => '', 'account_id' => null, 'is_active' => 1, 'position' => 0, 'created_at' => '2026-12-01 00:00:00'];
    }

    private function comment(array $over = []): array
    {
        return $over + ['account_id' => 5, 'message' => 'Olá!!', 'is_owner' => 0, 'commented_at' => '2026-12-10 10:00:00'];
    }

    public function testNormalizaSemAcentoEMaiusculas(): void
    {
        $this->assertSame('ola tudo bem', SocialCommentRules::normalize('  OLÁ,   tudo bem?? '));
        $this->assertSame(['ola', 'quero saber'], SocialCommentRules::keywords("Olá; quero  saber\n,"));
    }

    public function testContemPalavraInteiraOuFrase(): void
    {
        $r = $this->rule();
        $this->assertTrue(SocialCommentRules::matches($r, 'Olá, bom dia'));
        $this->assertTrue(SocialCommentRules::matches($r, 'Eu QUERO saber o preço'));
        $this->assertFalse(SocialCommentRules::matches($r, 'Holanda é linda'), 'não casa pedaço de palavra');
        $this->assertFalse(SocialCommentRules::matches($r, ''));

        $exact = $this->rule(['match_type' => 'exact']);
        $this->assertTrue(SocialCommentRules::matches($exact, 'OLÁ!'));
        $this->assertFalse(SocialCommentRules::matches($exact, 'olá, tudo bem?'));
    }

    public function testEscolheAPrimeiraRegraQueVale(): void
    {
        $rules = [
            $this->rule(['id' => 3, 'position' => 2, 'keywords' => 'ola']),
            $this->rule(['id' => 2, 'position' => 1, 'keywords' => 'ola', 'is_active' => 0]),
            $this->rule(['id' => 4, 'position' => 1, 'keywords' => 'ola', 'account_id' => 9]),
            $this->rule(['id' => 5, 'position' => 1, 'keywords' => 'ola']),
        ];
        $this->assertSame(5, SocialCommentRules::pickRule($rules, $this->comment())['id']);
        $this->assertSame(4, SocialCommentRules::pickRule($rules, $this->comment(['account_id' => 9]))['id']);
    }

    public function testNaoRespondeAPropriaContaNemComentarioAntigo(): void
    {
        $rules = [$this->rule()];
        $this->assertNull(SocialCommentRules::pickRule($rules, $this->comment(['is_owner' => 1])));
        $this->assertNull(SocialCommentRules::pickRule($rules, $this->comment(['commented_at' => '2026-11-30 23:59:59'])));
        $this->assertNull(SocialCommentRules::pickRule([$this->rule(['reply_text' => ' ', 'dm_text' => null])], $this->comment()));
    }

    public function testNomeNaResposta(): void
    {
        $this->assertSame('Oi, Maria! Te mandei uma DM.', SocialCommentRules::render('Oi, {nome}! Te mandei uma DM.', 'Maria Souza'));
        $this->assertSame('Oi, @maria.s!', SocialCommentRules::render('Oi, {nome}!', '', 'maria.s'));
        $this->assertSame('Oi! Obrigado.', SocialCommentRules::render('Oi, {nome}! Obrigado.', null));
    }

    public function testDmSoNoInstagramEFacebookEmAte7Dias(): void
    {
        $now = strtotime('2026-12-13 12:00:00');
        $this->assertTrue(SocialCommentRules::canDm('instagram', '2026-12-07 12:00:00', $now));
        $this->assertFalse(SocialCommentRules::canDm('instagram', '2026-12-06 11:00:00', $now));
        $this->assertTrue(SocialCommentRules::canDm('Facebook', '2026-12-13 08:00:00', $now));
        $this->assertFalse(SocialCommentRules::canDm('youtube', '2026-12-13 08:00:00', $now));
        $this->assertFalse(SocialCommentRules::canDm('linkedin', '2026-12-13 08:00:00', $now));
    }

    public function testComentarioDaApiComRespostas(): void
    {
        $rows = SocialCommentRules::fromApi([
            'id' => 'c1', 'message' => 'Olá', 'createdTime' => '2026-12-10T13:00:00Z', 'isHidden' => false,
            'from' => ['id' => 'u1', 'name' => 'Ana', 'username' => 'ana', 'picture' => 'https://x/p.jpg', 'isOwner' => false],
            'replies' => [['id' => 'c2', 'message' => 'Oi Ana', 'createdTime' => '2026-12-10T13:05:00Z', 'from' => ['id' => 'me', 'isOwner' => true]]],
        ], 5, 'instagram', 'p1');
        $this->assertCount(2, $rows);
        $this->assertSame(['c1', 'Ana', 0, 'p1'], [$rows[0]['comment_id'], $rows[0]['author_name'], $rows[0]['is_owner'], $rows[0]['post_id']]);
        $this->assertSame(['c2', 'c1', 1], [$rows[1]['comment_id'], $rows[1]['parent_comment_id'], $rows[1]['is_owner']]);
        $this->assertSame(date('Y-m-d H:i:s', strtotime('2026-12-10T13:00:00Z')), $rows[0]['commented_at']);
        $this->assertSame([], SocialCommentRules::fromApi(['message' => 'sem id'], 5, 'instagram', 'p1'));
    }

    public function testEventoDoWebhook(): void
    {
        [$acc, $row] = SocialCommentRules::fromWebhook([
            'id' => 'evt1', 'event' => 'comment.received', 'timestamp' => '2026-12-10T13:00:00Z',
            'comment' => ['id' => 'c9', 'postId' => null, 'platformPostId' => 'ig_123', 'platform' => 'instagram', 'text' => 'olá',
                'author' => ['id' => 'u9', 'username' => 'joao', 'name' => 'João', 'isOwnAccount' => false], 'createdAt' => '2026-12-10T12:59:00Z'],
            'post' => ['id' => 'zp1', 'platformPostId' => 'ig_123'],
            'account' => ['id' => 'acc_1', 'accountId' => 'acc_1', 'platform' => 'instagram', 'username' => 'loja'],
        ]);
        $this->assertSame('acc_1', $acc);
        $this->assertSame(['ig_123', 'c9', 'olá', 'João', 0], [$row['post_id'], $row['comment_id'], $row['message'], $row['author_name'], $row['is_owner']]);
        $this->assertNull(SocialCommentRules::fromWebhook(['comment' => ['id' => 'x']]));
    }

    public function testAssinaturaDoWebhook(): void
    {
        $body = '{"id":"evt1"}';
        $sig = hash_hmac('sha256', $body, 'segredo');
        $this->assertTrue(SocialCommentRules::signatureValid($body, 'segredo', $sig));
        $this->assertTrue(SocialCommentRules::signatureValid($body, 'segredo', 'sha256=' . strtoupper($sig)));
        $this->assertFalse(SocialCommentRules::signatureValid($body . ' ', 'segredo', $sig));
        $this->assertFalse(SocialCommentRules::signatureValid($body, '', $sig));
        $this->assertFalse(SocialCommentRules::signatureValid($body, 'segredo', ''));
    }
}
