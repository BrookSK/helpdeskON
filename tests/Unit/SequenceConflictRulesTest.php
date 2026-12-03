<?php
use PHPUnit\Framework\TestCase;

class SequenceConflictRulesTest extends TestCase
{
    public function testMesmoCanalConflita(): void
    {
        $this->assertTrue(SequenceConflictRules::channelsOverlap('email', 'email'));
        $this->assertTrue(SequenceConflictRules::channelsOverlap(null, 'email'));
    }

    public function testCanaisDiferentesNaoConflitam(): void
    {
        $this->assertFalse(SequenceConflictRules::channelsOverlap('email', 'whatsapp'));
    }

    public function testMixedConflitaComTodos(): void
    {
        $this->assertTrue(SequenceConflictRules::channelsOverlap('mixed', 'whatsapp'));
        $this->assertTrue(SequenceConflictRules::channelsOverlap('email', 'mixed'));
    }

    public function testLeadJaParticipanteNaoReiniciaAutomaticamente(): void
    {
        foreach (['finished', 'active', 'paused'] as $status) {
            $this->assertFalse(SequenceConflictRules::mayRestartExisting($status, false), $status);
        }
    }

    public function testReinicioManualEPermitido(): void
    {
        $this->assertTrue(SequenceConflictRules::mayRestartExisting('finished', true));
    }

    public function testInscricaoNovaEPermitida(): void
    {
        $this->assertTrue(SequenceConflictRules::mayRestartExisting(null, false));
    }}
