<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Tests\TestCase;

class PredicadosUtilizadorTest extends TestCase
{
    use RefreshDatabase;

    private static int $contador = 640000000;

    protected function empresa(): Empresa
    {
        $nif = (string) self::$contador++;

        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function utilizador(?Empresa $empresa, bool $superAdmin = false): User
    {
        $utilizador = User::create([
            'empresa_id' => $empresa?->id,
            'name' => 'Utilizador',
            'email' => 'u'.(self::$contador++).'@teste.test',
            'password' => 'Senha-Forte-123!',
        ]);

        if ($superAdmin) {
            $utilizador->forceFill(['is_super_admin' => true])->save();
        }

        return User::findOrFail($utilizador->id);
    }

    public function test_super_admin_da_plataforma_e_global_e_sem_empresa(): void
    {
        $this->assertTrue($this->utilizador(null, superAdmin: true)->ehSuperAdminDaPlataforma());
    }

    public function test_super_admin_associado_a_empresa_nao_e_super_admin_da_plataforma(): void
    {
        $this->assertFalse($this->utilizador($this->empresa(), superAdmin: true)->ehSuperAdminDaPlataforma());
    }

    public function test_utilizador_normal_nao_e_super_admin_da_plataforma(): void
    {
        $this->assertFalse($this->utilizador($this->empresa())->ehSuperAdminDaPlataforma());
        $this->assertFalse($this->utilizador(null)->ehSuperAdminDaPlataforma());
    }

    public function test_empresa_so_fica_indisponivel_depois_de_eliminada(): void
    {
        $empresa = $this->empresa();
        $id = $this->utilizador($empresa)->id;

        $this->assertFalse(User::findOrFail($id)->empresaIndisponivel());

        $empresa->delete();

        $this->assertTrue(User::findOrFail($id)->empresaIndisponivel());
    }

    public function test_super_admin_associado_a_empresa_nao_ignora_empresa_eliminada(): void
    {
        $empresa = $this->empresa();
        $utilizador = $this->utilizador($empresa, superAdmin: true);

        $this->assertFalse($utilizador->ehSuperAdminDaPlataforma());
        $this->assertFalse($utilizador->empresaIndisponivel());

        $empresa->delete();

        $this->assertTrue($utilizador->empresaIndisponivel());
    }

    public function test_utilizador_sem_empresa_nao_tem_empresa_indisponivel(): void
    {
        $this->assertFalse($this->utilizador(null, superAdmin: true)->empresaIndisponivel());
        $this->assertFalse($this->utilizador(null)->empresaIndisponivel());
    }
}
