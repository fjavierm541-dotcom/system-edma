<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_archivos', function (Blueprint $table) {
            $table->id();
            $table->string('disco', 50);
            $table->string('ruta_archivo', 500);
            $table->string('nombre_original', 255);
            $table->string('extension', 20);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('tamano_bytes');
            $table->char('sha256', 64)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('subido_por');
            $table->timestamps();

            $table->unique(['disco', 'ruta_archivo'], 'uq_c04_01');
            $table->index('estado', 'ix_c04_01');
            $table->index('sha256', 'ix_c04_02');
            $table->index('subido_por', 'ix_fk_c04_01');

            $table->foreign('subido_por', 'fk_c04_01')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_archivos');
    }
};
