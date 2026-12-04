<?php

namespace Modules\Faturacao\Support;

use Modules\Core\Models\Empresa;
use Modules\Core\Services\RegistoEmpresaService;
use Modules\Core\Support\Servico;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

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
                ->get()
                ->each(fn (Role $papel) => self::atribuirAcessoBaseAoPapel($papel));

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

    /**
     * Mantém o acesso base nos papéis criados posteriormente pelos módulos.
     * Papéis especializados continuam excluídos; Administrador conserva o
     * acesso por possuir também a permissão atribuída ao seu próprio papel.
     */
    public static function atribuirAcessoBaseAoPapel(Role $papel): void
    {
        if (
            ! $papel->empresa_id
            || $papel->guard_name !== 'web'
            || in_array($papel->name, ['Costureira', 'Engenheiro'], true)
        ) {
            return;
        }

        $registrar = app(PermissionRegistrar::class);
        $equipaAnterior = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId((int) $papel->empresa_id);
            $registrar->forgetCachedPermissions();

            $acesso = Permission::query()
                ->where('name', self::ACESSO)
                ->where('guard_name', 'web')
                ->first();

            if ($acesso !== null) {
                $papel->givePermissionTo($acesso);
            } else {
                // Testes, comandos e integrações podem criar papéis diretamente.
                // Se a empresa já aderiu à Faturação, garantir o catálogo antes
                // de concluir a criação do papel; nunca ativar permissões num
                // tenant que não tenha o serviço ativo.
                $empresa = Empresa::query()->find((int) $papel->empresa_id);

                if ($empresa?->temServico(Servico::Faturacao)) {
                    self::provisionar((int) $papel->empresa_id);
                }
            }
        } finally {
            $registrar->setPermissionsTeamId($equipaAnterior);
            $registrar->forgetCachedPermissions();
        }
    }
}
