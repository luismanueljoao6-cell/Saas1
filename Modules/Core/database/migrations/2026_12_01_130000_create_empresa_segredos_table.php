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
            $table->string('nome', 100);
            $table->unsignedInteger('versao');
            // Cifrado pela aplicação (cast 'encrypted', chave APP_KEY). Null = versão substituída ou removida.
            $table->text('valor')->nullable();
            $table->timestamp('substituido_em')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'nome', 'versao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresa_segredos');
    }
};
