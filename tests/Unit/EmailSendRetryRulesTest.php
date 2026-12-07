<?php

use PHPUnit\Framework\TestCase;

/**
 * E-mail de sequência que não saiu: reenviar (e com prioridade), seguir ou parar.
 */
class EmailSendRetryRulesTest extends TestCase
{
    private const MS_LIMIT = 'Erro no envio: 554 5.7.0 Your message could not be sent. The limit on the number of allowed outgoing messages was exceeded. Try again later.';

    public function testLimiteDoServidorEhTemporarioEDaContaToda(): void
    {
        // O caso real (Microsoft): vem como 5xx, mas é limite de envio
        $c = EmailSendRetryRules::classify(self::MS_LIMIT);
        $this->assertSame(EmailSendRetryRules::KIND_RATE_LIMIT, $c['kind']);
        $this->assertTrue($c['account_wide'], 'para de tentar pela conta nesta passada');

        $d = EmailSendRetryRules::decide(self::MS_LIMIT, 0);
        $this->assertSame(EmailSendRetryRules::ACTION_RETRY, $d['action']);
        $this->assertSame(EmailSendRetryRules::RATE_LIMIT_MINUTES, $d['delay_minutes']);

        foreach (['421 4.7.0 Try again later', '550 5.4.5 Daily user sending quota exceeded', 'Too many messages, rate limit'] as $e) {
            $this->assertSame(EmailSendRetryRules::KIND_RATE_LIMIT, EmailSendRetryRules::classify($e)['kind'], $e);
        }
    }

    public function testConexaoEAutenticacaoSaoDaConta(): void
    {
        foreach (['SMTP connect() failed.', 'SMTP Error: Could not authenticate.', '535 5.7.3 Authentication unsuccessful', 'Connection timed out'] as $e) {
            $c = EmailSendRetryRules::classify($e);
            $this->assertSame(EmailSendRetryRules::KIND_ACCOUNT, $c['kind'], $e);
            $this->assertTrue($c['account_wide'], $e);
            $this->assertSame(EmailSendRetryRules::ACTION_RETRY, EmailSendRetryRules::decide($e, 3)['action'], $e);
        }
    }

    public function testErroTemporarioDoDestinatarioReenviaSemTravarAConta(): void
    {
        $c = EmailSendRetryRules::classify('452 4.2.2 Mailbox full');
        $this->assertSame(EmailSendRetryRules::KIND_TEMPORARY, $c['kind']);
        $this->assertFalse($c['account_wide']);
        // Código 4xx vence o texto: "mailbox unavailable" aqui é temporário
        $this->assertSame(EmailSendRetryRules::KIND_TEMPORARY, EmailSendRetryRules::classify('450 4.2.1 Mailbox unavailable')['kind']);
        $d = EmailSendRetryRules::decide('452 4.2.2 Mailbox full', 0);
        $this->assertSame([EmailSendRetryRules::ACTION_RETRY, EmailSendRetryRules::RETRY_MINUTES], [$d['action'], $d['delay_minutes']]);
    }

    public function testDestinatarioInexistenteNaoReenvia(): void
    {
        foreach (['550 5.1.1 User unknown', '550 Recipient address rejected', '550 5.1.10 RESOLVER.ADR.RecipientNotFound'] as $e) {
            $this->assertSame(EmailSendRetryRules::KIND_RECIPIENT, EmailSendRetryRules::classify($e)['kind'], $e);
            $this->assertSame(EmailSendRetryRules::ACTION_FAIL, EmailSendRetryRules::decide($e, 0)['action'], $e);
        }
    }

    public function testEnvioBloqueadoPorRegraNaoEhFalha(): void
    {
        foreach (['Lead descadastrado (unsubscribe). Envio bloqueado.', 'Lead sem interesse. Envio automático bloqueado.',
                  'E-mail deste lead retornou bounce definitivo. Envio bloqueado.'] as $e) {
            $this->assertSame(EmailSendRetryRules::KIND_BLOCKED, EmailSendRetryRules::classify($e)['kind'], $e);
            $this->assertSame(EmailSendRetryRules::ACTION_FAIL, EmailSendRetryRules::decide($e, 0)['action'], $e);
        }
    }

    public function testErroDesconhecidoReenvia(): void
    {
        $d = EmailSendRetryRules::decide('Falha no envio', 0);
        $this->assertSame(EmailSendRetryRules::ACTION_RETRY, $d['action'], 'na dúvida, não perde o e-mail');
        $this->assertFalse($d['account_wide']);
    }

    public function testDepoisDoTetoParaComFalhaVisivel(): void
    {
        $this->assertSame(EmailSendRetryRules::ACTION_RETRY, EmailSendRetryRules::decide(self::MS_LIMIT, EmailSendRetryRules::MAX_RETRIES - 1)['action']);
        $this->assertSame(EmailSendRetryRules::ACTION_GIVE_UP, EmailSendRetryRules::decide(self::MS_LIMIT, EmailSendRetryRules::MAX_RETRIES)['action']);
    }

    public function testTextoDoRegistro(): void
    {
        $t = EmailSendRetryRules::retryLabel(2, 60, self::MS_LIMIT);
        $this->assertStringContainsString('tentativa 2', $t);
        $this->assertStringContainsString('60 min', $t);
        // O registro guarda o erro: a fila reconhece depois que é limite da conta
        $this->assertTrue(EmailSendRetryRules::classify($t)['account_wide']);
    }
}
