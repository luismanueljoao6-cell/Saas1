<?php

namespace Modules\Core\Tests\Feature;

use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Exceptions\TenantNaoEncontradoException;
use Modules\Core\Models\Activity;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Models\Scopes\ActivityTenantScope;
use Modules\Core\Services\AuditActivityQuery;
use Modules\Core\Services\AuditLogger;
use Modules\Core\Services\PlatformAuditLogger;
use Modules\Core\Services\TenantManager;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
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

    public function test_prazo_de_retencao_da_auditoria_e_de_dez_anos(): void
    {
        $this->assertSame(3650, config('activitylog.clean_after_days'));
    }

    public function test_evento_manual_fica_associado_ao_tenant_e_ignora_empresa_enviada_nas_propriedades(): void
    {
        $empresa = $this->empresa('Empresa A');
        $this->app->make(TenantManager::class)->set((int) $empresa->id);

        app(AuditLogger::class)->record('Alteração de configuração', [
            'empresa_id' => 999,
            'escopo' => 'plataforma',
            'password' => 'nao-registar',
            'objeto_na_raiz' => (object) ['email' => 'privado@example.test'],
            'detalhes' => [
                'objeto_interno' => (object) ['telefone' => '+244900000000'],
                'access_token' => 'nao-registar',
                'twoFactorSecret' => 'nao-registar',
                'otp_code' => '123456',
                'telefone' => '+244900000000',
                'morada' => 'Morada privada',
                'email_contacto' => 'valor-de-teste',
                'telefone_contacto' => 'valor-de-teste',
                'telemovel' => '+244900000001',
                'endereco_fiscal' => 'Rua de teste',
                'codigo_postal' => '0000-000',
                'quantidade' => 3,
            ],
        ]);

        $atividade = Activity::withoutGlobalScope(ActivityTenantScope::class)->where('description', 'Alteração de configuração')->sole();

        $this->assertSame($empresa->id, $atividade->empresa_id);
        $this->assertSame('empresa', $atividade->escopo);
        $this->assertArrayNotHasKey('empresa_id', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('escopo', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('password', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('objeto_na_raiz', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('objeto_interno', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('access_token', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('twoFactorSecret', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('otp_code', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('telefone', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('morada', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('email_contacto', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('telefone_contacto', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('telemovel', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('endereco_fiscal', $atividade->getProperty('detalhes'));
        $this->assertArrayNotHasKey('codigo_postal', $atividade->getProperty('detalhes'));
        $this->assertSame(3, $atividade->getProperty('detalhes.quantidade'));
    }

    public function test_evento_manual_preserva_descricao_log_name_assunto_e_autor(): void
    {
        $empresa = $this->empresa('Empresa com auditoria');
        $utilizador = User::factory()->create([
            'empresa_id' => $empresa->id,
        ]);
        $this->app->make(TenantManager::class)->set((int) $empresa->id);

        app(AuditLogger::class)->record(
            'Atualização de dados da empresa',
            ['origem' => 'teste'],
            $empresa,
            $utilizador,
            'core.empresas',
        );

        $atividade = Activity::withoutGlobalScope(ActivityTenantScope::class)
            ->where('description', 'Atualização de dados da empresa')
            ->sole();

        $this->assertSame('core.empresas', $atividade->log_name);
        $this->assertSame('empresa', $atividade->escopo);
        $this->assertSame($empresa->id, $atividade->empresa_id);
        $this->assertSame($empresa->getMorphClass(), $atividade->subject_type);
        $this->assertSame($empresa->getKey(), $atividade->subject_id);
        $this->assertSame($utilizador->getMorphClass(), $atividade->causer_type);
        $this->assertSame($utilizador->getKey(), $atividade->causer_id);
        $this->assertSame('Atualização de dados da empresa', $atividade->description);
    }

    public function test_evento_sem_tenant_fica_no_escopo_legado_e_nao_na_plataforma(): void
    {
        app(AuditLogger::class)->record('Evento sem contexto');

        $atividade = Activity::withoutGlobalScope(ActivityTenantScope::class)->where('description', 'Evento sem contexto')->sole();

        $this->assertNull($atividade->empresa_id);
        $this->assertSame('legado', $atividade->escopo);
        $this->assertSame(0, Activity::withoutGlobalScope(ActivityTenantScope::class)->where('escopo', 'plataforma')->count());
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

        $atividade = Activity::withoutGlobalScope(ActivityTenantScope::class)
            ->where('description', 'Evento entre empresas')
            ->sole();

        $this->assertNull($atividade->empresa_id);
        $this->assertSame('legado', $atividade->escopo);
    }

    public function test_eventos_automaticos_da_empresa_sao_associados_a_propria_empresa(): void
    {
        $empresa = $this->empresa('Empresa auditada');

        $atividade = Activity::withoutGlobalScope(ActivityTenantScope::class)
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

        $atividade = Activity::withoutGlobalScope(ActivityTenantScope::class)
            ->where('subject_type', $utilizador->getMorphClass())
            ->where('subject_id', $utilizador->getKey())
            ->latest('id')
            ->first();

        $this->assertNotNull($atividade);
        $this->assertSame($empresa->id, $atividade->empresa_id);
        $this->assertSame('empresa', $atividade->escopo);
        $this->assertArrayNotHasKey('email', $atividade->properties->toArray());
    }


    public function test_consulta_eloquent_direta_fica_limitada_ao_tenant_atual(): void
    {
        $empresaA = $this->empresa('Empresa A');
        $empresaB = $this->empresa('Empresa B');
        $tenant = $this->app->make(TenantManager::class);
        $logger = app(AuditLogger::class);

        $tenant->set((int) $empresaA->id);
        $logger->record('Evento direto A');

        $tenant->set((int) $empresaB->id);
        $logger->record('Evento direto B');

        $tenant->set((int) $empresaA->id);
        $descricoes = Activity::query()->pluck('description')->all();

        $this->assertContains('Evento direto A', $descricoes);
        $this->assertNotContains('Evento direto B', $descricoes);
    }

    public function test_consulta_eloquent_direta_nao_expoe_eventos_sem_tenant(): void
    {
        $empresa = $this->empresa('Empresa sem contexto');
        $this->app->make(TenantManager::class)->set((int) $empresa->id);
        app(AuditLogger::class)->record('Evento privado');

        $this->app->make(TenantManager::class)->clear();

        $this->assertSame(0, Activity::query()->count());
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

    public function test_evento_de_plataforma_exige_escritor_explicito_e_fica_separado(): void
    {
        $empresa = $this->empresa('Empresa de teste');
        $superAdmin = User::factory()->superAdmin()->create();
        $tenant = $this->app->make(TenantManager::class);
        $tenant->set((int) $empresa->id);

        $this->actingAs($superAdmin);
        $atividade = app(PlatformAuditLogger::class)->record('Alteração global da plataforma', [
            'email' => 'nao-registar@example.test',
            'configuracao' => ['api_token' => 'nao-registar', 'modo' => 'seguro'],
        ]);

        $this->assertSame('plataforma', $atividade->escopo);
        $this->assertNull($atividade->empresa_id);
        $this->assertSame($empresa->id, $tenant->id());
        $this->assertArrayNotHasKey('email', $atividade->properties->toArray());
        $this->assertArrayNotHasKey('api_token', $atividade->getProperty('configuracao'));
    }

    public function test_sem_tenant_por_si_so_nao_autoriza_criar_evento_de_plataforma(): void
    {
        $tenant = $this->app->make(TenantManager::class);

        $this->expectException(DomainException::class);

        $tenant->semTenant(function (): void {
            $atividade = new Activity;
            $atividade->forceFill([
                'log_name' => 'plataforma',
                'description' => 'Tentativa direta de evento global',
                'properties' => [],
                'empresa_id' => null,
                'escopo' => 'plataforma',
            ]);
            $atividade->save();
        });
    }

    public function test_consulta_da_plataforma_exige_superadministrador_e_nao_mistura_tenants(): void
    {
        $empresa = $this->empresa('Empresa auditada');
        $this->app->make(TenantManager::class)->set((int) $empresa->id);
        app(AuditLogger::class)->record('Evento privado da empresa');

        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin);
        app(PlatformAuditLogger::class)->record('Evento privado da plataforma');

        $eventos = app(AuditActivityQuery::class)->paginatePlataforma()->getCollection();
        $this->assertTrue($eventos->contains('description', 'Evento privado da plataforma'));
        $this->assertFalse($eventos->contains('description', 'Evento privado da empresa'));

        $this->actingAs(User::factory()->create());

        $this->expectException(AuthorizationException::class);
        app(AuditActivityQuery::class)->paginatePlataforma();
    }

    public function test_execucao_em_consola_sem_superadministrador_nao_autoriza_evento_global(): void
    {
        auth()->logout();

        $this->expectException(AccessDeniedHttpException::class);
        app(PlatformAuditLogger::class)->record('Tentativa global sem autenticação');
    }

    public function test_utilizador_comum_nao_pode_criar_evento_de_plataforma(): void
    {
        $this->actingAs(User::factory()->create());

        $this->expectException(AccessDeniedHttpException::class);
        app(PlatformAuditLogger::class)->record('Tentativa de evento global');
    }

    public function test_escritor_da_plataforma_rejeita_assunto_de_uma_empresa(): void
    {
        $empresa = $this->empresa('Empresa protegida');
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin);

        $this->expectException(AccessDeniedHttpException::class);
        app(PlatformAuditLogger::class)->record('Evento global inválido', [], $empresa);
    }
}
