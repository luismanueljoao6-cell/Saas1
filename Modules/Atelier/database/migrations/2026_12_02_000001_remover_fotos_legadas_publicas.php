<?php

use Illuminate\\Database\\Migrations\\Migration;

return new class extends Migration
{
    /**
     * A remoção de ficheiros não pertence ao ciclo automático de migrations.
     *
     * A limpeza é uma operação operacional explícita, executada por
     * atelier:fotos-legadas-limpar. Por defeito, o comando apenas simula;
     * a alteração dos discos exige --confirmar após backup e inventário.
     */
    public function up(): void
    {
        // Intencionalmente sem efeitos sobre os discos.
    }

    public function down(): void
    {
        // Não republicar fotografias pessoais durante rollback.
    }
};
