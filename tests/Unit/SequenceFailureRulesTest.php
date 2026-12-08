<?php

use PHPUnit\Framework\TestCase;

/**
 * Tradução dos motivos de falha de WhatsApp para português claro, com o que fazer.
 */
class SequenceFailureRulesTest extends TestCase
{
    /** @return array<string,array{0:string,1:string,2:string}> detalhe => [código, tipo, refazer?] */
    public static function cases(): array
    {
        return [
            'número sem whatsapp (checagem)' => ['Número sem WhatsApp: 5511999990000 não possui conta no WhatsApp.', 'no_whatsapp', 'lead'],
            'número sem whatsapp (evolution)' => ['Falha ao enviar via Evolution: Bad Request (HTTP 400) — [{"jid":"5511@s.whatsapp.net","exists":false}] [jid: 5511@s.whatsapp.net]', 'no_whatsapp', 'lead'],
            'sem telefone' => ['Lead sem telefone: bloco de WhatsApp pulado.', 'no_phone', 'lead'],
            'sem instância' => ['Nenhuma instância de WhatsApp disponível. Escolha uma na sequência ou defina uma instância padrão em WhatsApp.', 'no_instance', 'config'],
            'desconectada' => ['A instância de WhatsApp da sequência não está conectada. Conecte-a em WhatsApp.', 'disconnected', 'config'],
            'connection closed' => ['Falha ao enviar via Evolution: Connection Closed (HTTP 500)', 'disconnected', 'config'],
            'mensagem vazia' => ['Mensagem vazia', 'empty_message', 'config'],
            'instância indisponível' => ['Instância padrão de WhatsApp indisponível', 'instance_unavailable', 'config'],
            'chave recusada' => ['Falha ao enviar via Evolution: Unauthorized (HTTP 401)', 'api_key', 'config'],
            'conexão não existe' => ['Falha ao enviar via Evolution: Not Found (HTTP 404)', 'instance_missing', 'config'],
            'muitos envios' => ['Falha ao enviar via Evolution: Too Many Requests (HTTP 429)', 'rate_limited', 'temp'],
            'servidor fora' => ['Falha ao enviar via Evolution: Bad Gateway (HTTP 502)', 'server_down', 'temp'],
            'timeout' => ['Erro: cURL error 28: Operation timed out', 'server_down', 'temp'],
            'recusou' => ['Falha ao enviar via Evolution: Bad Request (HTTP 400) — {"message":"erro qualquer"}', 'rejected', 'lead'],
            'erro técnico' => ['Erro: Call to undefined method X::y()', 'exception', 'tech'],
            'desconhecido' => ['Qualquer outra coisa estranha', 'other', 'tech'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cases')]
    public function testClassifica(string $detail, string $code, string $kind): void
    {
        $r = SequenceFailureRules::classify($detail);
        $this->assertSame($code, $r['code'], $detail);
        $this->assertSame($kind, $r['kind'], $detail);
        $this->assertNotSame('', $r['title']);
        $this->assertNotSame('', $r['what']);
        $this->assertNotSame('', $r['fix']);
        $this->assertSame(SequenceFailureRules::KIND_LABELS[$kind], $r['kind_label']);
    }

    public function testSemMotivoGravado(): void
    {
        foreach ([null, '', '   '] as $d) {
            $this->assertSame('unknown', SequenceFailureRules::classify($d)['code']);
        }
    }

    public function testQuaisPodemSerRefeitosDepoisDeResolver(): void
    {
        foreach (['A instância de WhatsApp da sequência não está conectada.', 'Mensagem vazia', 'Nenhuma instância de WhatsApp disponível.', '(HTTP 502)', '(HTTP 401)'] as $d) {
            $this->assertTrue(SequenceFailureRules::isRetryable($d), $d);
        }
        foreach (['Número sem WhatsApp: 5511 não possui conta no WhatsApp.', 'Lead sem telefone: x', 'Erro: algo', '(HTTP 400) bobagem'] as $d) {
            $this->assertFalse(SequenceFailureRules::isRetryable($d), $d);
        }
    }

    public function testNumeroConsultadoSemOCodigoDoPaisEhFalhaDoSistemaEPodeSerRefeito(): void
    {
        // Caso real: lead de planilha consultado como "11917552726" (sem o 55)
        foreach (['Número sem WhatsApp: 11917552726 não possui conta no WhatsApp.', 'Número sem WhatsApp: 6799995426 não possui conta no WhatsApp.'] as $d) {
            $r = SequenceFailureRules::classify($d);
            $this->assertSame('no_country_code', $r['code'], $d);
            $this->assertSame(SequenceFailureRules::KIND_TECH, $r['kind'], 'não é o número do lead que está errado');
            $this->assertTrue(SequenceFailureRules::isRetryable($d), 'entra no "Tentar de novo"');
        }
        // Consultado já com o 55 (e com/sem o 9) e não existe: aí sim é o número do lead
        $r = SequenceFailureRules::classify('Número sem WhatsApp: 5511917552726 / 551117552726 não possui conta no WhatsApp.');
        $this->assertSame('no_whatsapp', $r['code']);
        $this->assertFalse($r['retryable']);
        $this->assertStringContainsString('refeito sozinho', $r['fix'], 'corrigir o número já refaz o envio');
    }

    public function testTextosDizemComoResolverEmPortugues(): void
    {
        $this->assertStringContainsString('QR Code', SequenceFailureRules::classify('não está conectada')['fix']);
        $this->assertStringContainsString('Meus Leads', SequenceFailureRules::classify('Número sem WhatsApp')['fix']);
        $this->assertStringContainsString('Editar', SequenceFailureRules::classify('Mensagem vazia')['fix']);
    }
}
