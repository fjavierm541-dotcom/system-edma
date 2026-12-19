<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_evaluacion_estimulos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_evaluacion_id');
            $table->string('titulo', 150)->nullable();
            $table->longText('contenido_texto')->nullable();
            $table->string('url_externa', 2048)->nullable();
            $table->timestamps();

            $table->index('aula_evaluacion_id', 'ix_fk_c28_01');

            $table->foreign('aula_evaluacion_id', 'fk_c28_01')
                ->references('id')->on('aula_evaluaciones')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_evaluacion_estimulos');
    }
};
