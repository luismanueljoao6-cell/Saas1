<?php

namespace Modules\\Core\\Tests\\Feature;

use Illuminate\\Contracts\\Encryption\\DecryptException;
use Illuminate\\Encryption\\Encrypter;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Modules\\Core\\Models\\Empresa;
use Modules\\Core\\Services\\SecretStorage;
use Tests\\TestCase;

class RecifrarSegredosCommandTest extends TestCase
{
    use RefreshDatabase;

    private static int $nif = 660000000;

    protected function empresa(): Empresa
    {
        $nif = (string) self::$nif++;

        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function novaChave(): string
    {
        return Encrypter::generateKey((string) config('app.cipher'));
    }

    protected function cifrador(string $chave): Encrypter
    {
        return new Encrypter($chave, (string) config('app.cipher'));
    }

    protected function inserir(Empresa $empresa, ?string $payload, bool $revogado = false): int
    {
        return DB::table('empresa_segredos')->insertGetId([
            'empresa_id' => $empresa->id,
            'nome' => 'faturacao.chave_privada',
            'versao' => 1,
            'valor' => $payload,
            'impressao' => 'impressao-antiga',
            'ativo' => ! $revogado,
            'revogado_em' => $revogado ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function linha(int $id): object
    {
        return DB::table('empresa_segredos')->where('id', $id)->first();
    }

    public function test_recifra_segredo_antigo_com_a_chave_atual(): void
    {
        $antiga = $this->novaChave();
        $id = $this->inserir($this->empresa(), $this->cifrador($antiga)->encryptString('segredo-123'));
        Crypt::previousKeys([$antiga]);

        $this->artisan('core:segredos-recifrar')
            ->expectsOutputToContain('Recifrados: 1')
            ->assertExitCode(0);

        $linha = $this->linha($id);
        $this->assertSame('segredo-123', $this->cifrador(Crypt::getKey())->decryptString($linha->valor));
        $this->assertSame(app(SecretStorage::class)->impressao('segredo-123'), $linha->impressao);

        $this->expectException(DecryptException::class);
        $this->cifrador($antiga)->decryptString($linha->valor);
    }

    public function test_segredo_ja_cifrado_com_a_chave_atual_e_ignorado_sem_reescrita(): void
    {
        $payload = Crypt::encryptString('segredo-atual');
        $id = $this->inserir($this->empresa(), $payload);
        DB::table('empresa_segredos')->where('id', $id)->update([
            'impressao' => app(SecretStorage::class)->impressao('segredo-atual'),
        ]);

        $this->artisan('core:segredos-recifrar')
            ->expectsOutputToContain('Recifrados: 0')
            ->expectsOutputToContain('Ignorados: 1')
            ->assertExitCode(0);

        $this->assertSame($payload, $this->linha($id)->valor);
    }

    public function test_segunda_execucao_e_idempotente(): void
    {
        $antiga = $this->novaChave();
        $id = $this->inserir($this->empresa(), $this->cifrador($antiga)->encryptString('segredo-123'));
        Crypt::previousKeys([$antiga]);

        $this->artisan('core:segredos-recifrar')->assertExitCode(0);
        $payloadAtual = $this->linha($id)->valor;

        $this->artisan('core:segredos-recifrar')
            ->expectsOutputToContain('Recifrados: 0')
            ->assertExitCode(0);

        $this->assertSame($payloadAtual, $this->linha($id)->valor);
    }

    public function test_simular_nao_altera_o_registo(): void
    {
        $antiga = $this->novaChave();
        $payload = $this->cifrador($antiga)->encryptString('segredo-123');
        $id = $this->inserir($this->empresa(), $payload);
        Crypt::previousKeys([$antiga]);

        $this->artisan('core:segredos-recifrar --simular')
            ->expectsOutputToContain('Recifrados: 1')
            ->assertExitCode(0);

        $this->assertSame($payload, $this->linha($id)->valor);
    }

    public function test_segredo_que_nenhuma_chave_decifra_fica_intacto_e_da_erro(): void
    {
        $payload = $this->cifrador($this->novaChave())->encryptString('segredo-123');
        $id = $this->inserir($this->empresa(), $payload);

        $this->artisan('core:segredos-recifrar')
            ->expectsOutputToContain('Falhas: 1')
            ->assertExitCode(1);

        $this->assertSame($payload, $this->linha($id)->valor);
    }

    public function test_so_recifra_a_empresa_indicada(): void
    {
        $antiga = $this->novaChave();
        $a = $this->empresa();
        $b = $this->empresa();
        $idA = $this->inserir($a, $this->cifrador($antiga)->encryptString('a'));
        $payloadB = $this->cifrador($antiga)->encryptString('b');
        $idB = $this->inserir($b, $payloadB);
        Crypt::previousKeys([$antiga]);

        $this->artisan("core:segredos-recifrar --empresa={$a->id}")->assertExitCode(0);

        $this->assertSame('a', $this->cifrador(Crypt::getKey())->decryptString($this->linha($idA)->valor));
        $this->assertSame($payloadB, $this->linha($idB)->valor);
    }

    public function test_segredos_revogados_sem_valor_sao_ignorados(): void
    {
        $this->inserir($this->empresa(), null, revogado: true);

        $this->artisan('core:segredos-recifrar')
            ->expectsOutputToContain('Segredos verificados: 0')
            ->assertExitCode(0);
    }

    public function test_recusa_um_id_de_empresa_invalido(): void
    {
        $this->artisan('core:segredos-recifrar --empresa=abc')
            ->expectsOutputToContain('inteiro positivo')
            ->assertExitCode(1);
    }
}
