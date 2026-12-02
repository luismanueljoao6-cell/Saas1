<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concessoes_permissoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('utilizador_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('permissao_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('concedida_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('revogada_por_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('ativa')->default(true);
            $table->string('motivo', 500)->nullable();
            $table->timestamp('concedida_em');
            $table->timestamp('revogada_em')->nullable();
            $table->timestamps();

            // Um registo por (empresa, utilizador, permissão); revogar/reactivar
            // atualiza o estado e a auditoria conserva o histórico das operações.
            $table->unique(['empresa_id', 'utilizador_id', 'permissao_id'], 'concessoes_empresa_utilizador_permissao_unique');
            $table->index(['empresa_id', 'utilizador_id', 'ativa']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('concessoes_permissoes');
    }
};
