<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE `roles`
                ADD COLUMN `version_autorizacion` BIGINT UNSIGNED NOT NULL DEFAULT 1,
                ADD CONSTRAINT `ck_roles_version_autorizacion` CHECK (`version_autorizacion` >= 1)
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE `roles`
                DROP CHECK `ck_roles_version_autorizacion`,
                DROP COLUMN `version_autorizacion`
            SQL);
    }
};
