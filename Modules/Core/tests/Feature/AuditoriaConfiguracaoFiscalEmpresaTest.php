<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuditoriaConfiguracaoFiscalEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTO = 'empresa.configuracao_fiscal.alterada';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** @return array{0: Empresa, 1: User} */
    protected function cenario(string $nif): array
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
            'password' => 'Senha-Forte-123!',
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

    protected function guardar(User $admin, Empresa $empresa, array $fiscal): TestResponse
    {
        return $this->actingAs($admin)->put(route('core.empresa.atualizar', $empresa->id), [
            'nome_comercial' => $empresa->nome_comercial,
            'nome_legal' => $empresa->nome_legal,
            'nif' => $empresa->nif,
            'configuracoes_fiscais' => $fiscal,
        ]);
    }

    /** @return array<int, object> */
    protected function eventos(Empresa $empresa): array
    {
        return DB::table(config('activitylog.table_name', 'activity_log'))
            ->where('description', self::EVENTO)
            ->where('empresa_id', $empresa->id)
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function test_alterar_o_regime_de_iva_fica_auditado_sem_dados_pessoais(): void
    {
        [$empresa, $admin] = $this->cenario('710000001');

        $this->guardar($admin, $empresa, ['regime_iva' => 'geral'])->assertSessionHasNoErrors();
        $this->guardar($admin, $empresa, ['regime_iva' => 'simplificado'])->assertSessionHasNoErrors();

        $eventos = $this->eventos($empresa);
        $this->assertNotEmpty($eventos);

        $ultimo = end($eventos);
        $propriedades = json_decode((string) $ultimo->properties, true);

        $this->assertSame('geral', $propriedades['regime_iva_anterior'] ?? null);
        $this->assertSame('simplificado', $propriedades['regime_iva_novo'] ?? null);
        $this->assertStringNotContainsString($empresa->nif, (string) $ultimo->properties);
        $this->assertSame('simplificado', data_get($empresa->fresh()->configuracoes, 'faturacao.regime_iva'));
    }

    public function test_guardar_o_mesmo_valor_nao_gera_novo_evento(): void
    {
        [$empresa, $admin] = $this->cenario('710000002');

        $this->guardar($admin, $empresa, ['regime_iva' => 'geral'])->assertSessionHasNoErrors();
        $depoisDaPrimeira = count($this->eventos($empresa));

        $this->guardar($admin, $empresa, ['regime_iva' => 'geral'])->assertSessionHasNoErrors();

        $this->assertSame(1, $depoisDaPrimeira);
        $this->assertCount($depoisDaPrimeira, $this->eventos($empresa));
    }

    public function test_guardar_sem_definicoes_fiscais_nao_gera_evento(): void
    {
        [$empresa, $admin] = $this->cenario('710000003');

        $this->guardar($admin, $empresa, [])->assertSessionHasNoErrors();

        $this->assertSame([], $this->eventos($empresa));
    }

    public function test_actualizar_regime_sem_enviar_isencoes_preserva_as_isencoes_existentes(): void
    {
        [$empresa, $admin] = $this->cenario('710000004');
        $codigos = array_keys(array_filter(
            (array) config('faturacao.motivos_isencao', []),
            fn (array $motivo) => in_array($motivo['tipo'] ?? null, ['ISE', 'NS'], true),
        ));
        $this->assertNotEmpty($codigos, 'A configuração de motivos de isenção deve conter pelo menos um código.');

        $empresa->forceFill([
            'configuracoes' => [
                'faturacao' => [
                    'regime_iva' => 'geral',
                    'taxa_iva_padrao' => '14.00',
                    'motivos_isencao_ativos' => [$codigos[0]],
                ],
            ],
        ])->save();

        $this->guardar($admin, $empresa, ['regime_iva' => 'simplificado'])->assertSessionHasNoErrors();

        $this->assertSame(
            [$codigos[0]],
            data_get($empresa->fresh()->configuracoes, 'faturacao.motivos_isencao_ativos'),
        );
    }
}
