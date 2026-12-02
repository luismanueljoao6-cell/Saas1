<?php

namespace Modules\\Core\\Tests\\Feature;

use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Modules\\Core\\Models\\Activity;
use Modules\\Core\\Models\\Empresa;
use Modules\\Core\\Models\\User;
use Tests\\TestCase;

class GestaoEmpresasPlataformaTest extends TestCase
{
    use RefreshDatabase;

    private static int $nif = 640000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function empresa(): Empresa
    {
        return Empresa::create([
            'nome_comercial' => 'Empresa de teste '.self::$nif,
            'nif' => (string) self::$nif++,
        ]);
    }

    private function superAdmin(): User
    {
        return User::factory()->superAdmin()->create([
            'empresa_id' => null,
            'ativo' => true,
        ]);
    }

    public function test_super_admin_consulta_empresas_ativas_e_eliminadas(): void
    {
        $ativa = $this->empresa();
        $eliminada = $this->empresa();
        $eliminada->delete();

        $this->actingAs($this->superAdmin())
            ->get(route('core.plataforma.empresas.index', ['estado' => 'todas']))
            ->assertOk()
            ->assertSee($ativa->nome_comercial)
            ->assertSee($eliminada->nome_comercial);
    }

    public function test_pesquisa_filtra_por_nif(): void
    {
        $empresa = $this->empresa();
        $outra = $this->empresa();

        $this->actingAs($this->superAdmin())
            ->get(route('core.plataforma.empresas.index', ['pesquisa' => $empresa->nif]))
            ->assertOk()
            ->assertSee($empresa->nome_comercial)
            ->assertDontSee($outra->nome_comercial);
    }

    public function test_utilizador_de_empresa_nao_acede_a_gestao_global(): void
    {
        $empresa = $this->empresa();
        $utilizador = User::factory()->create(['empresa_id' => $empresa->id]);

        $this->actingAs($utilizador)
            ->get(route('core.plataforma.empresas.index'))
            ->assertForbidden();
    }

    public function test_visitante_nao_acede_a_gestao_global(): void
    {
        $this->get(route('core.plataforma.empresas.index'))
            ->assertRedirect(route('core.login'));
    }

    public function test_eliminar_preserva_dados_e_regista_auditoria_de_plataforma(): void
    {
        $empresa = $this->empresa();
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->post(route('core.plataforma.empresas.eliminar', $empresa->id))
            ->assertRedirect();

        $this->assertSoftDeleted('empresas', ['id' => $empresa->id]);
        $this->assertSame(1, DB::table('empresas')->withTrashed()->where('id', $empresa->id)->count());

        $evento = Activity::withoutGlobalScopes()
            ->where('escopo', 'plataforma')
            ->where('description', 'Empresa eliminada logicamente pela plataforma.')
            ->latest('id')
            ->first();

        $this->assertNotNull($evento);
        $this->assertSame($empresa->id, $evento->properties['empresa_id']);
        $this->assertSame($superAdmin->id, $evento->causer_id);
    }

    public function test_restaurar_reabre_empresa_e_regista_auditoria(): void
    {
        $empresa = $this->empresa();
        $empresa->delete();
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->post(route('core.plataforma.empresas.restaurar', $empresa->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted('empresas', ['id' => $empresa->id]);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'Empresa restaurada pela plataforma.',
            'causer_id' => $superAdmin->id,
        ]);
    }

    public function test_eliminacao_idempotente_nao_duplica_eventos_de_auditoria(): void
    {
        $empresa = $this->empresa();
        $this->actingAs($this->superAdmin());

        $this->post(route('core.plataforma.empresas.eliminar', $empresa->id));
        $this->post(route('core.plataforma.empresas.eliminar', $empresa->id));

        $this->assertSame(1, DB::table('activity_log')
            ->where('description', 'Empresa eliminada logicamente pela plataforma.')
            ->count());
    }
}
