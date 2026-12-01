<?php

namespace Modules\Atelier\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Atelier\Events\PedidoMudouEstado;
use Modules\Atelier\Models\Pedido;
use Modules\Atelier\Services\Notificacoes\NotificadorClienteService;
use Modules\Core\Services\TenantManager;

/**
 * Notifica o cliente após a alteração do pedido. O evento transporta apenas
 * IDs e o estado que originou a notificação; o worker volta a carregar os
 * dados dentro do tenant correto.
 */
class EnviarNotificacaoMudancaEstado implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(
        protected NotificadorClienteService $notificador,
        protected TenantManager $tenantManager,
    ) {}

    public function handle(PedidoMudouEstado $event): void
    {
        $this->tenantManager->comEmpresa($event->empresaId, function () use ($event): void {
            $pedido = Pedido::query()
                ->where('empresa_id', $event->empresaId)
                ->with(['cliente', 'empresa'])
                ->find($event->pedidoId);

            if (! $pedido || ! $pedido->cliente || ! $pedido->empresa) {
                return;
            }

            $mensagem = $this->mensagemPara($pedido, $event->estadoNovo);

            if ($mensagem === null) {
                return;
            }

            $this->notificador->notificar(
                $pedido->cliente,
                "Atualização do seu pedido — {$pedido->empresa->nome_comercial}",
                $mensagem,
            );
        });
    }

    protected function mensagemPara(Pedido $pedido, string $estadoNovo): ?string
    {
        return match ($estadoNovo) {
            'primeira_prova' => 'A sua peça está pronta para a 1ª prova! Entraremos em contacto para agendar.',
            'ajustes' => 'A sua peça está em fase de ajustes finais.',
            'pronto_para_retirada' => $this->mensagemProntoParaRetirada($pedido),
            'entregue' => 'A sua peça foi entregue. Obrigado por confiar no nosso atelier!',
            'cancelado' => 'O seu pedido foi cancelado. Contacte-nos se tiver alguma dúvida.',
            default => null,
        };
    }

    protected function mensagemProntoParaRetirada(Pedido $pedido): string
    {
        $saldo = $pedido->saldoEmFalta();

        if ($saldo > 0) {
            $valorFormatado = number_format($saldo, 2, ',', '.');

            return "A sua peça está pronta para retirada! Saldo pendente: {$valorFormatado} AOA.";
        }

        return 'A sua peça está pronta para retirada! Não há saldo pendente.';
    }
}
