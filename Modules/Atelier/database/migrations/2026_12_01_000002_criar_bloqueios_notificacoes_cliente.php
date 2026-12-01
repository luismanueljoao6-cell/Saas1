<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('atelier_notificacoes_bloqueios', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('cliente_id');
            $table->string('motivo', 80);
            $table->timestamps();
            $table->unique(['empresa_id', 'cliente_id'], 'atelier_notif_bloq_empresa_cliente_uq');
            $table->index(['cliente_id', 'empresa_id'], 'atelier_notif_bloq_cliente_empresa_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atelier_notificacoes_bloqueios');
    }
};
