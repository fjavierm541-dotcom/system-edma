<?php

namespace Tests\Feature;

use App\Models\AulaVirtual;
use App\Models\Grupo;
use App\Models\User;
use App\Services\Campus\Aulas\CrearAulaVirtualService;
use App\Services\Campus\Aulas\SincronizarAulasVirtualesService;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CampusAulasInfraestructuraTest extends TestCase
{
    private Connection $connection;

    /** @var array<string, int> */
    private array $initialCounts = [];

    private string $prefix;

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
            $this->connection->select('SELECT 1 FROM system_edma.aulas_virtuales LIMIT 0', [], false);
        } catch (QueryException $exception) {
            $denied = in_array((int) ($exception->errorInfo[1] ?? 0), [1044, 1142], true);
        }
        $this->assertTrue($denied, 'edma_testing no debe acceder a system_edma.');

        foreach ([
            'users', 'roles', 'role_user', 'personas', 'empleados', 'docentes',
            'estudiantes', 'programas', 'niveles', 'periodos_academicos', 'grupos',
            'grupo_docentes', 'matriculas', 'aulas_virtuales', 'aula_secciones',
        ] as $table) {
            $this->initialCounts[$table] = $this->connection->table($table)->count();
        }

        $this->assertSame(0, $this->connection->transactionLevel());
        $this->connection->beginTransaction();
        Carbon::setTestNow('2031-06-15 10:00:00');
        $this->prefix = 'A'.bin2hex(random_bytes(4));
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
            Carbon::setTestNow();
            parent::tearDown();
        }
    }

    public function test_creacion_automatica_idempotente_vincula_grupos_existentes_y_respeta_ciclo(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9101', $contexto['nivel_id']);
        $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');

        $servicio = $this->app->make(CrearAulaVirtualService::class);
        $primera = $servicio->ejecutar($contexto['grupo']);
        $segunda = $servicio->ejecutar($contexto['grupo']);

        $this->assertNotNull($primera);
        $this->assertSame($primera->id, $segunda->id);
        $this->assertSame('activa', $segunda->estado);
        $this->assertNotNull($segunda->activada_at);
        $this->assertSame(1, AulaVirtual::query()->where('grupo_id', $contexto['grupo']->id)->count());
        $this->assertDatabaseHas('aula_secciones', [
            'aula_virtual_id' => $primera->id,
            'titulo' => 'Información general',
            'orden' => 1,
            'estado' => 'publicada',
        ]);

        $sinMatricula = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $this->assertNull($servicio->ejecutar($sinMatricula['grupo']));

        $sinCierre = $this->crearContextoAcademico('2031-06-01', '2031-08-31', null);
        $this->crearMatricula($estudiante['estudiante_id'], $sinCierre['grupo']->id, 'activa');
        $this->assertNull($servicio->ejecutar($sinCierre['grupo']));

        $historico = $this->crearContextoAcademico('2031-03-01', '2031-04-30', '2031-02-20');
        $this->crearMatricula($estudiante['estudiante_id'], $historico['grupo']->id, 'activa');
        $aulaHistorica = $servicio->ejecutar($historico['grupo']);
        $this->assertSame('archivada', $aulaHistorica->estado);
        $this->assertNotNull($aulaHistorica->cerrada_at);
        $this->assertNotNull($aulaHistorica->archivada_at);

        $resultado = $this->app->make(SincronizarAulasVirtualesService::class)->ejecutar([
            $contexto['grupo']->id,
            $historico['grupo']->id,
        ]);
        $this->assertSame(0, $resultado['creadas']);

        $indice = $this->connection->selectOne(
            "SELECT COUNT(*) AS total FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aulas_virtuales'
             AND INDEX_NAME = 'uq_c01_01' AND NON_UNIQUE = 0",
            [],
            false
        );
        $this->assertSame(1, (int) $indice->total);
    }

    public function test_autorizacion_refleja_grupo_retiro_y_reasignacion_sin_acceso_por_url(): void
    {
        $grupoUno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $grupoDos = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9201', $grupoUno['nivel_id']);
        $otroEstudiante = $this->crearEstudianteConUsuario('9202', $grupoDos['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9203');
        $nuevoDocente = $this->crearDocenteConUsuario('9204');

        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $grupoUno['grupo']->id, 'activa');
        $this->crearMatricula($otroEstudiante['estudiante_id'], $grupoDos['grupo']->id, 'activa');
        $asignacion = $this->crearAsignacion($docente['docente_id'], $grupoUno['grupo']->id, true);
        $this->crearAsignacion($nuevoDocente['docente_id'], $grupoDos['grupo']->id, true);

        $sincronizar = $this->app->make(SincronizarAulasVirtualesService::class);
        $sincronizar->ejecutar([$grupoUno['grupo']->id, $grupoDos['grupo']->id]);
        $aulaUno = AulaVirtual::query()->where('grupo_id', $grupoUno['grupo']->id)->firstOrFail();
        $aulaDos = AulaVirtual::query()->where('grupo_id', $grupoDos['grupo']->id)->firstOrFail();

        $this->autenticarCampus($docente['user'])
            ->get(route('campus.aulas.show', $aulaUno))->assertOk();
        $this->get(route('campus.aulas.show', $aulaDos))->assertForbidden();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.show', $aulaUno))->assertOk();
        $this->get(route('campus.aulas.show', $aulaDos))->assertForbidden();

        $this->connection->table('matriculas')->where('id', $matricula)->update([
            'grupo_id' => $grupoDos['grupo']->id,
            'updated_at' => now(),
        ]);
        $this->get(route('campus.aulas.show', $aulaUno))->assertForbidden();
        $this->get(route('campus.aulas.show', $aulaDos))->assertOk();

        $this->connection->table('matriculas')->where('id', $matricula)->update([
            'estado' => 'retirada',
            'fecha_retiro' => now()->toDateString(),
            'updated_at' => now(),
        ]);
        $this->get(route('campus.aulas.show', $aulaDos))->assertForbidden();

        $this->connection->table('grupo_docentes')->where('id', $asignacion)->update([
            'activo' => false,
            'fecha_fin' => now()->toDateString(),
            'updated_at' => now(),
        ]);
        $this->crearAsignacion($nuevoDocente['docente_id'], $grupoUno['grupo']->id, true);

        $this->autenticarCampus($docente['user'])
            ->get(route('campus.aulas.show', $aulaUno))->assertForbidden();
        $this->autenticarCampus($nuevoDocente['user'])
            ->get(route('campus.aulas.show', $aulaUno))->assertOk();
    }

    public function test_h04_consulta_historica_docente_es_limitada_y_estudiante_no_recupera_aula_anterior(): void
    {
        $contexto = $this->crearContextoAcademico('2031-03-01', '2031-04-30', '2031-02-20');
        $docenteHistorico = $this->crearDocenteConUsuario('9301');
        $docenteAjeno = $this->crearDocenteConUsuario('9302');
        $estudiante = $this->crearEstudianteConUsuario('9303', $contexto['nivel_id']);
        $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'finalizada');
        $this->crearAsignacion($docenteHistorico['docente_id'], $contexto['grupo']->id, false);

        $aula = $this->app->make(CrearAulaVirtualService::class)
            ->ejecutar($contexto['grupo'], true);
        $this->assertSame('archivada', $aula->estado);

        $contexto['grupo']->delete();

        $this->autenticarCampus($docenteHistorico['user'])
            ->get(route('campus.aulas.show', $aula))
            ->assertOk()
            ->assertSee($contexto['grupo']->nombre);

        $this->get(route('campus.aulas'))
            ->assertOk()
            ->assertSee($contexto['grupo']->nombre);

        $this->autenticarCampus($docenteAjeno['user'])
            ->get(route('campus.aulas.show', $aula))->assertForbidden();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.show', $aula))->assertForbidden();
    }

    public function test_listado_muestra_datos_reales_filtros_y_estado_vacio(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9401', $contexto['nivel_id']);
        $sinAulas = $this->crearEstudianteConUsuario('9402', $contexto['nivel_id']);
        $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas'))
            ->assertOk()
            ->assertSee($contexto['grupo']->nombre)
            ->assertSee($contexto['programa'])
            ->assertSee('Ingresar al aula');

        $this->get(route('campus.aulas', ['buscar' => 'sin-coincidencia']))
            ->assertOk()
            ->assertSee('No encontramos aulas');

        $this->get(route('campus.aulas', ['estado' => 'archivada']))
            ->assertOk()
            ->assertSee('No encontramos aulas');

        $this->autenticarCampus($sinAulas['user'])
            ->get(route('campus.aulas'))
            ->assertOk()
            ->assertSee('No hay aulas disponibles');
    }

    public function test_inicio_docente_muestra_conteos_unicos_aulas_autorizadas_y_estado_vacio(): void
    {
        $docente = $this->crearDocenteConUsuario('9501');
        $otroDocente = $this->crearDocenteConUsuario('9502');
        $contextos = collect(range(1, 5))->map(
            fn () => $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31')
        );
        $contextoAjeno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudianteUno = $this->crearEstudianteConUsuario('9503', $contextos->first()['nivel_id']);
        $estudianteDos = $this->crearEstudianteConUsuario('9504', $contextos->last()['nivel_id']);
        $estudianteAjeno = $this->crearEstudianteConUsuario('9505', $contextoAjeno['nivel_id']);

        foreach ($contextos as $indice => $contexto) {
            $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
            $this->crearMatricula(
                $indice === 4 ? $estudianteDos['estudiante_id'] : $estudianteUno['estudiante_id'],
                $contexto['grupo']->id,
                'activa'
            );
        }

        $this->crearAsignacion($otroDocente['docente_id'], $contextoAjeno['grupo']->id, true);
        $this->crearMatricula($estudianteAjeno['estudiante_id'], $contextoAjeno['grupo']->id, 'activa');
        $this->app->make(CrearAulaVirtualService::class)->ejecutar($contextoAjeno['grupo']);

        $respuesta = $this->autenticarCampus($docente['user'])
            ->get(route('campus.inicio'));

        $respuesta
            ->assertOk()
            ->assertViewIs('campus.docente.inicio')
            ->assertViewHas('cantidadAulasActivas', 5)
            ->assertViewHas('cantidadEstudiantesActivos', 2)
            ->assertViewHas('aulas', fn ($aulas) => $aulas->count() === 4
                && $aulas->every(fn ($aula) => $aula->estado === 'activa'))
            ->assertSee('Campus Docente')
            ->assertSee('Ver todas')
            ->assertDontSee($contextos->first()['grupo']->nombre)
            ->assertDontSee($contextoAjeno['grupo']->nombre);

        $sinAulas = $this->crearDocenteConUsuario('9506');
        $this->autenticarCampus($sinAulas['user'])
            ->get(route('campus.inicio'))
            ->assertOk()
            ->assertViewHas('cantidadAulasActivas', 0)
            ->assertViewHas('cantidadEstudiantesActivos', 0)
            ->assertSee('Aún no tienes aulas disponibles');

        $this->autenticarCampus($estudianteUno['user'])
            ->get(route('campus.inicio'))
            ->assertOk()
            ->assertViewIs('campus.estudiante.inicio')
            ->assertSee('Campus Estudiante')
            ->assertDontSee('Campus Docente');
    }

    public function test_inicio_estudiante_respeta_matriculas_estados_politica_aislamiento_y_estado_vacio(): void
    {
        $activa = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $cerrada = $this->crearContextoAcademico('2031-03-01', '2031-05-31', '2031-02-28');
        $archivada = $this->crearContextoAcademico('2031-02-01', '2031-04-30', '2031-01-31');
        $ajena = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $retirada = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9601', $activa['nivel_id']);
        $otroEstudiante = $this->crearEstudianteConUsuario('9602', $ajena['nivel_id']);
        $sinAulas = $this->crearEstudianteConUsuario('9603', $activa['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9604');

        foreach ([$activa, $cerrada, $archivada, $ajena, $retirada] as $contexto) {
            $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        }

        $this->crearMatricula($estudiante['estudiante_id'], $activa['grupo']->id, 'activa');
        $this->crearMatricula($estudiante['estudiante_id'], $cerrada['grupo']->id, 'finalizada');
        $this->crearMatricula($estudiante['estudiante_id'], $archivada['grupo']->id, 'finalizada');
        $this->crearMatricula($estudiante['estudiante_id'], $retirada['grupo']->id, 'retirada');
        $this->crearMatricula($otroEstudiante['estudiante_id'], $ajena['grupo']->id, 'activa');

        $crearAula = $this->app->make(CrearAulaVirtualService::class);
        $crearAula->ejecutar($cerrada['grupo'], true);
        $crearAula->ejecutar($archivada['grupo'], true);

        $respuesta = $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.inicio'));

        $respuesta
            ->assertOk()
            ->assertViewIs('campus.estudiante.inicio')
            ->assertSee('Campus Estudiante')
            ->assertSee($activa['grupo']->nombre)
            ->assertSee($cerrada['grupo']->nombre)
            ->assertSee('Docente9604 Prueba')
            ->assertDontSee($archivada['grupo']->nombre)
            ->assertDontSee($ajena['grupo']->nombre)
            ->assertDontSee($retirada['grupo']->nombre);

        $this->assertSame(
            ['activa', 'cerrada'],
            $respuesta->viewData('aulas')->pluck('estado')->all()
        );

        $aulaArchivada = AulaVirtual::query()->where('grupo_id', $archivada['grupo']->id)->firstOrFail();
        $this->get(route('campus.aulas.show', $aulaArchivada))->assertForbidden();

        $this->app->make(CrearAulaVirtualService::class)->ejecutar($ajena['grupo']);
        $aulaAjena = AulaVirtual::query()->where('grupo_id', $ajena['grupo']->id)->firstOrFail();
        $this->get(route('campus.aulas.show', $aulaAjena))->assertForbidden();

        $this->autenticarCampus($sinAulas['user'])
            ->get(route('campus.inicio'))
            ->assertOk()
            ->assertViewHas('aulas', fn ($aulas) => $aulas->isEmpty())
            ->assertSee('Aún no tienes aulas disponibles');
    }

    /** @return array{grupo: Grupo, programa: string, nivel_id: int} */
    private function crearContextoAcademico(string $inicio, string $fin, ?string $finMatricula): array
    {
        $sufijo = bin2hex(random_bytes(2));
        $programaNombre = "Programa {$this->prefix}{$sufijo}";
        $programa = $this->insertar('programas', [
            'codigo' => "P{$this->prefix}{$sufijo}",
            'nombre' => $programaNombre,
            'segmento' => 'jóvenes_adultos',
            'estado' => 'activo',
        ]);
        $nivel = $this->insertar('niveles', [
            'programa_id' => $programa,
            'codigo' => "N{$this->prefix}{$sufijo}",
            'nombre' => "Nivel {$sufijo}",
            'orden' => 1,
            'estado' => 'activo',
        ]);
        $periodo = $this->insertar('periodos_academicos', [
            'codigo' => "PA{$this->prefix}{$sufijo}",
            'nombre' => "Período {$sufijo}",
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'fecha_inicio_matricula' => $finMatricula ? Carbon::parse($finMatricula)->subMonth()->toDateString() : null,
            'fecha_fin_matricula' => $finMatricula,
            'dias_acceso_post_cierre' => 30,
            'estado' => 'en_curso',
        ]);
        $grupoId = $this->insertar('grupos', [
            'nivel_id' => $nivel,
            'periodo_academico_id' => $periodo,
            'codigo' => "G{$this->prefix}{$sufijo}",
            'nombre' => "Grupo {$sufijo}",
            'modalidad' => 'virtual',
            'cupo_minimo' => 1,
            'cupo_maximo' => 30,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'estado' => 'activo',
        ]);

        return [
            'grupo' => Grupo::findOrFail($grupoId),
            'programa' => $programaNombre,
            'nivel_id' => $nivel,
        ];
    }

    /** @return array{estudiante_id: int, user: User} */
    private function crearEstudianteConUsuario(string $numero, int $nivel): array
    {
        $persona = $this->crearPersona("Estudiante{$numero}");
        $estudiante = $this->insertar('estudiantes', [
            'persona_id' => $persona,
            'nivel_autorizado_id' => $nivel,
            'codigo_estudiante' => "EDMA-2099-{$numero}",
            'estado' => 'activo',
        ]);

        return [
            'estudiante_id' => $estudiante,
            'user' => $this->crearUsuario($persona, "EDMA-2099-{$numero}", 'Estudiante'),
        ];
    }

    /** @return array{docente_id: int, user: User} */
    private function crearDocenteConUsuario(string $numero): array
    {
        $persona = $this->crearPersona("Docente{$numero}");
        $empleado = $this->insertar('empleados', [
            'persona_id' => $persona,
            'codigo_empleado' => "EMP-{$this->prefix}-{$numero}",
            'fecha_ingreso' => '2030-01-01',
            'estado' => 'activo',
        ]);
        $docente = $this->insertar('docentes', [
            'empleado_id' => $empleado,
            'codigo_docente' => "DOC-{$this->prefix}-{$numero}",
            'estado' => 'activo',
        ]);

        return [
            'docente_id' => $docente,
            'user' => $this->crearUsuario($persona, "EDMA-DOC-2099-{$numero}", 'Docente'),
        ];
    }

    private function crearPersona(string $nombre): int
    {
        return $this->insertar('personas', [
            'primer_nombre' => $nombre,
            'primer_apellido' => 'Prueba',
            'estado' => 'activo',
        ]);
    }

    private function crearUsuario(int $persona, string $username, string $rol): User
    {
        $user = User::create([
            'persona_id' => $persona,
            'username' => $username,
            'password' => 'PruebaCampus1*',
            'debe_cambiar_password' => false,
            'activo' => true,
        ]);
        $roleId = $this->connection->table('roles')->where('nombre', $rol)->value('id');

        if (! $roleId) {
            $roleId = $this->insertar('roles', [
                'nombre' => $rol,
                'descripcion' => "Rol {$rol} de prueba",
                'activo' => true,
            ]);
        } else {
            $this->connection->table('roles')->where('id', $roleId)->update([
                'activo' => true,
                'updated_at' => now(),
            ]);
        }

        $user->roles()->attach($roleId);

        return $user;
    }

    private function crearMatricula(int $estudiante, int $grupo, string $estado): int
    {
        return $this->insertar('matriculas', [
            'codigo_matricula' => 'M'.$this->prefix.bin2hex(random_bytes(2)),
            'estudiante_id' => $estudiante,
            'grupo_id' => $grupo,
            'fecha_matricula' => '2031-05-15',
            'precio_nivel_acordado' => '2100.00',
            'cantidad_cuotas' => 3,
            'monto_mora_acordado' => '100.00',
            'estado' => $estado,
            'aprobada_at' => now(),
        ]);
    }

    private function crearAsignacion(int $docente, int $grupo, bool $activa): int
    {
        return $this->insertar('grupo_docentes', [
            'grupo_id' => $grupo,
            'docente_id' => $docente,
            'tipo_asignacion' => 'principal',
            'fecha_inicio' => '2031-05-01',
            'fecha_fin' => $activa ? null : '2031-05-31',
            'activo' => $activa,
        ]);
    }

    private function insertar(string $tabla, array $datos): int
    {
        $datos['created_at'] ??= now();
        $datos['updated_at'] ??= now();

        return (int) $this->connection->table($tabla)->insertGetId($datos);
    }

    private function autenticarCampus(User $user): self
    {
        $this->actingAs($user, 'campus');
        $this->withSession(['password_hash_campus' => $user->getAuthPassword()]);

        return $this;
    }
}
