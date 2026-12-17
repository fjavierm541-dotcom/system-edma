<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aulas_virtuales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grupo_id');
            $table->text('descripcion')->nullable();
            $table->string('estado', 20)->default('preparacion');
            $table->dateTime('activada_at')->nullable();
            $table->dateTime('cerrada_at')->nullable();
            $table->dateTime('acceso_estudiantes_hasta')->nullable();
            $table->dateTime('archivada_at')->nullable();
            $table->timestamps();

            $table->unique('grupo_id', 'uq_c01_01');
            $table->index(['estado', 'acceso_estudiantes_hasta'], 'ix_c01_01');

            $table->foreign('grupo_id', 'fk_c01_01')
                ->references('id')->on('grupos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aulas_virtuales');
    }
};
