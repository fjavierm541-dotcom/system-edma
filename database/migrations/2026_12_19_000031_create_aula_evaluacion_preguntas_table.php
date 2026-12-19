<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_preguntas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_id');
            $table->foreignId('aula_pregunta_version_id');
            $table->foreignId('aula_evaluacion_estimulo_id')->nullable();
            $table->decimal('puntos_maximos', 10, 2);
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_evaluacion_id', 'aula_pregunta_version_id'], 'uq_c30_01');
            $table->unique(['aula_evaluacion_id', 'orden'], 'uq_c30_02');
            $table->index('aula_pregunta_version_id', 'ix_fk_c30_02');
            $table->index('aula_evaluacion_estimulo_id', 'ix_fk_c30_03');

            $table->foreign('aula_evaluacion_id', 'fk_c30_01')
                ->references('id')->on('aula_evaluaciones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('aula_pregunta_version_id', 'fk_c30_02')
                ->references('id')->on('aula_pregunta_versiones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('aula_evaluacion_estimulo_id', 'fk_c30_03')
                ->references('id')->on('aula_evaluacion_estimulos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_preguntas
            ADD CONSTRAINT ck_c30_orden CHECK (
                orden > 0
            ),
            ADD CONSTRAINT ck_c30_puntos CHECK (
                puntos_maximos > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_preguntas');
    }
};
