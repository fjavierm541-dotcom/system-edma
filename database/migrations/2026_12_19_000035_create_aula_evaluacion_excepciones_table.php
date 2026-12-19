<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_excepciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_id');
            $table->foreignId('matricula_id');
            $table->unsignedSmallInteger('intentos_adicionales')->default(0);
            $table->unsignedSmallInteger('minutos_adicionales')->default(0);
            $table->dateTime('disponible_desde_autorizado')->nullable();
            $table->dateTime('cierre_autorizado')->nullable();
            $table->text('motivo');
            $table->foreignId('autorizado_por');
            $table->dateTime('autorizado_at');
            $table->foreignId('revocado_por')->nullable();
            $table->dateTime('revocado_at')->nullable();
            $table->text('motivo_revocacion')->nullable();
            $table->timestamps();

            $table->index(['aula_evaluacion_id', 'matricula_id', 'revocado_at'], 'ix_c34_01');
            $table->index('matricula_id', 'ix_fk_c34_02');
            $table->index('autorizado_por', 'ix_fk_c34_03');
            $table->index('revocado_por', 'ix_fk_c34_04');

            $table->foreign('aula_evaluacion_id', 'fk_c34_01')
                ->references('id')->on('aula_evaluaciones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('matricula_id', 'fk_c34_02')
                ->references('id')->on('matriculas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('autorizado_por', 'fk_c34_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('revocado_por', 'fk_c34_04')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_excepciones
            ADD CONSTRAINT ck_c34_beneficio CHECK (
                intentos_adicionales > 0 OR minutos_adicionales > 0
                OR disponible_desde_autorizado IS NOT NULL OR cierre_autorizado IS NOT NULL
            ),
            ADD CONSTRAINT ck_c34_fechas CHECK (
                (disponible_desde_autorizado IS NULL OR cierre_autorizado IS NULL OR disponible_desde_autorizado <= cierre_autorizado)
                AND (revocado_at IS NULL OR revocado_at >= autorizado_at)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_excepciones');
    }
};
