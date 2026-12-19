<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_pregunta_opciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_pregunta_version_id');
            $table->text('texto')->nullable();
            $table->foreignId('archivo_id')->nullable();
            $table->boolean('es_correcta')->default(false);
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_pregunta_version_id', 'orden'], 'uq_c25_01');
            $table->index('archivo_id', 'ix_fk_c25_02');

            $table->foreign('aula_pregunta_version_id', 'fk_c25_01')
                ->references('id')->on('aula_pregunta_versiones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c25_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_pregunta_opciones
            ADD CONSTRAINT ck_c25_orden CHECK (
                orden > 0
            ),
            ADD CONSTRAINT ck_c25_correcta CHECK (
                es_correcta IN (0, 1)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_pregunta_opciones');
    }
};
