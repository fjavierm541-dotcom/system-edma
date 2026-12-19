<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_historial_calificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_calificacion_id');
            $table->string('tipo_cambio', 30);
            $table->decimal('puntos_anteriores', 10, 2)->nullable();
            $table->decimal('puntos_nuevos', 10, 2)->nullable();
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20)->nullable();
            $table->string('origen_anterior', 20)->nullable();
            $table->string('origen_nuevo', 20)->nullable();
            $table->text('retroalimentacion_anterior')->nullable();
            $table->text('retroalimentacion_nueva')->nullable();
            $table->dateTime('publicada_anterior_at')->nullable();
            $table->dateTime('publicada_nueva_at')->nullable();
            $table->text('motivo')->nullable();
            $table->foreignId('cambiado_por')->nullable();
            $table->dateTime('cambiado_at');
            $table->timestamps();

            $table->index(['aula_calificacion_id', 'cambiado_at'], 'ix_c12_01');
            $table->index('cambiado_por', 'ix_fk_c12_02');

            $table->foreign('aula_calificacion_id', 'fk_c12_01')
                ->references('id')->on('aula_calificaciones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('cambiado_por', 'fk_c12_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_historial_calificaciones
            ADD CONSTRAINT ck_c12_tipo CHECK (
                tipo_cambio IN ('registro', 'correccion', 'recalculo', 'publicacion', 'retiro_publicacion')
            ),
            ADD CONSTRAINT ck_c12_estados CHECK (
                (estado_anterior IS NULL OR estado_anterior IN ('pendiente', 'calificada', 'no_entregada', 'exonerada'))
                AND (estado_nuevo IS NULL OR estado_nuevo IN ('pendiente', 'calificada', 'no_entregada', 'exonerada'))
            ),
            ADD CONSTRAINT ck_c12_origenes CHECK (
                (origen_anterior IS NULL OR origen_anterior IN ('manual', 'tarea', 'evaluacion', 'ajuste_manual'))
                AND (origen_nuevo IS NULL OR origen_nuevo IN ('manual', 'tarea', 'evaluacion', 'ajuste_manual'))
            ),
            ADD CONSTRAINT ck_c12_puntos CHECK (
                (puntos_anteriores IS NULL OR puntos_anteriores >= 0)
                AND (puntos_nuevos IS NULL OR puntos_nuevos >= 0)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_historial_calificaciones');
    }
};
