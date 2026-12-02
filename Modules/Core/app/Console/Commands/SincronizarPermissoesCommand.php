<?php

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Models\Empresa;
use Modules\Core\Support\PapeisCore;
use Throwable;

class SincronizarPermissoesCommand extends Command
{
    protected $signature = 'core:permissoes-sincronizar {--empresa= : ID de uma só empresa (omissão: todas)}';

    protected $description = 'Provisiona as permissões e papéis Administrador/Gestor/Operador de cada empresa (aditivo e idempotente; ignora empresas eliminadas)';

    public function handle(): int
    {
        $opcao = $this->option('empresa');

        if ($opcao !== null && (! ctype_digit((string) $opcao) || (int) $opcao < 1)) {
            $this->error('O ID da empresa tem de ser um inteiro positivo.');

            return self::FAILURE;
        }

        $ids = Empresa::query()
            ->when($opcao !== null, fn ($consulta) => $consulta->whereKey((int) $opcao))
            ->orderBy('id')
            ->pluck('id');

        if ($ids->isEmpty()) {
            $this->warn('Nenhuma empresa encontrada.');

            return self::SUCCESS;
        }

        $sincronizadas = 0;
        $falhas = 0;

        foreach ($ids as $id) {
            try {
                PapeisCore::provisionar((int) $id);
                $sincronizadas++;
            } catch (Throwable $e) {
                $falhas++;
                $this->error("Empresa #{$id}: {$e->getMessage()}");
            }
        }

        $this->info("Empresas sincronizadas: {$sincronizadas}. Falhas: {$falhas}.");

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
