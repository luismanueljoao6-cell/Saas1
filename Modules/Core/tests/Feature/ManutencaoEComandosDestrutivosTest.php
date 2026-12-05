<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\Facades\DB;
use Modules\Core\Providers\CoreServiceProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class ManutencaoEComandosDestrutivosTest extends TestCase
{
    protected function tearDown(): void
    {
        DB::prohibitDestructiveCommands(false);
        RollbackCommand::prohibit(false);

        parent::tearDown();
    }

    private function evento(string $nome): ?object
    {
        foreach (app(Schedule::class)->events() as $evento) {
            if ($evento->description === $nome) {
                return $evento;
            }
        }

        return null;
    }

    private function aplicarProibicao(): void
    {
        (new ReflectionMethod(CoreServiceProvider::class, 'proibirComandosDestrutivos'))
            ->invoke(new CoreServiceProvider($this->app));
    }

    private function proibido(string $comando): bool
    {
        return (bool) (new ReflectionClass($comando))->getStaticPropertyValue('prohibitedFromRunning');
    }

    public function test_agenda_a_limpeza_diaria_de_tokens_de_api(): void
    {
        $evento = $this->evento('core:sanctum-prune-expired');

        $this->assertNotNull($evento);
        $this->assertSame('30 3 * * *', $evento->expression);
        $this->assertStringContainsString('sanctum:prune-expired', $evento->command);
        $this->assertStringContainsString('--hours=48', $evento->command);
        $this->assertTrue($evento->onOneServer);
    }

    public function test_agenda_a_limpeza_diaria_de_tokens_de_redefinicao(): void
    {
        $evento = $this->evento('core:auth-clear-resets');

        $this->assertNotNull($evento);
        $this->assertSame('35 3 * * *', $evento->expression);
        $this->assertStringContainsString('auth:clear-resets', $evento->command);
    }

    public function test_agenda_a_limpeza_diaria_de_jobs_falhados(): void
    {
        $evento = $this->evento('core:queue-prune-failed');

        $this->assertNotNull($evento);
        $this->assertSame('40 3 * * *', $evento->expression);
        $this->assertStringContainsString('queue:prune-failed', $evento->command);
        $this->assertStringContainsString('--hours=720', $evento->command);
    }

    public function test_nao_agenda_a_limpeza_do_historico_de_auditoria(): void
    {
        foreach (app(Schedule::class)->events() as $evento) {
            $this->assertStringNotContainsString('activitylog:clean', (string) $evento->command);
        }
    }

    public function test_em_producao_bloqueia_todos_os_comandos_destrutivos_previstos(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->aplicarProibicao();

        foreach ([
            FreshCommand::class,
            RefreshCommand::class,
            ResetCommand::class,
            RollbackCommand::class,
            WipeCommand::class,
        ] as $comando) {
            $this->assertTrue($this->proibido($comando), $comando);
        }
    }

    public function test_fora_de_producao_os_comandos_destrutivos_continuam_permitidos(): void
    {
        $this->aplicarProibicao();

        foreach ([
            FreshCommand::class,
            RefreshCommand::class,
            ResetCommand::class,
            RollbackCommand::class,
            WipeCommand::class,
        ] as $comando) {
            $this->assertFalse($this->proibido($comando), $comando);
        }
    }

    public function test_a_proibicao_pode_ser_desligada_por_configuracao(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['core.seguranca.proibir_comandos_destrutivos' => false]);

        $this->aplicarProibicao();

        foreach ([
            FreshCommand::class,
            RefreshCommand::class,
            ResetCommand::class,
            RollbackCommand::class,
            WipeCommand::class,
        ] as $comando) {
            $this->assertFalse($this->proibido($comando), $comando);
        }
    }
}
