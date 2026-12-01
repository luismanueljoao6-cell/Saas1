<?php

namespace Modules\Atelier\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Atelier\Services\CrmService;
use Modules\Atelier\Services\Notificacoes\NotificadorClienteService;
use Modules\Atelier\Services\PortalLinkService;
use Modules\Core\Models\Empresa;
use Modules\Core\Services\TenantManager;
use Throwable;

/**
 * Descobre globalmente apenas IDs de empresas. Toda a leitura e operação
 * de negócio subsequente decorre dentro de comEmpresa(), incluindo o team
 * do Spatie Permission.
 */
class VerificarAniversariosJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(
        TenantManager $tenantManager,
        CrmService $crmService,
        NotificadorClienteService $notificador,
        PortalLinkService $linkService,
    ): void {
        DB::table('empresas')
            ->select('id')
            ->orderBy('id')
            ->chunkById(200, function ($empresas) use ($tenantManager, $crmService, $notificador, $linkService): void {
                foreach ($empresas as $registo) {
                    $empresaId = (int) $registo->id;

                    try {
                        $tenantManager->comEmpresa($empresaId, function () use (
                            $empresaId,
                            $crmService,
                            $notificador,
                            $linkService,
                        ): void {
                            $empresa = Empresa::query()->find($empresaId);

                            if (! $empresa || ! $empresa->temAcesso() || ! $empresa->temServico('atelier')) {
                                return;
                            }

                            foreach ($crmService->aniversariantesHoje($empresaId) as $cliente) {
                                $chave = "atelier:aniversario:{$empresaId}:{$cliente->id}:".now()->format('Y-m-d');

                                // A reserva impede duplicados entre workers concorrentes.
                                if (! Cache::add($chave, 1, now()->addDays(2))) {
                                    continue;
                                }

                                try {
                                    $notificador->notificar(
                                        $cliente,
                                        "Feliz Aniversário! — {$empresa->nome_comercial}",
                                        "Hoje é um dia especial! A equipa do {$empresa->nome_comercial} deseja-lhe um feliz aniversário."
                                            ."\n\nPara deixar de receber estas mensagens: ".$linkService->gerarLinkCancelarMarketing($cliente),
                                    );
                                } catch (Throwable $e) {
                                    // A notificação legada não expõe um resultado final
                                    // por canal; não removemos a reserva para evitar duplicar
                                    // um envio cujo resultado possa ser desconhecido.
                                    Log::error('Atelier: falha ao notificar aniversariante', [
                                        'empresa_id' => $empresaId,
                                        'cliente_id' => $cliente->id,
                                        'erro' => $e->getMessage(),
                                    ]);
                                }
                            }
                        });
                    } catch (Throwable $e) {
                        Log::error('Atelier: falha ao processar aniversários da empresa', [
                            'empresa_id' => $empresaId,
                            'erro' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }
}
