<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresa_segredos', function (Blueprint $table) {
            $table->id();
            // RESTRICT: apagar uma empresa nunca leva os segredos atrás (a eliminação é lógica).
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            // Referência estável escolhida pelo módulo consumidor, ex.: faturacao.chave_privada
            $table->string('nome', 100);
            // 1, 2, 3...: cada guardar() cria uma versão nova (rotação); a anterior fica inativa.
            $table->unsignedInteger('versao');
            // Cifrado em repouso (cast 'encrypted', APP_KEY). Nulo depois de revogado.
            $table->longText('valor')->nullable();
            // Identifica o segredo sem o expor (HMAC truncado), para comparar rotações.
            $table->string('impressao', 16);
            $table->boolean('ativo')->default(true);
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revogado_em')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'nome', 'versao']);
            $table->index(['empresa_id', 'nome', 'ativo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresa_segredos');
    }
};
