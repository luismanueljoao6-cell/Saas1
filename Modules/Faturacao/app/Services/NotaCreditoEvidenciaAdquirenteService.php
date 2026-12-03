<?php

namespace Modules\Faturacao\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Faturacao\Models\NotaCreditoDebito;
use Modules\Faturacao\Models\NotaCreditoEvidenciaAdquirente;
use RuntimeException;
use Throwable;

class NotaCreditoEvidenciaAdquirenteService
{
    /**
     * Regista um novo evento; eventos existentes nunca são actualizados.
     *
     * @param array<string, mixed> $dados
     */
    public function registar(
        NotaCreditoDebito $nota,
        array $dados,
        ?UploadedFile $ficheiro,
        int $utilizadorId,
    ): NotaCreditoEvidenciaAdquirente {
        if ($nota->tipo !== 'credito' || ! $nota->estaEmitido()) {
            throw new \DomainException('O conhecimento do adquirente só pode ser registado numa nota de crédito emitida.');
        }

        if (
            ($dados['tipo_evento'] === 'conhecimento_eletronico' && ! in_array($dados['estado_conhecimento'] ?? null, ['V', 'N', 'R'], true))
            || ($dados['tipo_evento'] === 'prova_alternativa' && ($dados['estado_conhecimento'] ?? null) !== null)
        ) {
            throw new \InvalidArgumentException('A resposta V/N/R só se aplica ao conhecimento electrónico; a prova alternativa é registada separadamente.');
        }

        $caminho = null;

        try {
            return DB::transaction(function () use ($nota, $dados, $ficheiro, $utilizadorId, &$caminho) {
                $metadados = [];

                if ($ficheiro !== null) {
                    $nome = Str::uuid()->toString().'.'.$ficheiro->extension();
                    $caminho = 'notas-credito/'.$nota->empresa_id.'/'.$nota->id.'/'.$nome;

                    if (! $ficheiro->storeAs(dirname($caminho), basename($caminho), 'local')) {
                        throw new RuntimeException('Não foi possível guardar o anexo privado.');
                    }

                    $metadados = [
                        'ficheiro_caminho' => $caminho,
                        'ficheiro_nome' => mb_substr($ficheiro->getClientOriginalName(), 0, 255),
                        'ficheiro_mime' => (string) $ficheiro->getMimeType(),
                        'ficheiro_tamanho' => (int) $ficheiro->getSize(),
                        'ficheiro_sha256' => hash_file('sha256', $ficheiro->getRealPath()),
                    ];
                }

                return NotaCreditoEvidenciaAdquirente::create([
                    'empresa_id' => $nota->empresa_id,
                    'nota_credito_debito_id' => $nota->id,
                    'tipo_evento' => $dados['tipo_evento'],
                    'estado_conhecimento' => $dados['estado_conhecimento'] ?? null,
                    'metodo' => $dados['metodo'],
                    'ocorrido_em' => $dados['ocorrido_em'],
                    'adquirente_nome' => $dados['adquirente_nome'] ?? null,
                    'adquirente_nif' => $dados['adquirente_nif'] ?? null,
                    'referencia_externa' => $dados['referencia_externa'] ?? null,
                    'observacao' => $dados['observacao'] ?? null,
                    'registado_por' => $utilizadorId,
                    ...$metadados,
                ]);
            });
        } catch (Throwable $e) {
            if ($caminho !== null) {
                Storage::disk('local')->delete($caminho);
            }

            throw $e;
        }
    }
}
