<?php

namespace Modules\\Faturacao\\Tests\\Unit;

use Modules\\Faturacao\\Services\\AuditarSnapshotsFiscais;
use Tests\\TestCase;

class AuditarSnapshotsFiscaisTest extends TestCase
{
    public function test_identifica_snapshot_de_fatura_completo(): void
    {
        $snapshot = [
            'versao' => 3,
            'emitente' => ['empresa_id' => 7],
            'adquirente' => ['cliente_id' => 11, 'nome' => 'Cliente', 'nif' => '500000001', 'morada' => 'Luanda'],
            'linhas' => [[
                'produto' => ['id' => 4, 'codigo' => 'P-1', 'descricao' => 'Serviço', 'unidade' => 'un'],
                'descricao' => 'Serviço', 'quantidade' => '1', 'preco_unitario' => '100.00',
                'taxa_iva' => '14.00', 'valor_sem_iva' => '100.00', 'valor_iva' => '14.00', 'valor_total' => '114.00',
            ]],
        ];

        $this->assertSame([], app(AuditarSnapshotsFiscais::class)->validarSnapshot($snapshot, 'factura', 7, 11));
    }

    public function test_detecta_identidade_de_empresa_e_cliente_incoerente(): void
    {
        $snapshot = [
            'versao' => 3,
            'emitente' => ['empresa_id' => 8],
            'adquirente' => ['cliente_id' => 12, 'nome' => 'Cliente', 'nif' => null, 'morada' => null],
            'linhas' => [],
        ];

        $erros = app(AuditarSnapshotsFiscais::class)->validarSnapshot($snapshot, 'nota', 7, 11);

        $this->assertCount(2, $erros);
        $this->assertStringContainsString('empresa', $erros[0]);
        $this->assertStringContainsString('cliente', $erros[1]);
    }

    public function test_identifica_snapshot_de_recibo_completo(): void
    {
        $snapshot = [
            'versao' => 1,
            'emitente' => ['empresa_id' => 7],
            'adquirente' => ['cliente_id' => 11, 'nome' => 'Cliente', 'nif' => null, 'morada' => null],
            'documento' => [
                'tipo' => 'RC', 'numero' => 'RC 2026/1', 'data_emissao' => '2026-12-03',
                'estado' => 'emitido', 'valor' => '50.00', 'moeda' => 'AOA', 'meio_pagamento' => 'transferencia',
            ],
        ];

        $this->assertSame([], app(AuditarSnapshotsFiscais::class)->validarSnapshot($snapshot, 'recibo', 7, 11));
    }

    public function test_nao_tenta_reconstruir_snapshot_ausente(): void
    {
        $this->assertSame(
            ['Snapshot fiscal ausente.'],
            app(AuditarSnapshotsFiscais::class)->validarSnapshot(null, 'factura', 7, 11)
        );
    }
}
