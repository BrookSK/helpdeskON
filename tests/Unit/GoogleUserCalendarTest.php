<?php

use PHPUnit\Framework\TestCase;

/**
 * Google Agenda por usuário: partes sem rede (URL de autorização, state,
 * e-mail do id_token e conversão de evento).
 */
class GoogleUserCalendarTest extends TestCase
{
    public function testUrlDeAutorizacao(): void
    {
        $url = GoogleUserCalendar::buildAuthUrl('cid.apps.googleusercontent.com', 'https://helpdesk.test/google/callback', 'abc123');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('cid.apps.googleusercontent.com', $q['client_id']);
        $this->assertSame('https://helpdesk.test/google/callback', $q['redirect_uri']);
        $this->assertSame('code', $q['response_type']);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('consent', $q['prompt']);
        $this->assertSame('abc123', $q['state']);
        $this->assertStringContainsString('calendar.readonly', $q['scope']);
        $this->assertStringNotContainsString('auth/calendar ', $q['scope'] . ' ', 'só leitura, nunca o escopo de escrita');
    }

    public function testStateSoCasaComOMesmoValor(): void
    {
        $this->assertTrue(GoogleUserCalendar::stateMatches('abc', 'abc'));
        $this->assertFalse(GoogleUserCalendar::stateMatches('abc', 'abd'));
        $this->assertFalse(GoogleUserCalendar::stateMatches('', ''));
        $this->assertFalse(GoogleUserCalendar::stateMatches(null, 'abc'));
        $this->assertFalse(GoogleUserCalendar::stateMatches('abc', null));
    }

    public function testEmailDoIdToken(): void
    {
        $payload = rtrim(strtr(base64_encode(json_encode(['email' => 'pessoa@empresa.com'])), '+/', '-_'), '=');
        $this->assertSame('pessoa@empresa.com', GoogleUserCalendar::emailFromIdToken("x.$payload.y"));
        $this->assertNull(GoogleUserCalendar::emailFromIdToken('invalido'));
        $this->assertNull(GoogleUserCalendar::emailFromIdToken(''));
    }

    public function testEventoComHorarioVaiParaOFusoDoSistema(): void
    {
        $ev = GoogleUserCalendar::normalizeEvent([
            'id' => 'e1', 'summary' => 'Call com cliente', 'location' => 'Sala 2',
            'htmlLink' => 'https://calendar.google.com/e1', 'hangoutLink' => 'https://meet.google.com/abc',
            'start' => ['dateTime' => '2026-12-10T17:00:00Z'],
            'end' => ['dateTime' => '2026-12-10T18:00:00Z'],
        ], 'America/Sao_Paulo');

        $this->assertFalse($ev['all_day']);
        $this->assertSame('Call com cliente', $ev['title']);
        $this->assertSame('2026-12-10 14:00:00', $ev['start']);
        $this->assertSame('2026-12-10 15:00:00', $ev['end']);
        $this->assertSame('2026-12-10', $ev['start_date']);
        $this->assertSame('https://meet.google.com/abc', $ev['meet_link']);
    }

    public function testEventoDeDiaInteiroTemFimInclusivo(): void
    {
        $ev = GoogleUserCalendar::normalizeEvent([
            'id' => 'e2', 'summary' => 'Viagem',
            'start' => ['date' => '2026-12-10'], 'end' => ['date' => '2026-12-13'],
        ], 'America/Sao_Paulo');

        $this->assertTrue($ev['all_day']);
        $this->assertSame('2026-12-10', $ev['start_date']);
        $this->assertSame('2026-12-12', $ev['end_date'], 'o Google devolve o fim exclusivo');
    }

    public function testEventoDeUmDiaInteiroNaoInverteOIntervalo(): void
    {
        $ev = GoogleUserCalendar::normalizeEvent([
            'id' => 'e3', 'start' => ['date' => '2026-12-10'], 'end' => ['date' => '2026-12-11'],
        ], 'America/Sao_Paulo');
        $this->assertSame('2026-12-10', $ev['end_date']);
        $this->assertSame('(sem título)', $ev['title']);
    }

    public function testCanceladoERecusadoSaem(): void
    {
        $this->assertNull(GoogleUserCalendar::normalizeEvent(['id' => 'x', 'status' => 'cancelled', 'start' => ['date' => '2026-12-10']]));
        $this->assertNull(GoogleUserCalendar::normalizeEvent([
            'id' => 'y', 'start' => ['dateTime' => '2026-12-10T10:00:00-03:00'], 'end' => ['dateTime' => '2026-12-10T11:00:00-03:00'],
            'attendees' => [['self' => true, 'responseStatus' => 'declined']],
        ]));
        $this->assertNull(GoogleUserCalendar::normalizeEvent(['id' => 'z']), 'sem data não é evento');
    }

    public function testFimAntesDoInicioViraMeiaHora(): void
    {
        $ev = GoogleUserCalendar::normalizeEvent([
            'id' => 'w', 'start' => ['dateTime' => '2026-12-10T10:00:00-03:00'], 'end' => ['dateTime' => '2026-12-10T10:00:00-03:00'],
        ], 'America/Sao_Paulo');
        $this->assertSame('2026-12-10 10:00:00', $ev['start']);
        $this->assertSame('2026-12-10 10:30:00', $ev['end']);
    }

    public function testDataLocalParaRfc3339(): void
    {
        $this->assertSame('2026-12-10T14:00:00-03:00', GoogleUserCalendar::toRfc3339('2026-12-10 14:00:00'));
    }
}
