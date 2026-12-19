<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_actividades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_contenido_id');
            $table->foreignId('aula_bloque_calificacion_id')->nullable();
            $table->string('categoria', 30);
            $table->string('categoria_otro', 100)->nullable();
            $table->decimal('puntos_maximos', 10, 2)->nullable();
            $table->dateTime('fecha_actividad')->nullable();
            $table->timestamps();

            $table->unique('aula_contenido_id', 'uq_c10_01');
            $table->index(['aula_bloque_calificacion_id', 'categoria'], 'ix_c10_01');
            $table->index('fecha_actividad', 'ix_c10_02');

            $table->foreign('aula_contenido_id', 'fk_c10_01')
                ->references('id')->on('aula_contenidos')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('aula_bloque_calificacion_id', 'fk_c10_02')
                ->references('id')->on('aula_bloques_calificacion')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_actividades
            ADD CONSTRAINT ck_c10_categoria CHECK (
                categoria IN ('tarea', 'examen', 'quiz', 'prueba', 'exposicion', 'proyecto', 'participacion', 'asistencia', 'evaluacion_oral', 'practica', 'recuperacion', 'reposicion', 'otros')
                AND ((categoria = 'otros' AND categoria_otro IS NOT NULL)
                    OR (categoria <> 'otros' AND categoria_otro IS NULL))
            ),
            ADD CONSTRAINT ck_c10_puntos CHECK (
                puntos_maximos IS NULL OR puntos_maximos > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_actividades');
    }
};
