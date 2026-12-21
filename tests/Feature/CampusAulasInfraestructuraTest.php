<?php

namespace Tests\Feature;

use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Models\AulaEvaluacion;
use App\Models\AulaEvaluacionIntentoPregunta;
use App\Models\AulaForo;
use App\Models\AulaSesionClase;
use App\Models\Grupo;
use App\Models\User;
use App\Services\Campus\Aulas\CrearAulaVirtualService;
use App\Services\Campus\Aulas\SincronizarAulasVirtualesService;
use App\Services\Campus\Evaluaciones\GestionarEvaluacionesCampusService;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            ->assertSee('images/website/program-adults.jpg')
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

    public function test_docente_gestiona_secciones_reordena_y_respeta_integridad_e_inicial(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9701');
        $estudiante = $this->crearEstudianteConUsuario('9702', $contexto['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $inicial = $aula->secciones()->where('titulo', 'Información general')->firstOrFail();

        $this->autenticarCampus($docente['user'])
            ->get(route('campus.aulas.contenidos', $aula))
            ->assertOk()
            ->assertSee('Información general')
            ->assertSee('Nueva sección');

        $this->post(route('campus.aulas.secciones.store', $aula), [
            'titulo' => 'Unidad 1',
            'descripcion' => 'Fundamentos del nivel.',
        ])->assertRedirect();
        $this->post(route('campus.aulas.secciones.store', $aula), [
            'titulo' => 'Unidad 2',
            'descripcion' => null,
        ])->assertRedirect();
        $this->from(route('campus.aulas.contenidos', $aula))
            ->post(route('campus.aulas.secciones.store', $aula), [
                'titulo' => 'información general',
            ])->assertRedirect()->assertSessionHasErrors('titulo');

        $unidadUno = $aula->secciones()->where('titulo', 'Unidad 1')->firstOrFail();
        $unidadDos = $aula->secciones()->where('titulo', 'Unidad 2')->firstOrFail();
        $this->assertSame('borrador', $unidadUno->estado);

        $this->put(route('campus.aulas.secciones.update', [$aula, $unidadUno]), [
            'titulo' => 'Unidad inicial',
            'descripcion' => 'Descripción actualizada.',
        ])->assertRedirect();
        $this->patch(route('campus.aulas.secciones.estado', [$aula, $unidadUno]), [
            'estado' => 'publicada',
        ])->assertRedirect();

        $unidadUno->refresh();
        $this->assertSame('Unidad inicial', $unidadUno->titulo);
        $this->assertSame('publicada', $unidadUno->estado);

        $this->put(route('campus.aulas.secciones.reordenar', $aula), [
            'secciones' => [$inicial->id, $unidadDos->id, $unidadUno->id],
        ])->assertRedirect();
        $this->assertSame(
            [$inicial->id, $unidadDos->id, $unidadUno->id],
            $aula->secciones()->orderBy('orden')->pluck('id')->all()
        );

        $this->from(route('campus.aulas.contenidos', $aula))
            ->put(route('campus.aulas.secciones.reordenar', $aula), [
                'secciones' => [$unidadDos->id, $inicial->id, $unidadUno->id],
            ])->assertRedirect()->assertSessionHasErrors('secciones');
        $this->from(route('campus.aulas.contenidos', $aula))
            ->patch(route('campus.aulas.secciones.estado', [$aula, $inicial]), [
                'estado' => 'borrador',
            ])->assertRedirect()->assertSessionHasErrors('estado');
        $this->from(route('campus.aulas.contenidos', $aula))
            ->put(route('campus.aulas.secciones.update', [$aula, $inicial]), [
                'titulo' => 'Otro título',
                'descripcion' => 'Intento inválido',
            ])->assertRedirect()->assertSessionHasErrors('titulo');
        $this->from(route('campus.aulas.contenidos', $aula))
            ->delete(route('campus.aulas.secciones.destroy', [$aula, $inicial]))
            ->assertRedirect()->assertSessionHasErrors('seccion');

        $this->delete(route('campus.aulas.secciones.destroy', [$aula, $unidadDos]))->assertRedirect();
        $this->assertDatabaseMissing('aula_secciones', ['id' => $unidadDos->id]);

        $this->insertar('aula_contenidos', [
            'aula_seccion_id' => $unidadUno->id,
            'tipo' => 'material',
            'titulo' => 'Contenido histórico de prueba',
            'orden' => 1,
            'estado' => 'borrador',
            'creado_por' => $docente['user']->id,
        ]);
        $this->from(route('campus.aulas.contenidos', $aula))
            ->delete(route('campus.aulas.secciones.destroy', [$aula, $unidadUno]))
            ->assertRedirect()->assertSessionHasErrors('seccion');
        $this->assertDatabaseHas('aula_secciones', ['id' => $unidadUno->id]);
    }

    public function test_secciones_impiden_estudiantes_docentes_ajenos_y_cruce_entre_aulas(): void
    {
        $contextoUno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $contextoDos = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docenteUno = $this->crearDocenteConUsuario('9711');
        $docenteDos = $this->crearDocenteConUsuario('9712');
        $estudianteUno = $this->crearEstudianteConUsuario('9713', $contextoUno['nivel_id']);
        $estudianteDos = $this->crearEstudianteConUsuario('9714', $contextoDos['nivel_id']);
        $this->crearAsignacion($docenteUno['docente_id'], $contextoUno['grupo']->id, true);
        $this->crearAsignacion($docenteDos['docente_id'], $contextoDos['grupo']->id, true);
        $this->crearMatricula($estudianteUno['estudiante_id'], $contextoUno['grupo']->id, 'activa');
        $this->crearMatricula($estudianteDos['estudiante_id'], $contextoDos['grupo']->id, 'activa');
        $crearAula = $this->app->make(CrearAulaVirtualService::class);
        $aulaUno = $crearAula->ejecutar($contextoUno['grupo']);
        $aulaDos = $crearAula->ejecutar($contextoDos['grupo']);
        $publicada = $this->crearSeccion($aulaUno, 'Sección publicada', 'publicada', 2);
        $borrador = $this->crearSeccion($aulaUno, 'Sección oculta', 'borrador', 3);
        $seccionAjena = $this->crearSeccion($aulaDos, 'Otra aula', 'publicada', 2);

        // Tener el rol no convierte una consulta estudiantil en acceso docente:
        // también debe existir una identidad y asignación docente autorizada.
        $rolDocenteId = $this->connection->table('roles')
            ->where('nombre', 'Docente')
            ->value('id');
        $estudianteUno['user']->roles()->attach($rolDocenteId);

        $this->autenticarCampus($estudianteUno['user'])
            ->get(route('campus.aulas.contenidos', $aulaUno))
            ->assertOk()
            ->assertSee('Información general')
            ->assertSee($publicada->titulo)
            ->assertDontSee($borrador->titulo)
            ->assertDontSee('Nueva sección');
        $this->get(route('campus.aulas.contenidos', $aulaDos))->assertForbidden();
        $this->post(route('campus.aulas.secciones.store', $aulaUno), [
            'titulo' => 'Intento estudiante',
        ])->assertForbidden();

        $this->autenticarCampus($docenteDos['user'])
            ->put(route('campus.aulas.secciones.update', [$aulaUno, $publicada]), [
                'titulo' => 'Intento ajeno',
                'descripcion' => null,
            ])->assertForbidden();

        $this->autenticarCampus($docenteUno['user'])
            ->put(route('campus.aulas.secciones.update', [$aulaUno, $seccionAjena]), [
                'titulo' => 'Cruce inválido',
                'descripcion' => null,
            ])->assertNotFound();
    }

    public function test_aulas_cerradas_y_archivadas_permiten_consulta_sin_administrar_secciones(): void
    {
        $cerrada = $this->crearContextoAcademico('2031-03-01', '2031-05-31', '2031-02-28');
        $archivada = $this->crearContextoAcademico('2031-02-01', '2031-04-30', '2031-01-31');
        $docenteCerrada = $this->crearDocenteConUsuario('9721');
        $docenteHistorico = $this->crearDocenteConUsuario('9722');
        $estudiante = $this->crearEstudianteConUsuario('9723', $cerrada['nivel_id']);
        $this->crearAsignacion($docenteCerrada['docente_id'], $cerrada['grupo']->id, true);
        $this->crearAsignacion($docenteHistorico['docente_id'], $archivada['grupo']->id, false);
        $this->crearMatricula($estudiante['estudiante_id'], $cerrada['grupo']->id, 'finalizada');
        $crearAula = $this->app->make(CrearAulaVirtualService::class);
        $aulaCerrada = $crearAula->ejecutar($cerrada['grupo'], true);
        $aulaArchivada = $crearAula->ejecutar($archivada['grupo'], true);
        $this->crearSeccion($aulaCerrada, 'Consulta cerrada', 'publicada', 2);
        $this->crearSeccion($aulaArchivada, 'Borrador histórico', 'borrador', 2);
        $archivada['grupo']->delete();

        $this->autenticarCampus($docenteCerrada['user'])
            ->get(route('campus.aulas.contenidos', $aulaCerrada))
            ->assertOk()
            ->assertSee('Consulta cerrada')
            ->assertDontSee('Nueva sección');
        $this->post(route('campus.aulas.secciones.store', $aulaCerrada), [
            'titulo' => 'No permitida',
        ])->assertForbidden();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.contenidos', $aulaCerrada))
            ->assertOk()
            ->assertSee('Consulta cerrada')
            ->assertDontSee('Nueva sección');

        $this->autenticarCampus($docenteHistorico['user'])
            ->get(route('campus.aulas.contenidos', $aulaArchivada))
            ->assertOk()
            ->assertSee('Borrador histórico')
            ->assertDontSee('Nueva sección');
        $this->post(route('campus.aulas.secciones.store', $aulaArchivada), [
            'titulo' => 'No permitida',
        ])->assertForbidden();
    }

    public function test_recursos_anuncios_y_archivos_privados_respetan_h05_y_visibilidad(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $contextoAjeno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9801');
        $estudiante = $this->crearEstudianteConUsuario('9802', $contexto['nivel_id']);
        $ajeno = $this->crearEstudianteConUsuario('9803', $contextoAjeno['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearMatricula($ajeno['estudiante_id'], $contextoAjeno['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $aulaAjena = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contextoAjeno['grupo']);
        $seccion = $aula->secciones()->firstOrFail();

        $this->autenticarCampus($docente['user'])
            ->post(route('campus.aulas.materiales.store', [$aula, $seccion]), [
                'titulo' => 'Guía privada H05',
                'tipo_recurso' => 'documento',
                'archivo' => UploadedFile::fake()->create('guia.pdf', 80, 'application/pdf'),
            ])->assertRedirect();
        $contenido = $seccion->contenidos()->where('titulo', 'Guía privada H05')->firstOrFail();
        $archivo = $contenido->material()->firstOrFail()->archivo()->firstOrFail();
        $this->assertSame('local', $archivo->disco);
        $this->assertStringStartsWith("campus/{$aula->id}/materiales/", $archivo->ruta_archivo);
        $this->assertStringNotContainsString('guia', $archivo->ruta_archivo);
        Storage::disk('local')->assertExists($archivo->ruta_archivo);

        $rutaEnganosa = tempnam(sys_get_temp_dir(), 'edma-h05-');
        file_put_contents($rutaEnganosa, '<script>alert(1)</script>');
        $archivoEnganoso = new UploadedFile($rutaEnganosa, 'engaño.pdf', 'application/pdf', null, true);
        $respuestaEnganosa = $this->from(route('campus.aulas.contenidos', $aula))
            ->post(route('campus.aulas.materiales.store', [$aula, $seccion]), [
                'titulo' => 'Archivo engañoso',
                'tipo_recurso' => 'documento',
                'archivo' => $archivoEnganoso,
            ]);
        @unlink($rutaEnganosa);
        $respuestaEnganosa->assertRedirect()->assertSessionHasErrors('archivo');

        $this->patch(route('campus.aulas.materiales.estado', [$aula, $contenido]), ['estado' => 'publicado'])
            ->assertRedirect();
        $this->post(route('campus.aulas.anuncios.store', $aula), [
            'titulo' => 'Aviso de prueba', 'contenido' => 'Mensaje autorizado', 'fijado' => 1,
        ])->assertRedirect();
        $anuncio = $aula->anuncios()->firstOrFail();
        $this->patch(route('campus.aulas.anuncios.estado', [$aula, $anuncio]), ['estado' => 'publicado'])
            ->assertRedirect();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.contenidos', $aula))
            ->assertOk()->assertSee('Guía privada H05')->assertSee('Aviso de prueba')
            ->assertDontSee($archivo->ruta_archivo);
        $this->get(route('campus.aulas.materiales.descargar', [$aula, $contenido]))->assertOk();

        $this->autenticarCampus($ajeno['user'])
            ->get(route('campus.aulas.materiales.descargar', [$aula, $contenido]))->assertForbidden();
        $this->post(route('campus.aulas.materiales.store', [$aulaAjena, $aulaAjena->secciones()->firstOrFail()]), [
            'titulo' => 'Intento estudiante', 'tipo_recurso' => 'texto', 'contenido_texto' => 'No permitido',
        ])->assertForbidden();
    }

    public function test_calificaciones_internas_publicacion_exoneracion_e_independencia_oficial(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9811');
        $estudiante = $this->crearEstudianteConUsuario('9812', $contexto['nivel_id']);
        $otro = $this->crearEstudianteConUsuario('9813', $contexto['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $matriculaOtra = $this->crearMatricula($otro['estudiante_id'], $contexto['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();
        $oficialesAntes = $this->connection->table('calificaciones_finales')->count();

        $this->autenticarCampus($docente['user'])
            ->post(route('campus.aulas.bloques.store', $aula), ['titulo' => 'Parcial libre'])
            ->assertRedirect();
        $bloque = $aula->bloquesCalificacion()->firstOrFail();
        $this->post(route('campus.aulas.actividades.store', [$aula, $seccion]), [
            'titulo' => 'Proyecto esencial', 'categoria' => 'proyecto',
            'puntos_maximos' => 40, 'aula_bloque_calificacion_id' => $bloque->id,
        ])->assertRedirect();
        $actividad = $seccion->contenidos()->where('titulo', 'Proyecto esencial')->firstOrFail()->actividad;
        $this->patch(route('campus.aulas.actividades.estado', [$aula, $actividad]), ['estado' => 'publicado'])
            ->assertRedirect();
        $this->put(route('campus.aulas.calificaciones.guardar', [$aula, $actividad, $matricula]), [
            'estado' => 'calificada', 'puntos_obtenidos' => 32.5, 'retroalimentacion' => 'Buen trabajo',
        ])->assertRedirect();
        $nota = $actividad->calificaciones()->where('matricula_id', $matricula)->firstOrFail();
        $this->patch(route('campus.aulas.calificaciones.publicar', [$aula, $nota]), ['publicar' => 1])
            ->assertRedirect();
        $this->put(route('campus.aulas.calificaciones.guardar', [$aula, $actividad, $matriculaOtra]), [
            'estado' => 'exonerada', 'retroalimentacion' => 'Exoneración autorizada',
        ])->assertRedirect();
        $this->connection->table('matriculas')->where('id', $matriculaOtra)->update([
            'estado' => 'retirada', 'fecha_retiro' => now()->toDateString(), 'updated_at' => now(),
        ]);
        $this->get(route('campus.aulas.calificaciones', $aula))
            ->assertOk()->assertSee('Proyecto esencial')->assertSee('Estudiante9813');

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.calificaciones', $aula))
            ->assertOk()->assertSee('32.50')->assertSee('Buen trabajo')
            ->assertDontSee('Exoneración autorizada');
        $this->assertSame($oficialesAntes, $this->connection->table('calificaciones_finales')->count());
        $this->assertDatabaseHas('aula_historial_calificaciones', [
            'aula_calificacion_id' => $nota->id, 'tipo_cambio' => 'publicacion',
        ]);
    }

    public function test_tareas_controlan_intentos_plazos_evidencias_privadas_y_consolidan_sin_publicar(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $contextoAjeno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9821');
        $estudiante = $this->crearEstudianteConUsuario('9822', $contexto['nivel_id']);
        $ajeno = $this->crearEstudianteConUsuario('9823', $contextoAjeno['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearMatricula($ajeno['estudiante_id'], $contextoAjeno['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $this->app->make(CrearAulaVirtualService::class)->ejecutar($contextoAjeno['grupo']);
        $seccion = $aula->secciones()->firstOrFail();

        $this->autenticarCampus($docente['user'])
            ->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
                'titulo' => 'Tarea focalizada', 'descripcion' => 'Entrega texto y documento.',
                'puntos_maximos' => 25, 'disponible_desde' => '2031-06-01 08:00:00',
                'fecha_limite' => '2031-06-20 23:59:00', 'cierre_entregas' => '2031-06-20 23:59:00',
                'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor',
                'modalidades' => ['texto', 'documento'],
            ])->assertRedirect();
        $tarea = $seccion->contenidos()->where('titulo', 'Tarea focalizada')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$aula, $tarea]), ['estado' => 'publicado'])
            ->assertRedirect();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.tareas', $aula))->assertOk()->assertSee('Tarea focalizada');
        $this->get(route('campus.aulas.tareas.show', [$aula, $tarea]))->assertOk()->assertSee('Mi entrega');
        $this
            ->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), [
                'contenido_texto' => 'Mi solución', 'tipo_archivo' => 'documento',
                'archivo' => UploadedFile::fake()->create('evidencia.pdf', 50, 'application/pdf'),
                'enviar' => 1,
            ])->assertRedirect();
        $version = $tarea->entregas()->where('matricula_id', $matricula)->firstOrFail()->versiones()->firstOrFail();
        $vinculo = $version->archivos()->firstOrFail();
        $this->get(route('campus.aulas.tareas.archivos.descargar', [$aula, $version, $vinculo]))->assertOk();
        $this->from(route('campus.aulas.tareas.show', [$aula, $tarea]))
            ->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), ['contenido_texto' => 'Segundo', 'enviar' => 1])
            ->assertRedirect()->assertSessionHasErrors('entrega');

        $this->autenticarCampus($ajeno['user'])
            ->get(route('campus.aulas.tareas.archivos.descargar', [$aula, $version, $vinculo]))->assertForbidden();

        $this->autenticarCampus($docente['user'])
            ->put(route('campus.aulas.tareas.calificar', [$aula, $version]), [
                'puntos_obtenidos' => 22, 'retroalimentacion' => 'Entrega revisada',
            ])->assertRedirect();
        $this->assertDatabaseHas('aula_calificaciones', [
            'aula_actividad_id' => $tarea->aula_actividad_id,
            'matricula_id' => $matricula,
            'puntos_obtenidos' => 22,
            'origen_puntuacion' => 'tarea',
            'publicada_at' => null,
        ]);
        $this->assertDatabaseHas('aula_tarea_historial_puntuaciones', [
            'aula_tarea_entrega_version_id' => $version->id,
            'puntos_nuevos' => 22,
        ]);
    }

    public function test_evaluacion_controla_intento_tiempo_revision_y_calificacion_interna(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9701', $contexto['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9702');
        $matriculaId = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();

        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.evaluaciones.store', [$aula, $seccion]), [
            'titulo' => 'Quiz focalizado', 'descripcion' => 'Evaluación segura', 'categoria' => 'quiz',
            'puntos_maximos' => 10, 'duracion_minutos' => 20, 'intentos_maximos' => 2,
            'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
        ])->assertRedirect();
        $evaluacion = AulaEvaluacion::query()->whereHas('actividad.contenido', fn ($query) => $query->where('titulo', 'Quiz focalizado'))->firstOrFail();
        $this->post(route('campus.aulas.evaluaciones.preguntas.store', [$aula, $evaluacion]), [
            'tipo' => 'seleccion_unica', 'modo_calificacion' => 'automatica', 'enunciado' => 'Selecciona la respuesta correcta',
            'puntos_maximos' => 10, 'opciones' => [
                ['texto' => 'Correcta', 'es_correcta' => 1], ['texto' => 'Incorrecta', 'es_correcta' => 0],
            ],
        ])->assertRedirect();
        $this->patch(route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]), ['estado' => 'publicado'])->assertRedirect();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))
            ->assertOk()
            ->assertSee('Antes de comenzar')
            ->assertSee('El temporizador comenzará únicamente cuando presiones')
            ->assertSee('2', false)
            ->assertSee('Iniciar evaluación');
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertRedirect();
        $intento = $evaluacion->intentos()->where('matricula_id', $matriculaId)->firstOrFail();
        $this->assertSame(now()->addMinutes(20)->timestamp, $intento->vence_at->timestamp);
        $servicio = $this->app->make(GestionarEvaluacionesCampusService::class);
        $this->assertSame($intento->id, $servicio->iniciar($aula, $evaluacion, \App\Models\Matricula::findOrFail($matriculaId))->id);
        $this->assertSame(1, $evaluacion->intentos()->where('matricula_id', $matriculaId)->where('estado', 'en_curso')->count());
        $this->get(route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $intento]))
            ->assertOk()
            ->assertSee('Tiempo restante')
            ->assertSee('respondidas')
            ->assertSee('Finalizar evaluación')
            ->assertSee('¿Finalizar la evaluación?')
            ->assertDontSee('es_correcta');
        $respuesta = $intento->preguntas()->with('opciones.preguntaOpcion')->firstOrFail();
        Carbon::setTestNow(now()->addMinutes(21));
        try {
            $servicio->guardarRespuesta($intento, $respuesta, 0, null, []);
            $this->fail('El servidor debió cerrar el intento vencido.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('respuesta', $exception->errors());
        }
        $this->assertDatabaseHas('aula_evaluacion_intentos', ['id' => $intento->id, 'estado' => 'enviado', 'motivo_finalizacion' => 'tiempo']);

        $segundo = $servicio->iniciar($aula, $evaluacion, \App\Models\Matricula::findOrFail($matriculaId));
        $respuesta = $segundo->preguntas()->with('opciones.preguntaOpcion')->firstOrFail();
        $correcta = $respuesta->opciones->first(fn ($opcion) => $opcion->preguntaOpcion->getRawOriginal('es_correcta'));
        $this->putJson(route('campus.aulas.evaluaciones.respuestas.guardar', [$aula, $evaluacion, $segundo, $respuesta]), [
            'revision_respuesta' => 0,
            'opciones' => [$correcta->aula_pregunta_opcion_id],
        ])->assertOk()->assertJson([
            'guardada' => true,
            'respondida' => true,
            'revision_respuesta' => 1,
        ]);
        $respuesta->refresh();
        try {
            $servicio->guardarRespuesta($segundo, $respuesta, 0, null, []);
            $this->fail('La revisión obsoleta debió ser rechazada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('respuesta', $exception->errors());
        }
        $servicio->finalizar($segundo);
        $this->assertDatabaseHas('aula_calificaciones', ['aula_actividad_id' => $evaluacion->aula_actividad_id, 'matricula_id' => $matriculaId, 'puntos_obtenidos' => 10, 'origen_puntuacion' => 'evaluacion']);
        $this->assertDatabaseMissing('calificaciones_finales', ['matricula_id' => $matriculaId]);
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))
            ->assertOk()->assertSee('Intento 2 entregado')->assertSee('10.00 de 10.00 puntos');
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertSessionHasErrors('intento');
    }

    public function test_evaluacion_secuencial_muestra_solo_pregunta_actual_y_rechaza_saltos(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9703', $contexto['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9704');
        $matriculaId = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();
        $servicio = $this->app->make(GestionarEvaluacionesCampusService::class);
        $evaluacion = $servicio->guardar($aula, $seccion, $docente['user'], [
            'titulo' => 'Quiz secuencial focalizado', 'descripcion' => 'Avance controlado', 'categoria' => 'quiz',
            'puntos_maximos' => 2, 'duracion_minutos' => 10, 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'secuencial', 'modo_resultados' => 'manual',
        ]);
        foreach (['Primera pregunta secuencial', 'Segunda pregunta secuencial'] as $enunciado) {
            $servicio->agregarPregunta($aula, $evaluacion, $docente['user'], [
                'tipo' => 'verdadero_falso', 'modo_calificacion' => 'automatica', 'enunciado' => $enunciado,
                'puntos_maximos' => 1, 'opciones' => [
                    ['texto' => 'Verdadero', 'es_correcta' => 1], ['texto' => 'Falso', 'es_correcta' => 0],
                ],
            ]);
        }
        $servicio->publicar($aula, $evaluacion);

        $this->autenticarCampus($estudiante['user'])
            ->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))
            ->assertRedirect();
        $intento = $evaluacion->intentos()->where('matricula_id', $matriculaId)->firstOrFail();
        $preguntas = $intento->preguntas()->with('opciones.preguntaOpcion')->orderBy('orden')->get();

        $this->get(route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $intento]))
            ->assertOk()->assertSee('Primera pregunta secuencial')->assertDontSee('Segunda pregunta secuencial')
            ->assertSee('Navegación secuencial');
        $this->putJson(route('campus.aulas.evaluaciones.respuestas.guardar', [$aula, $evaluacion, $intento, $preguntas[1]]), [
            'revision_respuesta' => 0,
            'opciones' => [$preguntas[1]->opciones->first()->aula_pregunta_opcion_id],
        ])->assertUnprocessable()->assertJsonValidationErrors('respuesta');
        $this->putJson(route('campus.aulas.evaluaciones.respuestas.guardar', [$aula, $evaluacion, $intento, $preguntas[0]]), [
            'revision_respuesta' => 0,
            'opciones' => [$preguntas[0]->opciones->first()->aula_pregunta_opcion_id],
        ])->assertOk()->assertJson(['orden_actual' => 2, 'guardada' => true]);

        $this->get(route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $intento]))
            ->assertOk()->assertSee('Segunda pregunta secuencial')->assertDontSee('Primera pregunta secuencial');
    }

    public function test_asistencia_genera_listado_unico_audita_ediciones_y_aisla_aulas(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $otroContexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9711', $contexto['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9712');
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $this->crearMatricula($estudiante['estudiante_id'], $otroContexto['grupo']->id, 'activa');
        $otraAula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($otroContexto['grupo']);

        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.asistencia.store', $aula), [
            'inicio_at' => now()->format('Y-m-d H:i:s'), 'fin_at' => now()->addHour()->format('Y-m-d H:i:s'), 'observaciones' => 'Sesión focalizada',
        ])->assertRedirect();
        $sesion = AulaSesionClase::query()->where('aula_virtual_id', $aula->id)->firstOrFail();
        $asistencia = $sesion->asistencias()->where('matricula_id', $matricula)->firstOrFail();
        $this->assertSame(1, $sesion->asistencias()->where('matricula_id', $matricula)->count());
        $this->put(route('campus.aulas.asistencia.registrar', [$aula, $sesion]), [
            'asistencias' => [$asistencia->id => ['estado' => 'tardanza', 'observaciones' => 'Ingreso posterior']], 'motivo' => 'Registro de prueba',
        ])->assertRedirect();
        $this->assertDatabaseHas('aula_historial_asistencias', ['aula_asistencia_id' => $asistencia->id, 'estado_anterior' => 'pendiente', 'estado_nuevo' => 'tardanza']);
        $this->get(route('campus.aulas.asistencia.show', [$otraAula, $sesion]))->assertForbidden();
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.asistencia.show', [$aula, $sesion]))->assertOk()->assertSee('Tardanza');
    }

    public function test_foro_sanitiza_html_audita_moderacion_y_rechaza_participantes_ajenos(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $otroContexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9721', $contexto['nivel_id']);
        $ajeno = $this->crearEstudianteConUsuario('9722', $otroContexto['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9723');
        $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearMatricula($ajeno['estudiante_id'], $otroContexto['grupo']->id, 'activa');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();

        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.foros.store', [$aula, $seccion]), ['titulo' => 'Foro focalizado', 'descripcion' => 'Discusión'])->assertRedirect();
        $foro = AulaForo::query()->whereHas('contenido', fn ($query) => $query->where('titulo', 'Foro focalizado'))->firstOrFail();
        $this->patch(route('campus.aulas.foros.estado', [$aula, $foro]), ['estado' => 'publicado'])->assertRedirect();
        $this->autenticarCampus($estudiante['user'])->post(route('campus.aulas.foros.participar', [$aula, $foro]), ['contenido' => '<script>alert(1)</script> Aporte seguro'])->assertRedirect();
        $participacion = $foro->participaciones()->firstOrFail();
        $this->assertSame('alert(1) Aporte seguro', $participacion->contenido);
        $this->autenticarCampus($ajeno['user'])->post(route('campus.aulas.foros.participar', [$aula, $foro]), ['contenido' => 'No autorizado'])->assertForbidden();
        $this->autenticarCampus($docente['user'])->patch(route('campus.aulas.foros.participaciones.moderar', [$aula, $participacion]), ['estado' => 'oculta', 'motivo' => 'Moderación focalizada'])->assertRedirect();
        $this->assertDatabaseHas('aula_foro_historial_participaciones', ['aula_foro_participacion_id' => $participacion->id, 'accion' => 'ocultacion', 'estado_nuevo' => 'oculta']);
    }

    public function test_calendario_deriva_eventos_publicados_filtra_y_aisla_aulas(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $otroContexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9731', $contexto['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9732');
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();

        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
            'titulo' => 'Tarea de calendario', 'descripcion' => 'Fecha publicada', 'puntos_maximos' => 10,
            'fecha_limite' => '2031-06-20 18:00:00', 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
        ])->assertRedirect();
        $tarea = $seccion->contenidos()->where('titulo', 'Tarea de calendario')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$aula, $tarea]), ['estado' => 'publicado'])->assertRedirect();
        $this->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
            'titulo' => 'Tarea privada calendario', 'descripcion' => 'Borrador', 'puntos_maximos' => 5,
            'fecha_limite' => '2031-06-21 18:00:00', 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
        ])->assertRedirect();

        $evaluaciones = $this->app->make(GestionarEvaluacionesCampusService::class);
        $evaluacion = $evaluaciones->guardar($aula, $seccion, $docente['user'], [
            'titulo' => 'Quiz de calendario', 'descripcion' => 'Quiz publicado', 'categoria' => 'quiz',
            'puntos_maximos' => 5, 'cierre_at' => '2031-06-22 16:00:00', 'duracion_minutos' => 10,
            'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
        ]);
        $evaluaciones->agregarPregunta($aula, $evaluacion, $docente['user'], [
            'tipo' => 'verdadero_falso', 'enunciado' => 'Pregunta calendario', 'modo_calificacion' => 'automatica', 'puntos_maximos' => 5,
            'opciones' => [['texto' => 'Verdadero', 'es_correcta' => true], ['texto' => 'Falso', 'es_correcta' => false]],
        ]);
        $evaluaciones->publicar($aula, $evaluacion);
        $sesion = $this->app->make(\App\Services\Campus\Asistencia\GestionarAsistenciaCampusService::class)->crearSesion($aula, $docente['user'], [
            'inicio_at' => '2031-06-18 08:00:00', 'fin_at' => '2031-06-18 09:00:00', 'observaciones' => 'Sesión de calendario',
        ]);

        $this->get(route('campus.calendario', ['mes' => '2031-06']))->assertOk()->assertSee('Tarea privada calendario');
        $this->autenticarCampus($estudiante['user'])->get(route('campus.calendario', ['mes' => '2031-06']))
            ->assertOk()->assertSee('Tarea de calendario')->assertSee('Quiz de calendario')->assertSee('Sesión de calendario')->assertDontSee('Tarea privada calendario');
        $this->get(route('campus.calendario', ['mes' => '2031-06', 'tipo' => 'tarea']))
            ->assertOk()->assertSee('Tarea de calendario')->assertDontSee('Quiz de calendario')->assertDontSee('Sesión de calendario');
        $this->get(route('campus.calendario', ['mes' => '2031-06', 'aula' => 999999]))->assertForbidden();
        $this->assertSame($matricula, $sesion->asistencias()->value('matricula_id'));
        $this->assertNull(AulaVirtual::query()->where('grupo_id', $otroContexto['grupo']->id)->first());
    }

    public function test_reportes_consultan_exportan_csv_seguro_y_aislan_informacion(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $otroContexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $estudiante = $this->crearEstudianteConUsuario('9741', $contexto['nivel_id']);
        $otro = $this->crearEstudianteConUsuario('9742', $contexto['nivel_id']);
        $docente = $this->crearDocenteConUsuario('9743');
        $matriculaId = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $otraMatriculaId = $this->crearMatricula($otro['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();
        $matricula = \App\Models\Matricula::findOrFail($matriculaId);

        $personaId = $estudiante['user']->persona_id;
        $this->connection->table('personas')->where('id', $personaId)->update(['primer_nombre' => '=2+2', 'updated_at' => now()]);
        $calificaciones = $this->app->make(\App\Services\Campus\Calificaciones\GestionarCalificacionesCampusService::class);
        $actividad = $calificaciones->guardarActividad($aula, $seccion, $docente['user'], [
            'titulo' => 'Actividad de reporte', 'descripcion' => 'Calificación interna', 'categoria' => 'practica',
            'categoria_otro' => null, 'puntos_maximos' => 10, 'fecha_actividad' => '2031-06-17 10:00:00',
        ]);
        $calificaciones->cambiarEstadoActividad($aula, $actividad, 'publicado');
        $nota = $calificaciones->guardarCalificacion($aula, $actividad, $matricula, $docente['user'], ['estado' => 'calificada', 'puntos_obtenidos' => 8]);
        $calificaciones->cambiarPublicacion($aula, $nota, true, $docente['user']);

        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
            'titulo' => 'Tarea de reporte', 'descripcion' => 'Seguimiento', 'puntos_maximos' => 10,
            'fecha_limite' => '2031-06-25 18:00:00', 'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
        ])->assertRedirect();
        $tarea = $seccion->contenidos()->where('titulo', 'Tarea de reporte')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$aula, $tarea]), ['estado' => 'publicado'])->assertRedirect();
        $sesion = $this->app->make(\App\Services\Campus\Asistencia\GestionarAsistenciaCampusService::class)->crearSesion($aula, $docente['user'], [
            'inicio_at' => '2031-06-19 08:00:00', 'fin_at' => '2031-06-19 09:00:00', 'observaciones' => 'Sesión reporte',
        ]);
        $asistencias = $sesion->asistencias->mapWithKeys(fn ($item) => [$item->id => ['estado' => 'presente', 'observaciones' => null]])->all();
        $this->app->make(\App\Services\Campus\Asistencia\GestionarAsistenciaCampusService::class)->registrar($aula, $sesion, $docente['user'], $asistencias, 'Registro para reporte');

        $evaluaciones = $this->app->make(GestionarEvaluacionesCampusService::class);
        $evaluacion = $evaluaciones->guardar($aula, $seccion, $docente['user'], [
            'titulo' => 'Evaluación de reporte', 'categoria' => 'quiz', 'puntos_maximos' => 5,
            'duracion_minutos' => 10, 'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
        ]);
        $evaluaciones->agregarPregunta($aula, $evaluacion, $docente['user'], [
            'tipo' => 'verdadero_falso', 'enunciado' => 'Pregunta reporte', 'modo_calificacion' => 'automatica', 'puntos_maximos' => 5,
            'opciones' => [['texto' => 'Sí', 'es_correcta' => true], ['texto' => 'No', 'es_correcta' => false]],
        ]);
        $evaluaciones->publicar($aula, $evaluacion);
        $intento = $evaluaciones->iniciar($aula, $evaluacion, $matricula);
        $respuesta = $intento->preguntas()->with('opciones.preguntaOpcion')->firstOrFail();
        $correcta = $respuesta->opciones->first(fn ($opcion) => $opcion->preguntaOpcion->getRawOriginal('es_correcta'));
        $evaluaciones->guardarRespuesta($intento, $respuesta, 0, null, [$correcta->aula_pregunta_opcion_id]);
        $evaluaciones->finalizar($intento);

        $this->get(route('campus.aulas.reportes', [$aula, 'tipo' => 'tareas', 'matricula' => $otraMatriculaId]))
            ->assertOk()->assertSee('<td>EDMA-2099-9742</td>', false)->assertDontSee('<td>EDMA-2099-9741</td>', false);
        $this->autenticarCampus($estudiante['user']);
        foreach (['calificaciones' => 'Actividad de reporte', 'asistencia' => 'Presente', 'tareas' => 'Tarea de reporte', 'evaluaciones' => 'Evaluación de reporte'] as $tipo => $texto) {
            $this->get(route('campus.aulas.reportes', [$aula, 'tipo' => $tipo]))->assertOk()->assertSee($texto)->assertDontSee('EDMA-2099-9742');
        }
        $csv = $this->get(route('campus.aulas.reportes.exportar', [$aula, 'calificaciones']));
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $contenidoCsv = $csv->streamedContent();
        $this->assertStringContainsString("'=2+2", $contenidoCsv);
        $this->assertStringNotContainsString('calificaciones_finales', $contenidoCsv);
        $this->get(route('campus.aulas.reportes', [$aula, 'tipo' => 'calificaciones', 'matricula' => $otraMatriculaId]))->assertForbidden();

        $this->crearMatricula($otro['estudiante_id'], $otroContexto['grupo']->id, 'activa');
        $otraAula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($otroContexto['grupo']);
        $this->get(route('campus.aulas.reportes', $otraAula))->assertForbidden();
        $this->assertDatabaseMissing('calificaciones_finales', ['matricula_id' => $matriculaId]);
    }

    public function test_integracion_publica_y_entre_portal_y_campus_usa_accesos_explicitos(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9751');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);

        $this->get(route('website.home'))
            ->assertOk()
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('campus.login').'"', false);
        $this->get(route('website.campus'))
            ->assertOk()
            ->assertSee('Acceder a Campus EDMA')
            ->assertSee('href="'.route('campus.login').'"', false)
            ->assertDontSee('se desarrollará próximamente');

        $this->actingAs($docente['user'], 'web')
            ->withSession(['password_hash_web' => $docente['user']->getAuthPassword()])
            ->get(route('portal.docente.inicio'))
            ->assertOk()
            ->assertSee('href="'.route('campus.login').'"', false);
        $this->autenticarCampus($docente['user'])
            ->get(route('campus.inicio'))
            ->assertOk()
            ->assertSee('href="'.route('portal.inicio').'"', false)
            ->assertDontSee('Notificaciones: próximamente');
    }

    public function test_asignaciones_y_paneles_integran_tareas_evaluaciones_entregas_y_anuncios_autorizados(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $contextoAjeno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9761');
        $estudiante = $this->crearEstudianteConUsuario('9762', $contexto['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $matriculaId = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $aulaAjena = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contextoAjeno['grupo'], true);
        $seccion = $aula->secciones()->firstOrFail();

        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
            'titulo' => 'Tarea integrada próxima', 'descripcion' => 'Asignación visible', 'puntos_maximos' => 10,
            'fecha_limite' => '2031-06-20 18:00:00', 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
        ])->assertRedirect();
        $tarea = $seccion->contenidos()->where('titulo', 'Tarea integrada próxima')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$aula, $tarea]), ['estado' => 'publicado'])->assertRedirect();
        $this->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
            'titulo' => 'Tarea privada integrada', 'descripcion' => 'Borrador docente', 'puntos_maximos' => 5,
            'fecha_limite' => '2031-06-21 18:00:00', 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
        ])->assertRedirect();

        $evaluaciones = $this->app->make(GestionarEvaluacionesCampusService::class);
        $evaluacion = $evaluaciones->guardar($aula, $seccion, $docente['user'], [
            'titulo' => 'Quiz integrado próximo', 'categoria' => 'quiz', 'puntos_maximos' => 5,
            'cierre_at' => '2031-06-22 16:00:00', 'duracion_minutos' => 10, 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
        ]);
        $evaluaciones->agregarPregunta($aula, $evaluacion, $docente['user'], [
            'tipo' => 'verdadero_falso', 'enunciado' => 'Pregunta integrada', 'modo_calificacion' => 'automatica',
            'puntos_maximos' => 5, 'opciones' => [
                ['texto' => 'Sí', 'es_correcta' => true], ['texto' => 'No', 'es_correcta' => false],
            ],
        ]);
        $evaluaciones->publicar($aula, $evaluacion);
        $this->post(route('campus.aulas.anuncios.store', $aula), [
            'titulo' => 'Anuncio integrado reciente', 'contenido' => 'Información para el panel',
        ])->assertRedirect();
        $anuncio = $aula->anuncios()->firstOrFail();
        $this->patch(route('campus.aulas.anuncios.estado', [$aula, $anuncio]), ['estado' => 'publicado'])->assertRedirect();

        $this->get(route('campus.asignaciones'))
            ->assertOk()->assertSee('Tarea integrada próxima')->assertSee('Tarea privada integrada')->assertSee('Quiz integrado próximo')
            ->assertSee('En curso');
        $this->get(route('campus.asignaciones', ['aula' => $aulaAjena->id]))->assertForbidden();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.asignaciones'))
            ->assertOk()->assertSee('Tarea integrada próxima')->assertSee('Quiz integrado próximo')->assertSee('Pendiente')
            ->assertDontSee('Tarea privada integrada');
        $this->get(route('campus.inicio'))
            ->assertOk()->assertSee('Próximas asignaciones')->assertSee('Tarea integrada próxima')->assertSee('Anuncio integrado reciente');
        $this->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), [
            'contenido_texto' => 'Entrega integrada pendiente', 'enviar' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('aula_tarea_entregas', ['matricula_id' => $matriculaId, 'aula_tarea_id' => $tarea->id]);
        $this->get(route('campus.asignaciones'))->assertOk()->assertSee('En revisión');

        $this->autenticarCampus($docente['user'])
            ->get(route('campus.inicio'))
            ->assertOk()->assertSee('Entregas pendientes de revisión')->assertSee('Tarea integrada próxima')
            ->assertSee('Anuncio integrado reciente');

        $version = \App\Models\AulaTareaEntregaVersion::query()
            ->whereHas('entrega', fn ($query) => $query->where('aula_tarea_id', $tarea->id)->where('matricula_id', $matriculaId))
            ->firstOrFail();
        $this->put(route('campus.aulas.tareas.calificar', [$aula, $version]), [
            'puntos_obtenidos' => 9, 'retroalimentacion' => 'Buen trabajo.', 'motivo' => 'Revisión inicial',
        ])->assertRedirect();
        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.asignaciones'))->assertOk()->assertSee('Calificada');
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

    private function crearSeccion(AulaVirtual $aula, string $titulo, string $estado, int $orden): AulaSeccion
    {
        return AulaSeccion::query()->create([
            'aula_virtual_id' => $aula->id,
            'titulo' => $titulo,
            'descripcion' => "Descripción de {$titulo}",
            'orden' => $orden,
            'estado' => $estado,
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
