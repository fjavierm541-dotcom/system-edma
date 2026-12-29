<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE aulas_virtuales
                ADD COLUMN portada_clave VARCHAR(50) NULL DEFAULT NULL,
                ADD COLUMN portada_color CHAR(7) NULL DEFAULT NULL,
                ADD COLUMN portada_archivo_id BIGINT UNSIGNED NULL DEFAULT NULL,
                ADD INDEX ix_fk_c01_02 (portada_archivo_id),
                ADD CONSTRAINT fk_c01_02 FOREIGN KEY (portada_archivo_id)
                    REFERENCES aula_archivos (id),
                ADD CONSTRAINT ck_c01_01 CHECK (
                    ((portada_clave IS NOT NULL) +
                     (portada_color IS NOT NULL) +
                     (portada_archivo_id IS NOT NULL)) <= 1
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE aulas_virtuales
                DROP CHECK ck_c01_01,
                DROP FOREIGN KEY fk_c01_02,
                DROP INDEX ix_fk_c01_02,
                DROP COLUMN portada_clave,
                DROP COLUMN portada_color,
                DROP COLUMN portada_archivo_id
            SQL);
    }
};
