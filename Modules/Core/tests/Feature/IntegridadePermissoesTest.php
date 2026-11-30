<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * core:permissoes-integridade é só de leitura: mede o isolamento da autorização
 * por empresa e o administrador de cada empresa, sem definir nenhuma matriz.
 */
class IntegridadePermissoesTest extends TestCase
{
    use RefreshDatabase;

    private static int $nif = 620000000;

    private static int $seq = 0;

    protected function empresa(): Empresa
    {
        $nif = (string) self::$nif++;

        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function papel(Empresa $empresa, string $nome = 'Administrador'): Role
    {
        return Role::firstOrCreate([
            'name' => $nome,
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]);
    }

    protected function utilizador(Empresa $empresa, ?string $papel = null, bool $ativo = true): User
    {
        $n = ++self::$seq;

        $utilizador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$n,
            'email' => 'integ'.$n.'@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => $ativo,
        ]);

        if ($papel !== null) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
            $utilizador->assignRole($this->papel($empresa, $papel));
        }

        return $utilizador;
    }

    /** Atribuição criada à mão, a saltar o Spatie, para simular dados corrompidos. */
    protected function atribuirPapelSemValidar(Role $papel, User $utilizador, int $empresaDaAtribuicao): void
    {
        DB::table('model_has_roles')->insert([
            'role_id' => $papel->id,
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $utilizador->id,
            'empresa_id' => $empresaDaAtribuicao,
        ]);
    }

    public function test_empresa_saudavel_nao_tem_violacoes(): void
    {
        $this->utilizador($this->empresa(), 'Administrador');

        $this->artisan('core:permissoes-integridade')
            ->expectsOutputToContain('Sem violações')
            ->assertExitCode(0);
    }

    public function test_papel_atribuido_numa_empresa_diferente_da_do_papel_e_violacao(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $this->utilizador($a, 'Administrador');
        $adminB = $this->utilizador($b, 'Administrador');

        // O papel é da empresa A, mas a atribuição foi feita na empresa B.
        $this->atribuirPapelSemValidar($this->papel($a), $adminB, $b->id);

        $this->artisan('core:permissoes-integridade')
            ->expectsOutputToContain('numa empresa diferente da do papel')
            ->assertExitCode(1);
    }

    public function test_utilizador_com_papel_noutra_empresa_e_violacao(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $this->utilizador($b, 'Administrador');
        $adminA = $this->utilizador($a, 'Administrador');

        // Papel e atribuição coerentes entre si (empresa B), mas o utilizador é da empresa A.
        $this->atribuirPapelSemValidar($this->papel($b, 'Gestor'), $adminA, $b->id);

        $this->artisan('core:permissoes-integridade')
            ->expectsOutputToContain('noutra empresa que não a sua')
            ->assertExitCode(1);
    }

    public function test_permissao_direta_noutra_empresa_e_violacao(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $this->utilizador($b, 'Administrador');
        $adminA = $this->utilizador($a, 'Administrador');
        $permissao = Permission::firstOrCreate(['name' => 'teste.ver', 'guard_name' => 'web']);

        DB::table('model_has_permissions')->insert([
            'permission_id' => $permissao->id,
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $adminA->id,
            'empresa_id' => $b->id,
        ]);

        $this->artisan('core:permissoes-integridade')
            ->expectsOutputToContain('Permissões diretas atribuídas noutra empresa')
            ->assertExitCode(1);
    }

    public function test_empresa_sem_administrador_ativo_e_violacao(): void
    {
        $saudavel = $this->empresa();
        $semAdmin = $this->empresa();
        $this->utilizador($saudavel, 'Administrador');
        $this->utilizador($semAdmin, 'Administrador', ativo: false);

        $this->artisan('core:permissoes-integridade')
            ->expectsOutputToContain("empresa #{$semAdmin->id}")
            ->assertExitCode(1);
    }

    public function test_avisos_informam_mas_nao_fazem_o_comando_falhar(): void
    {
        $empresa = $this->empresa();
        $this->utilizador($empresa, 'Administrador');
        $this->utilizador($empresa); // ativo e sem papel
        Role::create(['name' => 'Papel global', 'guard_name' => 'web', 'empresa_id' => null]);

        $this->artisan('core:permissoes-integridade')
            ->expectsOutputToContain('sem papel')
            ->expectsOutputToContain('Papel global')
            ->assertExitCode(0);
    }

    public function test_matriz_mostra_papeis_e_permissoes_que_existem(): void
    {
        $empresa = $this->empresa();
        $this->utilizador($empresa, 'Administrador');
        $this->papel($empresa)->givePermissionTo(
            Permission::firstOrCreate(['name' => 'teste.ver', 'guard_name' => 'web'])
        );

        $this->artisan('core:permissoes-integridade', ['--matriz' => true])
            // Uma linha só satisfaz UMA expectativa: por isso um único fragmento, completo.
            ->expectsOutputToContain('Administrador — 1 utilizador(es) — teste.ver')
            ->assertExitCode(0);
    }

    public function test_empresa_restringe_o_diagnostico_a_essa_empresa(): void
    {
        $saudavel = $this->empresa();
        $semAdmin = $this->empresa();
        $this->utilizador($saudavel, 'Administrador');
        $this->utilizador($semAdmin, 'Administrador', ativo: false);

        $this->artisan('core:permissoes-integridade', ['--empresa' => $saudavel->id])->assertExitCode(0);
        $this->artisan('core:permissoes-integridade', ['--empresa' => $semAdmin->id])->assertExitCode(1);
    }

    public function test_o_comando_nao_altera_a_base_de_dados(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $this->utilizador($a, 'Administrador');
        $adminB = $this->utilizador($b, 'Administrador');
        $this->atribuirPapelSemValidar($this->papel($a), $adminB, $b->id);

        $antes = [
            DB::table('model_has_roles')->count(),
            DB::table('roles')->count(),
            DB::table('model_has_permissions')->count(),
        ];

        $this->artisan('core:permissoes-integridade', ['--matriz' => true])->assertExitCode(1);

        $this->assertSame($antes, [
            DB::table('model_has_roles')->count(),
            DB::table('roles')->count(),
            DB::table('model_has_permissions')->count(),
        ]);
    }
}
