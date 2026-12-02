<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('convites', function (Blueprint $table) {
            $table->string('papel', 32)->nullable()->after('administrador');
        });

        DB::table('convites')->where('administrador', true)->update(['papel' => 'Administrador']);
        DB::table('convites')->whereNull('papel')->update(['papel' => 'Utilizador']);
    }

    public function down(): void
    {
        Schema::table('convites', function (Blueprint $table) {
            $table->dropColumn('papel');
        });
    }
};
