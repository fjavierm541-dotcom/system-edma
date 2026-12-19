<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_anuncios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_virtual_id');
            $table->string('titulo', 200);
            $table->longText('contenido');
            $table->foreignId('creado_por');
            $table->foreignId('publicado_por')->nullable();
            $table->string('estado', 20)->default('borrador');
            $table->boolean('fijado')->default(false);
            $table->dateTime('publicar_at')->nullable();
            $table->dateTime('publicado_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['aula_virtual_id', 'estado', 'publicado_at'], 'ix_c07_01');
            $table->index(['estado', 'publicar_at'], 'ix_c07_02');
            $table->index('creado_por', 'ix_fk_c07_02');
            $table->index('publicado_por', 'ix_fk_c07_03');

            $table->foreign('aula_virtual_id', 'fk_c07_01')
                ->references('id')->on('aulas_virtuales')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('creado_por', 'fk_c07_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('publicado_por', 'fk_c07_03')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_anuncios');
    }
};
