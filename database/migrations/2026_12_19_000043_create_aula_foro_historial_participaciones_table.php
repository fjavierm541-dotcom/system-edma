<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_foro_historial_participaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_foro_participacion_id');
            $table->string('accion', 20);
            $table->text('contenido_anterior')->nullable();
            $table->text('contenido_nuevo')->nullable();
            $table->string('estado_anterior', 20);
            $table->string('estado_nuevo', 20);
            $table->text('motivo')->nullable();
            $table->foreignId('cambiado_por');
            $table->dateTime('cambiado_at');
            $table->timestamps();

            $table->index(['aula_foro_participacion_id', 'cambiado_at'], 'ix_c42_01');
            $table->index('cambiado_por', 'ix_fk_c42_02');

            $table->foreign('aula_foro_participacion_id', 'fk_c42_01')
                ->references('id')->on('aula_foro_participaciones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('cambiado_por', 'fk_c42_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_foro_historial_participaciones
            ADD CONSTRAINT ck_c42_accion CHECK (
                accion IN ('edicion', 'ocultacion', 'restauracion', 'retiro')
            ),
            ADD CONSTRAINT ck_c42_estados CHECK (
                estado_anterior IN ('visible', 'oculta', 'retirada')
                AND estado_nuevo IN ('visible', 'oculta', 'retirada')
            ),
            ADD CONSTRAINT ck_c42_motivo CHECK (
                accion NOT IN ('ocultacion', 'restauracion')
                OR (motivo IS NOT NULL AND CHAR_LENGTH(TRIM(motivo)) > 0)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_foro_historial_participaciones');
    }
};
