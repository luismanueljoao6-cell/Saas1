<?php

namespace Modules\Core\Support;

use Modules\Core\Services\RegistoEmpresaService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Catálogo de permissões do Core e o papel Administrador de cada empresa.
 *
 * As permissões do Spatie com Teams são globais; quem as tem é decidido pelo
 * papel DE CADA EMPRESA (roles.empresa_id), por isso uma permissão dada ao
 * Administrador da empresa A nunca vale na empresa B.
 *
 * O provisionamento é ADITIVO e idempotente (givePermissionTo): nunca retira
 * permissões, para não apagar as de outros módulos nem as que o administrador
 * tenha personalizado.
 */
final class PapeisCore
{
    public const EMPRESA_GERIR = 'core.empresa.gerir';

    public const SERVICOS_GERIR = 'core.servicos.gerir';

    public const UTILIZADORES_VER = 'core.utilizadores.ver';

    public const UTILIZADORES_CONVIDAR = 'core.utilizadores.convidar';

    public const UTILIZADORES_GERIR = 'core.utilizadores.gerir';

    public const UTILIZADORES_2FA_REPOR = 'core.utilizadores.2fa.repor';

    public const UTILIZADORES_PERMISSOES_DELEGAR = 'core.utilizadores.permissoes.delegar';

    /**
     * Capacidades de controlo que podem ser provisionadas em papéis de
     * confiança, mas nunca concedidas individualmente.
     */
    public const PERMISSOES_NAO_DELEGAVEIS = [
        self::UTILIZADORES_PERMISSOES_DELEGAR,
    ];

    public const PERMISSOES_DELEGAVEIS = [
        self::UTILIZADORES_VER,
        self::UTILIZADORES_CONVIDAR,
        self::UTILIZADORES_GERIR,
    ];

    public const PERMISSOES_GESTOR = [
        self::UTILIZADORES_VER,
        self::UTILIZADORES_CONVIDAR,
        self::UTILIZADORES_GERIR,
        self::UTILIZADORES_PERMISSOES_DELEGAR,
    ];

    public const PERMISSOES_OPERADOR = [];

    public const PERMISSOES_POR_PAPEL = [
        'Gestor' => self::PERMISSOES_GESTOR,
        // O Operador não recebe acesso à lista por defeito, mas o Gestor pode
        // delegar consulta quando existir uma necessidade operacional justificada.
        'Operador' => [self::UTILIZADORES_VER],
        'Utilizador' => [self::UTILIZADORES_VER],
    ];

    public const PERMISSOES_RESERVADAS = [
        self::EMPRESA_GERIR,
        self::SERVICOS_GERIR,
        self::UTILIZADORES_2FA_REPOR,
    ];

    public const PERMISSOES = [
        self::EMPRESA_GERIR,
        self::SERVICOS_GERIR,
        self::UTILIZADORES_VER,
        self::UTILIZADORES_CONVIDAR,
        self::UTILIZADORES_GERIR,
        self::UTILIZADORES_2FA_REPOR,
        self::UTILIZADORES_PERMISSOES_DELEGAR,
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

            // 'empresa_id' explícito: sem ele o firstOrCreate procuraria o papel
            // pelo nome em TODAS as empresas e reutilizaria o de outra.
            $papel = Role::firstOrCreate([
                'name' => RegistoEmpresaService::PAPEL_ADMINISTRADOR,
                'guard_name' => 'web',
                'empresa_id' => $empresaId,
            ]);

            $papel->givePermissionTo($permissoes);

            // Papéis operacionais disponíveis por empresa. O Gestor recebe
            // apenas gestão operacional e delegação limitada; nunca capacidades reservadas.
            $gestor = Role::firstOrCreate([
                'name' => 'Gestor',
                'guard_name' => 'web',
                'empresa_id' => $empresaId,
            ]);
            $gestor->givePermissionTo(self::PERMISSOES_GESTOR);

            $operador = Role::firstOrCreate([
                'name' => 'Operador',
                'guard_name' => 'web',
                'empresa_id' => $empresaId,
            ]);
        } finally {
            // Nunca deixa a equipa/cache desta empresa "vazar" para o chamador.
            $registrar->setPermissionsTeamId($equipaAnterior);
            $registrar->forgetCachedPermissions();
        }
    }
}
