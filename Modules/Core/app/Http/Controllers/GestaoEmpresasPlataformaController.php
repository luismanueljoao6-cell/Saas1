<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Core\Models\Empresa;
use Modules\Core\Services\CicloDeVidaEmpresaService;
use Modules\Core\Services\PlatformAuditLogger;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class GestaoEmpresasPlataformaController extends Controller
{
    public function index(Request $request): View
    {
        $this->autorizarSuperAdministrador();

        $dados = $request->validate([
            'pesquisa' => ['nullable', 'string', 'max:120'],
            'estado' => ['nullable', 'in:ativas,eliminadas,todas'],
        ]);

        $estado = $dados['estado'] ?? 'ativas';
        $pesquisa = trim($dados['pesquisa'] ?? '');

        $query = Empresa::query()->withTrashed();

        if ($estado === 'ativas') {
            $query->whereNull('deleted_at');
        } elseif ($estado === 'eliminadas') {
            $query->whereNotNull('deleted_at');
        }

        if ($pesquisa !== '') {
            $query->where(function (Builder $builder) use ($pesquisa): void {
                $builder->where('nome_comercial', 'like', '%'.$pesquisa.'%')
                    ->orWhere('nome_legal', 'like', '%'.$pesquisa.'%')
                    ->orWhere('nif', 'like', '%'.$pesquisa.'%');
            });
        }

        $empresas = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('core::plataforma.empresas.index', compact('empresas', 'estado', 'pesquisa'));
    }

    public function eliminar(
        int $empresa,
        CicloDeVidaEmpresaService $cicloDeVida,
        PlatformAuditLogger $auditoria,
    ): RedirectResponse {
        $this->autorizarSuperAdministrador();

        DB::transaction(function () use ($empresa, $cicloDeVida, $auditoria): void {
            $alterou = $cicloDeVida->eliminar($empresa);

            if ($alterou) {
                $auditoria->record(
                    'Empresa eliminada logicamente pela plataforma.',
                    ['alvo_tipo' => 'empresa', 'alvo_id' => $empresa, 'operacao' => 'eliminar'],
                );
            }
        });

        return back()->with('sucesso', 'Operação de eliminação concluída. Os dados da empresa foram preservados.');
    }

    public function restaurar(
        int $empresa,
        CicloDeVidaEmpresaService $cicloDeVida,
        PlatformAuditLogger $auditoria,
    ): RedirectResponse {
        $this->autorizarSuperAdministrador();

        DB::transaction(function () use ($empresa, $cicloDeVida, $auditoria): void {
            $alterou = $cicloDeVida->restaurar($empresa);

            if ($alterou) {
                $auditoria->record(
                    'Empresa restaurada pela plataforma.',
                    ['alvo_tipo' => 'empresa', 'alvo_id' => $empresa, 'operacao' => 'restaurar'],
                );
            }
        });

        return back()->with('sucesso', 'Operação de restauro concluída.');
    }

    private function autorizarSuperAdministrador(): void
    {
        $utilizador = auth()->user();

        if ($utilizador === null || ! $utilizador->is_super_admin || $utilizador->empresa_id !== null) {
            throw new AccessDeniedHttpException('Esta área está reservada aos superadministradores da plataforma.');
        }
    }
}
