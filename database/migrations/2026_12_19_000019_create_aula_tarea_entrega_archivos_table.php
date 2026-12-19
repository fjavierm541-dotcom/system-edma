<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tarea_entrega_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_tarea_entrega_version_id');
            $table->foreignId('archivo_id');
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_tarea_entrega_version_id', 'archivo_id'], 'uq_c18_01');
            $table->index(['aula_tarea_entrega_version_id', 'orden'], 'ix_c18_01');
            $table->index('archivo_id', 'ix_fk_c18_02');

            $table->foreign('aula_tarea_entrega_version_id', 'fk_c18_01')
                ->references('id')->on('aula_tarea_entrega_versiones')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c18_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_tarea_entrega_archivos
            ADD CONSTRAINT ck_c18_orden CHECK (
                orden > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tarea_entrega_archivos');
    }
};
