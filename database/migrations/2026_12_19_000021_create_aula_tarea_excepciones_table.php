<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tarea_excepciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_tarea_entrega_id');
            $table->unsignedSmallInteger('intentos_adicionales')->default(0);
            $table->boolean('autoriza_reenvio')->default(false);
            $table->dateTime('fecha_limite_autorizada')->nullable();
            $table->dateTime('cierre_autorizado')->nullable();
            $table->text('motivo');
            $table->foreignId('autorizado_por');
            $table->dateTime('autorizado_at');
            $table->foreignId('revocado_por')->nullable();
            $table->dateTime('revocado_at')->nullable();
            $table->text('motivo_revocacion')->nullable();
            $table->timestamps();

            $table->index(['aula_tarea_entrega_id', 'revocado_at'], 'ix_c20_01');
            $table->index('autorizado_at', 'ix_c20_02');
            $table->index('autorizado_por', 'ix_fk_c20_02');
            $table->index('revocado_por', 'ix_fk_c20_03');

            $table->foreign('aula_tarea_entrega_id', 'fk_c20_01')
                ->references('id')->on('aula_tarea_entregas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('autorizado_por', 'fk_c20_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('revocado_por', 'fk_c20_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_tarea_excepciones
            ADD CONSTRAINT ck_c20_beneficio CHECK (
                intentos_adicionales > 0 OR autoriza_reenvio = 1
                OR fecha_limite_autorizada IS NOT NULL OR cierre_autorizado IS NOT NULL
            ),
            ADD CONSTRAINT ck_c20_booleano CHECK (
                autoriza_reenvio IN (0, 1)
            ),
            ADD CONSTRAINT ck_c20_fechas CHECK (
                (fecha_limite_autorizada IS NULL OR cierre_autorizado IS NULL OR fecha_limite_autorizada <= cierre_autorizado)
                AND (revocado_at IS NULL OR revocado_at >= autorizado_at)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tarea_excepciones');
    }
};
