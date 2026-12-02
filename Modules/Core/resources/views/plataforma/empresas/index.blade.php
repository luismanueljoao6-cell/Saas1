@extends('core::layouts.app')

@section('titulo', 'Gestão de empresas da plataforma')

@section('conteudo')
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Empresas da plataforma</h1>
            <p class="mt-1 text-sm text-slate-600">Consulta empresas ativas e eliminadas. A eliminação é lógica: os dados e documentos fiscais são preservados.</p>
        </div>

        @if (session('sucesso'))
            <div class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('sucesso') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                @foreach ($errors->all() as $erro)
                    <p>{{ $erro }}</p>
                @endforeach
            </div>
        @endif

        <form method="GET" action="{{ route('core.plataforma.empresas.index') }}" class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row">
            <label class="flex-1">
                <span class="mb-1 block text-sm font-medium text-slate-700">Pesquisar por nome ou NIF</span>
                <input name="pesquisa" value="{{ $pesquisa }}" maxlength="120" class="w-full rounded-md border-slate-300 text-sm" />
            </label>
            <label>
                <span class="mb-1 block text-sm font-medium text-slate-700">Estado</span>
                <select name="estado" class="w-full rounded-md border-slate-300 text-sm">
                    <option value="ativas" @selected($estado === 'ativas')>Ativas</option>
                    <option value="eliminadas" @selected($estado === 'eliminadas')>Eliminadas</option>
                    <option value="todas" @selected($estado === 'todas')>Todas</option>
                </select>
            </label>
            <div class="flex items-end gap-2">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Pesquisar</button>
                <a href="{{ route('core.plataforma.empresas.index') }}" class="rounded-md border border-slate-300 px-4 py-2 text-sm">Limpar</a>
            </div>
        </form>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th class="px-4 py-3 font-medium">Empresa</th>
                            <th class="px-4 py-3 font-medium">NIF</th>
                            <th class="px-4 py-3 font-medium">Subscrição</th>
                            <th class="px-4 py-3 font-medium">Estado</th>
                            <th class="px-4 py-3 text-right font-medium">Ação</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($empresas as $empresa)
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $empresa->nome_comercial }}</div>
                                    @if ($empresa->nome_legal)
                                        <div class="text-xs text-slate-500">{{ $empresa->nome_legal }}</div>
                                    @endif
                                    <div class="text-xs text-slate-400">ID #{{ $empresa->id }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $empresa->nif }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $empresa->estado_subscricao }}</td>
                                <td class="px-4 py-3">
                                    @if ($empresa->trashed())
                                        <span class="rounded-full bg-red-50 px-2 py-1 text-xs font-medium text-red-700">Eliminada</span>
                                        <div class="mt-1 text-xs text-slate-500">{{ $empresa->deleted_at?->format('d/m/Y H:i') }}</div>
                                    @else
                                        <span class="rounded-full bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700">Ativa</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if ($empresa->trashed())
                                        <form method="POST" action="{{ route('core.plataforma.empresas.restaurar', $empresa->id) }}" onsubmit="return confirm('Restaurar esta empresa e permitir novamente o acesso dos seus utilizadores?')">
                                            @csrf
                                            <button class="rounded-md border border-emerald-300 px-3 py-1.5 text-xs font-semibold text-emerald-700">Restaurar</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('core.plataforma.empresas.eliminar', $empresa->id) }}" onsubmit="return confirm('Eliminar logicamente esta empresa? Os utilizadores deixam de entrar, mas os dados e documentos fiscais são preservados.')">
                                            @csrf
                                            <button class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-semibold text-red-700">Eliminar</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Nenhuma empresa encontrada.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-200 px-4 py-3">{{ $empresas->links() }}</div>
        </div>
    </div>
@endsection
