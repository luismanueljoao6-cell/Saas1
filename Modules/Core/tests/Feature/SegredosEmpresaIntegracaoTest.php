<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\SecretStorageInterface;
use Modules\Core\Exceptions\TenantNaoEncontradoException;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\EmpresaSegredo;
use Modules\Core\Services\TenantManager;
use Tests\TestCase;

/**
 * O cofre com o AuditLogger REAL (SegredosEmpresaTest usa um registo falso): confirma que o
 * valor nunca chega ao activity_log, que guardar o mesmo valor é idempotente e que um valor
 * igual noutra empresa nunca é tratado como duplicado.
 */
class SegredosEmpresaIntegracaoTest extends TestCase
{
    use RefreshDatabase;

    private const NOME = 'chave.teste';

    private const V1 = 'valor-super-secreto-9f3a';

    private const V2 = 'outro-valor-secreto-71bc';

    protected function empresa(string $nif): Empresa
    {
        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function cofreDe(Empresa $empresa): SecretStorageInterface
    {
        $this->app->make(TenantManager::class)->set($empresa->id);

        return $this->app->make(SecretStorageInterface::class);
    }

    protected function auditoriaEmTexto(): string
    {
        return DB::table(config('activitylog.table_name', 'activity_log'))->get()->toJson();
    }

    public function test_a_auditoria_real_regista_os_eventos_sem_nunca_guardar_o_valor(): void
    {
        $cofre = $this->cofreDe($this->empresa('660000001'));

        $cofre->guardar(self::NOME, self::V1);
        $cofre->obter(self::NOME);
        $cofre->guardar(self::NOME, self::V2);
        $cofre->revogar(self::NOME, 1);

        $texto = $this->auditoriaEmTexto();

        $this->assertStringContainsString('segredo.guardado', $texto);
        $this->assertStringContainsString('segredo.lido', $texto);
        $this->assertStringContainsString('segredo.revogado', $texto);
        $this->assertStringNotContainsString(self::V1, $texto);
        $this->assertStringNotContainsString(self::V2, $texto);
    }

    public function test_guardar_o_mesmo_valor_nao_cria_versao_nem_ruido_de_auditoria(): void
    {
        $cofre = $this->cofreDe($this->empresa('660000002'));

        $this->assertSame(1, $cofre->guardar(self::NOME, self::V1));
        $this->assertSame(1, $cofre->guardar(self::NOME, self::V1));

        $this->assertSame(1, EmpresaSegredo::query()->count());
        $this->assertSame(1, substr_count($this->auditoriaEmTexto(), 'segredo.guardado'));

        // Um valor novo continua a criar a versão seguinte.
        $this->assertSame(2, $cofre->guardar(self::NOME, self::V2));
        $this->assertSame(2, substr_count($this->auditoriaEmTexto(), 'segredo.guardado'));
    }

    public function test_um_valor_igual_noutra_empresa_nao_e_tratado_como_duplicado(): void
    {
        $a = $this->empresa('660000003');
        $b = $this->empresa('660000004');

        $this->assertSame(1, $this->cofreDe($a)->guardar(self::NOME, self::V1));
        $this->assertSame(1, $this->cofreDe($b)->guardar(self::NOME, self::V1));

        $this->assertSame(2, DB::table('empresa_segredos')->count());
    }

    public function test_guardar_depois_de_revogar_o_mesmo_valor_cria_versao_nova(): void
    {
        $cofre = $this->cofreDe($this->empresa('660000005'));

        $cofre->guardar(self::NOME, self::V1);
        $cofre->revogar(self::NOME, 1);

        // A versão revogada deixou de ser a ativa: o mesmo valor volta a ser uma versão nova.
        $this->assertSame(2, $cofre->guardar(self::NOME, self::V1));
        $this->assertSame(self::V1, $cofre->obter(self::NOME));
    }

    public function test_sem_empresa_no_contexto_falha_com_a_excecao_do_tenant(): void
    {
        $this->app->make(TenantManager::class)->clear();

        $this->expectException(TenantNaoEncontradoException::class);

        $this->app->make(SecretStorageInterface::class)->obter(self::NOME);
    }
}
