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

                    if (str_starts_with($caminhoAntigo, $prefixoEmpresa)) {
                        continue;
                    }

                    if (str_starts_with($caminhoAntigo, 'atelier/empresas/')) {
                        Log::warning('Atelier: foto já associada a outro prefixo de empresa; migração ignorada', [
                            'foto_id' => $foto->id,
                            'empresa_id' => $foto->empresa_id,
                        ]);

                        continue;
                    }

                    // Só migrar o namespace histórico conhecido. Não copiar caminhos
                    // arbitrários da BD, absolutos ou com traversal.
                    if (
                        ! str_starts_with($caminhoAntigo, 'atelier/pedidos/')
                        || $caminhoAntigo === 'atelier/pedidos/'
                        || str_starts_with($caminhoAntigo, '/')
                        || preg_match('#(^|/)\.\.(/|$)#', $caminhoAntigo) === 1
                    ) {
                        Log::warning('Atelier: caminho de foto inválido; migração ignorada', [
                            'foto_id' => $foto->id,
                            'empresa_id' => $foto->empresa_id,
                        ]);

                        continue;
                    }

                    $novoCaminho = $prefixoEmpresa.$caminhoAntigo;

                    try {
                        if (! $privado->exists($novoCaminho)) {
                            $discoOrigem = $privado->exists($caminhoAntigo)
                                ? $privado
                                : ($legado->exists($caminhoAntigo) ? $legado : null);

                            if ($discoOrigem === null) {
                                Log::warning('Atelier: ficheiro de foto não encontrado durante isolamento por empresa', [
                                    'foto_id' => $foto->id,
                                    'empresa_id' => $foto->empresa_id,
                                ]);

                                continue;
                            }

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

                        DB::table('atelier_pedido_fotos')
                            ->where('id', $foto->id)
                            ->where('caminho', $caminhoAntigo)
                            ->update(['caminho' => $novoCaminho, 'updated_at' => now()]);
                    } catch (Throwable $e) {
                        Log::warning('Atelier: falha ao isolar foto por empresa; caminho antigo preservado', [
                            'foto_id' => $foto->id,
                            'empresa_id' => $foto->empresa_id,
                            'erro' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Não mover novamente para caminhos partilhados: as fotos são dados
        // pessoais e devem permanecer segregadas e privadas.
    }
};
