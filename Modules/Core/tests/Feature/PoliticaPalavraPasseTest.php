<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class PoliticaPalavraPasseTest extends TestCase
{
    private function falha(string $palavraPasse): bool
    {
        return Validator::make(
            ['password' => $palavraPasse],
            ['password' => [Password::defaults()]],
        )->fails();
    }

    public function test_recusa_palavras_passe_com_menos_de_12_caracteres(): void
    {
        $this->assertTrue($this->falha('Abcdef-1234'));
        $this->assertFalse($this->falha('Abcdef-12345'));
    }

    public function test_nao_exige_regras_artificiais_de_composicao(): void
    {
        $this->assertFalse($this->falha('password-segura'));
    }

    public function test_fora_de_producao_nao_consulta_o_servico_de_fugas(): void
    {
        Http::fake();

        $this->assertFalse($this->falha('Senha-Forte-123!'));

        Http::assertNothingSent();
    }

    public function test_em_producao_recusa_palavras_passe_comprometidas(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $palavraPasse = 'Senha-Forte-123!';
        $sufixo = substr(strtoupper(sha1($palavraPasse)), 5);
        Http::fake(['api.pwnedpasswords.com/*' => Http::response($sufixo.':9999', 200)]);

        $this->assertTrue($this->falha($palavraPasse));
    }

    public function test_em_producao_aceita_palavras_passe_que_nao_constam_das_fugas(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('0000000000000000000000000000000000A:5', 200)]);

        $this->assertFalse($this->falha('Senha-Forte-123!'));
    }

    public function test_em_producao_aceita_quando_o_servico_de_fugas_responde_com_erro(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 500)]);

        $this->assertFalse($this->falha('Senha-Forte-123!'));
    }
}
