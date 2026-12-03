<?php

/**
 * Executa os "Testes de envio" do WhatsApp: a cada intervalo, manda a mensagem
 * configurada para o número do teste, pelas conexões escolhidas (rodízio ou todas).
 *
 * Chamado pelo cron (/cron/runSendTests e, de carona, /cron/runSequences) e pelo
 * botão "Enviar agora" da tela. O envio fica atrás de um "sender" para os testes
 * automatizados não mandarem WhatsApp de verdade.
 */
class WhatsappSendTestRunner
{
    /** @var callable(array,string,string):array{ok:bool,error:?string} */
    private $sender;
    private WhatsappSendTest $model;
    private int $pauseSeconds;

    /**
     * @param callable|null $sender        fn(array $instance, string $phone, string $text): array{ok, error}
     * @param int           $pauseSeconds  espera entre conexões no modo "todas" (0 nos testes)
     */
    public function __construct(?callable $sender = null, ?WhatsappSendTest $model = null, int $pauseSeconds = 2)
    {
        $this->sender = $sender ?? [self::class, 'sendViaEvolution'];
        $this->model = $model ?? new WhatsappSendTest();
        $this->pauseSeconds = max(0, $pauseSeconds);
    }

    /**
     * Roda os testes vencidos.
     * @return array{due:int, claimed:int, sent:int, failed:int}
     */
    public function runDue(?\DateTimeInterface $now = null, int $limit = 20): array
    {
        $now = $now ?? new \DateTimeImmutable();
        $stats = ['due' => 0, 'claimed' => 0, 'sent' => 0, 'failed' => 0];
        if (!$this->model->isInstalled()) return $stats;

        $due = $this->model->due($now, $limit);
        $stats['due'] = count($due);
        foreach ($due as $test) {
            $next = WhatsappSendTestRules::nextRunAt($now, (int)$test['interval_minutes']);
            if (!$this->model->claim($test, $next)) continue; // outra execução pegou
            $stats['claimed']++;
            $r = $this->execute($test, 'cron', $now);
            $stats['sent'] += $r['sent'];
            $stats['failed'] += $r['failed'];
        }
        return $stats;
    }

    /**
     * Envio imediato (botão "Enviar agora"): usa o rodízio normal, mas não mexe no
     * horário do próximo disparo.
     * @return array{sent:int, failed:int, results:array}
     */
    public function runNow(int $testId, ?\DateTimeInterface $now = null): array
    {
        $test = $this->model->findById($testId);
        if (!$test) return ['sent' => 0, 'failed' => 0, 'results' => []];
        return $this->execute($test, 'manual', $now ?? new \DateTimeImmutable());
    }

    /**
     * @return array{sent:int, failed:int, results:array<int,array{instance_id:int,label:string,ok:bool,error:?string}>}
     */
    private function execute(array $test, string $source, \DateTimeInterface $now): array
    {
        $ids = WhatsappSendTestRules::parseInstanceIds($test['instance_ids'] ?? '');
        $last = isset($test['last_instance_id']) && $test['last_instance_id'] !== null ? (int)$test['last_instance_id'] : null;
        $picked = WhatsappSendTestRules::pickInstances($ids, (string)$test['mode'], $last);

        $db = Database::getInstance();
        $sent = 0; $failed = 0; $results = [];
        $count = (int)$test['sent_count'] + (int)$test['fail_count'];
        foreach ($picked as $i => $instanceId) {
            if ($i > 0 && $this->pauseSeconds > 0) sleep($this->pauseSeconds);

            $instance = $db->fetch("SELECT * FROM whatsapp_instances WHERE id = ?", [$instanceId]);
            $label = $instance ? ((string)($instance['display_name'] ?: $instance['instance_name'])) : ('conexão #' . $instanceId);
            $count++;
            $text = WhatsappSendTestRules::renderMessage((string)$test['message'], [
                'data_hora' => $now->format('d/m/Y H:i:s'),
                'conexao' => $label,
                'numero' => $count,
            ]);

            if (!$instance) {
                $res = ['ok' => false, 'error' => 'Conexão não existe mais.'];
            } else {
                try {
                    $res = ($this->sender)($instance, (string)$test['phone'], $text);
                } catch (\Throwable $e) {
                    $res = ['ok' => false, 'error' => 'Exceção: ' . $e->getMessage()];
                }
            }
            $ok = !empty($res['ok']);
            $error = $ok ? null : (string)($res['error'] ?? 'Falha no envio.');

            $this->model->recordSend((int)$test['id'], $instanceId, $label, (string)$test['phone'], $text, $ok, $error, $source, $now);
            if (!$ok && class_exists('Logger')) {
                Logger::error('[WhatsappSendTest] envio falhou', ['test_id' => $test['id'], 'instance_id' => $instanceId, 'error' => $error]);
            }
            $ok ? $sent++ : $failed++;
            $results[] = ['instance_id' => $instanceId, 'label' => $label, 'ok' => $ok, 'error' => $error];
        }
        return ['sent' => $sent, 'failed' => $failed, 'results' => $results];
    }

    /**
     * Envio real pela Evolution API (mesmo caminho do diagnóstico /whatsapp/testSend).
     * Não grava no chat: é só um teste de envio.
     *
     * @return array{ok:bool, error:?string}
     */
    public static function sendViaEvolution(array $instance, string $phone, string $text): array
    {
        if (TicketNotificationService::externalAlertsDisabled()) {
            return ['ok' => false, 'error' => 'Ambiente de teste: envio real bloqueado.'];
        }
        $api = new EvolutionApi($instance['api_url'], $instance['api_key'], $instance['instance_name']);
        $result = $api->sendText($phone, $text);
        if (!empty($result['error'])) {
            $detail = $result['message'] ?? '';
            if ($detail === '' && isset($result['response'])) $detail = json_encode($result['response'], JSON_UNESCAPED_UNICODE);
            return ['ok' => false, 'error' => 'HTTP ' . ($result['http_code'] ?? '?') . ' ' . trim((string)$detail)];
        }
        if (empty($result['key'])) {
            return ['ok' => false, 'error' => 'A Evolution não confirmou o envio (resposta sem chave da mensagem).'];
        }
        return ['ok' => true, 'error' => null];
    }
}
