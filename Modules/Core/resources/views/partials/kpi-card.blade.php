@php
    $kpi = $kpi ?? [];
    $progresso = max(0, min(100, (int) ($kpi['progresso'] ?? 0)));
@endphp
<article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
    <div class="flex items-start justify-between gap-3">
        <p class="text-sm font-medium text-slate-500 dark:text-zinc-400">{{ $kpi['rotulo'] ?? 'Indicador' }}</p>
        <span class="rounded-lg bg-indigo-50 p-2 text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-300">@include('core::partials.icone', ['nome' => $kpi['icone'] ?? 'circulo', 'classe' => 'size-5'])</span>
    </div>
    <p class="mt-3 text-2xl font-semibold tracking-tight text-slate-900 dark:text-zinc-50">{{ $kpi['valor'] ?? '—' }}</p>
    @if (isset($kpi['progresso']))
        <progress class="core-progresso mt-4" value="{{ $progresso }}" max="100" aria-label="Utilização do limite">{{ $progresso }}%</progress>
        <p class="mt-2 text-xs text-slate-500 dark:text-zinc-400">{{ $kpi['limite'] ?? ($progresso.'% utilizado') }}</p>
    @elseif (isset($kpi['variacao']))
        <p class="mt-2 text-xs text-slate-500 dark:text-zinc-400"><span class="{{ ($kpi['tendencia'] ?? '') === 'alta' ? 'text-emerald-600' : 'text-amber-600' }}">{{ $kpi['variacao'] }}</span> {{ $kpi['nota'] ?? '' }}</p>
    @elseif (! empty($kpi['nota']))
        <p class="mt-2 text-xs text-slate-500 dark:text-zinc-400">{{ $kpi['nota'] }}</p>
    @endif
</article>
