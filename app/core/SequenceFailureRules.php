<?php

/**
 * Traduz o motivo técnico de uma falha de WhatsApp da sequência para português claro:
 * o que aconteceu, de quem é o problema (configuração, número do lead, instabilidade
 * temporária ou erro técnico) e como resolver. Pura (sem banco).
 *
 * Os textos de entrada são os gravados em sequence_executions.detail pelo SequenceEngine.
 */
final class SequenceFailureRules
{
    public const KIND_CONFIG = 'config';   // algo para ajustar no sistema
    public const KIND_LEAD = 'lead';       // problema do número/cadastro do lead
    public const KIND_TEMP = 'temp';       // instabilidade temporária
    public const KIND_TECH = 'tech';       // erro técnico (desenvolvimento)

    public const KIND_LABELS = [
        self::KIND_CONFIG => 'Configuração',
        self::KIND_LEAD => 'Número do lead',
        self::KIND_TEMP => 'Instabilidade temporária',
        self::KIND_TECH => 'Erro técnico',
    ];

    /**
     * @return array{code:string, kind:string, kind_label:string, title:string, what:string, fix:string, retryable:bool}
     */
    public static function classify(?string $detail): array
    {
        $d = mb_strtolower(trim((string)$detail));

        if ($d === '') {
            return self::make('unknown', self::KIND_TECH, 'Falhou sem informar o motivo',
                'O envio não foi concluído e o sistema não guardou o motivo.',
                'Use "Disparar agora" nesta sequência e acompanhe o resultado; se repetir, peça ao suporte para olhar o registro de erros.', false);
        }
        if (strpos($d, 'sem whatsapp') !== false || strpos($d, 'não possui conta no whatsapp') !== false
            || strpos($d, 'nao possui conta no whatsapp') !== false || preg_match('/"exists"\s*:\s*false/', $d)) {
            // O sistema consultou o número SEM o código do país (55): o WhatsApp responde
            // "não existe" para um número válido. Falha do sistema (já corrigida), não do lead.
            if (preg_match('/whatsapp:\s*(\d{8,})\b/', $d, $m) && WhatsappNumberRules::lacksCountryCode($m[1])) {
                return self::make('no_country_code', self::KIND_TECH, 'Número consultado sem o código do país (55)',
                    'O sistema perguntou ao WhatsApp pelo número sem o 55 na frente (comum em planilha) e o WhatsApp respondeu que ele não existe. O número do lead pode estar certo.',
                    'O sistema já consulta com o 55. Use "Tentar de novo": o WhatsApp sai na ordem da sequência, começando pela mensagem que falhou.', true);
            }
            return self::make('no_whatsapp', self::KIND_LEAD, 'Número sem WhatsApp',
                'O número cadastrado não tem conta no WhatsApp (ou está errado, sem o 9 ou com o DDD trocado).',
                'Não é falha do sistema. Confira o número do lead (Meus Leads > lápis) e corrija, ou fale com ele por ligação ou e-mail. Ao salvar o número corrigido, o WhatsApp é refeito sozinho, a partir da mensagem que falhou.', false);
        }
        if (strpos($d, 'lead sem telefone') !== false) {
            return self::make('no_phone', self::KIND_LEAD, 'Lead sem telefone',
                'O lead não tem número cadastrado, então o WhatsApp foi pulado.',
                'Cadastre o telefone do lead (Meus Leads > lápis). Quando o telefone entrar, o WhatsApp sai sozinho ou por "Enviar agora".', false);
        }
        if (strpos($d, 'nenhuma instância') !== false || strpos($d, 'nenhuma instancia') !== false) {
            return self::make('no_instance', self::KIND_CONFIG, 'Nenhuma conexão de WhatsApp escolhida',
                'A sequência não tem uma conexão de WhatsApp escolhida e também não há conexão padrão.',
                'Abra a sequência (Editar) e escolha a conexão de WhatsApp, ou defina uma conexão padrão em WhatsApp > Conexões. Depois use "Tentar de novo".', true);
        }
        if (strpos($d, 'não está conectada') !== false || strpos($d, 'nao esta conectada') !== false
            || strpos($d, 'connection closed') !== false) {
            return self::make('disconnected', self::KIND_CONFIG, 'Conexão de WhatsApp desconectada',
                'O celular perdeu a conexão com o sistema (QR Code vencido, celular sem internet ou WhatsApp aberto em outro lugar).',
                'Entre em WhatsApp > Conexões, leia o QR Code de novo e confirme que ficou "conectado". O sistema tenta de novo a cada 30 min (até 6 vezes); depois disso use "Tentar de novo".', true);
        }
        if (strpos($d, 'mensagem vazia') !== false) {
            return self::make('empty_message', self::KIND_CONFIG, 'Mensagem vazia',
                'O bloco de WhatsApp da sequência está sem texto (ou o modelo escolhido está vazio).',
                'Abra a sequência (Editar), preencha o texto do bloco de WhatsApp e salve. Depois use "Tentar de novo".', true);
        }
        if (strpos($d, 'indisponível') !== false || strpos($d, 'indisponivel') !== false) {
            return self::make('instance_unavailable', self::KIND_CONFIG, 'Conexão de WhatsApp indisponível',
                'O sistema não encontrou a conexão configurada na sequência (ela pode ter sido apagada).',
                'Abra a sequência (Editar) e escolha uma conexão que exista em WhatsApp > Conexões. Depois use "Tentar de novo".', true);
        }
        if (strpos($d, 'http 401') !== false || strpos($d, 'unauthorized') !== false || strpos($d, 'apikey') !== false) {
            return self::make('api_key', self::KIND_CONFIG, 'Chave de acesso do WhatsApp recusada',
                'O servidor do WhatsApp (Evolution) recusou a chave de acesso desta conexão.',
                'Em WhatsApp > Conexões, confira o endereço e a chave da conexão (ou recrie a conexão). Depois use "Tentar de novo".', true);
        }
        if (strpos($d, 'http 404') !== false || strpos($d, 'does not exist') !== false || strpos($d, 'instance not found') !== false) {
            return self::make('instance_missing', self::KIND_CONFIG, 'Conexão não existe no servidor do WhatsApp',
                'O servidor do WhatsApp (Evolution) não conhece esta conexão: ela foi apagada lá ou o nome mudou.',
                'Em WhatsApp > Conexões, recrie a conexão e leia o QR Code. Depois use "Tentar de novo".', true);
        }
        if (strpos($d, 'http 429') !== false || strpos($d, 'rate limit') !== false) {
            return self::make('rate_limited', self::KIND_TEMP, 'Muitos envios em pouco tempo',
                'O WhatsApp pediu para diminuir o ritmo.',
                'Aumente o intervalo entre envios na sequência (Editar > intervalo entre WhatsApps) e use "Tentar de novo" mais tarde.', true);
        }
        if (preg_match('/http 5\d\d/', $d) || strpos($d, 'timeout') !== false || strpos($d, 'timed out') !== false
            || strpos($d, 'could not resolve') !== false || strpos($d, 'curl') !== false || strpos($d, 'http 0') !== false) {
            return self::make('server_down', self::KIND_TEMP, 'Servidor do WhatsApp fora do ar',
                'O servidor que envia as mensagens (Evolution) não respondeu ou deu erro interno.',
                'Normalmente passa sozinho. Se continuar, avise quem cuida do servidor do WhatsApp. Depois use "Tentar de novo".', true);
        }
        if (strpos($d, 'http 400') !== false) {
            return self::make('rejected', self::KIND_LEAD, 'O WhatsApp recusou a mensagem',
                'O WhatsApp recusou este envio, quase sempre porque o número está incorreto ou não tem WhatsApp.',
                'Confira o número do lead (com DDI e DDD, ex.: 5541999990000). Se o número estiver certo, avise o suporte com o texto do motivo.', false);
        }
        if (strpos($d, 'erro:') === 0 || strpos($d, 'exceção') !== false) {
            return self::make('exception', self::KIND_TECH, 'Erro interno no envio',
                'Aconteceu um erro de programação ou de dados durante o envio.',
                'Não dá para resolver pela tela. Envie o texto do motivo (abaixo) ao suporte/desenvolvimento.', false);
        }
        return self::make('other', self::KIND_TECH, 'Motivo não reconhecido',
            'O sistema registrou uma falha que ainda não tem explicação pronta.',
            'Envie o texto do motivo (abaixo) ao suporte/desenvolvimento.', false);
    }

    /** O envio que falhou por este motivo pode ser refeito depois de resolver o problema? */
    public static function isRetryable(?string $detail): bool
    {
        return self::classify($detail)['retryable'];
    }

    private static function make(string $code, string $kind, string $title, string $what, string $fix, bool $retryable): array
    {
        return [
            'code' => $code, 'kind' => $kind, 'kind_label' => self::KIND_LABELS[$kind], 'title' => $title,
            'what' => $what, 'fix' => $fix, 'retryable' => $retryable,
        ];
    }
}
