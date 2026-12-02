<?php

use PHPUnit\Framework\TestCase;

/**
 * Cards criados por cliente: quando ainda precisam de triagem, quem vê/é
 * avisado, idade do card e texto da notificação.
 */
class PlanningTriageRulesTest extends TestCase
{
    public function testCardNovoDeClienteSemResponsavelENemDataPrecisaDeTriagem(): void
    {
        $card = ['status' => 'open', 'assigned_to' => null, 'due_date' => null, 'start_date' => null, 'end_date' => null];
        $this->assertSame(['Sem responsável', 'Sem data'], PlanningTriageRules::pendingReasons($card));
        $this->assertTrue(PlanningTriageRules::isPending($card));
    }

    public function testComResponsavelMasSemDataAindaPrecisa(): void
    {
        $card = ['status' => 'open', 'assigned_to' => 5, 'due_date' => null, 'start_date' => null, 'end_date' => null];
        $this->assertSame(['Sem data'], PlanningTriageRules::pendingReasons($card));
    }

    public function testComDataMasSemResponsavelAindaPrecisa(): void
    {
        $card = ['status' => 'open', 'assigned_to' => null, 'due_date' => '2026-12-20 18:00:00'];
        $this->assertSame(['Sem responsável'], PlanningTriageRules::pendingReasons($card));
    }

    public function testQualquerUmaDasDatasBasta(): void
    {
        foreach (['due_date', 'start_date', 'end_date'] as $campo) {
            $card = ['status' => 'open', 'assigned_to' => 5, $campo => '2026-12-20 10:00:00'];
            $this->assertFalse(PlanningTriageRules::isPending($card), $campo);
        }
    }

    public function testCardDistribuidoENoCronogramaNaoAparece(): void
    {
        $card = ['status' => 'in_progress', 'assigned_to' => 5, 'start_date' => '2026-12-10 09:00:00', 'end_date' => '2026-12-12 18:00:00'];
        $this->assertFalse(PlanningTriageRules::isPending($card));
    }

    public function testStatusEncerradosNaoPrecisamDeTriagem(): void
    {
        foreach (PlanningTriageRules::INACTIVE_STATUSES as $status) {
            $this->assertSame([], PlanningTriageRules::pendingReasons(['status' => $status, 'assigned_to' => null]), $status);
        }
    }

    public function testQuemVeEQuemEAvisado(): void
    {
        foreach (['super_admin', 'attendant', 'developer', 'analyst'] as $role) {
            $this->assertTrue(PlanningTriageRules::canSeeHighlight($role), $role);
            $this->assertContains($role, PlanningTriageRules::TEAM_ROLES);
        }
        foreach (['client', 'comercial', 'marketing', 'whatsapp_agent', null] as $role) {
            $this->assertFalse(PlanningTriageRules::canSeeHighlight($role), (string) $role);
        }
        $this->assertTrue(PlanningTriageRules::isClientCreator('client'));
        $this->assertFalse(PlanningTriageRules::isClientCreator('developer'));
    }

    public function testEscopoDeEmpresas(): void
    {
        $this->assertNull(PlanningTriageRules::companyScope('developer', [3]), 'equipe técnica vê tudo');
        $this->assertNull(PlanningTriageRules::companyScope('analyst', [0]));
        $this->assertSame([3], PlanningTriageRules::companyScope('attendant', [3]));
        $this->assertNull(PlanningTriageRules::companyScope('super_admin', null));
    }

    public function testIdadeDoCard(): void
    {
        $now = strtotime('2026-12-10 12:00:00');
        $this->assertSame('agora', PlanningTriageRules::ageLabel('2026-12-10 11:59:30', $now));
        $this->assertSame('há 25 min', PlanningTriageRules::ageLabel('2026-12-10 11:35:00', $now));
        $this->assertSame('há 3 h', PlanningTriageRules::ageLabel('2026-12-10 09:00:00', $now));
        $this->assertSame('há 1 dia', PlanningTriageRules::ageLabel('2026-12-09 11:00:00', $now));
        $this->assertSame('há 4 dias', PlanningTriageRules::ageLabel('2026-12-06 08:00:00', $now));
        $this->assertSame('', PlanningTriageRules::ageLabel('', $now));

        $this->assertTrue(PlanningTriageRules::isStale('2026-12-09 11:59:00', $now));
        $this->assertFalse(PlanningTriageRules::isStale('2026-12-10 08:00:00', $now));
    }

    public function testTextoDaNotificacao(): void
    {
        [$title, $msg] = PlanningTriageRules::notificationText('Erro ao emitir nota', 'Caio', 'Quatri Automação');
        $this->assertSame('Cliente criou um card: Erro ao emitir nota', $title);
        $this->assertStringContainsString('Caio (Quatri Automação)', $msg);
        $this->assertStringContainsString('responsável', $msg);

        [, $semNome] = PlanningTriageRules::notificationText('X', '  ', null);
        $this->assertStringStartsWith('Um cliente criou', $semNome);
    }
}
