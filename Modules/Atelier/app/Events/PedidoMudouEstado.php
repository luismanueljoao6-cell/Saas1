<?php

namespace Modules\Atelier\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;

class PedidoMudouEstado
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public int $empresaId,
        public int $pedidoId,
        public string $estadoNovo,
        public string $estadoAnterior,
    ) {}
}
