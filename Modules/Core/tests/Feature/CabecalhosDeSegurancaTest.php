<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CabecalhosDeSegurancaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_as_paginas_web_levam_os_cabecalhos_basicos(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_csp_comeca_em_report_only_sem_permitir_inline_scripts(): void
    {
        $resposta = $this->get('/login')->assertOk();

        $politica = $resposta->headers->get('Content-Security-Policy-Report-Only');

        $this->assertNotNull($politica);
        $this->assertStringContainsString("default-src 'self'", $politica);
        $this->assertStringContainsString("object-src 'none'", $politica);
        $this->assertStringContainsString("script-src 'self' https://cdn.jsdelivr.net", $politica);
        $this->assertStringNotContainsString("'unsafe-inline'", $politica);
        $this->assertStringNotContainsString("'unsafe-eval'", $politica);
        $this->assertFalse($resposta->headers->has('Content-Security-Policy'));
    }

    public function test_modo_csp_invalido_recua_para_report_only(): void
    {
        config(['core.seguranca.csp_modo' => 'valor-invalido']);

        $this->get('/login')
            ->assertOk()
            ->assertHeader('Content-Security-Policy-Report-Only');
    }

    public function test_csp_pode_ser_desligada_explicitamente(): void
    {
        config(['core.seguranca.csp_modo' => 'off']);

        $this->get('/login')
            ->assertOk()
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_csp_pode_ser_promovida_para_enforce_por_configuracao(): void
    {
        config(['core.seguranca.csp_modo' => 'enforce']);

        $resposta = $this->get('/login')->assertOk();

        $this->assertTrue($resposta->headers->has('Content-Security-Policy'));
        $this->assertFalse($resposta->headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_hsts_so_aparece_sobre_https(): void
    {
        $this->get('https://localhost/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_nao_substitui_um_cabecalho_que_a_resposta_ja_tem(): void
    {
        Route::middleware('web')->get('/_teste/referrer', fn () => response('ok', 200, [
            'Referrer-Policy' => 'no-referrer',
        ]));

        $this->get('/_teste/referrer')
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_nao_substitui_uma_csp_ja_definida_pela_resposta(): void
    {
        Route::middleware('web')->get('/_teste/csp', fn () => response('ok', 200, [
            'Content-Security-Policy-Report-Only' => "default-src 'none'",
        ]));

        $this->get('/_teste/csp')
            ->assertOk()
            ->assertHeader('Content-Security-Policy-Report-Only', "default-src 'none'");
    }

    public function test_pode_ser_desligado_por_configuracao(): void
    {
        config(['core.seguranca.cabecalhos' => false]);

        $this->get('/login')
            ->assertOk()
            ->assertHeaderMissing('X-Frame-Options')
            ->assertHeaderMissing('X-Content-Type-Options')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }
}
