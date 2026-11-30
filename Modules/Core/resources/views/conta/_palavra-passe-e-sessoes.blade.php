<section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <h2 class="text-base font-semibold text-slate-900 dark:text-zinc-100">Alterar palavra-passe</h2>
    <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">
        Ao alterar, terminamos as tuas outras sessões e revogamos os tokens de API. Esta sessão continua aberta.
    </p>

    <form method="POST" action="{{ route('core.seguranca.palavra-passe') }}" class="mt-4 space-y-3">
        @csrf
        @method('PUT')

        <div>
            <label for="pw-atual" class="block text-sm font-medium text-slate-700 dark:text-zinc-300">Palavra-passe atual</label>
            <input id="pw-atual" type="password" name="password_atual" required autocomplete="current-password"
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
        </div>

        <div>
            <label for="pw-nova" class="block text-sm font-medium text-slate-700 dark:text-zinc-300">Palavra-passe nova</label>
            <input id="pw-nova" type="password" name="password" required autocomplete="new-password"
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
        </div>

        <div>
            <label for="pw-nova-confirmacao" class="block text-sm font-medium text-slate-700 dark:text-zinc-300">Confirma a palavra-passe nova</label>
            <input id="pw-nova-confirmacao" type="password" name="password_confirmation" required autocomplete="new-password"
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
        </div>

        <button type="submit"
                class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
            Alterar palavra-passe
        </button>
    </form>
</section>

<section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <h2 class="text-base font-semibold text-slate-900 dark:text-zinc-100">Terminar outras sessões</h2>
    <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">
        Usa isto se deixaste a conta aberta noutro dispositivo. Termina todas as outras sessões e revoga os
        tokens de API; esta sessão continua aberta.
    </p>

    <form method="POST" action="{{ route('core.seguranca.sessoes.terminar') }}" class="mt-4 space-y-3">
        @csrf
        @include('core::conta._palavra-passe', ['id' => 'pw-sessoes'])
        <button type="submit"
                class="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-slate-700 dark:bg-zinc-100 dark:text-zinc-900">
            Terminar outras sessões
        </button>
    </form>
</section>


<section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <h2 class="text-base font-semibold text-slate-900 dark:text-zinc-100">Dispositivos com sessão iniciada</h2>
    @if (! $sessoesDisponiveis)
        <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">
            A lista de dispositivos e a revogação individual exigem SESSION_DRIVER=database e a tabela de sessões disponível.
        </p>
    @elseif ($sessoes->isEmpty())
        <p class="mt-2 text-sm text-slate-500 dark:text-zinc-400">Não encontrámos sessões guardadas para esta conta.</p>
    @else
        <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">
            Revê os acessos recentes. Podes terminar qualquer sessão, exceto a sessão atual.
        </p>
        <div class="mt-4 space-y-3">
            @foreach ($sessoes as $sessao)
                <div class="rounded-lg border border-slate-200 p-4 dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-slate-900 dark:text-zinc-100">
                            {{ $sessao['atual'] ? 'Este dispositivo' : 'Outro dispositivo' }}
                        </span>
                        @if ($sessao['atual'])
                            <span class="rounded-full bg-emerald-100 px-2 py-1 text-xs font-medium text-emerald-800">Sessão atual</span>
                        @endif
                    </div>
                    <dl class="mt-2 space-y-1 text-xs text-slate-600 dark:text-zinc-300">
                        <div><dt class="inline font-medium">IP: </dt><dd class="inline">{{ $sessao['ip'] ?: 'Não disponível' }}</dd></div>
                        <div><dt class="inline font-medium">Navegador/dispositivo: </dt><dd class="inline break-all">{{ $sessao['agente'] ?: 'Não identificado' }}</dd></div>
                        <div><dt class="inline font-medium">Última atividade: </dt><dd class="inline">{{ $sessao['ultima_atividade']->format('d/m/Y H:i') }}</dd></div>
                    </dl>
                    @unless ($sessao['atual'])
                        <form method="POST" action="{{ route('core.seguranca.sessoes.revogar') }}" class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end">
                            @csrf
                            <input type="hidden" name="sessao" value="{{ $sessao['id'] }}">
                            <div class="min-w-0 flex-1">
                                <label for="pw-revogar-{{ $loop->index }}" class="block text-xs font-medium text-slate-700 dark:text-zinc-300">Confirma a palavra-passe</label>
                                <input id="pw-revogar-{{ $loop->index }}" type="password" name="password" required autocomplete="current-password"
                                       class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                            </div>
                            <button type="submit" class="rounded-md bg-red-600 px-3 py-2 text-sm font-semibold text-white hover:bg-red-500">
                                Terminar sessão
                            </button>
                        </form>
                    @endunless
                </div>
            @endforeach
        </div>
    @endif
</section>

