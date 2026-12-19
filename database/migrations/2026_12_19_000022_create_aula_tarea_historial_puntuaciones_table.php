<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tarea_historial_puntuaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_tarea_entrega_version_id');
            $table->decimal('puntos_anteriores', 10, 2)->nullable();
            $table->decimal('puntos_nuevos', 10, 2)->nullable();
            $table->text('retroalimentacion_anterior')->nullable();
            $table->text('retroalimentacion_nueva')->nullable();
            $table->text('motivo');
            $table->foreignId('cambiado_por');
            $table->dateTime('cambiado_at');
            $table->timestamps();

            $table->index(['aula_tarea_entrega_version_id', 'cambiado_at'], 'ix_c21_01');
            $table->index('cambiado_por', 'ix_fk_c21_02');

            $table->foreign('aula_tarea_entrega_version_id', 'fk_c21_01')
                ->references('id')->on('aula_tarea_entrega_versiones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('cambiado_por', 'fk_c21_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_tarea_historial_puntuaciones
            ADD CONSTRAINT ck_c21_puntos CHECK (
                (puntos_anteriores IS NULL OR puntos_anteriores >= 0)
                AND (puntos_nuevos IS NULL OR puntos_nuevos >= 0)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tarea_historial_puntuaciones');
    }
};
