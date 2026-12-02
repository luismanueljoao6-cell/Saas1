@extends('core::layouts.app')
@section('titulo', 'Novo orçamento')
@section('conteudo')
<div class="mx-auto max-w-4xl space-y-6" data-faturacao-orcamento data-config="{{ \Illuminate\Support\Js::encode(['taxasIva' => collect($taxasIva)->values()->all(), 'taxaPadrao' => $taxaPadrao, 'motivosIsencao' => $motivosIsencao->map(fn (array $motivo) => $motivo['mencao'])->all()]) }}">
    <div><h1 class="text-2xl font-semibold">Novo orçamento</h1><p class="mt-1 text-sm text-slate-500">O orçamento não é um documento fiscal e não consome numeração fiscal.</p></div>
    @if($errors->any())<div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('faturacao.orcamentos.guardar') }}" class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="text-sm">Cliente<select name="cliente_id" required class="mt-1 w-full rounded-lg border-slate-300 dark:border-zinc-700 dark:bg-zinc-800"><option value="">Selecionar cliente</option>@foreach($clientes as $cliente)<option value="{{ $cliente->id }}" @selected(old('cliente_id')==$cliente->id)>{{ $cliente->nome }}</option>@endforeach</select></label>
            <label class="text-sm">Data de validade<input type="date" name="data_validade" min="{{ today()->toDateString() }}" value="{{ old('data_validade') }}" class="mt-1 w-full rounded-lg border-slate-300 dark:border-zinc-700 dark:bg-zinc-800"></label>
        </div>
        <div><div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Linhas</h2><button type="button" id="adicionar-linha" class="text-sm text-indigo-600">Adicionar linha</button></div>
            <div id="linhas" class="space-y-3">
                <div class="linha-orcamento grid grid-cols-1 gap-2 rounded-lg border border-slate-200 p-3 sm:grid-cols-12 dark:border-zinc-700">
                    <input name="linhas[0][descricao]" required placeholder="Descrição" class="sm:col-span-5 rounded-lg border-slate-300 dark:bg-zinc-800">
                    <input name="linhas[0][quantidade]" required type="number" min="0.001" step="0.001" value="1" placeholder="Qtd." class="sm:col-span-2 rounded-lg border-slate-300 dark:bg-zinc-800">
                    <input name="linhas[0][preco_unitario]" required type="number" min="0" step="0.01" placeholder="Preço unitário" class="sm:col-span-3 rounded-lg border-slate-300 dark:bg-zinc-800">
                    <select name="linhas[0][taxa_iva]" id="taxa-iva-0" class="campo-taxa sm:col-span-2 rounded-lg border-slate-300 dark:bg-zinc-800">@foreach($taxasIva as $taxa)<option value="{{ $taxa }}" @selected((float)$taxa===(float)$taxaPadrao)>{{ $taxa }}% IVA</option>@endforeach</select>
                    <input type="hidden" name="linhas[0][operation_type]" value="SG">
                    <label class="campo-motivo text-xs sm:col-span-12" hidden>Motivo de isenção (obrigatório para IVA 0%)
                        <select name="linhas[0][motivo_isencao]" class="mt-1 w-full rounded-lg border-slate-300 dark:bg-zinc-800">
                            <option value="">Selecionar motivo</option>
                            @foreach($motivosIsencao as $codigo => $motivo)
                                <option value="{{ $codigo }}">{{ $codigo }} — {{ $motivo['mencao'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
        </div>
        <label class="block text-sm">Observações<textarea name="observacoes" rows="3" maxlength="1000" class="mt-1 w-full rounded-lg border-slate-300 dark:bg-zinc-800">{{ old('observacoes') }}</textarea></label>
        <div class="flex justify-end gap-3"><a href="{{ route('faturacao.orcamentos.index') }}" class="rounded-lg border px-4 py-2 text-sm">Cancelar</a><button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Guardar orçamento</button></div>
    </form>
</div>
@endsection
