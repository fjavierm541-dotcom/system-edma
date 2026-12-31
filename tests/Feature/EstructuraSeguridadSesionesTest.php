<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use App\Models\VinculoSesion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EstructuraSeguridadSesionesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('.env.testing', app()->environmentFile());
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('mysql', config('database.default'));
        $config = config('database.connections.mysql');
        $this->assertSame('system_edma_testing', $config['database']);
        $this->assertSame('edma_testing', $config['username']);
        $this->assertSame('127.0.0.1', $config['host']);
        foreach (['url', 'unix_socket', 'read', 'write'] as $clave) {
            $this->assertEmpty($config[$clave] ?? null);
        }
        $estado = DB::selectOne('SELECT DATABASE() db, CURRENT_USER() cuenta, @@foreign_key_checks fk', [], false);
        $this->assertSame('system_edma_testing', $estado->db);
        $this->assertSame('edma_testing@127.0.0.1', $estado->cuenta);
        $this->assertSame(1, (int) $estado->fk);
        $this->rechazo(1142, fn () => DB::select('SELECT 1 FROM system_edma.users LIMIT 0', [], false));

        $this->assertSame(0, DB::transactionLevel());
        $conteos = [];
        foreach (['users', 'roles', 'role_user', 'vinculos_sesion'] as $tabla) {
            $conteos[$tabla] = DB::table($tabla)->count();
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(function () use ($conteos): void {
            DB::rollBack(0);
            foreach ($conteos as $tabla => $cantidad) {
                $this->assertDatabaseCount($tabla, $cantidad);
            }
        });
    }

    private function rechazo(int $codigo, callable $accion): void
    {
        try {
            $accion();
            $this->fail('MySQL aceptó una operación que debía rechazar.');
        } catch (QueryException $error) {
            $this->assertSame($codigo, (int) $error->errorInfo[1]);
        }
    }

    public function test_versiones_positivas_por_defecto_y_reversibles(): void
    {
        $usuario = User::create(['username' => 'PRUEBA-'.Str::random(18), 'password' => Str::random(32)]);
        $rol = Rol::create(['nombre' => 'Prueba '.Str::random(18)]);

        foreach ([[$usuario, 'version_sesion'], [$rol, 'version_autorizacion']] as [$modelo, $campo]) {
            $this->assertFalse($modelo->isFillable($campo));
            $this->assertSame(1, $modelo->refresh()->getAttribute($campo));
            $this->assertArrayNotHasKey($campo, $modelo->toArray());
            $fila = DB::table($modelo->getTable())->where('id', $modelo->id);
            $this->rechazo(3819, fn () => $fila->update([$campo => 0]));
            DB::beginTransaction();
            $this->assertSame(1, $fila->increment($campo));
            $this->assertSame(2, $modelo->refresh()->getAttribute($campo));
            DB::rollBack();
            $this->assertSame(1, $modelo->refresh()->getAttribute($campo));
        }
    }

    public function test_huella_binaria_unica_y_expiracion_con_microsegundos(): void
    {
        $huella = chr(0).str_repeat(chr(255), 30).chr(0);
        $fecha = new \DateTimeImmutable('2031-01-02 03:04:05.123456');
        $vinculo = new VinculoSesion();
        $this->assertFalse($vinculo->usesTimestamps());
        $this->assertFalse($vinculo->isFillable('huella_sesion'));
        $vinculo->huella_sesion = $huella;
        $vinculo->expira_en = $fecha;
        $this->assertTrue($vinculo->save());
        $vinculo->refresh();
        $this->assertSame($huella, $vinculo->huella_sesion);
        $this->assertSame(32, strlen($vinculo->huella_sesion));
        $this->assertArrayNotHasKey('huella_sesion', $vinculo->toArray());
        $this->assertArrayNotHasKey('huella_sesion', json_decode($vinculo->toJson(), true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame('2031-01-02 03:04:05.123456', $vinculo->expira_en->format('Y-m-d H:i:s.u'));
        $this->rechazo(1062, fn () => DB::table('vinculos_sesion')->insert([
            'huella_sesion' => $huella, 'expira_en' => '2031-01-03 03:04:05.123456',
        ]));
    }

    public function test_metadatos_de_columnas_restricciones_e_indices(): void
    {
        $columnas = fn (string $tabla) => DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())->where('table_name', $tabla)
            ->orderBy('ordinal_position')
            ->get(['column_name as nombre', 'column_type as tipo', 'is_nullable as nulo',
                'column_default as defecto', 'extra as extra'])->keyBy('nombre');
        foreach (['users' => 'version_sesion', 'roles' => 'version_autorizacion'] as $tabla => $campo) {
            $columna = $columnas($tabla)[$campo];
            $this->assertSame('bigint unsigned', $columna->tipo);
            $this->assertSame('NO', $columna->nulo);
            $this->assertSame('1', $columna->defecto);
            $this->assertSame(0, DB::table('information_schema.statistics')
                ->where('table_schema', DB::getDatabaseName())->where('table_name', $tabla)
                ->where('column_name', $campo)->count());
            $this->assertSame(1, DB::table('information_schema.table_constraints')
                ->where('constraint_schema', DB::getDatabaseName())->where('table_name', $tabla)
                ->where('constraint_type', 'CHECK')->where('constraint_name', "ck_{$tabla}_{$campo}")
                ->where('enforced', 'YES')->count());
        }
        $campos = $columnas('vinculos_sesion');
        $this->assertSame(['id', 'huella_sesion', 'expira_en'], $campos->keys()->all());
        $this->assertSame(['bigint unsigned', 'binary(32)', 'datetime(6)'], $campos->pluck('tipo')->all());
        $this->assertSame('auto_increment', $campos['id']->extra);
        foreach ($campos as $columna) {
            $this->assertSame('NO', $columna->nulo);
            $this->assertNull($columna->defecto);
        }
        $indices = DB::select('SHOW INDEX FROM vinculos_sesion');
        $this->assertCount(3, $indices);
        $this->assertEqualsCanonicalizing(
            ['PRIMARY:id:0', 'uq_vs_huella:huella_sesion:0', 'idx_vs_expira:expira_en:1'],
            array_map(fn ($i) => "$i->Key_name:$i->Column_name:$i->Non_unique", $indices)
        );
    }
}
