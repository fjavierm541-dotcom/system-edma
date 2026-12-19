<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tarea_modalidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_tarea_id');
            $table->string('modalidad', 30);
            $table->timestamps();

            $table->unique(['aula_tarea_id', 'modalidad'], 'uq_c15_01');

            $table->foreign('aula_tarea_id', 'fk_c15_01')
                ->references('id')->on('aula_tareas')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_tarea_modalidades
            ADD CONSTRAINT ck_c15_modalidad CHECK (
                modalidad IN ('documento', 'imagen', 'audio', 'video', 'texto', 'enlace', 'presencial')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tarea_modalidades');
    }
};
