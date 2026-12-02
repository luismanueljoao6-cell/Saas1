<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Log;
use Illuminate\\Support\\Facades\\Storage;

return new class extends Migration
{
    /**
     * Remove os originais do disco público apenas depois de confirmar que
     * todas as referências conhecidas têm cópias privadas íntegras.
     *
     * Ficheiros antigos sem referência na tabela são preservados em quarentena
     * no disco privado, nunca deixados publicados nem eliminados.
     */
    public function up(): void
    {
        $privado = Storage::disk('local');
        $publico = Storage::disk('public');
        $destinosPorOrigem = [];

        DB::table('atelier_pedido_fotos as fotos')
            ->join('atelier_pedidos as pedidos', 'pedidos.id', '=', 'fotos.pedido_id')
            ->select(['fotos.id as foto_id', 'fotos.caminho', 'pedidos.empresa_id'])
            ->orderBy('fotos.id')
            ->chunkById(100, function ($fotos) use (&$destinosPorOrigem): void {
                foreach ($fotos as $foto) {
                    $caminho = (string) $foto->caminho;
                    $prefixo = 'atelier/empresas/'.(int) $foto->empresa_id.'/pedidos/';

                    if (str_starts_with($caminho, 'atelier/pedidos/')) {
                        throw new RuntimeException(
                            'A foto '.$foto->foto_id.' ainda aponta para o caminho público legado; a migração de isolamento não foi concluída.'
                        );
                    }

                    if (! str_starts_with($caminho, $prefixo)) {
                        continue;
                    }

                    $origem = substr($caminho, strlen($prefixo));

                    // Só os caminhos criados pela migração anterior representam
                    // uma origem pública conhecida. Uploads novos são ignorados.
                    if (! str_starts_with($origem, 'atelier/pedidos/')) {
                        continue;
                    }

                    if (
                        $origem === 'atelier/pedidos/'
                        || str_starts_with($origem, '/')
                        || preg_match('#(^|/)\\.\\.(/|$)#', $origem) === 1
                    ) {
                        throw new RuntimeException('A foto '.$foto->foto_id.' tem uma origem legada inválida.');
                    }

                    $destinosPorOrigem[$origem][] = $caminho;
                }
            }, 'fotos.id', 'foto_id');

        foreach ($destinosPorOrigem as $origem => $destinos) {
            if (DB::table('atelier_pedido_fotos')->where('caminho', $origem)->exists()) {
                throw new RuntimeException('Ainda existem referências por migrar para '.$origem.'.');
            }

            foreach (array_unique($destinos) as $destino) {
                if (! $privado->exists($destino)) {
                    throw new RuntimeException('A cópia privada '.$destino.' não existe; o original público foi preservado.');
                }

                $checksumDestino = $this->checksum($privado, $destino);

                foreach ([$privado, $publico] as $discoOrigem) {
                    if ($discoOrigem->exists($origem) && $this->checksum($discoOrigem, $origem) !== $checksumDestino) {
                        throw new RuntimeException('O original '.$origem.' não corresponde à cópia privada '.$destino.'; requer reconciliação manual.');
                    }
                }
            }

            // A remoção só acontece depois de validar todas as cópias privadas
            // associadas ao mesmo caminho legado (incluindo referências de várias empresas).
            foreach ([$privado, $publico] as $discoOrigem) {
                if ($discoOrigem->exists($origem) && ! $discoOrigem->delete($origem)) {
                    throw new RuntimeException('Não foi possível remover o original legado '.$origem.'.');
                }
            }
        }

        // Ficheiros públicos sem registo associado também não devem continuar
        // expostos. Preservá-los em quarentena privada permite recuperação manual.
        foreach ($publico->allFiles('atelier/pedidos') as $origem) {
            if (DB::table('atelier_pedido_fotos')->where('caminho', $origem)->exists()) {
                throw new RuntimeException('O ficheiro público '.$origem.' ainda tem referências legadas.');
            }

            if (
                ! str_starts_with($origem, 'atelier/pedidos/')
                || str_starts_with($origem, '/')
                || preg_match('#(^|/)\\.\\.(/|$)#', $origem) === 1
            ) {
                throw new RuntimeException('Foi encontrado um caminho público legado inválido.');
            }

            $quarentena = 'atelier/legado-sem-referencia/'.$origem;
            $checksumOrigem = $this->checksum($publico, $origem);

            if (! $privado->exists($quarentena)) {
                $stream = $publico->readStream($origem);

                if (! is_resource($stream)) {
                    throw new RuntimeException('Não foi possível ler o ficheiro legado '.$origem.'.');
                }

                try {
                    $gravado = $privado->writeStream($quarentena, $stream);
                } finally {
                    fclose($stream);
                }

                if (! $gravado || ! $privado->exists($quarentena)) {
                    throw new RuntimeException('Não foi possível preservar em quarentena o ficheiro '.$origem.'.');
                }
            }

            if ($this->checksum($privado, $quarentena) !== $checksumOrigem) {
                throw new RuntimeException('A cópia de quarentena de '.$origem.' não corresponde ao original.');
            }

            if (! $publico->delete($origem)) {
                throw new RuntimeException('Não foi possível retirar da área pública o ficheiro '.$origem.'.');
            }
        }

        Log::info('Atelier: originais públicos de fotografias migrados para armazenamento privado ou quarentena.');
    }

    private function checksum($disco, string $caminho): string
    {
        $stream = $disco->readStream($caminho);

        if (! is_resource($stream)) {
            throw new RuntimeException('Não foi possível ler o ficheiro '.$caminho.' para validar o checksum.');
        }

        try {
            $contexto = hash_init('sha256');
            hash_update_stream($contexto, $stream);

            return hash_final($contexto);
        } finally {
            fclose($stream);
        }
    }

    public function down(): void
    {
        // Não republicar fotografias pessoais durante rollback.
    }
};
