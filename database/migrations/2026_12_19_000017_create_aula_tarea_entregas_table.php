<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tarea_entregas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_tarea_id');
            $table->foreignId('matricula_id');
            $table->timestamps();

            $table->unique(['aula_tarea_id', 'matricula_id'], 'uq_c16_01');
            $table->index('matricula_id', 'ix_fk_c16_02');

            $table->foreign('aula_tarea_id', 'fk_c16_01')
                ->references('id')->on('aula_tareas')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('matricula_id', 'fk_c16_02')
                ->references('id')->on('matriculas')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tarea_entregas');
    }
};
