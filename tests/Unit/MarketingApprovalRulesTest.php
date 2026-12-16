<?php
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use MarketingApprovalRules as R;

/** Regras dos avisos de aprovação do Marketing (change marketing-revisao-aprovacao). */
final class MarketingApprovalRulesTest extends TestCase
{
    private const ADMINS = [['id' => '1', 'name' => 'A'], ['id' => '2', 'name' => 'B'], ['id' => '3', 'name' => 'C']];

    private function ids(array $r): array
    {
        return array_map('intval', array_column($r, 'id'));
    }

    public function testSemEscolhaTodosRecebemMenosQuemEnviou(): void
    {
        $this->assertSame([1, 2, 3], $this->ids(R::recipients(self::ADMINS, [])));
        $this->assertSame([1, 3], $this->ids(R::recipients(self::ADMINS, [], [], 2)));
    }

    public function testEscolhaLimitaMasOAprovadorDesignadoSempreRecebe(): void
    {
        $this->assertSame([2], $this->ids(R::recipients(self::ADMINS, [2])));
        $this->assertSame([2, 3], $this->ids(R::recipients(self::ADMINS, [2], [3])));
    }

    public function testEscolhaSoComAdministradoresQueSairamVoltaParaTodos(): void
    {
        $this->assertSame([1, 2, 3], $this->ids(R::recipients(self::ADMINS, [99])));
    }

    public function testParseIds(): void
    {
        $this->assertSame([3, 7], R::parseIds('3, 7,,x,3'));
        $this->assertSame([], R::parseIds(null));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('lembretes')]
    public function testQuemEntraNoLembrete(bool $esperado, array $o): void
    {
        $item = $o + ['status' => 'aguardando_aprovacao', 'scheduled_at' => '2026-12-17 10:00:00', 'submitted_at' => '2026-12-15 10:00:00', 'reminded_at' => null];
        $this->assertSame($esperado, R::needsReminder($item, '2026-12-16 09:00:00'));
    }

    public static function lembretes(): array
    {
        return [
            'amanhã' => [true, []],
            'amanhã no fim do dia' => [true, ['scheduled_at' => '2026-12-17 23:59:00']],
            'hoje ainda não vencido' => [true, ['scheduled_at' => '2026-12-16 18:00:00']],
            'hoje já vencido' => [false, ['scheduled_at' => '2026-12-16 08:00:00']],
            'depois de amanhã' => [false, ['scheduled_at' => '2026-12-18 00:00:00']],
            'sem data' => [false, ['scheduled_at' => null]],
            'já aprovado' => [false, ['status' => 'aprovado']],
            'lembrado hoje' => [false, ['reminded_at' => '2026-12-16 08:05:00']],
            'lembrado ontem' => [true, ['reminded_at' => '2026-12-15 08:05:00']],
            'enviado há pouco' => [false, ['submitted_at' => '2026-12-16 08:00:00']],
            'sem registro de envio' => [true, ['submitted_at' => null]],
        ];
    }

    public function testHorarioDoLembrete(): void
    {
        $this->assertFalse(R::inReminderHours('2026-12-16 07:59:00'));
        $this->assertTrue(R::inReminderHours('2026-12-16 08:00:00'));
        $this->assertTrue(R::inReminderHours('2026-12-16 19:59:00'));
        $this->assertFalse(R::inReminderHours('2026-12-16 20:00:00'));
    }

    public function testMensagensTemTituloDataELinkDeCadaPost(): void
    {
        $items = [
            ['id' => 5, 'title' => 'Natal', 'scheduled_at' => '2026-12-17 09:30:00', 'zernio_account_name' => 'ON Insta'],
            ['id' => 6, 'title' => 'Ano novo', 'scheduled_at' => '2026-12-31 10:00:00', 'social_network' => 'LinkedIn'],
        ];
        $link = fn($id) => "https://x/marketing/review/{$id}";
        $m = R::requestMessage($items, 'Evelyn', '2026-12-16 09:00:00', $link);
        $this->assertStringContainsString('Evelyn enviou 2 posts para aprovação', $m);
        $this->assertStringContainsString("*Natal*\nON Insta · publica amanhã às 09:30", $m);
        $this->assertStringContainsString('LinkedIn · publica 31/12/2026 às 10:00', $m);
        $this->assertStringContainsString('https://x/marketing/review/5', $m);
        $this->assertStringContainsString('https://x/marketing/review/6', $m);
        $this->assertStringContainsString('Tem 1 post perto da data', R::reminderMessage([$items[0]], '2026-12-16 09:00:00', $link));
    }
}
