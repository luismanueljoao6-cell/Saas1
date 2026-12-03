<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nota_credito_evidencias_adquirente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('nota_credito_debito_id');
            $table->foreign('nota_credito_debito_id', 'nc_evidencia_nota_fk')
                ->references('id')->on('notas_credito_debito')->restrictOnDelete();
            $table->string('tipo_evento', 32);
            $table->string('estado_conhecimento', 1)->nullable();
            $table->string('metodo', 40);
            $table->dateTime('ocorrido_em');
            $table->string('adquirente_nome', 180)->nullable();
            $table->string('adquirente_nif', 30)->nullable();
            $table->string('referencia_externa', 180)->nullable();
            $table->text('observacao')->nullable();
            $table->string('ficheiro_caminho', 500)->nullable();
            $table->string('ficheiro_nome', 255)->nullable();
            $table->string('ficheiro_mime', 120)->nullable();
            $table->unsignedBigInteger('ficheiro_tamanho')->nullable();
            $table->char('ficheiro_sha256', 64)->nullable();
            $table->unsignedBigInteger('registado_por')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'nota_credito_debito_id', 'created_at'], 'nc_evidencia_empresa_nota_data_idx');
            $table->index(['nota_credito_debito_id', 'tipo_evento', 'created_at'], 'nc_evidencia_nota_tipo_data_idx');
        });

        $this->criarProteccaoAppendOnly();
    }

    public function down(): void
    {
        $this->removerProteccaoAppendOnly();
        Schema::dropIfExists('nota_credito_evidencias_adquirente');
    }

    private function criarProteccaoAppendOnly(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared("CREATE TRIGGER nc_evidencia_impedir_alteracao BEFORE UPDATE ON nota_credito_evidencias_adquirente FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registos de evidência do adquirente são append-only'");
            DB::unprepared("CREATE TRIGGER nc_evidencia_impedir_exclusao BEFORE DELETE ON nota_credito_evidencias_adquirente FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registos de evidência do adquirente são append-only'");
        } elseif ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER nc_evidencia_impedir_alteracao BEFORE UPDATE ON nota_credito_evidencias_adquirente BEGIN SELECT RAISE(ABORT, 'Registos de evidência do adquirente são append-only'); END");
            DB::unprepared("CREATE TRIGGER nc_evidencia_impedir_exclusao BEFORE DELETE ON nota_credito_evidencias_adquirente BEGIN SELECT RAISE(ABORT, 'Registos de evidência do adquirente são append-only'); END");
        }
    }

    private function removerProteccaoAppendOnly(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS nc_evidencia_impedir_alteracao');
        DB::unprepared('DROP TRIGGER IF EXISTS nc_evidencia_impedir_exclusao');
    }
};
