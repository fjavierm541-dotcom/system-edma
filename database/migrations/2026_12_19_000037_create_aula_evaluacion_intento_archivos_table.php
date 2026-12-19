<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_intento_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_intento_pregunta_id');
            $table->foreignId('archivo_id');
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_evaluacion_intento_pregunta_id', 'archivo_id'], 'uq_c36_01');
            $table->index(['aula_evaluacion_intento_pregunta_id', 'orden'], 'ix_c36_01');
            $table->index('archivo_id', 'ix_fk_c36_02');

            $table->foreign('aula_evaluacion_intento_pregunta_id', 'fk_c36_01')
                ->references('id')->on('aula_evaluacion_intento_preguntas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c36_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_intento_archivos
            ADD CONSTRAINT ck_c36_orden CHECK (
                orden > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_intento_archivos');
    }
};
