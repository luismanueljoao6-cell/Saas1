<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Models\Convite;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\RegistoEmpresaService;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Policies do Core (CORE-05 passo 4): permissão E mesma empresa num só sítio.
 * As verificações usam um papel "Gestor" com a permissão, SEM o papel Administrador, para
 * provar o caminho por permissão; o fallback transitório do Administrador tem o seu teste.
 */
class PoliticasCoreTest extends TestCase
{
    use RefreshDatabase;

    private const SENHA = 'Senha-Forte-123!';

    private static int $seq = 650000000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function empresa(): Empresa
    {
        $nif = (string) self::$seq++;

        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function utilizador(Empresa $empresa): User
    {
        $n = self::$seq++;

        return User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$n,
            'email' => 'u'.$n.'@teste.test',
            'password' => self::SENHA,
        ]);
    }

    /** Define a empresa em que o Spatie avalia, como faz o middleware 'tenant'. */
    protected function equipa(?int $empresaId): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($empresaId);
        $registrar->forgetCachedPermissions();
    }

    /** Dá ao utilizador um papel DA SUA empresa com as permissões indicadas. */
    protected function comPapel(User $utilizador, string $papel, array $permissoes): void
    {
        $this->equipa($utilizador->empresa_id);

        $role = Role::firstOrCreate(['name' => $papel, 'guard_name' => 'web', 'empresa_id' => $utilizador->empresa_id]);

        foreach ($permissoes as $nome) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
        }

        $utilizador->assignRole($role);

        $this->equipa(null);
    }

    /** Como o middleware 'tenant': fixa a empresa e descarta as relações do Spatie em cache no model. */
    protected function entrarEm(User $utilizador, ?int $empresaId): void
    {
        $this->equipa($empresaId);
        $utilizador->unsetRelation('roles')->unsetRelation('permissions');
    }

    // ------------------------------------------------------------------ EmpresaPolicy

    public function test_empresa_gerir_aceita_a_permissao_sem_o_papel_administrador(): void
    {
        $a = $this->empresa();
        $u = $this->utilizador($a);
        $this->comPapel($u, 'Gestor', [PapeisCore::EMPRESA_GERIR]);
        $this->entrarEm($u, $a->id);

        $this->assertTrue(Gate::forUser($u)->allows('gerir', $a));
    }

    public function test_empresa_gerir_recusa_outra_empresa_mesmo_com_a_permissao(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $u = $this->utilizador($a);
        $this->comPapel($u, 'Gestor', [PapeisCore::EMPRESA_GERIR]);
        $this->entrarEm($u, $a->id);

        $resposta = Gate::forUser($u)->inspect('gerir', $b);

        $this->assertTrue($resposta->denied());
        $this->assertSame('Não tens acesso a esta empresa.', $resposta->message());
    }

    public function test_empresa_gerir_recusa_quem_nao_tem_permissao_nem_papel(): void
    {
        $a = $this->empresa();
        $u = $this->utilizador($a);
        $this->entrarEm($u, $a->id);

        $resposta = Gate::forUser($u)->inspect('gerir', $a);

        $this->assertTrue($resposta->denied());
        $this->assertSame('Só um administrador pode ver as definições da empresa.', $resposta->message());
    }

    /**
     * FALLBACK TRANSITÓRIO (passo 3): o Administrador continua a valer mesmo sem as permissões
     * no papel. Este teste tem de ser REMOVIDO/INVERTIDO no passo 3b, quando o fallback sair.
     */
    public function test_o_administrador_sem_permissoes_ainda_passa_pelo_fallback_transitorio(): void
    {
        $a = $this->empresa();
        $u = $this->utilizador($a);
        $this->comPapel($u, RegistoEmpresaService::PAPEL_ADMINISTRADOR, []);
        $this->entrarEm($u, $a->id);

        $this->assertTrue(Gate::forUser($u)->allows('gerir', $a));
    }

    public function test_a_permissao_nao_atravessa_empresas_quando_o_contexto_muda_no_mesmo_processo(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $u = $this->utilizador($a);
        $this->comPapel($u, 'Gestor', [PapeisCore::EMPRESA_GERIR]);

        $this->entrarEm($u, $a->id);
        $this->assertTrue(Acesso::pode($u, PapeisCore::EMPRESA_GERIR));

        // Mesmo processo (worker persistente), outra empresa: o papel da A não vale na B.
        $this->entrarEm($u, $b->id);
        $this->assertFalse(Acesso::pode($u, PapeisCore::EMPRESA_GERIR));

        $this->entrarEm($u, $a->id);
        $this->assertTrue(Acesso::pode($u, PapeisCore::EMPRESA_GERIR));
    }

    // ------------------------------------------------------------------ UserPolicy

    public function test_ver_lista_depende_da_permissao(): void
    {
        $a = $this->empresa();
        $comPermissao = $this->utilizador($a);
        $semPermissao = $this->utilizador($a);
        $this->comPapel($comPermissao, 'Gestor', [PapeisCore::UTILIZADORES_VER]);

        $this->entrarEm($comPermissao, $a->id);
        $this->assertTrue(Gate::forUser($comPermissao)->allows('verLista', User::class));

        $this->entrarEm($semPermissao, $a->id);
        $this->assertTrue(Gate::forUser($semPermissao)->denies('verLista', User::class));
    }

    public function test_gerir_utilizador_exige_a_permissao_e_a_mesma_empresa(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $admin = $this->utilizador($a);
        $colega = $this->utilizador($a);
        $estranho = $this->utilizador($b);
        $semPermissao = $this->utilizador($a);
        $this->comPapel($admin, 'Gestor', [PapeisCore::UTILIZADORES_GERIR]);

        $this->entrarEm($admin, $a->id);
        $this->assertTrue(Gate::forUser($admin)->allows('gerir', $colega));
        $this->assertTrue(Gate::forUser($admin)->denies('gerir', $estranho));

        $this->entrarEm($semPermissao, $a->id);
        $this->assertTrue(Gate::forUser($semPermissao)->denies('gerir', $colega));
    }

    public function test_repor_2fa_recusa_a_propria_conta_e_outras_empresas(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $admin = $this->utilizador($a);
        $colega = $this->utilizador($a);
        $estranho = $this->utilizador($b);
        $this->comPapel($admin, 'Gestor', [PapeisCore::UTILIZADORES_GERIR]);
        $this->entrarEm($admin, $a->id);

        $this->assertTrue(Gate::forUser($admin)->allows('reporDoisFatores', $colega));
        $this->assertTrue(Gate::forUser($admin)->denies('reporDoisFatores', $estranho));

        $propria = Gate::forUser($admin)->inspect('reporDoisFatores', $admin);
        $this->assertTrue($propria->denied());
        $this->assertSame('Não podes repor o teu próprio 2FA por aqui.', $propria->message());
    }

    // ------------------------------------------------------------------ ConvitePolicy

    public function test_revogar_convite_exige_a_permissao_e_a_mesma_empresa(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $admin = $this->utilizador($a);
        $semPermissao = $this->utilizador($a);
        $this->comPapel($admin, 'Gestor', [PapeisCore::UTILIZADORES_CONVIDAR]);

        $conviteA = new Convite;
        $conviteA->empresa_id = $a->id;
        $conviteB = new Convite;
        $conviteB->empresa_id = $b->id;

        $this->entrarEm($admin, $a->id);
        $this->assertTrue(Gate::forUser($admin)->allows('revogar', $conviteA));
        $this->assertTrue(Gate::forUser($admin)->denies('revogar', $conviteB));

        $this->entrarEm($semPermissao, $a->id);
        $this->assertTrue(Gate::forUser($semPermissao)->denies('revogar', $conviteA));
    }

    // ------------------------------------------------------------------ HTTP (mesmo comportamento)

    public function test_http_as_definicoes_da_propria_empresa_abrem_com_a_permissao_sem_ser_administrador(): void
    {
        $a = $this->empresa();
        $u = $this->utilizador($a);
        $this->comPapel($u, 'Gestor', [PapeisCore::EMPRESA_GERIR]);

        $this->actingAs($u)->get(route('core.empresa.editar', $a))->assertOk();
    }

    public function test_http_as_definicoes_de_outra_empresa_dao_403_mesmo_com_a_permissao(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $u = $this->utilizador($a);
        $this->comPapel($u, 'Gestor', [PapeisCore::EMPRESA_GERIR]);

        $this->actingAs($u)->get(route('core.empresa.editar', $b))->assertForbidden();
    }

    public function test_http_atualizar_outra_empresa_da_403_antes_de_validar(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $u = $this->utilizador($a);
        $this->comPapel($u, 'Gestor', [PapeisCore::EMPRESA_GERIR]);

        $this->actingAs($u)->put(route('core.empresa.atualizar', $b), [])->assertForbidden();
    }

    public function test_http_sem_permissao_as_definicoes_dao_403(): void
    {
        $a = $this->empresa();
        $u = $this->utilizador($a);

        $this->actingAs($u)->get(route('core.empresa.editar', $a))->assertForbidden();
    }

    public function test_http_desativar_utilizador_de_outra_empresa_da_403(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $admin = $this->utilizador($a);
        $estranho = $this->utilizador($b);
        $this->comPapel($admin, 'Gestor', [PapeisCore::UTILIZADORES_GERIR]);

        $this->actingAs($admin)
            ->post(route('core.utilizadores.alternar-ativo', $estranho), ['ativo' => 0])
            ->assertForbidden();

        $this->assertTrue((bool) $estranho->fresh()->ativo);
    }
}
