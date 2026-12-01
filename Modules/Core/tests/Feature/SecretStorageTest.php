<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Core\Contracts\SecretStorageInterface;
use Modules\Core\Exceptions\TenantNaoEncontradoException;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\EmpresaSegredo;
use Modules\Core\Services\TenantManager;
use Tests\TestCase;

class SecretStorageTest extends TestCase
{
    use RefreshDatabase;

    private const SEGREDO = 'valor-super-secreto-9f3a';

    protected function empresa(string $nif): Empresa
    {
        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function como(Empresa $empresa): SecretStorageInterface
    {
        $this->app->make(TenantManager::class)->set($empresa->id);

        return $this->app->make(SecretStorageInterface::class);
    }

    protected function auditoriaEmTexto(): string
    {
        return DB::table(config('activitylog.table_name', 'activity_log'))->get()->toJson();
    }

    public function test_o_valor_fica_cifrado_na_base_de_dados(): void
    {
        $cofre = $this->como($this->empresa('640000001'));

        $cofre->guardar('agt.palavra-passe', self::SEGREDO);

        $bruto = (string) DB::table('empresa_segredos')->value('valor');
        $this->assertNotSame('', $bruto);
        $this->assertStringNotContainsString(self::SEGREDO, $bruto);
        $this->assertSame(self::SEGREDO, $cofre->obter('agt.palavra-passe'));
    }

    public function test_cada_empresa_so_ve_os_seus_segredos(): void
    {
        $a = $this->empresa('640000002');
        $b = $this->empresa('640000003');

        $this->como($a)->guardar('chave', 'valor-da-A');
        $this->assertNull($this->como($b)->obter('chave'));

        $this->como($b)->guardar('chave', 'valor-da-B');

        $this->assertSame('valor-da-A', $this->como($a)->obter('chave'));
        $this->assertSame('valor-da-B', $this->como($b)->obter('chave'));
    }

    public function test_sem_empresa_no_contexto_falha_em_seguranca(): void
    {
        $this->app->make(TenantManager::class)->clear();
        $cofre = $this->app->make(SecretStorageInterface::class);

        $this->expectException(TenantNaoEncontradoException::class);
        $cofre->obter('chave');
    }

    public function test_guardar_o_mesmo_valor_nao_cria_nova_versao(): void
    {
        $cofre = $this->como($this->empresa('640000004'));

        $cofre->guardar('chave', self::SEGREDO);
        $cofre->guardar('chave', self::SEGREDO);

        $this->assertSame(1, EmpresaSegredo::query()->count());
        $this->assertSame(1, $cofre->versaoAtual('chave'));
    }

    public function test_rotacao_cria_versao_nova_e_apaga_o_valor_da_antiga(): void
    {
        $cofre = $this->como($this->empresa('640000005'));

        $cofre->guardar('chave', 'valor-antigo');
        $cofre->guardar('chave', 'valor-novo');

        $this->assertSame(2, $cofre->versaoAtual('chave'));
        $this->assertSame('valor-novo', $cofre->obter('chave'));

        $antiga = DB::table('empresa_segredos')->where('versao', 1)->first();
        $this->assertNull($antiga->valor);
        $this->assertNotNull($antiga->substituido_em);
    }

    public function test_remover_apaga_o_valor_e_o_segredo_deixa_de_existir(): void
    {
        $cofre = $this->como($this->empresa('640000006'));

        $cofre->guardar('chave', self::SEGREDO);
        $cofre->remover('chave');

        $this->assertFalse($cofre->existe('chave'));
        $this->assertNull($cofre->obter('chave'));
        $this->assertSame(0, DB::table('empresa_segredos')->whereNotNull('valor')->count());
    }

    public function test_a_auditoria_regista_acessos_sem_nunca_guardar_o_valor(): void
    {
        $cofre = $this->como($this->empresa('640000007'));

        $cofre->guardar('chave', self::SEGREDO);
        $cofre->obter('chave');
        $cofre->guardar('chave', 'outro-valor-secreto');

        $texto = $this->auditoriaEmTexto();

        $this->assertStringContainsString('segredo.criado', $texto);
        $this->assertStringContainsString('segredo.lido', $texto);
        $this->assertStringContainsString('segredo.rotacionado', $texto);
        $this->assertStringNotContainsString(self::SEGREDO, $texto);
        $this->assertStringNotContainsString('outro-valor-secreto', $texto);
    }

    public function test_leitura_sem_auditoria_nao_deixa_registo(): void
    {
        $cofre = $this->como($this->empresa('640000008'));
        $cofre->guardar('chave', self::SEGREDO);

        $antes = substr_count($this->auditoriaEmTexto(), 'segredo.lido');
        $cofre->obter('chave', auditar: false);

        $this->assertSame($antes, substr_count($this->auditoriaEmTexto(), 'segredo.lido'));
    }

    public function test_o_modelo_nunca_expoe_o_valor_em_json(): void
    {
        $cofre = $this->como($this->empresa('640000009'));
        $cofre->guardar('chave', self::SEGREDO);

        $json = EmpresaSegredo::query()->first()->toJson();

        $this->assertStringNotContainsString(self::SEGREDO, $json);
        $this->assertStringNotContainsString('"valor"', $json);
    }

    public function test_nome_e_valor_invalidos_sao_recusados(): void
    {
        $cofre = $this->como($this->empresa('640000010'));

        foreach (['', 'Maiusculas', 'com espaco', '../fuga', str_repeat('a', 101)] as $nome) {
            try {
                $cofre->guardar($nome, 'x');
                $this->fail("O nome [{$nome}] devia ser recusado.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $cofre->guardar('chave', '');
    }
}
