<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_historial_respuestas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_intento_pregunta_id');
            $table->decimal('puntos_anteriores', 10, 2)->nullable();
            $table->decimal('puntos_nuevos', 10, 2)->nullable();
            $table->string('origen_anterior', 20)->nullable();
            $table->string('origen_nuevo', 20)->nullable();
            $table->text('retroalimentacion_anterior')->nullable();
            $table->text('retroalimentacion_nueva')->nullable();
            $table->text('motivo');
            $table->foreignId('cambiado_por');
            $table->dateTime('cambiado_at');
            $table->timestamps();

            $table->index(['aula_evaluacion_intento_pregunta_id', 'cambiado_at'], 'ix_c35_01');
            $table->index('cambiado_por', 'ix_fk_c35_02');

            $table->foreign('aula_evaluacion_intento_pregunta_id', 'fk_c35_01')
                ->references('id')->on('aula_evaluacion_intento_preguntas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('cambiado_por', 'fk_c35_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_historial_respuestas
            ADD CONSTRAINT ck_c35_puntos CHECK (
                (puntos_anteriores IS NULL OR puntos_anteriores >= 0)
                AND (puntos_nuevos IS NULL OR puntos_nuevos >= 0)
            ),
            ADD CONSTRAINT ck_c35_origenes CHECK (
                (origen_anterior IS NULL OR origen_anterior IN ('automatica', 'manual', 'ajuste_manual'))
                AND (origen_nuevo IS NULL OR origen_nuevo IN ('automatica', 'manual', 'ajuste_manual'))
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_historial_respuestas');
    }
};
