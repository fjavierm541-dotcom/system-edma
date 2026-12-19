<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_bloques_calificacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_virtual_id');
            $table->string('titulo', 150);
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();

            $table->unique(['aula_virtual_id', 'titulo'], 'uq_c09_01');
            $table->index(['aula_virtual_id', 'orden'], 'ix_c09_01');

            $table->foreign('aula_virtual_id', 'fk_c09_01')
                ->references('id')->on('aulas_virtuales')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE aula_bloques_calificacion
            ADD CONSTRAINT ck_c09_orden CHECK (
                orden > 0
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_bloques_calificacion');
    }
};
