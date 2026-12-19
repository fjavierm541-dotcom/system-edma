<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_estimulo_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_estimulo_id');
            $table->foreignId('archivo_id');
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_evaluacion_estimulo_id', 'archivo_id'], 'uq_c29_01');
            $table->index(['aula_evaluacion_estimulo_id', 'orden'], 'ix_c29_01');
            $table->index('archivo_id', 'ix_fk_c29_02');

            $table->foreign('aula_evaluacion_estimulo_id', 'fk_c29_01')
                ->references('id')->on('aula_evaluacion_estimulos')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c29_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_evaluacion_estimulo_archivos
            ADD CONSTRAINT ck_c29_orden CHECK (
                orden > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_estimulo_archivos');
    }
};
