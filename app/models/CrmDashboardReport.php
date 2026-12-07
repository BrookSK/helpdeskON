<?php
/**
 * Dados do Dashboard CRM: leads e valores, relatório de e-mails e WhatsApp do período,
 * série de 6 meses e testes A/B. Usado pelo Dashboard CRM (crm/dashboard) e pela
 * Performance Comercial (agenda/dashboard), que mostra os mesmos blocos.
 */
class CrmDashboardReport
{
    /**
     * @param int|null $ownerId só os leads em que a pessoa é a responsável (OwnerScope)
     * @param array $period EmailReportRules::period
     */
    public function build(?int $ownerId, array $period): array
    {
        $board = new CrmBoard();
        $stats = $board->getDashboardStats($ownerId);
        $trend = $board->getMonthlyTrend(6, $ownerId);

        // Detecta a tabela de e-mails de forma independente (não depende da query).
        // Sem o módulo, a tela mostra o aviso no lugar do relatório.
        $emailModuleReady = false;
        try {
            $chk = Database::getInstance()->fetch(
                "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'email_messages'"
            );
            $emailModuleReady = (bool) $chk;
        } catch (\Throwable $e) { $emailModuleReady = false; }

        $emailTrend = [];
        $abResults = [];
        $emailReport = null;
        if ($emailModuleReady) {
            try {
                $seqModel = new EmailSequence();
                $emailTrend = $seqModel->emailMonthlyTrend(6, $ownerId);
                $abResults = $seqModel->abResults($ownerId);
                $emailReport = (new EmailReport())->build($period['start'], $period['end'], $ownerId);
            } catch (\Throwable $e) {
                // Tabela existe mas a query falhou: loga e mantém zeros (não escondemos a seção)
                Logger::error('emailDashboard falhou', ['error' => $e->getMessage()]);
            }
        }

        // WhatsApp no mesmo período (painel ao lado do de e-mails).
        $whatsappReport = null;
        try {
            $whatsappReport = (new WhatsappReport())->build($period['start'], $period['end'], (int) ($emailReport['totals']['sent'] ?? 0), $ownerId);
        } catch (\Throwable $e) {
            Logger::error('whatsappDashboard falhou', ['error' => $e->getMessage()]);
        }

        return [
            'stats' => $stats,
            'trend' => $trend,
            'emailTrend' => $emailTrend,
            'emailModuleReady' => $emailModuleReady,
            'abResults' => $abResults,
            'period' => $period,
            'emailReport' => $emailReport,
            'whatsappReport' => $whatsappReport,
        ];
    }
}
