<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recibos', function (Blueprint $table): void {
            $table->json('snapshot_fiscal')->nullable()->after('alocacoes_fiscais');
        });
    }

    public function down(): void
    {
        Schema::table('recibos', function (Blueprint $table): void {
            $table->dropColumn('snapshot_fiscal');
        });
    }
};
