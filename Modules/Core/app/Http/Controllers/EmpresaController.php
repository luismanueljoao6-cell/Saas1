<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Modules\Core\Contracts\AuditLoggerInterface;
use Modules\Core\Http\Requests\AtualizarEmpresaRequest;
use Modules\Core\Models\Empresa;
use Modules\Core\Repositories\Contracts\EmpresaRepositoryInterface;
use Throwable;

class EmpresaController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected EmpresaRepositoryInterface $empresaRepository,
        protected AuditLoggerInterface $auditoria,
    ) {}

    public function editar(Empresa $empresa): View
    {
        $this->authorize('view', $empresa);

        return view('core::empresas.definicoes', ['empresa' => $empresa]);
    }

    public function atualizar(AtualizarEmpresaRequest $request, Empresa $empresa): RedirectResponse
    {
        $this->authorize('update', $empresa);

        try {
            $dados = $request->validated();
            $configuracoesFiscais = $dados['configuracoes_fiscais'] ?? [];
            unset($dados['configuracoes_fiscais']);

            $alteracaoFiscal = [];

            if ($configuracoesFiscais !== []) {
                $atuais = (array) ($empresa->configuracoes ?? []);
                $fiscalAnterior = (array) ($atuais['faturacao'] ?? []);
                $atuais['faturacao'] = array_replace(
                    $fiscalAnterior,
                    [
                        'regime_iva' => $configuracoesFiscais['regime_iva'] ?? ($fiscalAnterior['regime_iva'] ?? 'geral'),
                        'taxa_iva_padrao' => isset($configuracoesFiscais['taxa_iva_padrao'])
                            ? number_format((float) $configuracoesFiscais['taxa_iva_padrao'], 2, '.', '')
                            : ($fiscalAnterior['taxa_iva_padrao'] ?? config('faturacao.taxa_iva_geral')),
                        'motivos_isencao_ativos' => array_key_exists('motivos_isencao_ativos', $configuracoesFiscais)
                            ? array_values(array_unique($configuracoesFiscais['motivos_isencao_ativos']))
                            : array_values((array) ($fiscalAnterior['motivos_isencao_ativos'] ?? [])),
                    ],
                );
                $dados['configuracoes'] = $atuais;
                $alteracaoFiscal = $this->alteracaoFiscal($fiscalAnterior, (array) $atuais['faturacao']);
            }

            DB::transaction(function () use ($request, $empresa, $dados, $alteracaoFiscal): void {
                $this->empresaRepository->atualizar($empresa, $dados);

                if ($alteracaoFiscal !== []) {
                    $this->auditoria->record('empresa.configuracao_fiscal.alterada', $alteracaoFiscal, $empresa, $request->user());
                }
            });
        } catch (Throwable $e) {
            Log::error('Falha ao atualizar definições da empresa', [
                'empresa_id' => $empresa->id,
                'excecao' => $e::class,
                'codigo' => $e->getCode(),
            ]);

            return back()->withInput()->with('erro', 'Não foi possível guardar as alterações. Tenta novamente.');
        }

        return back()->with('sucesso', 'Dados da empresa atualizados.');
    }

    /**
     * Compara apenas definições fiscais não pessoais. Vazio quando nada mudou.
     *
     * @param  array<string, mixed>  $anterior
     * @param  array<string, mixed>  $novo
     * @return array<string, mixed>
     */
    protected function alteracaoFiscal(array $anterior, array $novo): array
    {
        $taxa = static fn (mixed $valor): ?string => $valor === null || $valor === ''
            ? null
            : number_format((float) $valor, 2, '.', '');

        $motivosAntes = array_values((array) ($anterior['motivos_isencao_ativos'] ?? []));
        $motivosDepois = array_values((array) ($novo['motivos_isencao_ativos'] ?? []));
        sort($motivosAntes);
        sort($motivosDepois);

        // Comparar os valores efectivos por omissão evita auditar como alteração
        // a primeira gravação explícita do regime/taxa que já eram aplicados.
        $regimeAntes = $anterior['regime_iva'] ?? 'geral';
        $regimeDepois = $novo['regime_iva'] ?? 'geral';
        $taxaAntes = $taxa($anterior['taxa_iva_padrao'] ?? config('faturacao.taxa_iva_geral'));
        $taxaDepois = $taxa($novo['taxa_iva_padrao'] ?? config('faturacao.taxa_iva_geral'));

        if ($regimeAntes === $regimeDepois
            && $taxaAntes === $taxaDepois
            && $motivosAntes === $motivosDepois) {
            return [];
        }

        return [
            'regime_iva_anterior' => $regimeAntes,
            'regime_iva_novo' => $regimeDepois,
            'taxa_iva_anterior' => $taxaAntes,
            'taxa_iva_nova' => $taxaDepois,
            'motivos_isencao_anteriores' => $motivosAntes,
            'motivos_isencao_novos' => $motivosDepois,
        ];
    }

}
