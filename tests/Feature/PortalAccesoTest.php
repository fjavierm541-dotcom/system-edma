<?php

namespace Tests\Feature;

use App\Http\Middleware\VerificarAccesoPortal;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PortalAccesoTest extends TestCase
{
    private const CLAVE = 'PruebaEDMA1*';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('.env.testing', app()->environmentFile());
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('mysql', config('database.default'));
        $mysql = config('database.connections.mysql');
        $this->assertSame('system_edma_testing', $mysql['database']);
        $this->assertSame('edma_testing', $mysql['username']);
        $this->assertSame('127.0.0.1', $mysql['host']);
        foreach (['read', 'write', 'url', 'unix_socket'] as $opcion) {
            $this->assertEmpty($mysql[$opcion] ?? null);
        }
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $id = DB::selectOne('SELECT DATABASE() db, CURRENT_USER() cuenta, @@foreign_key_checks fk', [], false);
        $this->assertSame('system_edma_testing', $id->db);
        $this->assertSame('edma_testing@127.0.0.1', $id->cuenta);
        $this->assertSame(1, (int) $id->fk);
        try {
            DB::select('SELECT 1 FROM system_edma.users LIMIT 0', [], false);
            $this->fail('La cuenta tiene acceso a desarrollo.');
        } catch (QueryException $e) {
            $this->assertContains((int) $e->errorInfo[1], [1044, 1142]);
        }

        $discos = ['public', 'portal_documentos', 'portal_fotografias', 'portal_comprobantes'];
        $prefijo = 'prueba-portal-'.Str::uuid().'-';
        foreach ($discos as $disco) {
            Storage::set($disco, Storage::fake($prefijo.$disco, ['throw' => true]));
        }
        $tablas = ['users', 'roles', 'role_user'];
        foreach ($tablas as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
        $this->assertSame(0, DB::transactionLevel());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(function () use ($tablas, $discos): void {
            DB::rollBack();
            foreach ($tablas as $tabla) {
                $this->assertDatabaseCount($tabla, 0);
            }
            foreach ($discos as $disco) {
                $this->assertSame([], Storage::disk($disco)->allFiles());
            }
        });
    }

    private function cuenta(array $roles, string $codigo = 'EDMA-2099-7301', bool $temporal = false): User
    {
        $usuario = User::create([
            'username' => $codigo, 'password' => self::CLAVE,
            'activo' => true, 'debe_cambiar_password' => $temporal,
        ]);
        foreach ($roles as $rol) {
            $usuario->roles()->attach(DB::table('roles')->insertGetId(['nombre' => $rol, 'activo' => true]));
        }

        return $usuario;
    }

    private function entrar(User $usuario, bool $campus = false): void
    {
        $this->post(route($campus ? 'campus.login.store' : 'login.store'), [
            'username' => strtolower(str_replace('-', ' ', $usuario->username)),
            'password' => self::CLAVE,
        ])->assertRedirect(route($campus ? 'campus.inicio' : 'portal.inicio'));
        $this->assertAuthenticatedAs($usuario, $campus ? 'campus' : 'web');
    }

    public static function destinos(): array
    {
        return [
            [['Administrador'], 'admin'],
            [['Docente'], 'docente'],
            [['Estudiante'], 'estudiante'],
            [['Docente', 'Estudiante'], 'estudiante'],
            [['Docente', 'Estudiante', 'Administrador'], 'admin'],
        ];
    }

    #[DataProvider('destinos')]
    public function test_inicio_prioriza_solo_roles_habilitados(array $roles, string $inicio): void
    {
        $usuario = $this->cuenta($roles);
        $this->entrar($usuario);
        $this->get('/portal')->assertRedirect(route("portal.$inicio.inicio"));
    }

    public function test_rechazos_indistinguibles_sin_autenticacion_ni_marca(): void
    {
        $usuario = $this->cuenta([]);
        $datos = ['username' => $usuario->username, 'password' => self::CLAVE];
        $rechazo = function (array $datos): array {
            $r = $this->postJson('/login', $datos)->assertUnprocessable()
                ->assertJsonValidationErrors('username')->assertSessionMissing('password_hash_web');
            $this->assertGuest('web');

            return $r->json('errors.username');
        };
        $mensaje = $rechazo(['username' => 'EDMA-2099-7399'] + $datos);
        $this->assertSame($mensaje, $rechazo($datos));
        foreach (['Administrador', 'Estudiante', 'Docente'] as $rol) {
            $usuario->roles()->attach(DB::table('roles')->insertGetId(['nombre' => $rol, 'activo' => false]));
        }
        $this->assertSame($mensaje, $rechazo($datos));
        DB::table('roles')->where('nombre', 'Docente')->update(['activo' => true]);
        $this->assertSame($mensaje, $rechazo(['password' => 'Incorrecta1*'] + $datos));
        $usuario->update(['activo' => false]);
        $this->assertSame($mensaje, $rechazo($datos));
        $this->assertNull($usuario->refresh()->ultimo_acceso_at);
        $this->from('/login')->post('/login', $datos)->assertRedirect('/login')->assertSessionHasErrors('username');
        $this->get('/login')->assertOk();
    }

    public function test_cambios_de_rol_deniegan_el_area_y_conservan_los_demas_permisos(): void
    {
        $usuario = $this->cuenta(['Administrador', 'Docente', 'Estudiante']);
        DB::table('roles')->where('nombre', 'Administrador')->update(['activo' => false]);
        $this->entrar($usuario);
        $this->get('/portal')->assertRedirect(route('portal.estudiante.inicio'));
        $this->get(route('portal.usuarios.index'))->assertForbidden();
        $this->getJson(route('portal.admin.inicio'))->assertForbidden();
        $this->assertAuthenticatedAs($usuario, 'web');
        $usuario->roles()->detach(DB::table('roles')->where('nombre', 'Estudiante')->value('id'));
        $this->get(route('portal.estudiante.inicio'))->assertForbidden();
        $this->get('/portal')->assertRedirect(route('portal.docente.inicio'));
        $this->assertAuthenticatedAs($usuario, 'web');
        DB::table('roles')->where('nombre', 'Docente')->update(['activo' => false]);
        $this->get('/portal')->assertRedirect('/login')->assertSessionHas('error')
            ->assertSessionMissing('password_hash_web');
        $this->assertGuest('web');
        $this->get('/login')->assertOk();
    }

    public function test_perdida_de_administracion_impide_escrituras_y_retirar_ultimo_rol_cierra_web(): void
    {
        $usuario = $this->cuenta(['Docente', 'Administrador']);
        $otro = $this->cuenta([], 'EDMA-2099-7302');
        $this->entrar($usuario);
        DB::table('roles')->where('nombre', 'Administrador')->update(['activo' => false]);
        $url = route('portal.usuarios.cambiar-estado', $otro);
        $this->patchJson($url)->assertForbidden();
        $this->assertTrue($otro->refresh()->activo);
        $this->assertAuthenticatedAs($usuario, 'web');
        $this->get('/portal')->assertRedirect(route('portal.docente.inicio'));
        $usuario->roles()->detach();
        $this->getJson(route('password.change.edit'))->assertUnauthorized()
            ->assertJsonStructure(['message'])->assertSessionMissing('password_hash_web');
        $this->assertGuest('web');
    }

    public function test_desactivacion_bloquea_escritura_y_preserva_otra_cuenta_de_campus(): void
    {
        $admin = $this->cuenta(['Administrador']);
        $docente = $this->cuenta(['Docente'], 'EDMA-DOC-2099-7302');
        $this->entrar($admin);
        $this->entrar($docente, true);
        $anterior = session()->getId();
        DB::table('users')->where('id', $admin->id)->update(['activo' => false]);
        $this->patch(route('portal.usuarios.cambiar-estado', $docente))
            ->assertRedirect('/login')->assertSessionHas('error')
            ->assertSessionMissing('password_hash_web')->assertSessionHas('password_hash_campus');
        $this->assertNotSame($anterior, session()->getId());
        $this->assertTrue($docente->refresh()->activo);
        $this->assertGuest('web');
        $this->assertAuthenticatedAs($docente, 'campus');
        $this->get('/login')->assertOk();
        $this->getJson('/portal')->assertUnauthorized();
        $this->get(route('campus.password.edit'))->assertOk();
    }

    public function test_misma_cuenta_inactiva_pierde_acceso_en_cada_guard_al_consultarlo(): void
    {
        $usuario = $this->cuenta(['Estudiante']);
        $this->entrar($usuario);
        $this->entrar($usuario, true);
        DB::table('users')->where('id', $usuario->id)->update(['activo' => false]);
        $this->getJson('/portal')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->assertGuest('web');
        $this->get(route('campus.inicio'))->assertRedirect(route('campus.login'));
        $this->assertGuest('campus');
    }

    public function test_cambio_temporal_y_salida_disponibles_sin_bucle(): void
    {
        $usuario = $this->cuenta(['Administrador'], temporal: true);
        $this->entrar($usuario);
        $this->get('/portal')->assertRedirect(route('password.change.edit'));
        $this->get(route('portal.usuarios.index'))->assertRedirect(route('password.change.edit'));
        $this->get(route('password.change.edit'))->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest('web');
        $this->entrar($usuario);
        $this->put(route('password.change.update'), [
            'password' => 'NuevaClave2*', 'password_confirmation' => 'NuevaClave2*',
        ])->assertRedirect(route('portal.inicio'));
        $this->assertFalse($usuario->refresh()->debe_cambiar_password);
        $this->get('/portal')->assertRedirect(route('portal.admin.inicio'));
    }

    public function test_cuenta_desactivada_no_puede_cambiar_clave_temporal(): void
    {
        $usuario = $this->cuenta(['Estudiante'], temporal: true);
        $this->entrar($usuario);
        $clave = $usuario->password;
        DB::table('users')->where('id', $usuario->id)->update(['activo' => false]);
        $this->putJson(route('password.change.update'), [
            'password' => 'NuevaClave2*', 'password_confirmation' => 'NuevaClave2*',
        ])->assertUnauthorized();
        $this->assertGuest('web');
        $this->assertTrue($usuario->refresh()->debe_cambiar_password);
        $this->assertSame($clave, $usuario->password);
    }

    public function test_todas_las_rutas_del_portal_exigen_acceso_vigente(): void
    {
        $sinProteccion = [];
        foreach (app('router')->getRoutes() as $ruta) {
            $portal = $ruta->named('portal.*') || $ruta->uri() === 'portal' || str_starts_with($ruta->uri(), 'portal/');
            if (! $portal && ! $ruta->named('password.change.*', 'logout')) {
                continue;
            }
            $cadena = $ruta->middleware();
            $esperados = ['auth', 'credential.current:web', VerificarAccesoPortal::class];
            if ($portal) {
                $esperados[] = 'password.change.required';
            }
            if (array_values(array_intersect($cadena, $esperados)) !== $esperados
                || ($portal && ! $ruta->named('portal.inicio', 'portal.personas.fotografia')
                    && ! array_intersect($cadena, ['rol:Administrador', 'rol:Estudiante', 'rol:Docente']))) {
                $sinProteccion[] = $ruta->uri();
            }
        }
        $this->assertSame([], $sinProteccion);
        $this->get('/portal')->assertRedirect('/login');
        $this->getJson(route('portal.admin.inicio'))->assertUnauthorized();
    }
}
