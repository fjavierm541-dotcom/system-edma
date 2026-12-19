<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_historial_asistencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_asistencia_id');
            $table->string('estado_anterior', 25);
            $table->string('estado_nuevo', 25);
            $table->text('observaciones_anteriores')->nullable();
            $table->text('observaciones_nuevas')->nullable();
            $table->text('motivo');
            $table->foreignId('cambiado_por');
            $table->dateTime('cambiado_at');
            $table->timestamps();

            $table->index(['aula_asistencia_id', 'cambiado_at'], 'ix_c39_01');
            $table->index('cambiado_por', 'ix_fk_c39_02');

            $table->foreign('aula_asistencia_id', 'fk_c39_01')
                ->references('id')->on('aula_asistencias')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('cambiado_por', 'fk_c39_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_historial_asistencias
            ADD CONSTRAINT ck_c39_estados CHECK (
                estado_anterior IN ('pendiente', 'presente', 'ausente', 'tardanza', 'ausente_justificada')
                AND estado_nuevo IN ('pendiente', 'presente', 'ausente', 'tardanza', 'ausente_justificada')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_historial_asistencias');
    }
};
