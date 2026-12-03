<?php

namespace Modules\Faturacao\Support;

use Modules\Core\Models\Empresa;
use Modules\Faturacao\Models\Cliente;
use Modules\Faturacao\Models\Fatura;
use Modules\Faturacao\Models\NotaCreditoDebito;
use Modules\Faturacao\Models\Produto;

/**
 * Congela os dados fiscais operacionais usados no momento de emissão.
 * Não substitui o payload assinado nem determina o enquadramento legal.
 */
final class SnapshotFiscalDocumento
{
    public static function capturar(Fatura|NotaCreditoDebito $documento): array
    {
        $empresa = Empresa::withoutGlobalScopes()->findOrFail($documento->empresa_id);
        $cliente = Cliente::withTrashed()->withoutGlobalScopes()
            ->where('empresa_id', $documento->empresa_id)
            ->findOrFail($documento->cliente_id);
        $faturacao = ConfiguracaoFiscalEmpresa::obter((int) $empresa->id);
        $linhas = $documento->linhas()->get();
        $catalogo = (array) config('faturacao.motivos_isencao', []);

        $snapshotLinhas = $linhas->map(function ($linha) use ($documento, $catalogo): array {
            $linhaOriginal = $documento instanceof NotaCreditoDebito
                ? $linha->linhaFatura
                : $linha;
            $produtoId = $linhaOriginal?->produto_id;
            $produto = $produtoId
                ? Produto::withTrashed()
                    ->withoutGlobalScopes()
                    ->where('empresa_id', $documento->empresa_id)
                    ->find($produtoId)
                : null;
            $codigo = strtoupper(trim((string) $linha->motivo_isencao));
            $motivo = $codigo !== '' ? ($catalogo[$codigo] ?? null) : null;

            return [
                'linha_id' => $linhaOriginal?->id,
                'fatura_linha_id' => $linha->fatura_linha_id ?? null,
                'tipo_ajuste' => $linha->tipo_ajuste ?? null,
                'produto' => [
                    'id' => $produto?->id,
                    'codigo' => $produto?->codigo,
                    'descricao' => $produto?->nome ?? (string) $linha->descricao,
                    'unidade' => $produto?->unidade,
                ],
                'descricao' => (string) $linha->descricao,
                'quantidade' => (string) $linha->quantidade,
                'preco_unitario' => (string) $linha->preco_unitario,
                'preco_unitario_base' => (string) ($linha->preco_unitario_base ?? $linha->preco_unitario),
                'taxa_iva' => (string) $linha->taxa_iva,
                'valor_sem_iva' => (string) $linha->valor_sem_iva,
                'valor_iva' => (string) $linha->valor_iva,
                'valor_total' => (string) $linha->valor_total,
                'operation_type' => $linha->operation_type,
                'motivo_isencao' => $codigo !== '' ? [
                    'codigo' => $codigo,
                    'tipo' => $motivo['tipo'] ?? null,
                    'mencao' => $motivo['mencao'] ?? null,
                    'descricao' => $motivo['descricao'] ?? null,
                ] : null,
            ];
        })->values()->all();

        $origem = null;
        if ($documento instanceof NotaCreditoDebito && $documento->fatura_id) {
            $faturaOriginal = Fatura::withoutGlobalScopes()
                ->where('empresa_id', $documento->empresa_id)
                ->find($documento->fatura_id);

            $origem = $faturaOriginal?->snapshot_fiscal;
        }

        return [
            'versao' => 3,
            'tipo_correcao' => $documento instanceof NotaCreditoDebito ? $documento->tipo_correcao : null,
            'capturado_em' => now()->toIso8601String(),
            'emitente' => [
                'empresa_id' => (int) $empresa->id,
                'nome_comercial' => $empresa->nome_comercial,
                'nome_legal' => $empresa->nome_legal,
                'nif' => $empresa->nif,
                'regime_fiscal_empresa' => $empresa->regime_fiscal,
                'morada' => $empresa->morada,
                'municipio' => $empresa->municipio,
                'provincia' => $empresa->provincia,
            ],
            'adquirente' => [
                'cliente_id' => (int) $cliente->id,
                'nome' => $cliente->nome,
                'nif' => $cliente->nif,
                'pais' => $cliente->pais,
                'morada' => $cliente->morada,
            ],
            'configuracao_fiscal' => [
                'regime_iva' => $faturacao['regime_iva'],
                'taxa_iva_padrao' => $faturacao['taxa_iva_padrao'],
                'motivos_isencao_ativos' => $faturacao['motivos_isencao_ativos'],
                'taxas_iva_permitidas' => array_values((array) config('faturacao.taxas_iva_permitidas', [])),
                'motivos_isencao_confirmados' => (bool) config('faturacao.motivos_isencao_confirmados', false),
            ],
            'linhas' => $snapshotLinhas,
            'documento_origem' => $origem,
        ];
    }
}
