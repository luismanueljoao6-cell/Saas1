<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notas_credito_debito', function (Blueprint $table) {
            $table->string('tipo_correcao', 20)->nullable()
                ->comment('Intenção fiscal explícita: anulacao ou rectificacao; null preserva documentos legados.');
        });

        Schema::table('notas_credito_debito_linhas', function (Blueprint $table) {
            $table->foreignId('fatura_linha_id')->nullable()
                ->after('nota_credito_debito_id')
                ->constrained('fatura_linhas')
                ->restrictOnDelete();
            $table->string('tipo_ajuste', 20)->nullable()
                ->comment('quantidade ou valor; null apenas em linhas legadas e notas de débito.');
            $table->unique(
                ['nota_credito_debito_id', 'fatura_linha_id'],
                'nc_linhas_nota_origem_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('notas_credito_debito_linhas', function (Blueprint $table) {
            $table->dropUnique('nc_linhas_nota_origem_unique');
            $table->dropConstrainedForeignId('fatura_linha_id');
            $table->dropColumn('tipo_ajuste');
        });

        Schema::table('notas_credito_debito', function (Blueprint $table) {
            $table->dropColumn('tipo_correcao');
        });
    }
};
