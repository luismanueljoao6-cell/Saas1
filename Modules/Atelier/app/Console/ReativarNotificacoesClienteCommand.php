<?php

namespace Modules\Atelier\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReativarNotificacoesClienteCommand extends Command
{
    protected $signature = 'atelier:reativar-notificacoes-cliente {empresa : ID da empresa} {cliente : ID do cliente} {--force : Não pede confirmação}';

    protected $description = 'Reativa notificações do Atelier para um cliente após confirmação explícita.';

    public function handle(): int
    {
        $empresaId = (int) $this->argument('empresa');
        $clienteId = (int) $this->argument('cliente');

        if (! $this->option('force') && ! $this->confirm('Reativar notificações do Atelier para este cliente?')) {
            $this->info('Nada foi alterado.');

            return self::FAILURE;
        }

        $removidos = DB::transaction(function () use ($empresaId, $clienteId): int {
            $cliente = DB::table('clientes')
                ->where('empresa_id', $empresaId)
                ->where('id', $clienteId)
                ->lockForUpdate()
                ->first();

            if (! $cliente) {
                $this->error('Cliente não encontrado nesta empresa.');

                return -1;
            }

            return DB::table('atelier_notificacoes_bloqueios')
                ->where('empresa_id', $empresaId)
                ->where('cliente_id', $clienteId)
                ->delete();
        });

        if ($removidos < 0) {
            return self::FAILURE;
        }

        if ($removidos === 0) {
            $this->info('O cliente não tinha bloqueio de notificações.');

            return self::SUCCESS;
        }

        $this->info('Notificações do Atelier reativadas explicitamente para este cliente.');

        return self::SUCCESS;
    }
}
