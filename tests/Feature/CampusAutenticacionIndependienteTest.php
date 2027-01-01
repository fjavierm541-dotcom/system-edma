<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CampusAutenticacionIndependienteTest extends TestCase
{
    private Connection $connection;

    /** @var array<string, int> */
    private array $initialCounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('.env.testing', $this->app->environmentFile());
        $this->assertFalse($this->app->configurationIsCached());
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('system_edma_testing', config('database.connections.mysql.database'));
        $this->assertSame('edma_testing', config('database.connections.mysql.username'));
        $this->assertEmpty(config('database.connections.mysql.url'));
        $this->assertEmpty(config('database.connections.mysql.read'));
        $this->assertEmpty(config('database.connections.mysql.write'));

        $this->connection = DB::connection();
        $identity = $this->connection->selectOne(
            'SELECT DATABASE() AS db, CURRENT_USER() AS account, @@FOREIGN_KEY_CHECKS AS fk',
            [],
            false
        );

        $this->assertSame('system_edma_testing', $identity->db);
        $this->assertSame('edma_testing@127.0.0.1', $identity->account);
        $this->assertSame(1, (int) $identity->fk);

        $denied = false;
        try {
            $this->connection->select('SELECT 1 FROM system_edma.users LIMIT 0', [], false);
        } catch (QueryException $exception) {
            $denied = in_array((int) ($exception->errorInfo[1] ?? 0), [1044, 1142], true);
        }
        $this->assertTrue($denied, 'edma_testing no debe acceder a system_edma.');

        foreach (['users', 'roles', 'role_user'] as $table) {
            $this->initialCounts[$table] = $this->connection->table($table)->count();
        }

        $this->assertSame(0, $this->connection->transactionLevel());
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            while ($this->connection->transactionLevel() > 0) {
                $this->connection->rollBack();
            }

            foreach ($this->initialCounts as $table => $count) {
                $this->assertSame($count, $this->connection->table($table)->count(), $table);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_acceso_login_roles_restricciones_y_errores_del_campus(): void
    {
        $docente = $this->crearUsuario('EDMA-DOC-2099-9001', 'Docente');
        $estudiante = $this->crearUsuario('EDMA-2099-9002', 'Estudiante');
        $administrador = $this->crearUsuario('EDMA-EMP-2099-9003', 'Administrador');
        $inactivo = $this->crearUsuario('EDMA-DOC-2099-9004', 'Docente', false);

        $this->get('/campus-edma')
            ->assertRedirect(route('campus.login'))
            ->assertSessionHas('campus.url.intended', '/campus-edma')
            ->assertSessionMissing('url.intended');

        $this->get('/campus-edma/login')
            ->assertOk()
            ->assertSee('EDMA CAMPUS');

        $this->post('/campus-edma/login', [
            'username' => 'DOC20999001',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('campus.inicio'));
        $this->assertAuthenticatedAs($docente, 'campus');

        $this->post(route('campus.logout'))->assertRedirect(route('campus.login'));
        $this->assertGuest('campus');

        $this->post('/campus-edma/login', [
            'username' => '20999002',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('campus.inicio'));
        $this->assertAuthenticatedAs($estudiante, 'campus');

        Auth::guard('campus')->logout();

        $this->from(route('campus.login'))->post('/campus-edma/login', [
            'username' => 'EMP20999003',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('campus.login'))
            ->assertSessionHasErrors('username');
        $this->assertGuest('campus');

        $this->from(route('campus.login'))->post('/campus-edma/login', [
            'username' => 'DOC20999004',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('campus.login'))
            ->assertSessionHasErrors('username');
        $this->assertGuest('campus');

        $this->actingAs($inactivo, 'campus')
            ->get('/campus-edma')
            ->assertRedirect(route('campus.login'))
            ->assertSessionHas('error');
        $this->assertGuest('campus');

        $this->actingAs($administrador, 'campus')
            ->get('/campus-edma')
            ->assertRedirect(route('campus.login'))
            ->assertSessionHas('error');
        $this->assertGuest('campus');

        $this->actingAs($docente, 'campus')
            ->get('/campus-edma/no-existe')
            ->assertNotFound()
            ->assertSee('Página no encontrada');

        $this->assertFalse($inactivo->activo);
    }

    public function test_portal_y_campus_conservan_cuentas_y_logout_independientes(): void
    {
        $administrador = $this->crearUsuario('EDMA-EMP-2099-9010', 'Administrador');
        $docente = $this->crearUsuario('EDMA-DOC-2099-9011', 'Docente');

        $this->post('/login', [
            'username' => 'EMP20999010',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('portal.inicio'));
        $this->assertAuthenticatedAs($administrador, 'web');
        $this->assertGuest('campus');

        $this->post('/campus-edma/login', [
            'username' => 'DOC20999011',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('campus.inicio'));
        $this->assertAuthenticatedAs($administrador, 'web');
        $this->assertAuthenticatedAs($docente, 'campus');

        $this->post(route('campus.logout'))
            ->assertRedirect(route('campus.login'));
        $this->assertAuthenticatedAs($administrador, 'web');
        $this->assertGuest('campus');

        $this->post('/campus-edma/login', [
            'username' => 'DOC20999011',
            'password' => 'Temporal1*',
        ]);
        $this->assertAuthenticatedAs($docente, 'campus');

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->assertAuthenticatedAs($docente, 'campus');
    }

    public function test_cambio_obligatorio_de_password_permanece_en_campus(): void
    {
        $docente = $this->crearUsuario('EDMA-DOC-2099-9020', 'Docente', true, true);

        $this->post('/campus-edma/login', [
            'username' => 'DOC20999020',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('campus.inicio'));

        $this->get('/campus-edma')
            ->assertRedirect(route('campus.password.edit'));

        $this->get(route('campus.password.edit'))
            ->assertOk()
            ->assertSee('Establezca una nueva contraseña');

        $this->put(route('campus.password.update'), [
            'password' => 'NuevaClave2*',
            'password_confirmation' => 'NuevaClave2*',
        ])->assertRedirect(route('campus.inicio'));

        $docente->refresh();
        $this->assertFalse($docente->debe_cambiar_password);
        $this->assertTrue(Hash::check('NuevaClave2*', $docente->password));
        $this->assertAuthenticatedAs($docente, 'campus');

        $this->get('/campus-edma')->assertOk();
    }

    public function test_password_cambiada_en_portal_funciona_en_campus_sin_duplicar_obligacion(): void
    {
        $docente = $this->crearUsuario('EDMA-DOC-2099-9030', 'Docente', true, true);

        $this->post('/login', [
            'username' => 'DOC20999030',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('portal.inicio'));

        $this->get('/portal/docente/inicio')
            ->assertRedirect(route('password.change.edit'));

        $this->put(route('password.change.update'), [
            'password' => 'DesdePortal3*',
            'password_confirmation' => 'DesdePortal3*',
        ])->assertRedirect(route('portal.inicio'));

        $docente->refresh();
        $this->assertFalse($docente->debe_cambiar_password);
        $this->assertTrue(Hash::check('DesdePortal3*', $docente->password));

        $this->post('/campus-edma/login', [
            'username' => 'DOC20999030',
            'password' => 'Temporal1*',
        ])->assertSessionHasErrors('username');
        $this->assertGuest('campus');

        $this->post('/campus-edma/login', [
            'username' => 'DOC20999030',
            'password' => 'DesdePortal3*',
        ])->assertRedirect(route('campus.inicio'));

        $this->get('/campus-edma')->assertOk();
        $this->assertAuthenticatedAs($docente, 'web');
        $this->assertAuthenticatedAs($docente, 'campus');
    }

    public function test_password_cambiada_en_campus_funciona_en_portal_y_revoca_sesion_previa(): void
    {
        $estudiante = $this->crearUsuario('EDMA-2099-9040', 'Estudiante', true, true);

        $this->post('/login', [
            'username' => '20999040',
            'password' => 'Temporal1*',
        ]);
        $this->assertAuthenticatedAs($estudiante, 'web');

        $this->post('/campus-edma/login', [
            'username' => '20999040',
            'password' => 'Temporal1*',
        ]);
        $this->assertAuthenticatedAs($estudiante, 'campus');

        $this->put(route('campus.password.update'), [
            'password' => 'DesdeCampus4*',
            'password_confirmation' => 'DesdeCampus4*',
        ])->assertRedirect(route('campus.inicio'));

        $estudiante->refresh();
        $this->assertFalse($estudiante->debe_cambiar_password);
        $this->assertAuthenticatedAs($estudiante, 'campus');

        $this->get('/portal/estudiante/inicio')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest('web');
        $this->assertAuthenticatedAs($estudiante, 'campus');

        $this->from(route('login'))->post('/login', [
            'username' => '20999040',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->post('/login', [
            'username' => '20999040',
            'password' => 'DesdeCampus4*',
        ])->assertRedirect(route('portal.inicio'));

        $this->get('/portal')
            ->assertRedirect(route('portal.estudiante.inicio'));
        $this->assertFalse($estudiante->fresh()->debe_cambiar_password);
    }

    public function test_restablecimiento_administrativo_revoca_credencial_y_reactiva_cambio_compartido(): void
    {
        $administrador = $this->crearUsuario('EDMA-EMP-2099-9050', 'Administrador');
        $docente = $this->crearUsuario('EDMA-DOC-2099-9051', 'Docente');

        $this->post('/login', [
            'username' => 'EMP20999050',
            'password' => 'Temporal1*',
        ]);
        $this->post('/campus-edma/login', [
            'username' => 'DOC20999051',
            'password' => 'Temporal1*',
        ]);
        $this->assertAuthenticatedAs($administrador, 'web');
        $this->assertAuthenticatedAs($docente, 'campus');

        $response = $this->from(route('portal.usuarios.index'))->patch(
            route('portal.usuarios.restablecer-password', $docente)
        );
        $response->assertRedirect(route('portal.usuarios.index'))
            ->assertSessionHas('password_temporal');

        $passwordTemporal = decrypt(session('password_temporal'));
        $this->assertIsString($passwordTemporal);
        $this->assertTrue($docente->fresh()->debe_cambiar_password);

        $this->get('/campus-edma')
            ->assertRedirect(route('campus.login'))
            ->assertSessionHas('error');
        $this->assertGuest('campus');
        $this->assertAuthenticatedAs($administrador, 'web');

        $this->post(route('logout'));

        $this->from(route('login'))->post('/login', [
            'username' => 'DOC20999051',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->from(route('campus.login'))->post('/campus-edma/login', [
            'username' => 'DOC20999051',
            'password' => 'Temporal1*',
        ])->assertRedirect(route('campus.login'))
            ->assertSessionHasErrors('username');

        $this->post('/login', [
            'username' => 'DOC20999051',
            'password' => $passwordTemporal,
        ])->assertRedirect(route('portal.inicio'));
        $this->get('/portal/docente/inicio')
            ->assertRedirect(route('password.change.edit'));
        $this->post(route('logout'));

        $this->post('/campus-edma/login', [
            'username' => 'DOC20999051',
            'password' => $passwordTemporal,
        ])->assertRedirect(route('campus.inicio'));

        $this->get('/campus-edma')
            ->assertRedirect(route('campus.password.edit'));
    }

    private function crearUsuario(
        string $username,
        string $rol,
        bool $activo = true,
        bool $temporal = false
    ): User {
        $user = User::create([
            'persona_id' => null,
            'username' => $username,
            'email' => null,
            'password' => 'Temporal1*',
            'debe_cambiar_password' => $temporal,
            'activo' => $activo,
        ]);

        $roleId = $this->connection->table('roles')
            ->where('nombre', $rol)
            ->value('id');

        if ($roleId === null) {
            $roleId = $this->connection->table('roles')->insertGetId([
                'nombre' => $rol,
                'descripcion' => "Rol ficticio {$rol} para prueba transaccional",
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $user->roles()->attach($roleId);

        return $user;
    }
}
