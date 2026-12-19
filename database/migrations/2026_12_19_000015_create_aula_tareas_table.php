<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tareas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_actividad_id');
            $table->dateTime('disponible_desde')->nullable();
            $table->dateTime('fecha_limite')->nullable();
            $table->dateTime('cierre_entregas')->nullable();
            $table->boolean('permite_tardias')->default(false);
            $table->boolean('permite_reenvio')->default(false);
            $table->unsignedSmallInteger('intentos_maximos')->nullable()->default(1);
            $table->string('metodo_calificacion_intentos', 20)->default('mejor');
            $table->timestamps();

            $table->unique('aula_actividad_id', 'uq_c14_01');
            $table->index('fecha_limite', 'ix_c14_01');
            $table->index('cierre_entregas', 'ix_c14_02');

            $table->foreign('aula_actividad_id', 'fk_c14_01')
                ->references('id')->on('aula_actividades')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_tareas
            ADD CONSTRAINT ck_c14_intentos CHECK (
                intentos_maximos IS NULL OR intentos_maximos >= 1
            ),
            ADD CONSTRAINT ck_c14_metodo CHECK (
                metodo_calificacion_intentos IN ('mejor', 'primero', 'ultimo', 'promedio')
            ),
            ADD CONSTRAINT ck_c14_booleanos CHECK (
                permite_tardias IN (0, 1) AND permite_reenvio IN (0, 1)
            ),
            ADD CONSTRAINT ck_c14_fechas CHECK (
                (disponible_desde IS NULL OR fecha_limite IS NULL OR disponible_desde <= fecha_limite)
                AND (disponible_desde IS NULL OR cierre_entregas IS NULL OR disponible_desde <= cierre_entregas)
                AND (fecha_limite IS NULL OR cierre_entregas IS NULL OR fecha_limite <= cierre_entregas)
                AND (permite_tardias = 1 OR fecha_limite IS NULL OR cierre_entregas IS NULL OR cierre_entregas <= fecha_limite)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tareas');
    }
};
