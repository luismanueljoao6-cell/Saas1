<?php

namespace Modules\Atelier\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

class PedidoMudouEstado
{
    use Dispatchable;
    use InteractsWithSockets;

    public readonly string $eventId;

    public function __construct(
        public int $empresaId,
        public int $pedidoId,
        public string $estadoNovo,
        public string $estadoAnterior,
        ?string $eventId = null,
    ) {
        $this->eventId = $eventId ?? (string) Str::uuid();
    }
}
