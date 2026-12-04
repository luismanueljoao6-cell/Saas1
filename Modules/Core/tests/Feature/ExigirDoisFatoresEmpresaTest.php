<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Notifications\ConviteDeUtilizador;
use Modules\Core\Services\DoisFatoresService;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ExigirDoisFatoresEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private const SENHA = 'Senha-Forte-123!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow('2026-12-03 12:00:10');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array{0: Empresa, 1: User} */
    private function cenario(string $nif): array
    {
        $empresa = Empresa::create([
            'nome_comercial' => 'Empresa '.$nif,
            'nome_legal' => 'Legal '.$nif,
            'nif' => $nif,
        ]);

        $admin = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Administrador',
            'email' => 'admin'.$nif.'@teste.ao',
            'password' => self::SENHA,
            'ativo' => true,
        ]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $admin->assignRole(Role::firstOrCreate([
            'name' => 'Administrador',
            'guard_name' => 'web',
            'empresa_id' => $empresa->id,
        ]));
        PapeisCore::provisionar($empresa->id);

        return [$empresa, $admin];
    }

    private function membro(Empresa $empresa, string $email): User
    {
        return User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Membro',
            'email' => $email,
            'password' => self::SENHA,
            'ativo' => true,
        ]);
    }

    private function exigir(Empresa $empresa): void
    {
        $empresa->forceFill([
            'configuracoes' => ['seguranca' => ['exigir_2fa' => true]],
        ])->save();
    }

    private function ativarDoisFatores(User $utilizador): void
    {
        $servico = app(DoisFatoresService::class);
        $segredo = $servico->prepararAtivacao($utilizador);
        $codigo = $servico->codigo($segredo, $servico->passoDe(now()->timestamp));

        $this->assertNotNull($servico->confirmarAtivacao($utilizador, $codigo));
        $utilizador->refresh();
    }

    public function test_empresa_pode_exigir_2fa_em_todas_as_rotas_de_negocio_incluindo_armazem(): void
    {
        [$empresa] = $this->cenario('720000101');
        $membro = $this->membro($empresa, 'membro101@teste.ao');
        $this->exigir($empresa);

        $this->actingAs($membro)
            ->get(route('core.painel'))
            ->assertRedirect(route('core.seguranca.index'));

        $this->actingAs($membro)
            ->get(route('armazem.index'))
            ->assertRedirect(route('core.seguranca.index'));
    }

    public function test_rotas_de_seguranca_continuam_acessiveis_para_ativar_o_2fa(): void
    {
        [$empresa] = $this->cenario('720000102');
        $membro = $this->membro($empresa, 'membro102@teste.ao');
        $this->exigir($empresa);

        $this->actingAs($membro)
            ->get(route('core.seguranca.index'))
            ->assertOk();

        // A gestão de tokens não é uma exceção ao requisito de 2FA.
        $this->actingAs($membro)
            ->get(route('core.seguranca.tokens.index'))
            ->assertRedirect(route('core.seguranca.index'));

        $this->post(route('core.seguranca.2fa.iniciar'), ['password' => self::SENHA])
            ->assertRedirect(route('core.seguranca.index'));

        $this->assertNotNull($membro->fresh()->two_factor_secret);
    }

    public function test_ativar_2fa_liberta_o_acesso_e_a_empresa_nao_perde_a_protecao(): void
    {
        [$empresa] = $this->cenario('720000103');
        $membro = $this->membro($empresa, 'membro103@teste.ao');
        $this->exigir($empresa);

        $this->ativarDoisFatores($membro);

        $this->actingAs($membro)->get(route('core.painel'))->assertOk();
        $this->assertTrue($empresa->fresh()->exigeDoisFatores());
    }

    public function test_utilizador_nao_pode_desativar_2fa_enquanto_a_empresa_o_exige(): void
    {
        [$empresa] = $this->cenario('720000104');
        $membro = $this->membro($empresa, 'membro104@teste.ao');
        $this->ativarDoisFatores($membro);
        $this->exigir($empresa);

        $this->actingAs($membro)
            ->post(route('core.seguranca.2fa.desativar'), ['password' => self::SENHA])
            ->assertRedirect(route('core.seguranca.index'))
            ->assertSessionHas('erro');

        $this->assertTrue($membro->fresh()->temDoisFatoresAtivos());
    }

    public function test_superadministrador_global_sem_empresa_nao_fica_sujeito_a_politica_de_tenant(): void
    {
        $superAdmin = User::create([
            'name' => 'Superadministrador',
            'email' => 'superadmin@teste.ao',
            'password' => self::SENHA,
            'ativo' => true,
        ]);
        $superAdmin->forceFill(['is_super_admin' => true])->save();

        Route::get('/__teste-2fa-superadmin', fn () => response('ok'))
            ->middleware(['auth', 'tenant']);

        $this->actingAs($superAdmin)
            ->get('/__teste-2fa-superadmin')
            ->assertOk()
            ->assertSeeText('ok');
    }

    public function test_pedidos_json_sem_2fa_recebem_403(): void
    {
        [$empresa] = $this->cenario('720000105');
        $membro = $this->membro($empresa, 'membro105@teste.ao');
        $this->exigir($empresa);

        $this->actingAs($membro)->getJson(route('core.painel'))->assertForbidden();
    }

    public function test_configuracoes_fiscais_e_de_seguranca_sao_mescladas_sem_perder_chaves(): void
    {
        [$empresa, $admin] = $this->cenario('720000106');
        $this->ativarDoisFatores($admin);
        $empresa->forceFill([
            'configuracoes' => [
                'faturacao' => ['regime_iva' => 'geral', 'taxa_iva_padrao' => '14.00'],
                'integracoes' => ['erp_externo' => true],
            ],
        ])->save();

        $this->actingAs($admin)->put(route('core.empresa.atualizar', $empresa->id), [
            'nome_comercial' => $empresa->nome_comercial,
            'nome_legal' => $empresa->nome_legal,
            'nif' => $empresa->nif,
            'configuracoes_fiscais' => ['regime_iva' => 'simplificado'],
            'seguranca' => ['exigir_2fa' => '1'],
        ])->assertSessionHasNoErrors();

        $configuracoes = $empresa->fresh()->configuracoes;
        $this->assertSame('simplificado', data_get($configuracoes, 'faturacao.regime_iva'));
        $this->assertTrue(data_get($configuracoes, 'seguranca.exigir_2fa'));
        $this->assertTrue(data_get($configuracoes, 'integracoes.erp_externo'));
    }

    public function test_exigencia_de_uma_empresa_nao_afeta_outra_empresa(): void
    {
        [$empresaA] = $this->cenario('720000107');
        [$empresaB] = $this->cenario('720000108');
        $membroB = $this->membro($empresaB, 'membro108@teste.ao');
        $this->exigir($empresaA);

        $this->actingAs($membroB)->get(route('core.painel'))->assertOk();
    }

    public function test_administrador_sem_2fa_nao_pode_ativar_a_exigencia_da_empresa(): void
    {
        [$empresa, $admin] = $this->cenario('720000109');

        $this->actingAs($admin)->put(route('core.empresa.atualizar', $empresa->id), [
            'nome_comercial' => $empresa->nome_comercial,
            'nome_legal' => $empresa->nome_legal,
            'nif' => $empresa->nif,
            'seguranca' => ['exigir_2fa' => '1'],
        ])->assertSessionHasErrors('seguranca.exigir_2fa');

        $this->assertFalse($empresa->fresh()->exigeDoisFatores());
    }

    public function test_convite_valido_continua_a_funcionar_com_o_limite_de_pedidos(): void
    {
        Notification::fake();
        [, $admin] = $this->cenario('720000111');

        $this->actingAs($admin)->post(route('core.utilizadores.store'), [
            'name' => 'Novo utilizador',
            'email' => 'novo-utilizador@teste.ao',
            'papel' => 'Utilizador',
        ])->assertRedirect()->assertSessionHas('sucesso');

        $this->assertTrue(DB::table('convites')->where('email', 'novo-utilizador@teste.ao')->exists());
        Notification::assertSentOnDemand(ConviteDeUtilizador::class);
    }

    public function test_pedidos_de_convite_ficam_limitados_a_vinte_por_minuto(): void
    {
        [, $admin] = $this->cenario('720000110');

        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($admin)->post(route('core.utilizadores.store'), [])->assertRedirect();
        }

        $this->actingAs($admin)
            ->post(route('core.utilizadores.store'), [])
            ->assertStatus(429);
    }
}
