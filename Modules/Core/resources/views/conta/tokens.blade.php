@extends('core::layouts.app')

@section('titulo', 'Tokens de API')

@section('conteudo')
    <div class="mx-auto w-full max-w-2xl space-y-6">
        <div>
            <a href="{{ route('core.seguranca.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-500">&larr; Definições de segurança</a>
            <h1 class="mt-2 text-xl font-semibold text-slate-900 dark:text-zinc-100">Tokens de API</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">
                Credenciais para apps e integrações que usam a API desta empresa em teu nome.
            </p>
        </div>

        @if ($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <h2 class="text-base font-semibold text-slate-900 dark:text-zinc-100">Novo token</h2>

            @if (! $doisFatoresAtivos)
                <p class="mt-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                    Ativa primeiro a verificação em dois passos. Sem ela não emitimos tokens de API.
                    <a href="{{ route('core.seguranca.index') }}" class="font-medium underline">Ativar agora</a>
                </p>
            @else
                <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">
                    O token tem as permissões que tens hoje nesta empresa e expira em {{ $diasValidade }} dias.
                    Só o mostramos uma vez.
                </p>

                <form method="POST" action="{{ route('core.seguranca.tokens.store') }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label for="token-nome" class="block text-sm font-medium text-slate-700 dark:text-zinc-300">Nome (para saberes onde o usas)</label>
                        <input id="token-nome" type="text" name="name" value="{{ old('name') }}" required minlength="3" maxlength="80"
                               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                    </div>

                    @include('core::conta._palavra-passe', ['id' => 'pw-token'])

                    <div>
                        <label for="token-codigo" class="block text-sm font-medium text-slate-700 dark:text-zinc-300">Código da app autenticadora</label>
                        <input id="token-codigo" type="text" name="codigo" required autocomplete="one-time-code"
                               inputmode="numeric" maxlength="6" placeholder="123456"
                               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm tracking-widest shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                    </div>

                    <button type="submit"
                            class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                        Emitir token
                    </button>
                </form>
            @endif
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <h2 class="text-base font-semibold text-slate-900 dark:text-zinc-100">Os teus tokens</h2>

            @if ($tokens->isEmpty())
                <p class="mt-2 text-sm text-slate-500 dark:text-zinc-400">Ainda não tens tokens de API.</p>
            @else
                <ul class="mt-4 space-y-3">
                    @foreach ($tokens as $token)
                        <li class="rounded-lg border border-slate-200 p-4 dark:border-zinc-700">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <span class="text-sm font-semibold text-slate-900 dark:text-zinc-100">{{ $token->name }}</span>
                                <form method="POST" action="{{ route('core.seguranca.tokens.destroy', $token->id) }}"
                                      data-confirmar="Revogar este token? Quem o usa deixa de ter acesso.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-500">
                                        Revogar
                                    </button>
                                </form>
                            </div>
                            <dl class="mt-2 space-y-1 text-xs text-slate-600 dark:text-zinc-300">
                                <div><dt class="inline font-medium">Permissões: </dt><dd class="inline">{{ count($token->abilities ?? []) }}</dd></div>
                                <div><dt class="inline font-medium">Criado em: </dt><dd class="inline">{{ $token->created_at?->format('d/m/Y H:i') }}</dd></div>
                                <div><dt class="inline font-medium">Último uso: </dt><dd class="inline">{{ $token->last_used_at?->format('d/m/Y H:i') ?? 'Nunca' }}</dd></div>
                                <div><dt class="inline font-medium">Expira em: </dt><dd class="inline">{{ $token->expires_at?->format('d/m/Y H:i') ?? 'Sem expiração' }}</dd></div>
                            </dl>
                        </li>
                    @endforeach
                </ul>

                <form method="POST" action="{{ route('core.seguranca.tokens.destroy-all') }}" class="mt-4"
                      data-confirmar="Revogar todos os tokens de API?">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="rounded-md border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">
                        Revogar todos
                    </button>
                </form>
            @endif
        </section>
    </div>
@endsection
