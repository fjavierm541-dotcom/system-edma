<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_actividad_id');
            $table->dateTime('disponible_desde')->nullable();
            $table->dateTime('cierre_at')->nullable();
            $table->unsignedSmallInteger('duracion_minutos')->nullable();
            $table->unsignedSmallInteger('intentos_maximos')->nullable()->default(1);
            $table->string('metodo_calificacion_intentos', 20)->default('mejor');
            $table->boolean('barajar_preguntas')->default(false);
            $table->boolean('barajar_opciones')->default(false);
            $table->string('navegacion', 20)->default('libre');
            $table->string('modo_resultados', 20)->default('despues_cierre');
            $table->foreignId('resultados_liberados_por')->nullable();
            $table->dateTime('resultados_liberados_at')->nullable();
            $table->boolean('mostrar_respuestas_correctas')->default(false);
            $table->dateTime('congelada_at')->nullable();
            $table->timestamps();

            $table->unique('aula_actividad_id', 'uq_c22_01');
            $table->index('cierre_at', 'ix_c22_01');
            $table->index('resultados_liberados_por', 'ix_fk_c22_02');

            $table->foreign('aula_actividad_id', 'fk_c22_01')
                ->references('id')->on('aula_actividades')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('resultados_liberados_por', 'fk_c22_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluaciones
            ADD CONSTRAINT ck_c22_duracion CHECK (
                duracion_minutos IS NULL OR duracion_minutos > 0
            ),
            ADD CONSTRAINT ck_c22_intentos CHECK (
                intentos_maximos IS NULL OR intentos_maximos >= 1
            ),
            ADD CONSTRAINT ck_c22_metodo CHECK (
                metodo_calificacion_intentos IN ('mejor', 'primero', 'ultimo', 'promedio')
            ),
            ADD CONSTRAINT ck_c22_navegacion CHECK (
                navegacion IN ('libre', 'secuencial')
            ),
            ADD CONSTRAINT ck_c22_resultados CHECK (
                modo_resultados IN ('inmediato', 'despues_cierre', 'manual')
            ),
            ADD CONSTRAINT ck_c22_booleanos CHECK (
                barajar_preguntas IN (0, 1) AND barajar_opciones IN (0, 1) AND mostrar_respuestas_correctas IN (0, 1)
            ),
            ADD CONSTRAINT ck_c22_fechas CHECK (
                disponible_desde IS NULL OR cierre_at IS NULL OR disponible_desde <= cierre_at
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluaciones');
    }
};
