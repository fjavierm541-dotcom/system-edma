<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_intentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_id');
            $table->foreignId('matricula_id');
            $table->unsignedInteger('numero_intento');
            $table->string('estado', 20)->default('en_curso');
            $table->dateTime('iniciado_at');
            $table->dateTime('vence_at');
            $table->dateTime('enviado_at')->nullable();
            $table->string('motivo_finalizacion', 20)->nullable();
            $table->unsignedInteger('orden_actual')->default(1);
            $table->timestamps();

            $table->unique(['aula_evaluacion_id', 'matricula_id', 'numero_intento'], 'uq_c31_01');
            $table->index(['estado', 'vence_at'], 'ix_c31_01');
            $table->index(['matricula_id', 'estado'], 'ix_c31_02');

            $table->foreign('aula_evaluacion_id', 'fk_c31_01')
                ->references('id')->on('aula_evaluaciones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('matricula_id', 'fk_c31_02')
                ->references('id')->on('matriculas')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_intentos
            ADD CONSTRAINT ck_c31_intento CHECK (
                numero_intento > 0 AND orden_actual > 0
            ),
            ADD CONSTRAINT ck_c31_vence CHECK (
                vence_at > iniciado_at
            ),
            ADD CONSTRAINT ck_c31_estado_motivo CHECK (
                (estado = 'en_curso' AND enviado_at IS NULL AND motivo_finalizacion IS NULL)
                OR (estado = 'enviado' AND enviado_at IS NOT NULL AND motivo_finalizacion IS NOT NULL
                    AND motivo_finalizacion IN ('manual', 'tiempo', 'cierre'))
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_intentos');
    }
};
