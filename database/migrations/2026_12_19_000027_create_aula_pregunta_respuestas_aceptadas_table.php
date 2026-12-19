<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_pregunta_respuestas_aceptadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_pregunta_version_id');
            $table->string('respuesta', 500);
            $table->timestamps();

            $table->index('aula_pregunta_version_id', 'ix_fk_c26_01');

            $table->foreign('aula_pregunta_version_id', 'fk_c26_01')
                ->references('id')->on('aula_pregunta_versiones')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_pregunta_respuestas_aceptadas');
    }
};
