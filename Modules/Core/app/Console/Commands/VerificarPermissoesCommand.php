<?php

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Models\Empresa;
use Modules\Core\Services\RegistoEmpresaService;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Role;

class VerificarPermissoesCommand extends Command
{
    protected $signature = 'core:permissoes-verificar';

    protected $description = 'Só leitura: confirma que o papel Administrador de cada empresa tem as permissões do Core. Falha se alguma estiver por sincronizar.';

    public function handle(): int
    {
        $ids = Empresa::query()->orderBy('id')->pluck('id');

        if ($ids->isEmpty()) {
            $this->warn('Nenhuma empresa encontrada.');

            return self::SUCCESS;
        }

        $emFalta = [];

        foreach ($ids as $id) {
            $papel = Role::query()
                ->where('name', RegistoEmpresaService::PAPEL_ADMINISTRADOR)
                ->where('guard_name', 'web')
                ->where('empresa_id', $id)
                ->first();

            $tem = $papel ? $papel->permissions()->pluck('name')->all() : [];
            $faltam = array_values(array_diff(PapeisCore::PERMISSOES, $tem));

            if ($faltam !== []) {
                $emFalta[(int) $id] = $faltam;
            }
        }

        if ($emFalta === []) {
            $this->info("Todas as {$ids->count()} empresas têm as permissões do Core no papel Administrador.");

            return self::SUCCESS;
        }

        foreach ($emFalta as $id => $faltam) {
            $this->error("Empresa #{$id}: faltam ".implode(', ', $faltam).'.');
        }

        $this->line('Corre: php artisan core:permissoes-sincronizar');

        return self::FAILURE;
    }
}
