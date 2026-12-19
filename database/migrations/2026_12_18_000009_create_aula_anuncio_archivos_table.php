<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_anuncio_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_anuncio_id');
            $table->foreignId('archivo_id');
            $table->string('titulo_visible', 255)->nullable();
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_anuncio_id', 'archivo_id'], 'uq_c08_01');
            $table->index(['aula_anuncio_id', 'orden'], 'ix_c08_01');
            $table->index('archivo_id', 'ix_fk_c08_02');

            $table->foreign('aula_anuncio_id', 'fk_c08_01')
                ->references('id')->on('aula_anuncios')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c08_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_anuncio_archivos');
    }
};
