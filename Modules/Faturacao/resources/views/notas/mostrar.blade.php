@extends('core::layouts.app')

@section('titulo', $nota->numero_documento ?? 'Rascunho de nota')

@section('conteudo')
    <div class="w-full max-w-2xl rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
        <div class="flex items-start justify-between">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">
                    {{ $nota->numero_documento ?? 'Rascunho #'.$nota->id }}
                    <span class="ml-1 text-sm font-normal text-slate-500">{{ $nota->tipo === 'credito' ? 'Nota de crédito' : 'Nota de débito' }}</span>
                </h1>
                <p class="text-sm text-slate-500">
                    @php
                        $clienteNome = $nota->cliente_nome ?? $nota->cliente->nome;
                        $clienteNif = $nota->cliente_nome !== null ? $nota->cliente_nif : $nota->cliente->nif;
                    @endphp
                    {{ $clienteNome }} @if($clienteNif) — NIF {{ $clienteNif }} @endif
                </p>
                @if ($nota->fatura)
                    <p class="mt-1 text-sm text-slate-500">
                        Fatura de origem:
                        <a href="{{ route('faturacao.faturas.mostrar', $nota->fatura->id) }}" class="font-medium text-indigo-600 hover:text-indigo-500">{{ $nota->fatura->numero_documento }}</a>
                    </p>
                @endif
                @if ($nota->expressaoFiscal())
                    <p class="mt-1 text-sm font-medium text-slate-700">
                        {{ $nota->expressaoFiscal() }}@if ($nota->fatura) da fatura {{ $nota->fatura->numero_documento }}@endif
                    </p>
                @endif
                <p class="mt-1 text-sm text-slate-500">Motivo: {{ $nota->motivo }}</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-medium {{ $nota->estado === 'emitida' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                {{ ucfirst($nota->estado) }}
            </span>
        </div>

        @if (session('sucesso'))
            <div class="mt-4 rounded-md bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-700">{{ session('sucesso') }}</div>
        @endif
        @if (session('erro'))
            <div class="mt-4 rounded-md bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">{{ session('erro') }}</div>
        @endif

        <table class="mt-6 w-full text-sm">
            <thead>
                <tr class="border-b border-slate-200 text-left text-slate-500">
                    <th class="py-2">Descrição</th>
                    <th class="py-2 text-right">Qtd</th>
                    <th class="py-2 text-right">Preço</th>
                    <th class="py-2 text-right">IVA</th>
                    <th class="py-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($nota->linhas as $linha)
                    <tr class="border-b border-slate-100">
                        <td class="py-2">
                            {{ $linha->descricao }}
                            @if($linha->motivo_isencao)
                                @php $motivoFiscal = config('faturacao.motivos_isencao.'.$linha->motivo_isencao); @endphp
                                <span class="block text-xs text-slate-500">{{ $linha->motivo_isencao }} — {{ $motivoFiscal['mencao'] ?? 'Motivo de isenção' }}</span>
                            @endif
                        </td>
                        <td class="py-2 text-right">{{ rtrim(rtrim($linha->quantidade, '0'), '.') }}</td>
                        <td class="py-2 text-right">{{ number_format((float) $linha->preco_unitario, 2, ',', ' ') }}</td>
                        <td class="py-2 text-right">{{ rtrim(rtrim($linha->taxa_iva, '0'), '.') ?: '0' }}%</td>
                        <td class="py-2 text-right">{{ number_format((float) $linha->valor_total, 2, ',', ' ') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-4 flex justify-end">
            <div class="w-48 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Subtotal</span><span>{{ number_format((float) $nota->valor_sem_iva, 2, ',', ' ') }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">IVA</span><span>{{ number_format((float) $nota->valor_iva, 2, ',', ' ') }}</span></div>
                <div class="flex justify-between border-t border-slate-200 pt-1 font-semibold"><span>Total</span><span>{{ number_format((float) $nota->valor_total, 2, ',', ' ') }} {{ $nota->moeda }}</span></div>
            </div>
        </div>

        @if (config('faturacao.agt.ativo') && $nota->estaEmitido() && $nota->urlQrAgt())
            @php
                $qrImagem = \Modules\Faturacao\Support\QrCodeAgt::dataUri($nota->urlQrAgt());
            @endphp
            <div class="mt-6 flex items-center gap-4 border-t border-slate-200 pt-4">
                @if ($qrImagem)
                    <img src="{{ $qrImagem }}" alt="QR Code da AGT" width="175" height="175">
                @endif
                <p class="text-xs text-slate-500">Consulte este documento no portal da AGT: {{ $nota->urlQrAgt() }}</p>
            </div>
        @endif

        @if ($nota->tipo === 'credito' && $nota->estaEmitido())
            <section class="mt-8 border-t border-slate-200 pt-6">
                <h2 class="text-base font-semibold text-slate-900">Conhecimento do adquirente e prova</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Regista a resposta electrónica do adquirente ou, separadamente, a prova alternativa aplicável.
                    Estes eventos são permanentes e não alteram o estado de submissão à AGT.
                </p>

                @if ($nota->evidenciasAdquirente->isNotEmpty())
                    <ol class="mt-4 space-y-3">
                        @foreach ($nota->evidenciasAdquirente as $evento)
                            <li class="rounded-lg border border-slate-200 p-3 text-sm">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <strong>{{ $evento->tipo_evento === 'conhecimento_eletronico' ? 'Conhecimento electrónico' : 'Prova alternativa' }}</strong>
                                    <span class="text-xs text-slate-500">{{ $evento->created_at->format('d/m/Y H:i') }}</span>
                                <p class="mt-1 text-xs text-slate-500">Registado por: {{ $evento->registadoPor?->name ?? 'Utilizador #'.$evento->registado_por }}</p>
                                </div>
                                @if ($evento->estado_conhecimento)
                                    <p class="mt-1">Resposta: {{ ['V' => 'Confirmado', 'N' => 'Não confirmado', 'R' => 'Rejeitado'][$evento->estado_conhecimento] ?? $evento->estado_conhecimento }}</p>
                                @endif
                                <p class="text-slate-600">Método: {{ $evento->metodo }} · Ocorrido em: {{ $evento->ocorrido_em->format('d/m/Y H:i') }}</p>
                                @if ($evento->adquirente_nome)
                                    <p class="text-slate-600">Adquirente: {{ $evento->adquirente_nome }}@if($evento->adquirente_nif) — NIF {{ $evento->adquirente_nif }}@endif</p>
                                @endif
                                @if ($evento->referencia_externa)
                                    <p class="text-slate-600">Referência: {{ $evento->referencia_externa }}</p>
                                @endif
                                @if ($evento->observacao)
                                    <p class="mt-1 whitespace-pre-line text-slate-600">{{ $evento->observacao }}</p>
                                @endif
                                @if ($evento->ficheiro_caminho)
                                    <a class="mt-2 inline-block font-medium text-indigo-600 hover:text-indigo-500"
                                       href="{{ route('faturacao.notas.evidencias-adquirente.ficheiro', [$nota->id, $evento->id]) }}">
                                        Consultar anexo privado ({{ number_format($evento->ficheiro_tamanho / 1024, 1, ',', ' ') }} KB)
                                    </a>
                                    <p class="text-xs text-slate-400">SHA-256: {{ $evento->ficheiro_sha256 }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="mt-3 text-sm text-slate-500">Ainda não existem eventos registados.</p>
                @endif

                <form method="POST" enctype="multipart/form-data"
                      action="{{ route('faturacao.notas.evidencias-adquirente.store', $nota->id) }}"
                      class="mt-5 space-y-3 rounded-lg bg-slate-50 p-4">
                    @csrf
                    <h3 class="text-sm font-semibold text-slate-800">Adicionar evento</h3>
                    <div>
                        <label for="tipo_evento" class="block text-sm font-medium text-slate-700">Tipo de registo</label>
                        <select id="tipo_evento" name="tipo_evento" required class="mt-1 w-full rounded-md border-slate-300 text-sm">
                            <option value="conhecimento_eletronico">Conhecimento electrónico do adquirente</option>
                            <option value="prova_alternativa">Prova alternativa</option>
                        </select>
                    </div>
                    <div>
                        <label for="estado_conhecimento" class="block text-sm font-medium text-slate-700">Resposta electrónica (V/N/R; não preencher para prova alternativa)</label>
                        <select id="estado_conhecimento" name="estado_conhecimento" class="mt-1 w-full rounded-md border-slate-300 text-sm">
                            <option value="">—</option>
                            <option value="V">V — Confirmado</option>
                            <option value="N">N — Não confirmado</option>
                            <option value="R">R — Rejeitado</option>
                        </select>
                    </div>
                    <div>
                        <label for="metodo" class="block text-sm font-medium text-slate-700">Método / meio</label>
                        <input id="metodo" name="metodo" maxlength="40" required placeholder="Ex.: portal, email, documental" class="mt-1 w-full rounded-md border-slate-300 text-sm">
                    </div>
                    <div>
                        <label for="ocorrido_em" class="block text-sm font-medium text-slate-700">Data e hora do evento</label>
                        <input id="ocorrido_em" name="ocorrido_em" type="datetime-local" required value="{{ now()->format('Y-m-d\TH:i') }}" class="mt-1 w-full rounded-md border-slate-300 text-sm">
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label for="adquirente_nome" class="block text-sm font-medium text-slate-700">Nome do adquirente</label>
                            <input id="adquirente_nome" name="adquirente_nome" maxlength="180" class="mt-1 w-full rounded-md border-slate-300 text-sm">
                        </div>
                        <div>
                            <label for="adquirente_nif" class="block text-sm font-medium text-slate-700">NIF do adquirente</label>
                            <input id="adquirente_nif" name="adquirente_nif" maxlength="30" class="mt-1 w-full rounded-md border-slate-300 text-sm">
                        </div>
                    </div>
                    <div>
                        <label for="referencia_externa" class="block text-sm font-medium text-slate-700">Referência externa</label>
                        <input id="referencia_externa" name="referencia_externa" maxlength="180" class="mt-1 w-full rounded-md border-slate-300 text-sm">
                    </div>
                    <div>
                        <label for="observacao" class="block text-sm font-medium text-slate-700">Observação / descrição da prova</label>
                        <textarea id="observacao" name="observacao" rows="2" maxlength="4000" class="mt-1 w-full rounded-md border-slate-300 text-sm"></textarea>
                    </div>
                    <div>
                        <label for="ficheiro" class="block text-sm font-medium text-slate-700">Anexo (PDF, JPG ou PNG; máximo 10 MB)</label>
                        <input id="ficheiro" name="ficheiro" type="file" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full text-sm">
                    </div>
                    <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                        Registar evento permanente
                    </button>
                </form>
            </section>
        @endif

        @if ($nota->estado === 'rascunho')
            <form method="POST" action="{{ route('faturacao.notas.emitir', $nota->id) }}" class="mt-6">
                @csrf
                <button type="submit" class="w-full rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                    Emitir nota
                </button>
                <p class="mt-2 text-center text-xs text-slate-500">Depois de emitida, esta nota não pode ser alterada nem apagada.</p>
            </form>

            <div class="mt-4 flex items-center justify-end border-t border-slate-200 pt-4 text-sm">
                <form method="POST" action="{{ route('faturacao.notas.eliminar', $nota->id) }}"
                      data-confirmacao="Eliminar este rascunho? Esta ação não pode ser desfeita.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="font-medium text-red-600 hover:text-red-500">Eliminar rascunho</button>
                </form>
            </div>
        @else
            <div class="mt-6 rounded-lg bg-slate-50 border border-slate-200 p-4 font-mono text-xs text-slate-500">
                <p>Data/hora do sistema: {{ $nota->data_hora_sistema->format('Y-m-d H:i:s') }}</p>
                <p class="mt-1 break-all">Hash: {{ Str::limit($nota->hash, 60) }}</p>
                <p class="mt-1">Versão da chave: {{ $nota->chave_versao }}</p>
            </div>

            @include('faturacao::partials.estado-agt', ['documento' => $nota])
        @endif

        <p class="mt-6 text-sm"><a href="{{ route('faturacao.notas.index') }}" class="font-medium text-indigo-600 hover:text-indigo-500">← Notas de crédito e débito</a></p>
    </div>
@endsection
