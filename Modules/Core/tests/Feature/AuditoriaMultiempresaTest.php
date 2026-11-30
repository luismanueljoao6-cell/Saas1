<?php

namespace Modules\Core\Tests\Feature;

use DomainException;\nuse Illuminate\\Auth\\Access\\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Exceptions\TenantNaoEncontradoException;
use Modules\Core\Models\Activity;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\AuditActivityQuery;
use Modules\Core\Services\AuditLogger;
use Modules\Core\Services\TenantManager;
use Tests\TestCase;

class AuditoriaMultiempresaTest extends TestCase
{
    use RefreshDatabase;

    private function empresa(string $nome): Empresa
    {
        static $nif = 650000000;

        return Empresa::create([
            'nome_comercial' => $nome,
            'nif' => (string) $nif++,
        ]);
    }

    public function test_evento_manual_fica_associado_ao_tenant_e_ignora_empresa_enviada_nas_propriedades(): void
    {
        $empresa = $this->empresa('Empresa A');
        $this->app->make(TenantManager::class)->set((int) $empresa->id);

        app(AuditLogger::class)->record('Alteração de configuração', [
            'empresa_id' => 999,
            'escopo' => 'plataforma',
            'password' => 'nao-registar',
            'detalhes' => [
                'access_token' => 'nao-registar',
                'twoFactorSecret' => 'nao-registar',
                'quantidade' => 3,
            ],
        ]);

        $atividade = Activity::query()->where('description', 'Alteração de configuração')->sole();

        $this->assertSame($empresa->id, $atividade->empresa_id);
        $this->assertSame('empresa', $atividade->escopo);
        $this->assertArrayNotHasKey('empresa_id', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('escopo', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('password', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('access_token', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('twoFactorSecret', $atividade->getProperty('detalhes'));
        $this->assertSame(3, $atividade->getProperty('detalhes.quantidade'));
    }

    public function test_evento_sem_tenant_fica_no_escopo_legado_e_nao_na_plataforma(): void
    {
        app(AuditLogger::class)->record('Evento sem contexto');

        $atividade = Activity::query()->where('description', 'Evento sem contexto')->sole();

        $this->assertNull($atividade->empresa_id);
        $this->assertSame('legado', $atividade->escopo);
        $this->assertSame(0, Activity::query()->where('escopo', 'plataforma')->count());
    }

    public function test_nao_permite_registar_assunto_de_outra_empresa_no_contexto_atual(): void
    {
        $empresaA = $this->empresa('Empresa A');
        $empresaB = $this->empresa('Empresa B');
        $this->app->make(TenantManager::class)->set((int) $empresaA->id);

        $this->expectException(DomainException::class);

        app(AuditLogger::class)->record('Tentativa cruzada', [], $empresaB);
    }

    public function test_eventos_automaticos_com_tenants_em_conflito_ficam_legados(): void
    {
        $empresaA = $this->empresa('Empresa autora');
        $empresaB = $this->empresa('Empresa do assunto');
        $utilizador = User::factory()->create([
            'empresa_id' => $empresaA->id,
        ]);

        activity('core')
            ->performedOn($empresaB)
            ->causedBy($utilizador)
            ->log('Evento entre empresas');

        $atividade = Activity::query()
            ->where('description', 'Evento entre empresas')
            ->sole();

        $this->assertNull($atividade->empresa_id);
        $this->assertSame('legado', $atividade->escopo);
    }

    public function test_eventos_automaticos_da_empresa_sao_associados_a_propria_empresa(): void
    {
        $empresa = $this->empresa('Empresa auditada');

        $atividade = Activity::query()
            ->where('subject_type', $empresa->getMorphClass())
            ->where('subject_id', $empresa->getKey())
            ->latest('id')
            ->first();

        $this->assertNotNull($atividade);
        $this->assertSame($empresa->id, $atividade->empresa_id);
        $this->assertSame('empresa', $atividade->escopo);
        $this->assertArrayNotHasKey('nif', $atividade->properties->toArray());
    }

    public function test_eventos_automaticos_do_utilizador_nao_guardam_email_e_usam_a_empresa(): void
    {
        $empresa = $this->empresa('Empresa com utilizador');
        $utilizador = User::factory()->create([
            'empresa_id' => $empresa->id,
        ]);

        $atividade = Activity::query()
            ->where('subject_type', $utilizador->getMorphClass())
            ->where('subject_id', $utilizador->getKey())
            ->latest('id')
            ->first();

        $this->assertNotNull($atividade);
        $this->assertSame($empresa->id, $atividade->empresa_id);
        $this->assertSame('empresa', $atividade->escopo);
        $this->assertArrayNotHasKey('email', $atividade->properties->toArray());
    }

    public function test_consulta_disponibiliza_apenas_eventos_da_empresa_atual(): void
    {
        $empresaA = $this->empresa('Empresa A');
        $empresaB = $this->empresa('Empresa B');
        $tenant = $this->app->make(TenantManager::class);
        $logger = app(AuditLogger::class);

        $tenant->set((int) $empresaA->id);
        $logger->record('Evento A');

        $tenant->set((int) $empresaB->id);
        $logger->record('Evento B');

        $tenant->set((int) $empresaA->id);
        $descricoes = app(AuditActivityQuery::class)
            ->paginate()
            ->getCollection()
            ->pluck('description')
            ->all();

        $this->assertContains('Evento A', $descricoes);
        $this->assertNotContains('Evento B', $descricoes);
    }

    public function test_consulta_falha_sem_tenant(): void
    {
        $this->expectException(TenantNaoEncontradoException::class);

        app(AuditActivityQuery::class)->paginate();
    }
}
