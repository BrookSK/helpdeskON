<?php

use PHPUnit\Framework\TestCase;

/**
 * Reuniões da Agenda dentro do Planejamento: quais aparecem, de quem são,
 * horário de fim, rótulos de dia e montagem do evento.
 */
class PlanningMeetingRulesTest extends TestCase
{
    public function testCanceladaEMeetingSemHorarioNaoAparecem(): void
    {
        $this->assertTrue(PlanningMeetingRules::isShown(['meeting_at' => '2026-12-10 14:00:00', 'status' => 'agendada']));
        $this->assertTrue(PlanningMeetingRules::isShown(['meeting_at' => '2026-12-10 14:00:00', 'status' => 'realizada']));
        $this->assertFalse(PlanningMeetingRules::isShown(['meeting_at' => '2026-12-10 14:00:00', 'status' => 'cancelada']));
        $this->assertFalse(PlanningMeetingRules::isShown(['meeting_at' => null, 'status' => 'a_agendar']));
    }

    public function testFimPrevistoEUmaHoraDepois(): void
    {
        $this->assertSame('2026-12-10 15:00:00', PlanningMeetingRules::endAt('2026-12-10 14:00:00'));
        $this->assertSame('2026-12-11 00:15:00', PlanningMeetingRules::endAt('2026-12-10 23:15:00'));
        $this->assertSame('2026-12-10 14:30:00', PlanningMeetingRules::endAt('2026-12-10 14:00:00', 30));
    }

    public function testQuemEnxergaAsReunioes(): void
    {
        // Sem filtro: super_admin vê todas; os demais, só as próprias.
        $this->assertNull(PlanningMeetingRules::scopeUserIds('super_admin', 1, []));
        $this->assertSame([7], PlanningMeetingRules::scopeUserIds('developer', 7, []));
        // Com filtro de responsável: super_admin vê as das pessoas escolhidas.
        $this->assertSame([3, 4], PlanningMeetingRules::scopeUserIds('super_admin', 1, ['3', '4']));
        // Os demais não ampliam o próprio escopo pelo filtro.
        $this->assertSame([7], PlanningMeetingRules::scopeUserIds('attendant', 7, ['3', '4']));
        // "Sem responsável" não tem reunião.
        $this->assertSame([], PlanningMeetingRules::scopeUserIds('super_admin', 1, ['none']));
        $this->assertSame([3], PlanningMeetingRules::scopeUserIds('super_admin', 1, ['none', '3']));
    }

    public function testMontagemDoEvento(): void
    {
        $ev = PlanningMeetingRules::toEvent([
            'id' => '12', 'title' => 'Alinhamento', 'meeting_at' => '2026-12-11 14:00:00', 'status' => 'agendada',
            'meeting_type' => 'operacional', 'assigned_name' => 'Lucas', 'meet_link' => ' https://meet.example/abc ',
            'crm_contact_name' => '', 'client_name' => 'Cliente X',
        ], ['Narciso', '', 'Lucas']);

        $this->assertSame(12, $ev['id']);
        $this->assertSame('2026-12-11 15:00:00', $ev['end_at']);
        $this->assertSame('Agendada', $ev['status_label']);
        $this->assertSame('Operacional', $ev['type_label']);
        $this->assertSame('Cliente X', $ev['client']);
        $this->assertSame(['Narciso', 'Lucas'], $ev['participants']);
        $this->assertSame('https://meet.example/abc', $ev['meet_link']);
    }

    public function testNomeDoCrmTemPrioridadeSobreOSnapshot(): void
    {
        $ev = PlanningMeetingRules::toEvent([
            'id' => 1, 'title' => 'x', 'meeting_at' => '2026-12-11 14:00:00',
            'crm_contact_name' => 'Nome do CRM', 'client_name' => 'Snapshot',
        ]);
        $this->assertSame('Nome do CRM', $ev['client']);
    }

    public function testRotulosDeDiaEHora(): void
    {
        $this->assertSame('Hoje', PlanningMeetingRules::dayLabel('2026-12-10 09:00:00', '2026-12-10'));
        $this->assertSame('Amanhã', PlanningMeetingRules::dayLabel('2026-12-11 09:00:00', '2026-12-10'));
        $this->assertSame('sex 18/12', PlanningMeetingRules::dayLabel('2026-12-18 09:00:00', '2026-12-10'));
        $this->assertSame('14:05', PlanningMeetingRules::timeLabel('2026-12-10 14:05:00'));
    }
}
