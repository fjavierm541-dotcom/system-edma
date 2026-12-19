<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_tarea_entrega_enlaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_tarea_entrega_version_id');
            $table->string('url_externa', 2048);
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->index(['aula_tarea_entrega_version_id', 'orden'], 'ix_c19_01');

            $table->foreign('aula_tarea_entrega_version_id', 'fk_c19_01')
                ->references('id')->on('aula_tarea_entrega_versiones')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_tarea_entrega_enlaces
            ADD CONSTRAINT ck_c19_orden CHECK (
                orden > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_tarea_entrega_enlaces');
    }
};
