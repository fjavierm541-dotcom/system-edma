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
        $tablas = ['users', 'roles', 'role_user', 'vinculos_sesion'];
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


    private function cliente(?string $id = null): void
    {
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $sesion = session()->driver();
        $sesion->flush();
        $sesion->setId($id);
        $sesion->start();
    }

    public function test_desactivar_y_reactivar_invalida_dos_clientes_aunque_no_haya_solicitudes(): void
    {
        $usuario = $this->cuenta(['Estudiante']);
        $this->entrar($usuario);
        $primero = session()->getId();
        $this->cliente();
        $this->entrar($usuario);
        $segundo = session()->getId();
        $this->assertNotSame($primero, $segundo);
        $usuario->update(['activo' => false]);
        $usuario->update(['activo' => true]);
        $this->assertSame(3, $usuario->refresh()->version_sesion);
        foreach ([$primero, $segundo] as $id) {
            $this->cliente($id);
            $this->assertAuthenticatedAs($usuario, 'web');
            $this->getJson('/portal')->assertUnauthorized();
            $this->assertGuest('web');
        }
        $this->entrar($usuario);
    }

    public function test_estado_idempotente_y_reversion_transaccional_de_versiones(): void
    {
        $admin = $this->cuenta(['Administrador']);
        $otro = $this->cuenta(['Estudiante'], 'EDMA-2099-7302');
        $this->entrar($admin);
        $url = route('portal.usuarios.cambiar-estado', $otro);
        foreach ([[0, 2], [0, 2], [1, 3], [1, 3]] as [$estado, $version]) {
            $this->patch($url, ['activo' => $estado])->assertSessionHas('success');
            $this->assertSame($version, $otro->refresh()->version_sesion);
            $this->assertSame((bool) $estado, $otro->activo);
        }
        $rol = $otro->roles()->sole();
        DB::beginTransaction();
        $otro->update(['activo' => false]);
        $rol->update(['activo' => false]);
        $this->assertSame(4, $otro->version_sesion);
        $this->assertSame(2, $rol->version_autorizacion);
        DB::rollBack();
        $this->assertTrue($otro->refresh()->activo);
        $this->assertTrue($rol->refresh()->activo);
        $this->assertSame(3, $otro->version_sesion);
        $this->assertSame(1, $rol->version_autorizacion);
        $this->assertSame(1, $admin->refresh()->version_sesion);
    }

    public function test_reasignacion_e_incremento_global_no_recuperan_privilegios(): void
    {
        $usuario = $this->cuenta(['Administrador', 'Estudiante', 'Docente']);
        $this->entrar($usuario);
        $admin = $usuario->roles()->where('nombre', 'Administrador')->sole();
        $original = DB::table('role_user')->where('role_id', $admin->id)->value('id');
        $usuario->roles()->detach($admin->id);
        $usuario->roles()->attach($admin->id);
        $this->assertNotSame($original, DB::table('role_user')->where('role_id', $admin->id)->value('id'));
        $this->getJson(route('portal.usuarios.index'))->assertForbidden();
        $this->get('/portal')->assertRedirect(route('portal.estudiante.inicio'));
        $rol = $usuario->roles()->where('nombre', 'Estudiante')->sole();
        $rol->update(['activo' => false]);
        $rol->update(['activo' => true]);
        $this->assertSame(3, $rol->refresh()->version_autorizacion);
        $this->get('/portal')->assertRedirect(route('portal.docente.inicio'));
        $this->assertAuthenticatedAs($usuario, 'web');
        $usuario->roles()->detach($usuario->roles()->where('nombre', 'Docente')->sole()->id);
        $this->getJson('/portal')->assertUnauthorized();
        $this->entrar($usuario);
        $this->get('/portal')->assertRedirect(route('portal.admin.inicio'));
    }

    public function test_nuevo_administrador_no_se_adquiere_al_cambiar_clave_ni_por_url(): void
    {
        $usuario = $this->cuenta(['Estudiante']);
        $this->entrar($usuario);
        $usuario->roles()->attach(DB::table('roles')->insertGetId(['nombre' => 'Administrador']));
        $this->getJson(route('portal.usuarios.index'))->assertForbidden();
        $this->put(route('password.change.update'), [
            'current_password' => self::CLAVE,
            'password' => 'NuevaClave2*', 'password_confirmation' => 'NuevaClave2*',
        ])->assertRedirect(route('portal.inicio'));
        $this->assertSame(2, $usuario->refresh()->version_sesion);
        $this->get('/portal')->assertRedirect(route('portal.estudiante.inicio'));
        $this->get(route('portal.usuarios.index'))->assertForbidden();
    }

    public function test_evidencias_incompletas_ajenas_o_alteradas_se_rechazan_sin_reparacion(): void
    {
        $usuario = $this->cuenta(['Docente']);
        foreach (['password_hash_web', 'edma.web', 'edma.web.usuario', 'edma.web.version', 'edma.web.roles'] as $clave) {
            $this->cliente();
            $this->entrar($usuario);
            session()->put($clave, str_ends_with($clave, 'usuario') ? 999999 : null);
            session()->save();
            $this->get('/portal')->assertRedirect('/login')->assertSessionMissing('edma.web')
                ->assertSessionMissing('password_hash_web');
            $this->assertGuest('web');
            $this->get('/login')->assertOk();
        }
    }

    public function test_expiracion_y_vinculo_ausente_no_permiten_reemision(): void
    {
        $usuario = $this->cuenta(['Docente']);
        $this->entrar($usuario);
        $this->assertDatabaseCount('vinculos_sesion', 1);
        DB::table('vinculos_sesion')->where('id', DB::table('vinculos_sesion')->sole()->id)
            ->update(['expira_en' => now()->subMinute()]);
        $this->getJson('/portal')->assertUnauthorized();
        $this->assertDatabaseCount('vinculos_sesion', 1);

        DB::beginTransaction();
        $this->entrar($usuario);
        DB::rollBack(); // El navegador conserva la cookie, pero la emisión no llegó a confirmarse.
        $this->getJson('/portal')->assertUnauthorized();
        $this->assertDatabaseCount('vinculos_sesion', 1);
    }

    public function test_rotacion_no_extiende_el_vencimiento_ni_revoca_otro_dispositivo(): void
    {
        $usuario = $this->cuenta(['Docente']);
        $this->entrar($usuario);
        $dispositivo = session()->getId();
        $this->cliente();
        $this->entrar($usuario);
        $this->entrar($usuario, true);
        $this->assertDatabaseCount('vinculos_sesion', 3);
        $campus = DB::table('vinculos_sesion')->orderByDesc('id')->first();
        $anterior = session()->getId();
        $csrf = session()->token();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertNotSame($anterior, session()->getId());
        $this->assertNotSame($csrf, session()->token());
        $vigente = DB::table('vinculos_sesion')->where('id', $campus->id)->sole();
        $this->assertSame($campus->expira_en, $vigente->expira_en);
        $this->assertFalse(hash_equals($campus->huella_sesion, $vigente->huella_sesion));
        $this->get(route('campus.password.edit'))->assertOk();
        $this->cliente($dispositivo);
        $this->get('/portal')->assertRedirect(route('portal.docente.inicio'));
    }

    public function test_csrf_previo_a_otra_autenticacion_no_repite_el_cambio_de_estado(): void
    {
        $admin = $this->cuenta(['Administrador']);
        $docente = $this->cuenta(['Docente'], 'EDMA-DOC-2099-7302');
        $this->entrar($admin);
        $anterior = session()->token();
        $this->entrar($docente, true);
        $this->app->instance(\App\Http\Middleware\VerifyCsrfToken::class,
            new class($this->app, app('encrypter')) extends \App\Http\Middleware\VerifyCsrfToken {
                protected function runningUnitTests()
                {
                    return false;
                }
            });
        $this->patchJson(route('portal.usuarios.cambiar-estado', $docente), [
            '_token' => $anterior, 'activo' => false,
        ])->assertStatus(419)->assertJsonStructure(['message']);
        $this->assertTrue($docente->refresh()->activo);
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertAuthenticatedAs($docente, 'campus');
    }

    public function test_restablecer_revoca_version_y_no_reconstruye_la_sesion_del_otro_cliente(): void
    {
        $admin = $this->cuenta(['Administrador']);
        $docente = $this->cuenta(['Docente'], 'EDMA-DOC-2099-7302');
        $this->entrar($docente, true);
        $anterior = session()->getId();
        $this->cliente();
        $this->entrar($admin);
        $this->patch(route('portal.usuarios.restablecer-password', $docente))
            ->assertSessionHas('password_temporal');
        $this->assertSame(2, $docente->refresh()->version_sesion);
        $this->assertTrue($docente->debe_cambiar_password);
        $temporal = decrypt(session('password_temporal'));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($temporal, $docente->password));
        $vista = $this->get(route('portal.usuarios.index'))->assertOk()->assertSessionMissing('password_temporal');
        $this->assertTrue($vista->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue(str_contains($vista->getContent(), e($temporal)));
        $this->cliente($anterior);
        $this->getJson(route('campus.inicio'))->assertUnauthorized();
        $this->assertGuest('campus');
    }

    public function test_escritura_tardia_de_otro_proceso_no_rehabilita_la_sesion_en_archivos(): void
    {
        $directorio = storage_path('framework/testing/p013b-'.Str::uuid());
        $this->assertTrue(mkdir($directorio, 0700));
        config(['session.driver' => 'file', 'session.files' => $directorio, 'session.lottery' => [0, 100]]);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $usuario = $this->cuenta(['Docente']);
        $this->entrar($usuario);
        $this->entrar($usuario, true);
        $this->assertInstanceOf(\Illuminate\Session\FileSessionHandler::class, session()->getHandler());
        $anterior = session()->getId();
        $codigo = <<<'PHP'
            require 'vendor/autoload.php';
            $h = new Illuminate\Session\FileSessionHandler(new Illuminate\Filesystem\Filesystem(), $argv[1], 120);
            $id = trim(fgets(STDIN));
            $anterior = $h->read($id);
            if (!$anterior) exit(1);
            echo "listo\n";
            if (trim(fgets(STDIN)) !== 'guardar') exit(2);
            exit($h->write($id, $anterior) ? 0 : 3);
            PHP;
        $proceso = proc_open([PHP_BINARY, '-r', $codigo, $directorio],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, base_path());
        $this->assertIsResource($proceso);
        try {
            fwrite($pipes[0], $anterior."\n");
            $this->assertSame("listo", trim(fgets($pipes[1])));
            $this->post('/logout')->assertRedirect('/login');
            $actual = session()->getId();
            $this->assertNotSame($anterior, $actual);
            $this->assertFalse((bool) session()->getHandler()->read($anterior));
            fwrite($pipes[0], "guardar\n");
        } finally {
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            $salida = proc_close($proceso);
        }
        $this->assertSame(0, $salida);
        $this->cliente($anterior);
        $this->assertAuthenticatedAs($usuario, 'web');
        $this->getJson('/portal')->assertUnauthorized()->assertCookieMissing(config('session.cookie'));
        $this->assertGuest('web');
        $this->assertDatabaseCount('vinculos_sesion', 2);
        $this->cliente($actual);
        $this->get(route('campus.password.edit'))->assertOk();
        $this->assertAuthenticatedAs($usuario, 'campus');
        $this->assertGuest('web');

        foreach ([$anterior, $actual] as $id) {
            session()->getHandler()->destroy($id);
        }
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

    private const NAVEGACION = [
        'Sec-Fetch-User' => '?1', 'Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-Dest' => 'document',
    ];

    public function test_inactividad_independiente_y_sondeos_sin_renovacion(): void
    {
        $this->freezeTime();
        $usuario = $this->cuenta(['Docente']);
        $this->entrar($usuario);
        $this->entrar($usuario, true);
        $this->travel(119)->minutes();
        $this->get(route('campus.password.edit'), self::NAVEGACION)->assertOk();
        $this->get(route('password.change.edit'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->get(route('password.change.edit'), ['Sec-Purpose' => 'prefetch'] + self::NAVEGACION)->assertOk();
        $limite = session('edma.campus.limite');
        $this->travel(1)->minutes();
        $this->getJson('/portal')->assertUnauthorized();
        $this->get(route('campus.password.edit'))->assertOk();
        $this->assertSame($limite, session('edma.campus.limite'));
        $this->travel(119)->minutes();
        $this->getJson(route('campus.password.edit'))->assertUnauthorized();
    }

    public function test_actividad_continua_no_supera_las_doce_horas(): void
    {
        $this->freezeTime();
        $this->entrar($this->cuenta(['Docente']));
        $limite = now()->addHours(12)->format('Y-m-d H:i:s.u');
        $this->assertSame($limite, session('edma.web.limite'));
        for ($hora = 1; $hora <= 11; $hora++) {
            $this->travel(60)->minutes();
            $this->get(route('password.change.edit'), self::NAVEGACION)->assertOk();
        }
        $this->travel(59)->minutes();
        $this->get(route('password.change.edit'), self::NAVEGACION)->assertOk();
        $this->assertSame($limite, DB::table('vinculos_sesion')->sole()->expira_en);
        $this->travel(1)->minutes();
        $this->getJson('/portal')->assertUnauthorized();
        $this->assertGuest('web');
    }

    public function test_errores_de_clave_en_ambos_guards_no_conservan_entradas(): void
    {
        $usuario = $this->cuenta(['Docente']);
        $this->entrar($usuario);
        $this->entrar($usuario, true);
        foreach (['password.change', 'campus.password'] as $ruta) {
            $this->get(route($ruta.'.edit'))->assertOk()->assertSee('name="current_password"', false);
            foreach ([
                [null, 'NuevaClave2*', 'NuevaClave2*', 'current_password'],
                ['Incorrecta1*', 'NuevaClave2*', 'NuevaClave2*', 'current_password'],
                [self::CLAVE, 'Corta1*', 'Corta1*', 'password'],
                [self::CLAVE, 'SinSimbolo2', 'SinSimbolo2', 'password'],
                [self::CLAVE, 'NuevaClave2*', 'Diferente2*', 'password'],
                [self::CLAVE, self::CLAVE, self::CLAVE, 'password'],
            ] as [$actual, $nueva, $confirmacion, $campo]) {
                $datos = ['current_password' => $actual, 'password' => $nueva, 'password_confirmation' => $confirmacion];
                $this->from(route($ruta.'.edit'))->put(route($ruta.'.update'), $datos)
                    ->assertSessionHasErrors($campo);
                $this->assertSame([], array_intersect_key(session()->getOldInput(), $datos));
            }
            $this->putJson(route($ruta.'.update'), $datos)->assertJsonValidationErrors('password')
                ->assertDontSee(self::CLAVE, false);
        }
        $this->assertSame(1, $usuario->fresh()->version_sesion);
    }

    public function test_cambio_voluntario_conserva_otra_identidad_y_plazos(): void
    {
        $usuario = $this->cuenta(['Docente']);
        $otro = $this->cuenta(['Estudiante'], 'EDMA-2099-7302');
        $this->entrar($usuario);
        $this->entrar($otro, true);
        $plazos = DB::table('vinculos_sesion')->orderBy('id')->pluck('expira_en')->all();
        foreach (['password.change' => $usuario, 'campus.password' => $otro] as $ruta => $cuenta) {
            $antes = session()->getId();
            $this->put(route($ruta.'.update'), [
                'current_password' => self::CLAVE, 'password' => 'NuevaClave2*', 'password_confirmation' => 'NuevaClave2*',
            ])->assertRedirect()->assertSessionHas('success');
            $this->assertTrue($antes !== session()->getId());
            $this->assertSame(2, $cuenta->fresh()->version_sesion);
            $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NuevaClave2*', $cuenta->fresh()->password));
            $this->assertSame($plazos, DB::table('vinculos_sesion')->orderBy('id')->pluck('expira_en')->all());
            $this->get(route('password.change.edit'))->assertOk();
            $this->get(route('campus.password.edit'))->assertOk();
        }
    }

    public function test_restablecimiento_denegado_y_fallo_despues_de_escribir(): void
    {
        $docente = $this->cuenta(['Docente']);
        $admin = $this->cuenta(['Administrador'], 'EDMA-2099-7302');
        $ruta = route('portal.usuarios.restablecer-password', $docente);
        $this->entrar($docente);
        $this->patchJson($ruta)->assertForbidden()->assertSessionMissing('password_temporal');
        $this->post('/logout');
        $this->entrar($admin);
        $this->patchJson(route('portal.usuarios.restablecer-password', $admin))
            ->assertForbidden()->assertSessionMissing('password_temporal');
        $this->assertSame(1, $admin->fresh()->version_sesion);
        $eventos = User::getEventDispatcher();
        User::setEventDispatcher(clone $eventos);
        try {
            User::updated(function (User $usuario) use ($docente) {
                if ($usuario->is($docente)) {
                    throw new \RuntimeException('Fallo simulado');
                }
            });
            $this->patch($ruta)->assertSessionHas('modal_tipo', 'error')->assertSessionMissing('password_temporal');
        } finally {
            User::setEventDispatcher($eventos);
        }
        $actual = $docente->fresh();
        $this->assertTrue(hash_equals($docente->password, $actual->password));
        $this->assertFalse($actual->debe_cambiar_password);
        $this->assertSame(1, $actual->version_sesion);
    }

    public function test_fallo_al_cambiar_clave_revierte_la_cuenta_y_oculta_detalles(): void
    {
        $usuario = $this->cuenta(['Docente']);
        $this->entrar($usuario);
        $eventos = User::getEventDispatcher();
        User::setEventDispatcher(clone $eventos);
        try {
            config(['app.debug' => true]);
            User::updated(function () {
                throw new \RuntimeException('Detalle privado simulado');
            });
            $this->putJson(route('password.change.update'), [
                'current_password' => self::CLAVE, 'password' => 'NuevaClave2*', 'password_confirmation' => 'NuevaClave2*',
            ])->assertStatus(500)->assertDontSee('Detalle privado simulado')
                ->assertDontSee(self::CLAVE)->assertDontSee('NuevaClave2*');
        } finally {
            User::setEventDispatcher($eventos);
        }
        $this->assertSame(1, $usuario->fresh()->version_sesion);
        $this->assertTrue(hash_equals($usuario->password, $usuario->fresh()->password));
        $this->get(route('password.change.edit'))->assertOk();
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
