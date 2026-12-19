<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_calificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_actividad_id');
            $table->foreignId('matricula_id');
            $table->decimal('puntos_obtenidos', 10, 2)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->string('origen_puntuacion', 20)->nullable();
            $table->text('retroalimentacion')->nullable();
            $table->foreignId('calificada_por')->nullable();
            $table->dateTime('calificada_at')->nullable();
            $table->foreignId('publicada_por')->nullable();
            $table->dateTime('publicada_at')->nullable();
            $table->dateTime('primera_publicacion_at')->nullable();
            $table->timestamps();

            $table->unique(['aula_actividad_id', 'matricula_id'], 'uq_c11_01');
            $table->index(['matricula_id', 'estado'], 'ix_c11_01');
            $table->index(['aula_actividad_id', 'publicada_at'], 'ix_c11_02');
            $table->index('calificada_por', 'ix_fk_c11_03');
            $table->index('publicada_por', 'ix_fk_c11_04');

            $table->foreign('aula_actividad_id', 'fk_c11_01')
                ->references('id')->on('aula_actividades')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('matricula_id', 'fk_c11_02')
                ->references('id')->on('matriculas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('calificada_por', 'fk_c11_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('publicada_por', 'fk_c11_04')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_calificaciones
            ADD CONSTRAINT ck_c11_estado_puntos CHECK (
                (estado IN ('pendiente', 'exonerada') AND puntos_obtenidos IS NULL)
                OR (estado = 'no_entregada' AND (puntos_obtenidos IS NULL OR puntos_obtenidos = 0))
                OR (estado = 'calificada' AND puntos_obtenidos IS NOT NULL AND puntos_obtenidos >= 0)
            ),
            ADD CONSTRAINT ck_c11_origen CHECK (
                origen_puntuacion IS NULL OR origen_puntuacion IN ('manual', 'tarea', 'evaluacion', 'ajuste_manual')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_calificaciones');
    }
};
