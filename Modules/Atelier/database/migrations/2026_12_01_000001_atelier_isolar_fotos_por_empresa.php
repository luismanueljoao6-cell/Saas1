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
                        throw new RuntimeException(
                            'A foto '.$foto->id.' está associada a um prefixo de outra empresa.'
                        );
                    }

                    // Só migrar o namespace histórico conhecido. Não copiar caminhos
                    // arbitrários da BD, absolutos ou com traversal.
                    if (
                        ! str_starts_with($caminhoAntigo, 'atelier/pedidos/')
                        || $caminhoAntigo === 'atelier/pedidos/'
                        || str_starts_with($caminhoAntigo, '/')
                        || preg_match('#(^|/)\.\.(/|$)#', $caminhoAntigo) === 1
                    ) {
                        throw new RuntimeException(
                            'A foto '.$foto->id.' tem um caminho fora do namespace histórico permitido.'
                        );
                    }

                    $novoCaminho = $prefixoEmpresa.$caminhoAntigo;

                    try {
                        if (! $privado->exists($novoCaminho)) {
                            $discoOrigem = $privado->exists($caminhoAntigo)
                                ? $privado
                                : ($legado->exists($caminhoAntigo) ? $legado : null);

                            if ($discoOrigem === null) {
                                throw new RuntimeException(
                                    'O ficheiro da foto '.$foto->id.' não existe em nenhum dos discos esperados.'
                                );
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

    public function down(): void
    {
        // Não mover novamente para caminhos partilhados: as fotos são dados
        // pessoais e devem permanecer segregadas e privadas.
    }
};
