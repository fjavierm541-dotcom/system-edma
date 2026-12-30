<?php

namespace Tests\Feature;

use App\Models\Pais;
use App\Models\PostulacionLaboral;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostulacionLaboralTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('.env.testing', app()->environmentFile());
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('system_edma_testing', config('database.connections.mysql.database'));
        $this->assertSame('edma_testing', config('database.connections.mysql.username'));
        foreach (['url', 'read', 'write'] as $key) {
            $this->assertEmpty(config("database.connections.mysql.$key"));
        }

        $identity = DB::selectOne('SELECT DATABASE() db, CURRENT_USER() account_name, @@foreign_key_checks fk', [], false);
        $this->assertSame('system_edma_testing', $identity->db);
        $this->assertSame('edma_testing@127.0.0.1', $identity->account_name);
        $this->assertSame(1, (int) $identity->fk);
        try {
            DB::select('SELECT 1 FROM system_edma.users LIMIT 0', [], false);
            $this->fail('La cuenta de pruebas tiene acceso a system_edma.');
        } catch (QueryException $e) {
            $this->assertContains($e->errorInfo[1], [1044, 1142]);
        }
    }

    public function test_estructura_de_postulaciones(): void
    {
        $columns = DB::select('SHOW COLUMNS FROM postulaciones_laborales');
        $this->assertSame([
            'id' => 'bigint unsigned', 'nombres' => 'varchar(100)', 'apellidos' => 'varchar(100)',
            'pais_nacionalidad_id' => 'bigint unsigned', 'tipo_documento' => 'varchar(30)',
            'numero_documento' => 'varchar(50)', 'correo_electronico' => 'varchar(150)',
            'telefono' => 'varchar(30)', 'area_interes' => 'varchar(150)', 'cv_disco' => 'varchar(50)',
            'cv_ruta_archivo' => 'varchar(500)', 'cv_nombre_original' => 'varchar(255)',
            'cv_mime_type' => 'varchar(100)', 'cv_tamano_bytes' => 'bigint unsigned',
            'consentimiento_aceptado' => 'tinyint(1)', 'consentimiento_aceptado_at' => 'datetime',
            'version_consentimiento' => 'varchar(30)', 'estado' => 'varchar(20)',
            'observaciones_administracion' => 'text', 'revisada_por' => 'bigint unsigned',
            'revisada_at' => 'timestamp', 'created_at' => 'timestamp', 'updated_at' => 'timestamp',
        ], array_column($columns, 'Type', 'Field'));
        $this->assertSame('auto_increment', $columns[0]->Extra);
        $this->assertSame(['estado' => 'recibido'], collect($columns)->pluck('Default', 'Field')->filter()->all());
        $this->assertSame([
            'area_interes', 'observaciones_administracion', 'revisada_por', 'revisada_at', 'created_at', 'updated_at',
        ], collect($columns)->where('Null', 'YES')->pluck('Field')->all());

        $indexes = DB::select("SELECT INDEX_NAME AS idx, CONCAT(NON_UNIQUE, ':',
            GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) AS definition
            FROM information_schema.statistics WHERE table_schema = DATABASE()
            AND table_name = 'postulaciones_laborales' GROUP BY INDEX_NAME, NON_UNIQUE");
        $this->assertEquals([
            'PRIMARY' => '0:id', 'uq_pl_documento' => '0:pais_nacionalidad_id,tipo_documento,numero_documento',
            'uq_pl_cv' => '0:cv_disco,cv_ruta_archivo', 'ix_pl_estado_fecha' => '1:estado,created_at',
            'ix_pl_nombre' => '1:apellidos,nombres', 'ix_pl_correo' => '1:correo_electronico',
            'ix_pl_revisor' => '1:revisada_por',
        ], array_column($indexes, 'definition', 'idx'));

        $keys = DB::select("SELECT k.COLUMN_NAME AS campo,
            CONCAT_WS(' ', k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE) AS rules_fk
            FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r
            USING (CONSTRAINT_SCHEMA, TABLE_NAME, CONSTRAINT_NAME)
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'postulaciones_laborales'");
        $this->assertCount(2, $keys);
        $this->assertEquals([
            'pais_nacionalidad_id' => 'paises id RESTRICT CASCADE',
            'revisada_por' => 'users id NO ACTION NO ACTION',
        ], array_column($keys, 'rules_fk', 'campo'));
    }

    public function test_restricciones_relaciones_y_privacidad(): void
    {
        DB::beginTransaction();
        try {
            $pais = Pais::create(['codigo_iso2' => 'ZZ', 'nombre' => 'País de prueba']);
            $persona = DB::table('personas')->insertGetId(['primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba']);
            $user = DB::table('users')->insertGetId([
                'persona_id' => $persona, 'username' => 'revision_prueba',
                'email' => 'revision@example.test', 'password' => 'invalida',
            ]);
            $data = [
                'nombres' => 'Eva', 'apellidos' => 'Prueba', 'pais_nacionalidad_id' => $pais->id,
                'tipo_documento' => 'dni', 'numero_documento' => '00123', 'correo_electronico' => 'eva@example.test',
                'telefono' => '00000000', 'cv_disco' => 'privado', 'cv_ruta_archivo' => 'test/1.pdf',
                'cv_nombre_original' => 'cv.pdf', 'cv_mime_type' => 'application/pdf', 'cv_tamano_bytes' => 1,
                'consentimiento_aceptado' => true, 'consentimiento_aceptado_at' => now(), 'version_consentimiento' => 'v1',
            ];
            $table = DB::table('postulaciones_laborales');
            $id = $table->insertGetId($data);
            $postulacion = PostulacionLaboral::findOrFail($id);
            $this->assertSame('recibido', $postulacion->estado);
            $this->assertSame('00123', $postulacion->numero_documento);
            $this->assertTrue($postulacion->consentimiento_aceptado);
            $this->assertTrue($postulacion->paisNacionalidad->is($pais));
            $this->assertTrue($pais->postulacionesLaborales()->whereKey($id)->exists());

            foreach (['en_revision', 'de_interes', 'archivado'] as $estado) {
                $postulacion->estado = $estado;
                $postulacion->revisada_por = $user;
                $postulacion->revisada_at = now();
                $postulacion->save();
                $this->assertSame($estado, $postulacion->refresh()->estado);
            }
            $this->assertTrue($postulacion->revisadaPor->is(User::findOrFail($user)));
            $this->assertTrue($postulacion->revisadaPor->postulacionesLaboralesRevisadas()->whereKey($id)->exists());
            foreach (['cv_disco', 'cv_ruta_archivo', 'cv_nombre_original', 'cv_mime_type', 'cv_tamano_bytes',
                'observaciones_administracion', 'revisada_por', 'revisada_at', 'estado'] as $key) {
                $this->assertFalse($postulacion->isFillable($key));
                if ($key !== 'estado') {
                    $this->assertArrayNotHasKey($key, $postulacion->toArray());
                }
            }

            $table->insert(['tipo_documento' => 'pasaporte', 'cv_ruta_archivo' => 'test/2.pdf',
                'cv_tamano_bytes' => 5242880] + $data);
            $nuevo = ['numero_documento' => '00456', 'cv_ruta_archivo' => 'test/3.pdf'] + $data;
            foreach ([
                [['numero_documento' => '00123'], 1062],
                [['cv_ruta_archivo' => 'test/1.pdf'], 1062],
                [['tipo_documento' => 'otro'], 3819],
                [['estado' => 'RECIBIDO'], 3819],
                [['consentimiento_aceptado' => false], 3819],
                [['consentimiento_aceptado' => null], 1048],
                [['cv_mime_type' => 'text/plain'], 3819],
                [['cv_tamano_bytes' => 0], 3819],
                [['cv_tamano_bytes' => 5242881], 3819],
                [['revisada_por' => $user], 3819],
                [['revisada_at' => now()], 3819],
                [['revisada_por' => 0, 'revisada_at' => now()], [1216, 1452]],
                [['pais_nacionalidad_id' => 0], [1216, 1452]],
            ] as [$cambios, $error]) {
                try {
                    $table->insert($cambios + $nuevo);
                    $this->fail('Se aceptó un registro inválido para '.array_key_first($cambios));
                } catch (QueryException $e) {
                    $this->assertContains($e->errorInfo[1], (array) $error, array_key_first($cambios));
                }
            }
        } finally {
            DB::rollBack();
        }

        $this->assertFalse(PostulacionLaboral::whereKey($id)->exists());
        $this->assertFalse(User::whereKey($user)->exists());
        $this->assertFalse(Pais::whereKey($pais->id)->exists());
        $this->assertFalse(DB::table('personas')->where('id', $persona)->exists());
    }
}
