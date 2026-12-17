<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_secciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_virtual_id');
            $table->string('titulo', 150);
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('orden')->default(1);
            $table->string('estado', 20)->default('borrador');
            $table->timestamps();

            $table->index(['aula_virtual_id', 'orden'], 'ix_c02_01');

            $table->foreign('aula_virtual_id', 'fk_c02_01')
                ->references('id')->on('aulas_virtuales')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_secciones');
    }
};
