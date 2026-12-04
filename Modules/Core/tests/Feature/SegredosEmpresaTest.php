<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Core\Contracts\AuditLoggerInterface;
use Modules\Core\Contracts\SecretStorageInterface;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\EmpresaSegredo;
use Modules\Core\Services\TenantManager;
use Tests\TestCase;
use Throwable;

class SegredosEmpresaTest extends TestCase
{
    use RefreshDatabase;

    protected const NOME = 'faturacao.chave_privada';

    protected const VALOR = "-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBgkqhkiG9w0BAQEFAASC\n-----END PRIVATE KEY-----";

    protected object $auditoria;

    protected function setUp(): void
    {
        parent::setUp();

        $this->auditoria = new class implements AuditLoggerInterface
        {
            public array $eventos = [];

            public function record(string $description, array $properties = [], ?Model $subject = null, ?Model $causer = null, string $logName = 'core'): void
            {
                $this->eventos[] = [
                    'descricao' => $description,
                    'propriedades' => $properties,
                    'empresa_id' => $subject?->getAttribute('empresa_id'),
                ];
            }
        };

        $this->app->instance(AuditLoggerInterface::class, $this->auditoria);
    }

    protected function empresa(string $nif): Empresa
    {
        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    /** Corre $acao com o SecretStorage, dentro do contexto da empresa. */
    protected function em(Empresa $empresa, callable $acao): mixed
    {
        return app(TenantManager::class)->comEmpresa(
            (int) $empresa->id,
            fn () => $acao(app(SecretStorageInterface::class)),
        );
    }

    public function test_o_valor_fica_cifrado_em_repouso_e_volta_igual(): void
    {
        $a = $this->empresa('560000001');

        $this->assertSame(1, $this->em($a, fn ($s) => $s->guardar(self::NOME, self::VALOR)));

        $bruto = DB::table('empresa_segredos')->value('valor');
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', $bruto);
        $this->assertSame(self::VALOR, Crypt::decryptString($bruto));
        $this->assertSame(self::VALOR, $this->em($a, fn ($s) => $s->obter(self::NOME)));
    }

    public function test_guardar_outra_vez_cria_nova_versao_e_a_antiga_fica_inativa(): void
    {
        $a = $this->empresa('560000001');

        $this->assertSame(1, $this->em($a, fn ($s) => $s->guardar(self::NOME, 'valor-v1')));
        $this->assertSame(2, $this->em($a, fn ($s) => $s->guardar(self::NOME, 'valor-v2')));

        $this->assertSame('valor-v2', $this->em($a, fn ($s) => $s->obter(self::NOME)));
        $this->assertSame('valor-v1', $this->em($a, fn ($s) => $s->obter(self::NOME, 1)));
        $this->assertSame(2, $this->em($a, fn ($s) => $s->versaoAtual(self::NOME)));
        $this->assertSame(1, DB::table('empresa_segredos')->where('ativo', true)->count());
    }

    public function test_uma_empresa_nao_ve_nem_afeta_os_segredos_de_outra(): void
    {
        $a = $this->empresa('560000001');
        $b = $this->empresa('560000002');

        $this->em($a, fn ($s) => $s->guardar(self::NOME, 'segredo-da-empresa-a'));

        $this->assertNull($this->em($b, fn ($s) => $s->obter(self::NOME)));
        $this->assertFalse($this->em($b, fn ($s) => $s->existe(self::NOME)));
        $this->assertSame(1, $this->em($b, fn ($s) => $s->guardar(self::NOME, 'segredo-da-empresa-b')));

        $this->em($b, fn ($s) => $s->revogar(self::NOME, 1));

        $this->assertSame('segredo-da-empresa-a', $this->em($a, fn ($s) => $s->obter(self::NOME)));
        $this->assertNull($this->em($b, fn ($s) => $s->obter(self::NOME)));
    }

    public function test_sem_empresa_definida_falha_e_nao_guarda_nada(): void
    {
        try {
            app(SecretStorageInterface::class)->guardar(self::NOME, self::VALOR);
            $this->fail('Era esperada uma exceção sem empresa definida.');
        } catch (Throwable $e) {
            $this->assertStringNotContainsString('Era esperada', $e->getMessage());
        }

        $this->assertSame(0, DB::table('empresa_segredos')->count());
    }

    public function test_revogar_apaga_o_valor_e_e_idempotente(): void
    {
        $a = $this->empresa('560000001');
        $this->em($a, fn ($s) => $s->guardar(self::NOME, 'valor-v1'));

        $this->em($a, fn ($s) => $s->revogar(self::NOME, 1));
        $this->em($a, fn ($s) => $s->revogar(self::NOME, 1));
        $this->em($a, fn ($s) => $s->revogar(self::NOME, 99));

        $this->assertNull($this->em($a, fn ($s) => $s->obter(self::NOME)));
        $this->assertNull($this->em($a, fn ($s) => $s->obter(self::NOME, 1)));
        $this->assertFalse($this->em($a, fn ($s) => $s->existe(self::NOME)));

        $linha = DB::table('empresa_segredos')->first();
        $this->assertNull($linha->valor);
        $this->assertNotNull($linha->revogado_em);
        $this->assertSame(0, (int) $linha->ativo);
    }

    public function test_nomes_e_valores_invalidos_sao_recusados(): void
    {
        $a = $this->empresa('560000001');

        foreach (['', 'ab', 'Com Espaco', 'MAIUSCULAS', "x\ny.z", '../etc/passwd'] as $nome) {
            try {
                $this->em($a, fn ($s) => $s->guardar($nome, 'valor'));
                $this->fail("O nome [{$nome}] devia ser recusado.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        try {
            $this->em($a, fn ($s) => $s->guardar(self::NOME, ''));
            $this->fail('Um valor vazio devia ser recusado.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(0, DB::table('empresa_segredos')->count());
    }

    public function test_a_auditoria_regista_o_acesso_mas_nunca_o_valor(): void
    {
        $a = $this->empresa('560000001');

        $this->em($a, function ($s) {
            $s->guardar(self::NOME, self::VALOR);
            $s->obter(self::NOME);
            $s->revogar(self::NOME, 1);
        });

        $this->assertSame(
            ['segredo.guardado', 'segredo.lido', 'segredo.revogado'],
            array_column($this->auditoria->eventos, 'descricao'),
        );
        $this->assertSame(['referencia' => self::NOME, 'versao' => 1], $this->auditoria->eventos[0]['propriedades']);
        $this->assertSame((int) $a->id, (int) $this->auditoria->eventos[0]['empresa_id']);

        $json = json_encode($this->auditoria->eventos);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', $json);
        $this->assertStringNotContainsString('MIIEvQIBADANBgkqhkiG9w0BAQEFAASC', $json);
    }

    public function test_o_modelo_nunca_expoe_o_valor(): void
    {
        $a = $this->empresa('560000001');
        $this->em($a, fn ($s) => $s->guardar(self::NOME, self::VALOR));

        $modelo = EmpresaSegredo::withoutGlobalScopes()->firstOrFail();

        $this->assertArrayNotHasKey('valor', $modelo->toArray());
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', $modelo->toJson());
    }
}
