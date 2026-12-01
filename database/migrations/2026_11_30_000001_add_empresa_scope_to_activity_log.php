<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->unsignedBigInteger('empresa_id')->nullable()->after('id');
            $table->string('escopo', 20)->default('legado')->after('empresa_id');
            $table->index(['empresa_id', 'escopo', 'created_at'], 'activity_log_empresa_escopo_data_idx');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex('activity_log_empresa_escopo_data_idx');
            $table->dropColumn(['empresa_id', 'escopo']);
        });
    }
};
