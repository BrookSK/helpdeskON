<?php

/**
 * Variáveis (placeholders) dos modelos de contrato (esteira comercial).
 *
 * O usuário escreve o modelo com marcadores no formato {{chave}} e, ao gerar o
 * contrato a partir da proposta (ou ao carregar o modelo no editor), as chaves
 * são substituídas pelos dados reais. Regra pura e testável.
 *
 * Formato do marcador: {{cliente_nome}}. Chaves desconhecidas são deixadas como
 * estão (para não apagar texto por engano) — a UI lista as válidas.
 */
class ContractTemplateVars
{
    /**
     * Catálogo das variáveis disponíveis: chave => descrição (para a UI).
     * @return array<string,string>
     */
    public static function catalog(): array
    {
        return [
            'cliente_nome'     => 'Nome do cliente',
            'cliente_email'    => 'E-mail do cliente',
            'cliente_telefone' => 'Telefone do cliente',
            'empresa_nome'     => 'Nome da empresa (cliente), quando houver',
            'cliente_documento'=> 'CPF ou CNPJ do cliente',
            'cliente_endereco' => 'Endereço do cliente',
            'proposta_itens'   => 'Tabela com os itens da proposta aceita (descrição, quantidade e valor)',
            'condicao_pagamento' => 'Condição de pagamento (da proposta ou o padrão das configurações)',
            'proposta_titulo'  => 'Título da proposta',
            'proposta_total'   => 'Valor total da proposta (R$)',
            'proposta_total_liquido' => 'Total do 1º ano já com desconto (R$)',
            'proposta_pontual' => 'Valor pontual/implantação com desconto (R$)',
            'proposta_mensalidade' => 'Mensalidade com desconto (R$)',
            'proposta_desconto' => 'Desconto comercial aplicado (R$)',
            'plano_aceito'     => 'Plano aceito pelo cliente (quando houver opções)',
            'proposta_validade'=> 'Data de validade da proposta',
            'tipo_contratacao' => 'Tipo de contratação (ex.: Desenvolvimento do zero)',
            'data_hoje'        => 'Data de hoje (dd/mm/aaaa)',
            'empresa_prestador'=> 'Nome da sua empresa (do sistema)',
            'prestador_razao_social' => 'Razão social da sua empresa (Configurações)',
            'prestador_cnpj'   => 'CNPJ da sua empresa (Configurações)',
            'prestador_endereco' => 'Endereço da sua empresa (Configurações)',
            'prestador_representante' => 'Representante legal da sua empresa (Configurações)',
            'prestador_representante_cpf' => 'CPF do representante da sua empresa (Configurações)',
            'prestador_email'  => 'E-mail de contato da sua empresa (Configurações)',
            'prestador_telefone' => 'Telefone da sua empresa (Configurações)',
            'prestador_foro'   => 'Cidade/foro do contrato (Configurações)',
            'cliente_tipo'     => 'Tipo do cliente: Pessoa física ou Pessoa jurídica (Dados pessoais do card)',
            'cliente_qualificacao' => 'Qualificação completa do cliente, pronta para o contrato (Dados pessoais do card)',
            'cliente_rg'       => 'RG do cliente, pessoa física (Dados pessoais do card)',
            'cliente_nacionalidade' => 'Nacionalidade do cliente (Dados pessoais do card)',
            'cliente_estado_civil' => 'Estado civil do cliente (Dados pessoais do card)',
            'cliente_profissao' => 'Profissão do cliente (Dados pessoais do card)',
            'cliente_nome_fantasia' => 'Nome fantasia do cliente, pessoa jurídica (Dados pessoais do card)',
            'cliente_inscricao_estadual' => 'Inscrição estadual do cliente, pessoa jurídica (Dados pessoais do card)',
            'cliente_representante_cargo' => 'Cargo do representante do cliente (Dados pessoais do card)',
            'cliente_razao_social' => 'Razão social do cliente (Dados pessoais do card ou cadastro da empresa)',
            'cliente_representante' => 'Representante legal do cliente (cadastro da empresa)',
            'cliente_representante_cpf' => 'CPF do representante do cliente (cadastro da empresa)',
        ];
    }

    /** Rótulo amigável do plano aceito. */
    private static function planLabel(?string $plan): string
    {
        $map = ['plan_3' => 'Plano 3 meses', 'plan_6' => 'Plano 6 meses', 'plan_12' => 'Plano 12 meses'];
        return $plan && isset($map[$plan]) ? $map[$plan] : '';
    }

    /** Rótulos amigáveis dos tipos de contratação (espelha ProposalRules). */
    private static function contractTypeLabel(?string $ct): string
    {
        $map = [
            'dev_zero' => 'Desenvolvimento do zero',
            'dev_manutencao' => 'Desenvolvimento/manutenção',
            'suporte' => 'Suporte',
            'dev_suporte' => 'Desenvolvimento + suporte',
            'outro' => 'Outro',
        ];
        return $ct && isset($map[$ct]) ? $map[$ct] : '';
    }

    private static function money($v): string
    {
        return 'R$ ' . number_format((float)$v, 2, ',', '.');
    }

    /**
     * Condição de pagamento do contrato: o texto da proposta; sem ele, o padrão
     * das configurações; sem os dois, "a combinar".
     */
    public static function paymentCondition(array $proposal, ?string $default = null): string
    {
        $content = class_exists('ProposalRules') ? ProposalRules::decodeContent($proposal['content'] ?? null) : [];
        $text = trim((string)($content['payment_method'] ?? ''));
        if ($text === '') $text = trim((string)$default);
        return $text !== '' ? $text : 'a combinar';
    }

    /** Tabela HTML dos itens (descrição, quantidade e valor). Vazia sem itens. */
    public static function itemsTable(array $items): string
    {
        $rows = '';
        foreach ($items as $it) {
            $desc = trim((string)($it['description'] ?? ''));
            if ($desc === '') continue;
            $qty = (float)($it['quantity'] ?? 1) ?: 1.0;
            $qtyTxt = rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
            $value = self::money($it['amount'] ?? 0) . (($it['billing'] ?? '') === 'monthly' ? '/mês' : '');
            $rows .= '<tr><td>' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="text-align:center">' . $qtyTxt . '</td>'
                . '<td style="text-align:right">' . $value . '</td></tr>';
        }
        if ($rows === '') return '';
        return '<table style="width:100%;border-collapse:collapse" border="1" cellpadding="6">'
            . '<thead><tr><th>Descrição</th><th>Quantidade</th><th>Valor</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>';
    }

    private static function dateBr(?string $d): string
    {
        $ts = $d ? strtotime($d) : false;
        return $ts ? date('d/m/Y', $ts) : '';
    }

    /**
     * Monta o mapa de valores a partir de uma proposta (linha de proposals) e
     * do nome da empresa prestadora (Settings app_name).
     *
     * @param array $proposal
     * @param string|null $prestador Nome da empresa dona do sistema (app_name)
     * @param string|null $empresaCliente Nome da empresa do cliente (companies.name)
     * @param array $items itens da proposta (versão aceita)
     * @param string|null $paymentDefault condição de pagamento padrão (Settings)
     * @return array<string,string>
     *
     * client_document e client_address vêm do contrato quando o chamador os
     * junta à proposta.
     */
    public static function valuesFromProposal(array $proposal, ?string $prestador = null, ?string $empresaCliente = null, array $items = [], ?string $paymentDefault = null, array $extra = []): array
    {
        // Totais comerciais (com desconto) via fonte única, quando disponível.
        $comm = null;
        if (class_exists('ProposalRules')) {
            $comm = ProposalRules::commercialTotals($items, $proposal['discounts'] ?? []);
        }
        $totalNet = $comm ? $comm['year']['net'] : (float)($proposal['total'] ?? 0);
        $onceNet = $comm ? $comm['once']['net'] : 0.0;
        $monthlyNet = $comm ? $comm['monthly']['net'] : 0.0;
        $discount = $comm ? $comm['year']['discount'] : 0.0;

        return [
            'cliente_nome'      => (string)($proposal['client_name'] ?? ''),
            'cliente_email'     => (string)($proposal['client_email'] ?? ''),
            'cliente_telefone'  => (string)($proposal['client_phone'] ?? ''),
            'empresa_nome'      => (string)($empresaCliente ?? ''),
            'cliente_documento' => (string)($proposal['client_document'] ?? ''),
            'cliente_endereco'  => (string)($proposal['client_address'] ?? ''),
            'proposta_itens'    => self::itemsTable($items),
            'condicao_pagamento'=> self::paymentCondition($proposal, $paymentDefault),
            'proposta_titulo'   => (string)($proposal['title'] ?? ''),
            'proposta_total'    => self::money($proposal['total'] ?? 0),
            'proposta_total_liquido' => self::money($totalNet),
            'proposta_pontual'  => self::money($onceNet),
            'proposta_mensalidade' => self::money($monthlyNet),
            'proposta_desconto' => self::money($discount),
            'plano_aceito'      => self::planLabel($proposal['accepted_plan'] ?? null),
            'proposta_validade' => self::dateBr($proposal['validity_date'] ?? null),
            'tipo_contratacao'  => self::contractTypeLabel($proposal['contract_type'] ?? null),
            'data_hoje'         => date('d/m/Y'),
            'empresa_prestador' => (string)($prestador ?? ''),
        ] + $extra + array_fill_keys([
            'prestador_razao_social', 'prestador_cnpj', 'prestador_endereco', 'prestador_representante',
            'prestador_representante_cpf', 'prestador_email', 'prestador_telefone', 'prestador_foro',
            'cliente_razao_social', 'cliente_representante', 'cliente_representante_cpf',
            'cliente_tipo', 'cliente_qualificacao', 'cliente_rg', 'cliente_nacionalidade', 'cliente_estado_civil',
            'cliente_profissao', 'cliente_nome_fantasia', 'cliente_inscricao_estadual', 'cliente_representante_cargo',
        ], '');
    }

    /**
     * Substitui os marcadores {{chave}} do corpo pelos valores informados.
     * Aceita espaços dentro das chaves: {{ cliente_nome }}. Chaves sem valor no
     * mapa são mantidas intactas.
     *
     * @param string $body
     * @param array<string,string> $values
     */
    public static function render(string $body, array $values): string
    {
        if ($body === '') return '';
        return preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use ($values) {
            $key = strtolower($m[1]);
            return array_key_exists($key, $values) ? (string)$values[$key] : $m[0];
        }, $body);
    }

    /** Endereço em uma linha a partir dos campos de dados pessoais. */
    public static function personalAddress(array $pd): string
    {
        $t = fn($k) => trim((string)($pd[$k] ?? ''));
        $street = $t('street');
        if ($street !== '' && $t('number') !== '') $street .= ', ' . $t('number');
        elseif ($street === '' && $t('number') !== '') $street = 'nº ' . $t('number');
        $cityUf = $t('city');
        if ($cityUf !== '' && $t('state') !== '') $cityUf .= '/' . strtoupper($t('state'));
        elseif ($cityUf === '') $cityUf = strtoupper($t('state'));
        $parts = array_filter([$street, $t('complement'), $t('district'), $cityUf, $t('zip') !== '' ? 'CEP ' . $t('zip') : ''], fn($v) => $v !== '');
        return implode(', ', $parts);
    }

    /**
     * Valores do contrato vindos dos "Dados pessoais" do card (PF ou PJ):
     * documento, endereço e as variáveis cliente_*. Vazio sem dados.
     *
     * @return array{document:string,address:string,name:string,extra:array<string,string>}
     */
    public static function personalValues(?array $pd): array
    {
        $out = ['document' => '', 'address' => '', 'name' => '', 'extra' => []];
        if (!$pd) return $out;
        $t = fn($k) => trim((string)($pd[$k] ?? ''));
        $isPj = ($pd['person_type'] ?? 'pf') === 'pj';
        $address = self::personalAddress($pd);
        $out['document'] = $t('document');
        $out['address'] = $address;

        if ($isPj) {
            $name = $t('legal_name');
            $q = $name . ($t('trade_name') !== '' ? ' (nome fantasia: ' . $t('trade_name') . ')' : '')
                . ', pessoa jurídica de direito privado'
                . ($t('document') !== '' ? ', inscrita no CNPJ sob o nº ' . $t('document') : '')
                . ($t('state_registration') !== '' ? ', inscrição estadual nº ' . $t('state_registration') : '')
                . ($address !== '' ? ', com sede em ' . $address : '');
            if ($t('representative_name') !== '') {
                $q .= ', representada por ' . $t('representative_name')
                    . ($t('representative_role') !== '' ? ', ' . $t('representative_role') : '')
                    . ($t('representative_document') !== '' ? ', inscrito(a) no CPF sob o nº ' . $t('representative_document') : '');
            }
        } else {
            $name = $t('full_name');
            $q = implode(', ', array_filter([
                $name, $t('nationality'), $t('marital_status'), $t('profession'),
                $t('rg') !== '' ? 'portador(a) do RG nº ' . $t('rg') : '',
                $t('document') !== '' ? 'inscrito(a) no CPF sob o nº ' . $t('document') : '',
                $address !== '' ? 'residente e domiciliado(a) em ' . $address : '',
            ], fn($v) => $v !== ''));
        }
        $out['name'] = $name;
        $out['extra'] = [
            'cliente_tipo' => $isPj ? 'Pessoa jurídica' : 'Pessoa física',
            'cliente_qualificacao' => $name !== '' ? $q : '',
            'cliente_rg' => $t('rg'),
            'cliente_nacionalidade' => $t('nationality'),
            'cliente_estado_civil' => $t('marital_status'),
            'cliente_profissao' => $t('profession'),
            'cliente_nome_fantasia' => $t('trade_name'),
            'cliente_inscricao_estadual' => $t('state_registration'),
            'cliente_representante' => $t('representative_name'),
            'cliente_representante_cpf' => $t('representative_document'),
            'cliente_representante_cargo' => $t('representative_role'),
            'cliente_razao_social' => $isPj ? $t('legal_name') : '',
        ];
        return $out;
    }
}
