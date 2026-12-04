<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Services\CicloDeVidaEmpresaService;
use Tests\TestCase;

class CicloDeVidaCredenciaisTest extends TestCase
{
    use RefreshDatabase;

    private static int $nif = 650000000;

    protected function empresa(): Empresa
    {
        $nif = (string) self::$nif++;

        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function utilizador(Empresa $empresa): User
    {
        return User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$empresa->nif,
            'email' => 'u'.$empresa->nif.'@teste.test',
            'password' => 'Senha-Forte-123!',
        ]);
    }

    protected function servico(): CicloDeVidaEmpresaService
    {
        return app(CicloDeVidaEmpresaService::class);
    }

    public function test_eliminar_revoga_os_tokens_de_api_so_da_empresa_eliminada(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $utilizadorA = $this->utilizador($a);
        $utilizadorB = $this->utilizador($b);
        $utilizadorA->createToken('integracao');
        $utilizadorB->createToken('integracao');

        $this->servico()->eliminar($a->id);

        $this->assertSame(0, $utilizadorA->tokens()->count());
        $this->assertSame(1, $utilizadorB->tokens()->count());
    }

    public function test_restaurar_nao_devolve_os_tokens_revogados(): void
    {
        $empresa = $this->empresa();
        $utilizador = $this->utilizador($empresa);
        $utilizador->createToken('integracao');

        $this->servico()->eliminar($empresa->id);
        $this->servico()->restaurar($empresa->id);

        $this->assertSame(0, $utilizador->tokens()->count());
    }

    public function test_eliminar_empresa_sem_utilizadores_nao_falha(): void
    {
        $empresa = $this->empresa();

        $this->assertTrue($this->servico()->eliminar($empresa->id));
        $this->assertSoftDeleted('empresas', ['id' => $empresa->id]);
    }

    public function test_eliminar_remove_as_sessoes_web_dos_utilizadores_da_empresa(): void
    {
        if (! Schema::hasTable('sessions')) {
            $this->markTestSkipped('Tabela sessions indisponível neste ambiente de testes.');
        }

        config(['session.driver' => 'database']);

        $a = $this->empresa();
        $b = $this->empresa();
        $utilizadorA = $this->utilizador($a);
        $utilizadorB = $this->utilizador($b);

        DB::table('sessions')->insert([
            ['id' => 'sessao-a', 'user_id' => $utilizadorA->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'teste', 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => 'sessao-b', 'user_id' => $utilizadorB->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'teste', 'payload' => '', 'last_activity' => now()->timestamp],
        ]);

        $this->servico()->eliminar($a->id);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $utilizadorA->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $utilizadorB->id)->count());
    }
}
