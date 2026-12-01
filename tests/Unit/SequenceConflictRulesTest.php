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
}
