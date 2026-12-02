<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recibos', function (Blueprint $table): void {
            $table->json('alocacoes_fiscais')->nullable()->after('meio_pagamento');
        });
    }

    public function down(): void
    {
        Schema::table('recibos', function (Blueprint $table): void {
            $table->dropColumn('alocacoes_fiscais');
        });
    }
};
