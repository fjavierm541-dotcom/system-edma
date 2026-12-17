<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_contenidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_seccion_id');
            $table->string('tipo', 30);
            $table->string('titulo', 200);
            $table->longText('descripcion')->nullable();
            $table->unsignedInteger('orden')->default(1);
            $table->string('estado', 20)->default('borrador');
            $table->foreignId('creado_por');
            $table->dateTime('publicado_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['aula_seccion_id', 'orden'], 'ix_c03_01');
            $table->index(['aula_seccion_id', 'estado'], 'ix_c03_02');
            $table->index('creado_por', 'ix_fk_c03_02');

            $table->foreign('aula_seccion_id', 'fk_c03_01')
                ->references('id')->on('aula_secciones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('creado_por', 'fk_c03_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_contenidos');
    }
};
