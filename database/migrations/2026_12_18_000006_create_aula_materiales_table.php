<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aula_materiales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aula_contenido_id');
            $table->string('tipo_recurso', 20);
            $table->foreignId('archivo_id')->nullable();
            $table->string('url_externa', 2048)->nullable();
            $table->text('contenido_texto')->nullable();
            $table->timestamps();

            $table->unique('aula_contenido_id', 'uq_c05_01');
            $table->index('archivo_id', 'ix_fk_c05_02');

            $table->foreign('aula_contenido_id', 'fk_c05_01')
                ->references('id')->on('aula_contenidos')
                ->restrictOnDelete()->cascadeOnUpdate();

            $table->foreign('archivo_id', 'fk_c05_02')
                ->references('id')->on('aula_archivos')
                ->restrictOnDelete()->cascadeOnUpdate();
        });

        // archivo_id se valida en el servicio por la acción CASCADE de su FK.
        DB::statement(<<<'SQL'
            ALTER TABLE aula_materiales
            ADD CONSTRAINT ck_c05_fuente_local CHECK (
                (tipo_recurso IN ('documento', 'imagen', 'audio', 'video')
                    AND url_externa IS NULL AND contenido_texto IS NULL)
                OR (tipo_recurso = 'enlace' AND url_externa IS NOT NULL AND contenido_texto IS NULL)
                OR (tipo_recurso = 'texto' AND url_externa IS NULL AND contenido_texto IS NOT NULL)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aula_materiales');
    }
};
