<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_intento_preguntas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_intento_id');
            $table->foreignId('aula_evaluacion_pregunta_id');
            $table->unsignedInteger('orden');
            $table->longText('respuesta_texto')->nullable();
            $table->dateTime('respondida_at')->nullable();
            $table->dateTime('guardada_at')->nullable();
            $table->unsignedInteger('revision_respuesta')->default(0);
            $table->decimal('puntos_automaticos', 10, 2)->nullable();
            $table->decimal('puntos_obtenidos', 10, 2)->nullable();
            $table->string('origen_puntuacion', 20)->nullable();
            $table->text('retroalimentacion')->nullable();
            $table->foreignId('calificada_por')->nullable();
            $table->dateTime('calificada_at')->nullable();
            $table->timestamps();

            $table->unique(['aula_evaluacion_intento_id', 'aula_evaluacion_pregunta_id'], 'uq_c32_01');
            $table->unique(['aula_evaluacion_intento_id', 'orden'], 'uq_c32_02');
            $table->index('aula_evaluacion_pregunta_id', 'ix_fk_c32_02');
            $table->index('calificada_por', 'ix_fk_c32_03');

            $table->foreign('aula_evaluacion_intento_id', 'fk_c32_01')
                ->references('id')->on('aula_evaluacion_intentos')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('aula_evaluacion_pregunta_id', 'fk_c32_02')
                ->references('id')->on('aula_evaluacion_preguntas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('calificada_por', 'fk_c32_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_intento_preguntas
            ADD CONSTRAINT ck_c32_orden CHECK (
                orden > 0
            ),
            ADD CONSTRAINT ck_c32_puntos CHECK (
                (puntos_automaticos IS NULL OR puntos_automaticos >= 0)
                AND (puntos_obtenidos IS NULL OR puntos_obtenidos >= 0)
            ),
            ADD CONSTRAINT ck_c32_origen CHECK (
                origen_puntuacion IS NULL OR origen_puntuacion IN ('automatica', 'manual', 'ajuste_manual')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_intento_preguntas');
    }
};
