<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_archivos_vinculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_contenido_id');
            $table->foreignId('archivo_id');
            $table->string('titulo_visible', 255)->nullable();
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_contenido_id', 'archivo_id'], 'uq_c06_01');
            $table->index(['aula_contenido_id', 'orden'], 'ix_c06_01');
            $table->index('archivo_id', 'ix_fk_c06_02');

            $table->foreign('aula_contenido_id', 'fk_c06_01')
                ->references('id')->on('aula_contenidos')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c06_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_archivos_vinculos');
    }
};
