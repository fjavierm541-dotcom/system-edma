<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_pregunta_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_pregunta_version_id');
            $table->foreignId('archivo_id');
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_pregunta_version_id', 'archivo_id'], 'uq_c27_01');
            $table->index(['aula_pregunta_version_id', 'orden'], 'ix_c27_01');
            $table->index('archivo_id', 'ix_fk_c27_02');

            $table->foreign('aula_pregunta_version_id', 'fk_c27_01')
                ->references('id')->on('aula_pregunta_versiones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c27_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_pregunta_archivos
            ADD CONSTRAINT ck_c27_orden CHECK (
                orden > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_pregunta_archivos');
    }
};
