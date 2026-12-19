<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_intento_opciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_intento_pregunta_id');
            $table->foreignId('aula_pregunta_opcion_id');
            $table->unsignedInteger('orden');
            $table->boolean('seleccionada')->default(false);
            $table->timestamps();

            $table->unique(['aula_evaluacion_intento_pregunta_id', 'aula_pregunta_opcion_id'], 'uq_c33_01');
            $table->unique(['aula_evaluacion_intento_pregunta_id', 'orden'], 'uq_c33_02');
            $table->index('aula_pregunta_opcion_id', 'ix_fk_c33_02');

            $table->foreign('aula_evaluacion_intento_pregunta_id', 'fk_c33_01')
                ->references('id')->on('aula_evaluacion_intento_preguntas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('aula_pregunta_opcion_id', 'fk_c33_02')
                ->references('id')->on('aula_pregunta_opciones')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_intento_opciones
            ADD CONSTRAINT ck_c33_orden CHECK (
                orden > 0
            ),
            ADD CONSTRAINT ck_c33_seleccionada CHECK (
                seleccionada IN (0, 1)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_intento_opciones');
    }
};
