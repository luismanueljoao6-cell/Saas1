<?php

namespace Modules\Atelier\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Atelier\Services\Notificacoes\DadosNotificacaoCliente;
use Modules\Core\Models\NotificationOutbox;
use RuntimeException;

/**
 * Direito de eliminação (Lei n.º 22/11) dos dados que SÓ o módulo Atelier
 * guarda sobre um cliente: medidas corporais, ficha de CRM/consentimento,
 * fotos dos pedidos, registos de campanhas e notificações do Atelier.
 *
 * NÃO apaga o cliente, os pedidos, faturas nem recibos: os documentos
 * fiscais têm de ser conservados durante o prazo legal. Só depois de
 * esse prazo (e com validação do contabilista) se deve anonimizar o
 * cliente no módulo Faturação.
 *
 *   php artisan atelier:eliminar-dados-cliente {empresa_id} {cliente_id} [--force]
 */
class EliminarDadosClienteCommand extends Command
{
    protected $signature = 'atelier:eliminar-dados-cliente {empresa : ID da empresa} {cliente : ID do cliente} {--force : Não pede confirmação}';

    protected $description = 'Elimina dados do Atelier e notificações associadas a um cliente, mantendo documentos fiscais.';

    public function handle(): int
    {
        $empresaId = (int) $this->argument('empresa');
        $clienteId = (int) $this->argument('cliente');

        $cliente = DB::table('clientes')->where('empresa_id', $empresaId)->where('id', $clienteId)->first();

        if (! $cliente) {
            $this->error('Cliente não encontrado nesta empresa.');

            return self::FAILURE;
        }

        $this->warn('Vão ser eliminados, de forma irreversível: medidas, ficha de CRM/consentimento, fotos dos pedidos, registos de campanhas e notificações.');
        $this->warn('As notificações automáticas do Atelier ficarão bloqueadas para este cliente até reativação explícita.');
        $this->line('Ficam intactos o cliente, os pedidos, as faturas e os recibos (retenção fiscal).');

        if (! $this->option('force') && ! $this->confirm('Continuar?')) {
            $this->info('Nada foi alterado.');

            return self::FAILURE;
        }

        $pedidoIds = collect();
        $caminhosFotos = collect();

        try {
            DB::transaction(function () use ($empresaId, $clienteId, &$pedidoIds, &$caminhosFotos): void {
                // Serializa a eliminação com qualquer emissão de Outbox deste cliente.
                $clienteBloqueio = DB::table('clientes')
                    ->where('empresa_id', $empresaId)
                    ->where('id', $clienteId)
                    ->lockForUpdate()
                    ->first();

                if (! $clienteBloqueio) {
                    throw new RuntimeException('Cliente deixou de existir nesta empresa.');
                }

                // Ler os registos só depois de bloquear o cliente. Assim, a
                // eliminação não trabalha com IDs/fotos recolhidos antes da
                // serialização com os emissores da Outbox.
                $pedidoIds = DB::table('atelier_pedidos')
                    ->where('empresa_id', $empresaId)
                    ->where('cliente_id', $clienteId)
                    ->pluck('id');

                $caminhosFotos = DB::table('atelier_pedido_fotos')
                    ->whereIn('pedido_id', $pedidoIds)
                    ->pluck('caminho');

                $campanhaIds = DB::table('atelier_campanhas')
                    ->where('empresa_id', $empresaId)
                    ->pluck('id');

                // O bloqueio é durável e só pode ser removido por ação explícita.
                DB::table('atelier_notificacoes_bloqueios')->insertOrIgnore([
                    'empresa_id' => $empresaId,
                    'cliente_id' => $clienteId,
                    'motivo' => 'dados_cliente_eliminados',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $idsNotificacoes = app(DadosNotificacaoCliente::class)->ids(
                    $empresaId,
                    $clienteId,
                    $pedidoIds,
                    $campanhaIds,
                );

                $notificacoes = NotificationOutbox::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->whereIn('id', $idsNotificacoes)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($notificacoes->contains(fn (NotificationOutbox $notificacao): bool => $notificacao->status === NotificationOutbox::STATUS_PROCESSING || $notificacao->locked_at !== null
                )) {
                    throw new RuntimeException(
                        'Existem notificações deste cliente em processamento. Aguarde o worker terminar e repita a operação.'
                    );
                }

                DB::table('atelier_pedidos')->whereIn('id', $pedidoIds)->update(['medida_id' => null]);
                DB::table('atelier_pedido_fotos')->whereIn('pedido_id', $pedidoIds)->delete();
                DB::table('atelier_medidas')->where('empresa_id', $empresaId)->where('cliente_id', $clienteId)->delete();
                DB::table('atelier_clientes_crm')->where('empresa_id', $empresaId)->where('cliente_id', $clienteId)->delete();
                DB::table('atelier_campanha_envios')
                    ->where('cliente_id', $clienteId)
                    ->whereIn('campanha_id', $campanhaIds)
                    ->delete();

                NotificationOutbox::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->whereIn('id', $notificacoes->pluck('id'))
                    ->delete();
            });
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($caminhosFotos as $caminho) {
            $caminho = (string) $caminho;
            $prefixoEmpresa = 'atelier/empresas/'.$empresaId.'/pedidos/';
            $caminhoLegado = str_starts_with($caminho, 'atelier/pedidos/');

            // A eliminação nunca pode transformar um valor da BD num caminho
            // arbitrário do disco nem tocar no prefixo de outra empresa.
            if (
                $caminho === ''
                || str_starts_with($caminho, '/')
                || preg_match('#(^|/)\\.\\.(/|$)#', $caminho) === 1
                || (! str_starts_with($caminho, $prefixoEmpresa) && ! $caminhoLegado)
            ) {
                $this->warn('Caminho de foto ignorado por não pertencer ao espaço privado do Atelier.');

                continue;
            }

            // Os caminhos legados podem ainda estar referenciados por outro
            // pedido/empresa. Só apagar quando nenhuma linha restante os utiliza.
            if (DB::table('atelier_pedido_fotos')->where('caminho', $caminho)->exists()) {
                $this->warn('Foto preservada porque o caminho ainda está associado a outro registo.');

                continue;
            }

            Storage::disk('local')->delete($caminho);
            Storage::disk('public')->delete($caminho);
        }

        $this->info('Dados eliminados.');

        return self::SUCCESS;
    }
}
