<?php

namespace Modules\Atelier\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Atelier\Models\Campanha;
use Modules\Core\Services\TenantManager;

/**
 * Descobre apenas os pares empresa/campanha globalmente e volta a entrar
 * no contexto de cada empresa antes de ler ou despachar trabalho de negócio.
 * O envio propriamente dito fica em DispararCampanhaJob.
 */
class EnviarCampanhasAgendadasJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 900;

    public function handle(TenantManager $tenantManager): void
    {
        DB::table('atelier_campanhas')
            ->select(['empresa_id', 'id'])
            ->where('estado', 'agendada')
            ->where('agendada_para', '<=', now())
            // O estado pode mudar enquanto os jobs despachados são processados.
            // chunkById evita saltar campanhas quando o conjunto diminui.
            ->orderBy('id')
            ->chunkById(500, function ($campanhas) use ($tenantManager): void {
                foreach ($campanhas as $registo) {
                    $tenantManager->comEmpresa((int) $registo->empresa_id, function () use ($registo): void {
                        $campanha = Campanha::query()
                            ->where('empresa_id', (int) $registo->empresa_id)
                            ->where('estado', 'agendada')
                            ->where('agendada_para', '<=', now())
                            ->find((int) $registo->id);

                        if ($campanha !== null) {
                            DispararCampanhaJob::dispatch((int) $campanha->id);
                        }
                    });
                }
            }, 'id');
    }
}
