<?php

namespace Modules\Core\Tests\Feature;

use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\ConcessaoPermissao;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\ServicoConcessaoPermissoes;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ServicoConcessaoPermissoesTest extends TestCase
{
    use RefreshDatabase;

    protected function criarEmpresa(string $nif): Empresa
    {
        $empresa = Empresa::create([
            'nome_comercial' => 'Empresa '.$nif,
            'nif' => $nif,
        ]);

        PapeisCore::provisionar((int) $empresa->id);

        return $empresa;
    }

    protected function criarUtilizador(Empresa $empresa, string $papel): User
    {
        $utilizador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$papel,
            'email' => strtolower($papel).'-'.uniqid().'@teste.ao',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $registoPapel = Role::firstOrCreate([
            'empresa_id' => $empresa->id,
            'name' => $papel,
            'guard_name' => 'web',
        ]);
        $utilizador->assignRole($registoPapel);

        return $utilizador;
    }

    public function test_gestor_nao_concede_listagem_geral_ao_operador(): void
    {
        $empresa = $this->criarEmpresa('640000001');
        $gestor = $this->criarUtilizador($empresa, 'Gestor');
        $operador = $this->criarUtilizador($empresa, 'Operador');

        try {
            app(ServicoConcessaoPermissoes::class)->conceder(
                $gestor,
                $operador,
                PapeisCore::UTILIZADORES_VER,
                'Acesso de consulta temporário',
            );
            self::fail('O serviço devia recusar a listagem geral para o papel Operador.');
        } catch (DomainException) {
            $this->assertDatabaseMissing('concessoes_permissoes', [
                'empresa_id' => $empresa->id,
                'utilizador_id' => $operador->id,
            ]);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $this->assertFalse($operador->fresh()->can(PapeisCore::UTILIZADORES_VER));
    }

    public function test_gestor_concede_e_revoga_permissao_dentro_do_teto_do_utilizador(): void
    {
        $empresa = $this->criarEmpresa('640000009');
        $gestor = $this->criarUtilizador($empresa, 'Gestor');
        $utilizador = $this->criarUtilizador($empresa, 'Utilizador');
        $servico = app(ServicoConcessaoPermissoes::class);

        $concessao = $servico->conceder(
            $gestor,
            $utilizador,
            PapeisCore::UTILIZADORES_VER,
            'Acesso de consulta temporário',
        );

        $this->assertInstanceOf(ConcessaoPermissao::class, $concessao);
        $this->assertTrue($concessao->ativa);
        $this->assertSame($gestor->id, $concessao->concedida_por_id);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'permissao.individual.concedida',
            'subject_id' => $concessao->id,
            'subject_type' => ConcessaoPermissao::class,
        ]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $this->assertTrue($utilizador->fresh()->can(PapeisCore::UTILIZADORES_VER));

        $servico->revogar($gestor, $concessao);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $this->assertFalse($utilizador->fresh()->can(PapeisCore::UTILIZADORES_VER));
        $this->assertDatabaseHas('concessoes_permissoes', [
            'id' => $concessao->id,
            'ativa' => false,
            'revogada_por_id' => $gestor->id,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'description' => 'permissao.individual.revogada',
            'subject_id' => $concessao->id,
            'subject_type' => ConcessaoPermissao::class,
        ]);
    }

    public function test_gestor_concede_e_revoga_pela_interface_http_para_utilizador(): void
    {
        $empresa = $this->criarEmpresa('640000010');
        $gestor = $this->criarUtilizador($empresa, 'Gestor');
        $utilizador = $this->criarUtilizador($empresa, 'Utilizador');

        $this->actingAs($gestor)
            ->post(route('core.utilizadores.permissoes.conceder', $utilizador), [
                'permissao' => PapeisCore::UTILIZADORES_VER,
                'motivo' => 'Apoio temporário',
            ])
            ->assertSessionHas('sucesso');

        $concessaoId = DB::table('concessoes_permissoes')
            ->where('empresa_id', $empresa->id)
            ->where('utilizador_id', $utilizador->id)
            ->value('id');

        $this->assertNotNull($concessaoId);

        $this->delete(route('core.utilizadores.permissoes.revogar', $concessaoId))
            ->assertSessionHas('sucesso');

        $this->assertDatabaseHas('concessoes_permissoes', [
            'id' => $concessaoId,
            'ativa' => false,
            'revogada_por_id' => $gestor->id,
        ]);
    }

    public function test_gestor_nao_concede_listagem_geral_ao_operador_pela_interface_http(): void
    {
        $empresa = $this->criarEmpresa('640000007');
        $gestor = $this->criarUtilizador($empresa, 'Gestor');
        $operador = $this->criarUtilizador($empresa, 'Operador');

        $this->actingAs($gestor)
            ->post(route('core.utilizadores.permissoes.conceder', $operador), [
                'permissao' => PapeisCore::UTILIZADORES_VER,
                'motivo' => 'Apoio temporário',
            ])
            ->assertSessionHas('erro');

        $this->assertDatabaseMissing('concessoes_permissoes', [
            'empresa_id' => $empresa->id,
            'utilizador_id' => $operador->id,
        ]);
    }

    public function test_gestor_nao_concede_permissao_acima_do_teto_do_operador(): void
    {
        $empresa = $this->criarEmpresa('640000002');
        $gestor = $this->criarUtilizador($empresa, 'Gestor');
        $operador = $this->criarUtilizador($empresa, 'Operador');

        try {
            app(ServicoConcessaoPermissoes::class)->conceder(
                $gestor,
                $operador,
                PapeisCore::UTILIZADORES_GERIR,
            );
            self::fail('O serviço devia recusar uma capacidade acima do teto do Operador.');
        } catch (DomainException) {
            $this->assertDatabaseMissing('concessoes_permissoes', [
                'empresa_id' => $empresa->id,
                'utilizador_id' => $operador->id,
            ]);
        }
    }

    public function test_gestor_nao_concede_capacidades_reservadas_ou_nao_delegaveis(): void
    {
        $empresa = $this->criarEmpresa('640000003');
        $gestor = $this->criarUtilizador($empresa, 'Gestor');
        $operador = $this->criarUtilizador($empresa, 'Operador');

        foreach ([PapeisCore::EMPRESA_GERIR, PapeisCore::UTILIZADORES_PERMISSOES_DELEGAR] as $permissao) {
            try {
                app(ServicoConcessaoPermissoes::class)->conceder($gestor, $operador, $permissao);
                self::fail('O serviço devia recusar uma capacidade reservada ou não delegável.');
            } catch (DomainException) {
                $this->assertDatabaseMissing('concessoes_permissoes', [
                    'empresa_id' => $empresa->id,
                    'utilizador_id' => $operador->id,
                ]);
            }
        }
    }

    public function test_ator_nao_pode_conceder_permissao_a_si_proprio(): void
    {
        $empresa = $this->criarEmpresa('640000008');
        $gestor = $this->criarUtilizador($empresa, 'Gestor');

        $this->expectException(DomainException::class);

        app(ServicoConcessaoPermissoes::class)->conceder(
            $gestor,
            $gestor,
            PapeisCore::UTILIZADORES_VER,
        );
    }

    public function test_operador_nao_pode_delegar_permissoes(): void
    {
        $empresa = $this->criarEmpresa('640000004');
        $operador = $this->criarUtilizador($empresa, 'Operador');
        $destinatario = $this->criarUtilizador($empresa, 'Utilizador');

        $this->expectException(DomainException::class);

        app(ServicoConcessaoPermissoes::class)->conceder(
            $operador,
            $destinatario,
            PapeisCore::UTILIZADORES_VER,
        );
    }

    public function test_nao_e_possivel_conceder_permissao_a_outro_tenant(): void
    {
        $empresaA = $this->criarEmpresa('640000005');
        $empresaB = $this->criarEmpresa('640000006');
        $gestor = $this->criarUtilizador($empresaA, 'Gestor');
        $outroTenant = $this->criarUtilizador($empresaB, 'Operador');

        $this->expectException(DomainException::class);

        app(ServicoConcessaoPermissoes::class)->conceder(
            $gestor,
            $outroTenant,
            PapeisCore::UTILIZADORES_VER,
        );
    }
}
