@extends('core::layouts.app')

@section('titulo', 'Token de API emitido')

@section('conteudo')
    <div class="mx-auto w-full max-w-md rounded-xl border border-slate-200 bg-white p-8 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        <h1 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">Token de API emitido</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">{{ $nome }} — expira em {{ $expiraEm->format('d/m/Y') }}.</p>

        <p class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            Copia este token agora e guarda-o num sítio seguro. Esta é a única vez que o vês.
            Quem o tiver pode usar a API em teu nome, dentro das permissões abaixo.
        </p>

        <code class="mt-4 block select-all break-all rounded-md bg-slate-100 px-3 py-2 font-mono text-sm text-slate-900 dark:bg-zinc-800 dark:text-zinc-100">{{ $token }}</code>

        <p class="mt-3 text-xs text-slate-500 dark:text-zinc-400">
            Envia-o no cabeçalho <code>Authorization: Bearer &lt;token&gt;</code>.
        </p>

        <h2 class="mt-6 text-sm font-semibold text-slate-900 dark:text-zinc-100">Permissões ({{ count($permissoes) }})</h2>
        @if (count($permissoes) === 0)
            <p class="mt-2 text-sm text-slate-500 dark:text-zinc-400">Este token não tem permissões de negócio.</p>
        @else
            <ul class="mt-2 space-y-1 font-mono text-xs text-slate-700 dark:text-zinc-300">
                @foreach ($permissoes as $permissao)
                    <li>{{ $permissao }}</li>
                @endforeach
            </ul>
        @endif

        <a href="{{ route('core.seguranca.tokens.index') }}"
           class="mt-6 inline-block rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
            Já guardei o token
        </a>
    </div>
@endsection
