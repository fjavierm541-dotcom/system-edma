<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_preguntas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_virtual_id');
            $table->foreignId('creado_por');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['aula_virtual_id', 'deleted_at'], 'ix_c23_01');
            $table->index('creado_por', 'ix_fk_c23_02');

            $table->foreign('aula_virtual_id', 'fk_c23_01')
                ->references('id')->on('aulas_virtuales')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('creado_por', 'fk_c23_02')
                ->references('id')->on('users')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_preguntas');
    }
};
