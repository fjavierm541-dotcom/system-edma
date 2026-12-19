<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_sesiones_clase', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_virtual_id');
            $table->dateTime('inicio_at');
            $table->dateTime('fin_at');
            $table->string('estado', 20)->default('programada');
            $table->text('observaciones')->nullable();
            $table->foreignId('creado_por')->nullable();
            $table->dateTime('listado_generado_at')->nullable();
            $table->foreignId('registrada_por')->nullable();
            $table->dateTime('registrada_at')->nullable();
            $table->foreignId('cancelada_por')->nullable();
            $table->dateTime('cancelada_at')->nullable();
            $table->text('motivo_cancelacion')->nullable();
            $table->timestamps();

            $table->unique(['aula_virtual_id', 'inicio_at'], 'uq_c37_01');
            $table->index(['aula_virtual_id', 'estado', 'inicio_at'], 'ix_c37_01');
            $table->index('creado_por', 'ix_fk_c37_02');
            $table->index('registrada_por', 'ix_fk_c37_03');
            $table->index('cancelada_por', 'ix_fk_c37_04');

            $table->foreign('aula_virtual_id', 'fk_c37_01')
                ->references('id')->on('aulas_virtuales')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('creado_por', 'fk_c37_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('registrada_por', 'fk_c37_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('cancelada_por', 'fk_c37_04')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_sesiones_clase
            ADD CONSTRAINT ck_c37_estado CHECK (
                estado IN ('programada', 'registrada', 'cancelada')
            ),
            ADD CONSTRAINT ck_c37_fechas CHECK (
                fin_at > inicio_at
            ),
            ADD CONSTRAINT ck_c37_registro CHECK (
                estado <> 'registrada' OR (listado_generado_at IS NOT NULL AND registrada_at IS NOT NULL)
            ),
            ADD CONSTRAINT ck_c37_cancelacion CHECK (
                estado <> 'cancelada' OR (cancelada_at IS NOT NULL AND motivo_cancelacion IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_sesiones_clase');
    }
};
