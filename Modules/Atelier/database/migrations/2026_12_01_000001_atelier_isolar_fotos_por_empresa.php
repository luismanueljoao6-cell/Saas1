<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Copia fotos privadas existentes para um prefixo físico por empresa.
     * O caminho na BD só muda depois de a cópia ser confirmada. Os ficheiros
     * antigos não são apagados nesta migração, permitindo rollback operacional
     * e recuperação manual em caso de problemas.
     */
    public function up(): void
    {
        $privado = Storage::disk('local');
        $legado = Storage::disk('public');

        DB::table('atelier_pedido_fotos as fotos')
            ->join('atelier_pedidos as pedidos', 'pedidos.id', '=', 'fotos.pedido_id')
            ->select([
                'fotos.id',
                'fotos.caminho',
                'pedidos.empresa_id',
            ])
            ->orderBy('fotos.id')
            ->chunk(100, function ($fotos) use ($privado, $legado): void {
                foreach ($fotos as $foto) {
                    $caminhoAntigo = (string) $foto->caminho;
                    $prefixoEmpresa = 'atelier/empresas/'.(int) $foto->empresa_id.'/pedidos/';

                    // Validar o caminho antes de qualquer atalho de idempotência.
                    // Um prefixo correto não torna seguro um caminho com traversal.
                    if (
                        $caminhoAntigo === ''
                        || str_starts_with($caminhoAntigo, '/')
                        || preg_match('#(^|/)\\.\\.(/|$)#', $caminhoAntigo) === 1
                    ) {
                        throw new RuntimeException(
                            'A foto '.$foto->id.' tem um caminho vazio, absoluto ou com traversal.'
                        );
                    }

                    if (str_starts_with($caminhoAntigo, 'atelier/empresas/')) {
                        if (! str_starts_with($caminhoAntigo, $prefixoEmpresa)) {
                            throw new RuntimeException(
                                'A foto '.$foto->id.' está associada a um prefixo de outra empresa.'
                            );
                        }

                        // Uma execução anterior só é considerada concluída se o
                        // destino privado ainda existir. Não aceitar caminhos órfãos.
                        if ($caminhoAntigo === $prefixoEmpresa || ! $privado->exists($caminhoAntigo)) {
                            throw new RuntimeException(
                                'A foto '.$foto->id.' já aponta para um caminho privado sem ficheiro.'
                            );
                        }

                        continue;
                    }

                    // Só migrar o namespace histórico conhecido.
                    if (
                        ! str_starts_with($caminhoAntigo, 'atelier/pedidos/')
                        || $caminhoAntigo === 'atelier/pedidos/'
                    ) {
                        throw new RuntimeException(
                            'A foto '.$foto->id.' tem um caminho fora do namespace histórico permitido.'
                        );
                    }

                    $novoCaminho = $prefixoEmpresa.$caminhoAntigo;

                    try {
                        $discoOrigem = $privado->exists($caminhoAntigo)
                            ? $privado
                            : ($legado->exists($caminhoAntigo) ? $legado : null);

                        if ($discoOrigem === null) {
                            throw new RuntimeException(
                                'O ficheiro da foto '.$foto->id.' não existe em nenhum dos discos esperados.'
                            );
                        }

                        $checksumOrigem = $this->checksum($discoOrigem, $caminhoAntigo);

                        if (! $privado->exists($novoCaminho)) {
                            $stream = $discoOrigem->readStream($caminhoAntigo);

                            if (! is_resource($stream)) {
                                throw new RuntimeException('Não foi possível abrir o ficheiro de origem.');
                            }

                            try {
                                $gravado = $privado->writeStream($novoCaminho, $stream);
                            } finally {
                                fclose($stream);
                            }

                            if (! $gravado || ! $privado->exists($novoCaminho)) {
                                throw new RuntimeException('A cópia privada não foi confirmada.');
                            }
                        }

                        // Também valida destinos deixados por uma execução interrompida:
                        // um ficheiro parcial nunca pode ser aceite só porque existe.
                        if ($this->checksum($privado, $novoCaminho) !== $checksumOrigem) {
                            throw new RuntimeException(
                                'A cópia privada da foto '.$foto->id.' não corresponde ao ficheiro de origem.'
                            );
                        }

                        $atualizados = DB::table('atelier_pedido_fotos')
                            ->where('id', $foto->id)
                            ->where('caminho', $caminhoAntigo)
                            ->update(['caminho' => $novoCaminho, 'updated_at' => now()]);

                        // Uma execução concorrente pode ter atualizado a mesma foto.
                        // Só aceitar zero linhas afetadas se a BD já apontar para o
                        // destino exato que acabámos de validar por checksum.
                        if ($atualizados !== 1) {
                            $caminhoAtual = DB::table('atelier_pedido_fotos')
                                ->where('id', $foto->id)
                                ->value('caminho');

                            if ($caminhoAtual !== $novoCaminho) {
                                throw new RuntimeException(
                                    'O caminho da foto '.$foto->id.' não foi atualizado para o destino validado.'
                                );
                            }
                        }
                    } catch (Throwable $e) {
                        Log::error('Atelier: falha ao isolar foto por empresa; migração interrompida e caminho antigo preservado', [
                            'foto_id' => $foto->id,
                            'empresa_id' => $foto->empresa_id,
                            'erro' => $e->getMessage(),
                        ]);

                        throw $e;
                    }
                }
            });
    }

    /**
     * Calcula SHA-256 por stream para validar cópias sem carregar fotos grandes
     * integralmente na memória.
     */
    private function checksum($disco, string $caminho): string
    {
        $stream = $disco->readStream($caminho);

        if (! is_resource($stream)) {
            throw new RuntimeException('Não foi possível ler o ficheiro para validação.');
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
        // Não mover novamente para caminhos partilhados: as fotos são dados
        // pessoais e devem permanecer segregadas e privadas.
    }
};
