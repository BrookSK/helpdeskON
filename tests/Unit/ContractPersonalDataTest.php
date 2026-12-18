<?php

use PHPUnit\Framework\TestCase;

class ContractPersonalDataTest extends TestCase
{
    public function testSemDadosPessoaisNaoPreencheNada(): void
    {
        $pv = ContractTemplateVars::personalValues(null);
        $this->assertSame('', $pv['document']);
        $this->assertSame('', $pv['address']);
        $this->assertSame([], $pv['extra']);
    }

    public function testPessoaFisicaMontaQualificacaoEEndereco(): void
    {
        $pv = ContractTemplateVars::personalValues([
            'person_type' => 'pf', 'full_name' => 'Ana Santos', 'document' => '484.184.018-42', 'rg' => '12.345.678-9',
            'nationality' => 'brasileira', 'marital_status' => 'solteiro(a)', 'profession' => 'empresária',
            'street' => 'Rua A', 'number' => '10', 'district' => 'Centro', 'city' => 'São Paulo', 'state' => 'sp', 'zip' => '01000-000',
        ]);
        $this->assertSame('Rua A, 10, Centro, São Paulo/SP, CEP 01000-000', $pv['address']);
        $this->assertSame('484.184.018-42', $pv['document']);
        $this->assertSame('Pessoa física', $pv['extra']['cliente_tipo']);
        $this->assertStringStartsWith('Ana Santos, brasileira, solteiro(a), empresária, portador(a) do RG nº 12.345.678-9', $pv['extra']['cliente_qualificacao']);
        $this->assertStringContainsString('residente e domiciliado(a) em Rua A, 10', $pv['extra']['cliente_qualificacao']);
    }

    public function testPessoaJuridicaMontaQualificacaoComRepresentante(): void
    {
        $pv = ContractTemplateVars::personalValues([
            'person_type' => 'pj', 'legal_name' => 'ACME Ltda', 'trade_name' => 'ACME', 'document' => '12.345.678/0001-90',
            'representative_name' => 'João Silva', 'representative_role' => 'sócio-administrador', 'representative_document' => '111.222.333-44',
            'city' => 'Curitiba', 'state' => 'PR',
        ]);
        $q = $pv['extra']['cliente_qualificacao'];
        $this->assertStringStartsWith('ACME Ltda (nome fantasia: ACME), pessoa jurídica de direito privado, inscrita no CNPJ sob o nº 12.345.678/0001-90', $q);
        $this->assertStringContainsString('com sede em Curitiba/PR', $q);
        $this->assertStringContainsString('representada por João Silva, sócio-administrador, inscrito(a) no CPF sob o nº 111.222.333-44', $q);
        $this->assertSame('ACME Ltda', $pv['extra']['cliente_razao_social']);
        $this->assertSame('Pessoa jurídica', $pv['extra']['cliente_tipo']);
    }

    public function testCatalogoTemAsVariaveisDeDadosPessoais(): void
    {
        foreach (['cliente_tipo', 'cliente_qualificacao', 'cliente_rg', 'cliente_estado_civil', 'cliente_inscricao_estadual'] as $k) {
            $this->assertArrayHasKey($k, ContractTemplateVars::catalog());
        }
    }
}
