<?php

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Models\Empresa;
use Modules\Core\Services\RegistoEmpresaService;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class VerificarPermissoesCommand extends Command
{
    protected $signature = 'core:permissoes-verificar';

    protected $description = 'Só leitura: confirma as permissões Core dos papéis Administrador, Gestor e Operador de cada empresa.';

    public function handle(): int
    {
        $ids = Empresa::query()->orderBy('id')->pluck('id');

        if ($ids->isEmpty()) {
            $this->warn('Nenhuma empresa encontrada.');

            return self::SUCCESS;
        }

        $registrar = app(PermissionRegistrar::class);
        $equipaAnterior = $registrar->getPermissionsTeamId();
        $emFalta = [];

        try {
            foreach ($ids as $id) {
                // O Spatie aplica o team scope também a Role::query().
                // Sem definir a equipa, um comando CLI iniciado com team=null
                // não encontra os papéis que pertencem às empresas.
                $registrar->setPermissionsTeamId((int) $id);
                $registrar->forgetCachedPermissions();

                $papelAdmin = Role::query()
                    ->where('name', RegistoEmpresaService::PAPEL_ADMINISTRADOR)
                    ->where('guard_name', 'web')
                    ->where('empresa_id', $id)
                    ->first();
                $papelGestor = Role::query()
                    ->where('name', 'Gestor')
                    ->where('guard_name', 'web')
                    ->where('empresa_id', $id)
                    ->first();
                $papelOperador = Role::query()
                    ->where('name', 'Operador')
                    ->where('guard_name', 'web')
                    ->where('empresa_id', $id)
                    ->first();

                $faltas = [];
                $permissoesAdmin = $papelAdmin?->permissions()->pluck('name')->all() ?? [];
                $permissoesGestor = $papelGestor?->permissions()->pluck('name')->all() ?? [];
                $permissoesOperador = $papelOperador?->permissions()->pluck('name')->all() ?? [];

                if ($papelAdmin === null) {
                    $faltas[] = 'papel Administrador inexistente';
                } else {
                    $emFaltaAdmin = array_values(array_diff(PapeisCore::PERMISSOES, $permissoesAdmin));
                    if ($emFaltaAdmin !== []) {
                        $faltas[] = 'Administrador: faltam '.implode(', ', $emFaltaAdmin);
                    }
                }

                if ($papelGestor === null) {
                    $faltas[] = 'papel Gestor inexistente';
                } else {
                    $emFaltaGestor = array_values(array_diff(PapeisCore::PERMISSOES_GESTOR, $permissoesGestor));
                    $reservadasGestor = array_values(array_intersect(PapeisCore::PERMISSOES_RESERVADAS, $permissoesGestor));

                    if ($emFaltaGestor !== []) {
                        $faltas[] = 'Gestor: faltam '.implode(', ', $emFaltaGestor);
                    }
                    if ($reservadasGestor !== []) {
                        $faltas[] = 'Gestor: capacidades reservadas indevidas '.implode(', ', $reservadasGestor);
                    }
                }

                if ($papelOperador === null) {
                    $faltas[] = 'papel Operador inexistente';
                } else {
                    $emFaltaOperador = array_values(array_diff(PapeisCore::PERMISSOES_OPERADOR, $permissoesOperador));
                    $indevidasOperador = array_values(array_diff(
                        array_intersect(PapeisCore::PERMISSOES, $permissoesOperador),
                        PapeisCore::PERMISSOES_OPERADOR,
                    ));
                    if ($emFaltaOperador !== []) {
                        $faltas[] = 'Operador: faltam '.implode(', ', $emFaltaOperador);
                    }
                    if ($indevidasOperador !== []) {
                        $faltas[] = 'Operador: permissões Core de gestão indevidas '.implode(', ', $indevidasOperador);
                    }
                }

                if ($faltas !== []) {
                    $emFalta[(int) $id] = $faltas;
                }
            }
        } finally {
            // O comando é só de leitura e nunca deve contaminar o contexto
            // do chamador, sobretudo em testes, workers e comandos encadeados.
            $registrar->setPermissionsTeamId($equipaAnterior);
            $registrar->forgetCachedPermissions();
        }

        if ($emFalta === []) {
            $this->info("Todas as {$ids->count()} empresas têm os papéis Administrador, Gestor e Operador provisionados com os limites Core esperados.");

            return self::SUCCESS;
        }

        foreach ($emFalta as $id => $faltam) {
            $this->error("Empresa #{$id}: faltam ".implode(', ', $faltam).'.');
        }

        $this->line('Corre: php artisan core:permissoes-sincronizar');

        return self::FAILURE;
    }
}
