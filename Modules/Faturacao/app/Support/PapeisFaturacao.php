<?php

namespace Modules\\Faturacao\\Support;

use Modules\\Core\\Services\\RegistoEmpresaService;
use Spatie\\Permission\\Models\\Permission;
use Spatie\\Permission\\Models\\Role;
use Spatie\\Permission\\PermissionRegistrar;

/**
 * Catálogo de capacidades da Faturação, provisionado por empresa.
 *
 * A atribuição é aditiva: não remove permissões personalizadas nem altera
 * papéis de outros módulos. O acesso base mantém-se nos papéis existentes,
 * exceto Costureira e Engenheiro; as operações fiscais ficam reservadas
 * ao Administrador.
 */
final class PapeisFaturacao
{
    public const ACESSO = 'faturacao.acesso';

    public const COMPRAS_GERIR = 'faturacao.compras.gerir';

    public const STOCK_GERIR = 'faturacao.stock.gerir';

    public const FISCAL_GERIR = 'faturacao.fiscal.gerir';

    public const PERMISSOES = [
        self::ACESSO,
        self::COMPRAS_GERIR,
        self::STOCK_GERIR,
        self::FISCAL_GERIR,
    ];

    public static function provisionar(int $empresaId): void
    {
        $registrar = app(PermissionRegistrar::class);
        $equipaAnterior = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($empresaId);
            $registrar->forgetCachedPermissions();

            $permissoes = collect(self::PERMISSOES)->map(
                fn (string $nome) => Permission::firstOrCreate([
                    'name' => $nome,
                    'guard_name' => 'web',
                ])
            );

            Role::query()
                ->where('empresa_id', $empresaId)
                ->where('guard_name', 'web')
                ->whereNotIn('name', ['Costureira', 'Engenheiro'])
                ->get()
                ->each(fn (Role $papel) => $papel->givePermissionTo(self::ACESSO));

            $administrador = Role::firstOrCreate([
                'name' => RegistoEmpresaService::PAPEL_ADMINISTRADOR,
                'guard_name' => 'web',
                'empresa_id' => $empresaId,
            ]);

            $administrador->givePermissionTo($permissoes);
        } finally {
            $registrar->setPermissionsTeamId($equipaAnterior);
            $registrar->forgetCachedPermissions();
        }
    }
}
