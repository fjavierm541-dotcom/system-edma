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

    public function test_supervision_administrativa_consulta_indicadores_filtros_y_sincronizacion_sin_acceso_pedagogico(): void
    {
        Storage::fake('local');
        $base = AulaVirtual::query()->selectRaw('estado, COUNT(*) total')->groupBy('estado')->pluck('total', 'estado');
        $activaContexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $preparacionContexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $cerradaContexto = $this->crearContextoAcademico('2031-03-01', '2031-05-31', '2031-02-28');
        $archivadaContexto = $this->crearContextoAcademico('2031-02-01', '2031-04-30', '2031-01-31');
        $pendienteContexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $invalidoContexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $docente = $this->crearDocenteConUsuario('9151');
        $historico = $this->crearDocenteConUsuario('9152');
        $desactivado = $this->crearDocenteConUsuario('9153');
        $desactivado['user']->update(['activo' => false]);
        $estudiante = $this->crearEstudianteConUsuario('9154', $activaContexto['nivel_id']);
        $otroEstudiante = $this->crearEstudianteConUsuario('9155', $activaContexto['nivel_id']);
        $retirado = $this->crearEstudianteConUsuario('9156', $activaContexto['nivel_id']);
        $admin = $this->crearUsuario($this->crearPersona('AdministracionSupervision'), 'EDMA-ADM-2099-9157', 'Administrador');
        foreach ([$activaContexto, $preparacionContexto, $cerradaContexto, $pendienteContexto] as $contexto) {
            $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        }
        $this->crearAsignacion($historico['docente_id'], $archivadaContexto['grupo']->id, false);
        $this->crearAsignacion($desactivado['docente_id'], $invalidoContexto['grupo']->id, true);
        $this->crearMatricula($estudiante['estudiante_id'], $activaContexto['grupo']->id, 'activa');
        $this->crearMatricula($otroEstudiante['estudiante_id'], $activaContexto['grupo']->id, 'activa');
        $this->crearMatricula($retirado['estudiante_id'], $activaContexto['grupo']->id, 'finalizada');
        $crear = $this->app->make(CrearAulaVirtualService::class);
        $activa = $crear->ejecutar($activaContexto['grupo']);
        $preparacion = $crear->ejecutar($preparacionContexto['grupo']);
        $cerrada = $crear->ejecutar($cerradaContexto['grupo'], true);
        $archivada = $crear->ejecutar($archivadaContexto['grupo'], true);
        $archivadaContexto['grupo']->delete();
        $docenteHistorico = \App\Models\Docente::findOrFail($historico['docente_id']);
        $empleadoHistorico = $docenteHistorico->empleado;
        $personaHistorica = $empleadoHistorico->persona;
        $docenteHistorico->delete();
        $empleadoHistorico->delete();
        $personaHistorica->delete();
        $preparacion->update(['portada_clave' => 'ingles_ninos']);
        $cerrada->update(['portada_color' => '#13678A']);
        $seccion = $activa->secciones()->firstOrFail();

        $index = route('portal.aulas-virtuales.index');
        $sincronizar = route('portal.aulas-virtuales.sincronizar');
        $this->get($index)->assertRedirect(route('login'));
        $this->actingAs($admin, 'web')->withSession(['password_hash_web' => $admin->getAuthPassword()]);
        $this->get(route('campus.aulas.show', $activa))->assertRedirect(route('campus.login'));

        $this->autenticarCampus($docente['user']);
        $this->post(route('campus.aulas.materiales.store', [$activa, $seccion]), ['titulo' => 'Material privado de supervisión', 'tipo_recurso' => 'texto', 'contenido_texto' => 'Contenido pedagógico reservado'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('campus.aulas.tareas.store', [$activa, $seccion]), [
            'titulo' => 'Tarea privada de supervisión', 'descripcion' => 'Instrucciones privadas', 'puntos_maximos' => 10,
            'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $tarea = $seccion->contenidos()->where('tipo', 'tarea')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$activa, $tarea]), ['estado' => 'publicado'])->assertRedirect();
        $evaluaciones = $this->app->make(GestionarEvaluacionesCampusService::class);
        $quiz = $evaluaciones->guardar($activa, $seccion, $docente['user'], ['titulo' => 'Quiz privado de supervisión', 'categoria' => 'quiz', 'puntos_maximos' => 1, 'duracion_minutos' => 10, 'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'manual']);
        $evaluaciones->agregarPregunta($activa, $quiz, $docente['user'], ['tipo' => 'seleccion_unica', 'modo_calificacion' => 'automatica', 'enunciado' => 'Pregunta confidencial', 'puntos_maximos' => 1, 'opciones' => [['texto' => 'Clave correcta confidencial', 'es_correcta' => true], ['texto' => 'Opción incorrecta', 'es_correcta' => false]]]);
        $evaluaciones->publicar($activa, $quiz);
        $this->put(route('campus.aulas.portada.update', $activa), ['seleccion' => 'personalizada', 'imagen' => UploadedFile::fake()->image('portada-privada.png', 640, 240)])->assertRedirect()->assertSessionHasNoErrors();
        $archivo = $activa->fresh()->portadaArchivo;
        $this->get(route('campus.aulas.evaluaciones', $activa))->assertOk()->assertSee('Evaluaciones')->assertSee('Crear evaluación')->assertDontSee('quices');
        $this->get(route('campus.aulas.evaluaciones.crear', $activa))->assertOk()->assertSee('Crear evaluación')->assertSee('data-evaluation-builder', false);
        $this->get(route('campus.aulas.tareas', $activa))->assertOk()->assertSee('Evaluaciones')->assertDontSee('quices');
        $this->autenticarCampus($estudiante['user'])->post(route('campus.aulas.tareas.entregar', [$activa, $tarea]), ['contenido_texto' => 'Entrega estudiantil confidencial', 'enviar' => 1])->assertRedirect();
        $this->get(route('campus.aulas.evaluaciones', $activa))->assertOk()->assertSee('Quiz')->assertDontSee('Crear evaluación')->assertDontSee('quices');

        $this->actingAs($admin, 'web')->withSession(['password_hash_web' => $admin->getAuthPassword()]);
        $vista = $this->get($index)->assertOk()->assertSee('Aulas virtuales')->assertSee('Sincronizar aulas')
            ->assertSee($activaContexto['grupo']->nombre)->assertSee($archivadaContexto['grupo']->nombre)->assertSee('Docente9152')
            ->assertSee($pendienteContexto['grupo']->nombre)->assertSee($invalidoContexto['grupo']->nombre)->assertSee('Revisar condiciones académicas');
        $resumen = $vista->viewData('resumen');
        $this->assertSame((int)$base->sum() + 4, $resumen['total']);
        foreach (['activa', 'preparacion', 'cerrada', 'archivada'] as $estado) {
            $this->assertSame((int)$base->get($estado, 0) + 1, $resumen[$estado]);
        }
        $this->assertSame(15, $vista->viewData('aulas')->perPage());
        $filtrada = $this->get(route('portal.aulas-virtuales.index', ['buscar' => $activaContexto['grupo']->codigo, 'periodo' => $activaContexto['grupo']->periodo_academico_id, 'programa' => $activaContexto['grupo']->nivel->programa_id, 'nivel' => $activaContexto['nivel_id'], 'docente' => $docente['docente_id'], 'estado' => 'activa']))->assertOk();
        $this->assertSame(1, $filtrada->viewData('aulas')->total());
        $this->assertSame(2, (int)$filtrada->viewData('aulas')->first()->estudiantes_activos);
        foreach (['periodo' => $activaContexto['grupo']->periodo_academico_id, 'programa' => $activaContexto['grupo']->nivel->programa_id, 'nivel' => $activaContexto['nivel_id']] as $filtro => $valor) {
            $this->get(route('portal.aulas-virtuales.index', [$filtro => $valor]))->assertOk()->assertViewHas('aulas', fn ($listado) => $listado->total() === 1 && $listado->first()->id === $activa->id);
        }
        $this->get(route('portal.aulas-virtuales.index', ['estado' => 'activa']))->assertOk()->assertViewHas('aulas', fn ($listado) => $listado->total() === (int)$base->get('activa', 0) + 1);
        $this->get(route('portal.aulas-virtuales.index', ['docente' => $docente['docente_id']]))->assertOk()->assertViewHas('aulas', fn ($listado) => $listado->total() === 3);
        $this->get(route('portal.aulas-virtuales.index', ['estado' => 'archivada', 'buscar' => $archivadaContexto['grupo']->codigo, 'docente' => $historico['docente_id']]))->assertOk()->assertViewHas('aulas', fn ($listado) => $listado->total() === 1);
        $this->get(route('portal.aulas-virtuales.index', ['buscar' => 'grupo-imposible-supervision']))->assertOk()->assertSee('No hay aulas disponibles');
        $detalle = $this->get(route('portal.aulas-virtuales.show', $activa))->assertOk()->assertSee('Imagen personalizada')->assertSee('Ver grupo académico')
            ->assertDontSee($archivo->ruta_archivo)->assertDontSee($archivo->nombre_original)->assertDontSee('Contenido pedagógico reservado')->assertDontSee('Pregunta confidencial')->assertDontSee('Clave correcta confidencial')->assertDontSee('Entrega estudiantil confidencial')->assertDontSee('Personalizar aula');
        $this->assertSame(['evaluacion' => 1, 'material' => 1, 'tarea' => 1], $detalle->viewData('conteos')->sortKeys()->all());
        $this->get(route('portal.aulas-virtuales.show', $preparacion))->assertOk()->assertSee('images/website/program-kids.jpg');
        $this->get(route('portal.aulas-virtuales.show', $cerrada))->assertOk()->assertSee('#13678A');
        $this->get(route('portal.aulas-virtuales.show', $archivada))->assertOk()->assertSee('Grupo histórico')->assertSee('Docente9152')->assertDontSee('Ver grupo académico');

        $this->assertFalse(AulaVirtual::query()->where('grupo_id', $pendienteContexto['grupo']->id)->exists());
        $activa->update(['estado' => 'preparacion', 'activada_at' => null]);
        $this->post($sincronizar)->assertRedirect($index)->assertSessionHas('success', 'Sincronización completada. Aulas creadas: 1. Estados actualizados: 1.');
        $creada = AulaVirtual::query()->where('grupo_id', $pendienteContexto['grupo']->id)->firstOrFail();
        $this->assertSame('preparacion', $creada->estado);
        $this->assertSame('activa', $activa->fresh()->estado);
        $this->assertFalse(AulaVirtual::query()->where('grupo_id', $invalidoContexto['grupo']->id)->exists());
        $this->post($sincronizar)->assertRedirect($index)->assertSessionHas('success', 'Sincronización completada. Aulas creadas: 0. Estados actualizados: 0.');
        $this->assertSame(1, AulaVirtual::query()->where('grupo_id', $pendienteContexto['grupo']->id)->count());

        $this->autenticarCampus($admin)->get(route('campus.aulas.show', $activa))->assertForbidden();
        $this->get(route('campus.aulas.portada.archivo', [$activa, $archivo->id]))->assertForbidden();
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$activa, $quiz]))->assertForbidden();
        foreach ([$docente['user'], $estudiante['user']] as $noAdmin) {
            $this->actingAs($noAdmin, 'web')->withSession(['password_hash_web' => $noAdmin->getAuthPassword()]);
            $this->get($index)->assertForbidden();
            $this->get(route('portal.aulas-virtuales.show', $activa))->assertForbidden();
            $this->post($sincronizar)->assertForbidden();
        }
    }

    public function test_supervision_administrativa_pagina_y_conserva_los_filtros(): void
    {
        $contexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $docente = $this->crearDocenteConUsuario('9158');
        $admin = $this->crearUsuario($this->crearPersona('AdministracionPaginacion'), 'EDMA-ADM-2099-9159', 'Administrador');
        $crear = $this->app->make(CrearAulaVirtualService::class);
        $valores = $contexto['grupo']->only(['nivel_id', 'periodo_academico_id', 'modalidad', 'cupo_minimo', 'cupo_maximo', 'fecha_inicio', 'fecha_fin', 'estado']);
        for ($numero = 1; $numero <= 16; $numero++) {
            $grupo = Grupo::query()->create(array_merge($valores, ['codigo' => 'G'.$this->prefix.'P'.$numero, 'nombre' => 'Supervisión paginada '.$numero]));
            $this->crearAsignacion($docente['docente_id'], $grupo->id, true);
            $this->assertNotNull($crear->ejecutar($grupo));
        }
        $this->actingAs($admin, 'web')->withSession(['password_hash_web' => $admin->getAuthPassword()]);
        $filtros = ['buscar' => 'Supervisión paginada', 'estado' => 'preparacion'];
        $primera = $this->get(route('portal.aulas-virtuales.index', $filtros))->assertOk()->viewData('aulas');
        $this->assertSame(16, $primera->total());
        $this->assertCount(15, $primera->items());
        $this->assertStringContainsString('estado=preparacion', $primera->nextPageUrl());
        $segunda = $this->get(route('portal.aulas-virtuales.index', array_merge($filtros, ['page' => 2])))->assertOk()->viewData('aulas');
        $this->assertCount(1, $segunda->items());
        $this->assertSame(16, $segunda->total());
        $this->assertFalse($primera->getCollection()->contains('id', $segunda->first()->id));
    }

    public function test_personalizacion_portadas_persistencia_vistas_archivos_y_autorizacion(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $externo = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9161');
        $otroDocente = $this->crearDocenteConUsuario('9162');
        $estudiante = $this->crearEstudianteConUsuario('9163', $contexto['nivel_id']);
        $otroEstudiante = $this->crearEstudianteConUsuario('9164', $externo['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $this->crearAsignacion($otroDocente['docente_id'], $externo['grupo']->id, true);
        $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearMatricula($otroEstudiante['estudiante_id'], $externo['grupo']->id, 'activa');
        $crear = $this->app->make(CrearAulaVirtualService::class);
        $aula = $crear->ejecutar($contexto['grupo']);
        $ajena = $crear->ejecutar($externo['grupo']);
        $url = route('campus.aulas.portada.update', $aula);
        $detalle = route('campus.aulas.show', $aula);
        $this->autenticarCampus($docente['user'])->get($detalle)->assertOk()->assertSee('Personalizar aula')->assertSee('Restaurar apariencia automática')->assertSee('data-cover-mobile', false);
        $this->get(route('campus.aulas'))->assertOk()->assertSee('value="preparacion"', false)->assertSee('value="archivada"', false);
        $this->get(route('campus.aulas'))->assertOk()->assertSee('images/website/program-adults.jpg');
        $this->from($detalle)->put($url, ['seleccion' => 'institucional:ingles_ninos'])->assertRedirect($detalle)->assertSessionHasNoErrors();
        $this->assertSame('ingles_ninos', $aula->fresh()->portada_clave);
        $this->get(route('campus.inicio'))->assertOk()->assertSee('images/website/program-kids.jpg');
        $this->get(route('campus.aulas.contenidos', $aula))->assertOk()->assertSee('campus-classroom-header--personalizado');
        $this->from($detalle)->put($url, ['seleccion' => 'color:#13678A'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('#13678A', $aula->fresh()->portada_color);
        $this->assertNull($aula->fresh()->portada_clave);
        $this->autenticarCampus($estudiante['user'])->get(route('campus.inicio'))->assertOk()->assertSee('background-color: #13678A');
        $this->get(route('campus.aulas'))->assertOk()->assertSee('background-color: #13678A');
        $this->get($detalle)->assertOk()->assertSee('--campus-classroom-color: #13678A')->assertDontSee('Personalizar aula');
        $this->put($url, ['seleccion' => 'predeterminada'])->assertForbidden();
        $this->autenticarCampus($otroDocente['user'])->put($url, ['seleccion' => 'predeterminada'])->assertForbidden();

        $this->autenticarCampus($docente['user']);
        $this->from($detalle)->put($url, ['seleccion' => 'color:#FFFFFF'])->assertSessionHasErrors('seleccion', null, 'portada');
        $this->from($detalle)->put($url, ['seleccion' => 'institucional:ajena'])->assertSessionHasErrors('seleccion', null, 'portada');
        $this->from($detalle)->put($url, ['seleccion' => 'personalizada', 'portada_archivo_id' => 123])->assertSessionHasErrors('portada_archivo_id', null, 'portada');
        $this->from($detalle)->put($url, ['seleccion' => 'personalizada'])->assertSessionHasErrors('imagen', null, 'portada');
        $svg = UploadedFile::fake()->createWithContent('invalida.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->from($detalle)->put($url, ['seleccion' => 'personalizada', 'imagen' => $svg])->assertSessionHasErrors('imagen', null, 'portada');
        $pequena = UploadedFile::fake()->image('pequena.png', 10, 10);
        $this->from($detalle)->put($url, ['seleccion' => 'personalizada', 'imagen' => $pequena])->assertSessionHasErrors('imagen', null, 'portada');
        $this->assertSame('#13678A', $aula->fresh()->portada_color);
        $this->assertSame([], Storage::disk('local')->allFiles('campus/'.$aula->id.'/portadas'));

        $imagen = UploadedFile::fake()->image('portada.png', 640, 240);
        $this->from($detalle)->put($url, ['seleccion' => 'personalizada', 'imagen' => $imagen])->assertRedirect()->assertSessionHasNoErrors();
        $primera = $aula->fresh()->portadaArchivo;
        $this->assertNotNull($primera);
        $this->assertNull($aula->fresh()->portada_color);
        $ruta = route('campus.aulas.portada.archivo', [$aula, $primera->id]);
        Storage::disk('local')->assertExists($primera->ruta_archivo);
        $this->get($detalle)->assertOk()->assertSee($ruta)->assertDontSee($primera->ruta_archivo);
        $this->get($ruta)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->app->make(\App\Services\Campus\Archivos\GestionarArchivoPrivadoCampusService::class)->eliminarSiHuerfano($primera);
        Storage::disk('local')->assertExists($primera->ruta_archivo);
        $this->autenticarCampus($estudiante['user'])->get($ruta)->assertOk();
        $this->get(route('campus.inicio'))->assertOk()->assertSee($ruta)->assertDontSee($primera->ruta_archivo);
        $this->autenticarCampus($otroEstudiante['user'])->get($ruta)->assertForbidden();
        $this->autenticarCampus($otroDocente['user'])->get($ruta)->assertForbidden();
        $this->get(route('campus.aulas.portada.archivo', [$ajena, $primera->id]))->assertNotFound();

        $this->autenticarCampus($docente['user']);
        $this->from($detalle)->put($url, ['seleccion' => 'personalizada', 'imagen' => UploadedFile::fake()->image('segunda.jpg', 640, 240)])->assertRedirect()->assertSessionHasNoErrors();
        $segunda = $aula->fresh()->portadaArchivo;
        $this->assertNotSame($primera->id, $segunda->id);
        $this->assertDatabaseMissing('aula_archivos', ['id' => $primera->id]);
        Storage::disk('local')->assertMissing($primera->ruta_archivo);
        $this->get($ruta)->assertNotFound();
        $this->get(route('campus.aulas.portada.archivo', [$aula, $segunda->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $contenido = $aula->secciones()->firstOrFail()->contenidos()->create(['tipo' => 'material', 'titulo' => 'Referencia conservada', 'orden' => 1, 'estado' => 'borrador', 'creado_por' => $docente['user']->id]);
        $contenido->material()->create(['tipo_recurso' => 'imagen', 'archivo_id' => $segunda->id]);
        $this->from($detalle)->put($url, ['seleccion' => 'predeterminada'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($aula->fresh()->portada_archivo_id);
        $this->assertDatabaseHas('aula_archivos', ['id' => $segunda->id]);
        Storage::disk('local')->assertExists($segunda->ruta_archivo);
        $this->get(route('campus.aulas'))->assertOk()->assertSee('images/website/program-adults.jpg');

        $this->from($detalle)->put($url, ['seleccion' => 'personalizada', 'imagen' => UploadedFile::fake()->image('tercera.webp', 640, 240)])->assertRedirect()->assertSessionHasNoErrors();
        $tercera = $aula->fresh()->portadaArchivo;
        $this->get(route('campus.aulas.portada.archivo', [$aula, $tercera->id]))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->from($detalle)->put($url, ['seleccion' => 'predeterminada'])->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($tercera->ruta_archivo);
        $this->assertDatabaseMissing('aula_archivos', ['id' => $tercera->id]);
        $this->from($detalle)->put($url, ['seleccion' => 'personalizada', 'imagen' => UploadedFile::fake()->image('ausente.png', 640, 240)])->assertRedirect()->assertSessionHasNoErrors();
        $ausente = $aula->fresh()->portadaArchivo;
        Storage::disk('local')->delete($ausente->ruta_archivo);
        $this->get(route('campus.aulas'))->assertOk()->assertSee('images/website/program-adults.jpg');
        $this->get(route('campus.aulas.portada.archivo', [$aula, $ausente->id]))->assertNotFound();
        $this->from($detalle)->put($url, ['seleccion' => 'predeterminada'])->assertRedirect()->assertSessionHasNoErrors();

        $aula->update(['estado' => 'cerrada', 'cerrada_at' => now(), 'acceso_estudiantes_hasta' => now()->addDay()]);
        $this->get($detalle)->assertOk()->assertDontSee('Personalizar aula');
        $this->put($url, ['seleccion' => 'color:#13678A'])->assertForbidden();
        $this->assertSame('cerrada', $aula->fresh()->estado);
    }

    public function test_estructura_portadas_admite_modalidades_exclusivas_y_protege_referencias(): void
    {
        $contexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $docente = $this->crearDocenteConUsuario('9171');
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $predeterminada = ['portada_clave' => null, 'portada_color' => null, 'portada_archivo_id' => null];
        $this->assertSame($predeterminada, $aula->only(array_keys($predeterminada)));
        $this->autenticarCampus($docente['user'])->get(route('campus.aulas'))->assertOk()->assertSee('images/website/program-adults.jpg');

        $archivo = \App\Models\AulaArchivo::query()->create([
            'disco' => 'local', 'ruta_archivo' => "campus/{$aula->id}/portadas/{$this->prefix}-prueba.png",
            'nombre_original' => 'portada-ficticia.png', 'extension' => 'png', 'mime_type' => 'image/png',
            'tamano_bytes' => 128, 'estado' => 'disponible', 'subido_por' => $docente['user']->id,
        ]);
        $modalidades = [
            $predeterminada,
            array_replace($predeterminada, ['portada_clave' => 'ingles_adultos']),
            array_replace($predeterminada, ['portada_color' => '#123456']),
            array_replace($predeterminada, ['portada_archivo_id' => $archivo->id]),
        ];
        foreach ($modalidades as $modalidad) {
            $aula->update($modalidad);
            $this->assertSame($modalidad, $aula->fresh()->only(array_keys($predeterminada)));
        }
        $this->assertSame($archivo->id, $aula->portadaArchivo()->firstOrFail()->id);
        $this->assertSame($aula->id, $archivo->aulasComoPortada()->firstOrFail()->id);

        $inexistente = (int) \App\Models\AulaArchivo::query()->max('id') + 1;
        $invalidas = [
            [array_replace($predeterminada, ['portada_clave' => 'ingles_adultos', 'portada_color' => '#123456']), 3819],
            [array_replace($predeterminada, ['portada_clave' => 'ingles_adultos', 'portada_archivo_id' => $archivo->id]), 3819],
            [array_replace($predeterminada, ['portada_color' => '#123456', 'portada_archivo_id' => $archivo->id]), 3819],
            [['portada_clave' => 'ingles_adultos', 'portada_color' => '#123456', 'portada_archivo_id' => $archivo->id], 3819],
            [array_replace($predeterminada, ['portada_archivo_id' => $inexistente]), [1216, 1452]],
        ];
        foreach ($invalidas as [$modalidad, $codigo]) {
            try {
                $this->connection->table('aulas_virtuales')->where('id', $aula->id)->update($modalidad);
                $this->fail('MySQL aceptó una configuración de portada inválida.');
            } catch (QueryException $exception) {
                $this->assertContains((int) $exception->errorInfo[1], (array) $codigo);
            }
            $this->assertSame($modalidades[3], $aula->fresh()->only(array_keys($predeterminada)));
        }

        $aula->update($predeterminada);
        $this->assertSame($predeterminada, $aula->fresh()->only(array_keys($predeterminada)));
        $this->assertNull($aula->portadaArchivo()->first());
        $this->assertFalse($archivo->aulasComoPortada()->exists());
        $this->autenticarCampus($docente['user'])->get(route('campus.aulas'))->assertOk()->assertSee('images/website/program-adults.jpg');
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

    public function test_importacion_parcial_y_completa_desde_aula_archivada_con_archivos_y_dependencias(): void
    {
        Storage::fake('local');
        $origenContexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $destinoContexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $parcialContexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $docente = $this->crearDocenteConUsuario('9181');
        $ajeno = $this->crearDocenteConUsuario('9182');
        $estudiante = $this->crearEstudianteConUsuario('9183', $origenContexto['nivel_id']);
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $origenContexto['grupo']->id, 'activa');
        $asignacion = $this->crearAsignacion($docente['docente_id'], $origenContexto['grupo']->id, true);
        $this->crearAsignacion($docente['docente_id'], $destinoContexto['grupo']->id, true);
        $this->crearAsignacion($docente['docente_id'], $parcialContexto['grupo']->id, true);
        $crear = $this->app->make(CrearAulaVirtualService::class);
        $origen = $crear->ejecutar($origenContexto['grupo']);
        $destino = $crear->ejecutar($destinoContexto['grupo']);
        $parcial = $crear->ejecutar($parcialContexto['grupo']);
        $destino->update(['portada_color' => '#13678A']);
        $general = $origen->secciones()->firstOrFail();
        $unidad = $this->crearSeccion($origen, 'Unidad Listening', 'publicada', 2);
        $preexistente = $this->crearSeccion($destino, 'Unidad Listening', 'publicada', 2);
        $this->autenticarCampus($docente['user']);

        $texto = UploadedFile::fake()->createWithContent('reading.txt', 'English reading exercise.');
        $this->post(route('campus.aulas.materiales.store', [$origen, $general]), [
            'titulo' => 'Lectura reutilizable', 'tipo_recurso' => 'documento',
            'archivo' => new UploadedFile($texto->getRealPath(), 'reading.txt', null, null, true),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $material = $general->contenidos()->where('titulo', 'Lectura reutilizable')->firstOrFail();
        $archivoOriginal = $material->material->archivo;
        $this->patch(route('campus.aulas.materiales.estado', [$origen, $material]), ['estado' => 'publicado'])->assertRedirect();

        $this->post(route('campus.aulas.bloques.store', $origen), ['titulo' => 'Bloque reutilizable'])->assertRedirect();
        $bloque = $origen->bloquesCalificacion()->firstOrFail();
        $this->post(route('campus.aulas.actividades.store', [$origen, $unidad]), [
            'titulo' => 'Proyecto reutilizable', 'categoria' => 'proyecto', 'puntos_maximos' => 40, 'aula_bloque_calificacion_id' => $bloque->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $actividad = $unidad->contenidos()->where('titulo', 'Proyecto reutilizable')->firstOrFail()->actividad;
        $this->patch(route('campus.aulas.actividades.estado', [$origen, $actividad]), ['estado' => 'publicado'])->assertRedirect();
        $this->put(route('campus.aulas.calificaciones.guardar', [$origen, $actividad, $matricula]), ['estado' => 'calificada', 'puntos_obtenidos' => 32, 'retroalimentacion' => 'Historial privado'])->assertRedirect();
        $this->assertSame(1, $actividad->calificaciones()->count());

        $this->post(route('campus.aulas.tareas.store', [$origen, $unidad]), [
            'titulo' => 'Tarea reutilizable', 'descripcion' => 'Write a sentence.', 'puntos_maximos' => 10,
            'disponible_desde' => '2031-06-01 08:00:00', 'fecha_limite' => '2031-06-20 23:59:00', 'cierre_entregas' => '2031-06-20 23:59:00',
            'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
            'aula_bloque_calificacion_id' => $bloque->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $tarea = $unidad->contenidos()->where('titulo', 'Tarea reutilizable')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$origen, $tarea]), ['estado' => 'publicado'])->assertRedirect();

        $imagen = UploadedFile::fake()->createWithContent('picture.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2Z0AAAAASUVORK5CYII='));
        $datos = ['titulo' => 'Quiz reutilizable', 'categoria' => 'quiz', 'duracion_minutos' => 15, 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
            'preguntas' => [['tipo' => 'seleccion_unica', 'enunciado' => 'Look at the picture', 'modo_calificacion' => 'automatica', 'puntos_maximos' => '2.00', 'opciones' => [['texto' => 'Yes', 'es_correcta' => true], ['texto' => 'No', 'es_correcta' => false]], 'archivos' => []]],
        ];
        $this->post(route('campus.aulas.evaluaciones.store', [$origen, $unidad]), [
            'constructor' => json_encode($datos), 'archivos_nuevos' => [[new UploadedFile($imagen->getRealPath(), 'picture.png', null, null, true)]],
        ], ['Accept' => 'application/json'])->assertOk();
        $evaluacion = $unidad->contenidos()->where('titulo', 'Quiz reutilizable')->firstOrFail()->actividad->evaluacion;
        $this->patch(route('campus.aulas.evaluaciones.estado', [$origen, $evaluacion]), ['estado' => 'publicado'])->assertRedirect()->assertSessionHasNoErrors();
        $version = $evaluacion->preguntas()->firstOrFail()->preguntaVersion;

        $this->post(route('campus.aulas.foros.store', [$origen, $unidad]), ['titulo' => 'Foro reutilizable', 'descripcion' => 'Conversation practice'])->assertRedirect()->assertSessionHasNoErrors();
        $foro = $unidad->contenidos()->where('titulo', 'Foro reutilizable')->firstOrFail()->foro;
        $this->patch(route('campus.aulas.foros.estado', [$origen, $foro]), ['estado' => 'publicado'])->assertRedirect();
        $this->post(route('campus.aulas.tareas.excepciones.guardar', [$origen, $tarea]), ['matricula_id' => $matricula, 'intentos_adicionales' => 1, 'motivo' => 'Prórroga privada de prueba'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('campus.aulas.evaluaciones.excepciones.guardar', [$origen, $evaluacion]), ['matricula_id' => $matricula, 'minutos_adicionales' => 5, 'motivo' => 'Tiempo privado de prueba'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $evaluacion->excepciones()->count());
        $this->autenticarCampus($estudiante['user']);
        $this->post(route('campus.aulas.tareas.entregar', [$origen, $tarea]), ['contenido_texto' => 'Entrega histórica', 'enviar' => 1])->assertRedirect();
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$origen, $evaluacion]))->assertRedirect();
        $this->post(route('campus.aulas.foros.participar', [$origen, $foro]), ['contenido' => 'Conversación histórica'])->assertRedirect();
        $this->assertSame(1, $tarea->entregas()->count());
        $this->assertSame(1, $tarea->entregas()->firstOrFail()->excepciones()->count());
        $this->assertSame(1, $evaluacion->intentos()->count());
        $this->assertSame(1, $foro->participaciones()->count());

        $origen->update(['estado' => 'archivada', 'cerrada_at' => now(), 'archivada_at' => now()]);
        $this->connection->table('grupo_docentes')->where('id', $asignacion)->update(['activo' => false]);
        $origenContexto['grupo']->delete();
        $this->autenticarCampus($docente['user'])->get(route('campus.aulas.contenidos', $destino))->assertOk()->assertSee('Importar contenido');
        $vista = $this->get(route('campus.aulas.contenidos.importar', [$parcial, 'origen' => $origen->id]));
        $vista->assertOk()->assertSee('Archivada')->assertSee('Lectura reutilizable')->assertDontSee($archivoOriginal->ruta_archivo)->assertDontSee('Historial privado');
        $peticion = ['origen' => $origen->id, 'token' => $vista->viewData('token'), 'contenidos' => [$material->id]];
        $urlResumen = route('campus.aulas.contenidos.importar.resumen', $parcial);
        $vista->assertSee('data-resumen-importacion', false)->assertSee('Revisar selección');
        $resumen = $this->postJson($urlResumen, $peticion)->assertOk()
            ->assertJsonPath('por_tipo.material', 1)->assertJsonPath('total', 1)
            ->assertJsonPath('incluidos', 0)->assertJsonPath('secciones', 1)->json();
        $this->assertCount(1, $resumen['secciones_adicionales']);
        $peticion['firma'] = $resumen['firma'];
        $this->postJson($urlResumen, $peticion + ['tipos' => ['material']])
            ->assertOk()->assertJsonPath('total', 1);
        $this->postJson(route('campus.aulas.contenidos.importar.store', $parcial), $peticion + ['todo' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('contenidos');
        $this->assertSame(0, $parcial->secciones()->with('contenidos')->get()->flatMap->contenidos->count());
        $this->post(route('campus.aulas.contenidos.importar.store', $parcial), $peticion)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('campus.aulas.contenidos.importar.store', $parcial), $peticion)->assertRedirect();
        $this->assertSame(1, $parcial->secciones()->count());
        $this->assertSame(1, $parcial->secciones()->firstOrFail()->contenidos()->count());

        $vista = $this->get(route('campus.aulas.contenidos.importar', [$parcial, 'origen' => $origen->id]))->assertOk();
        $seleccion = ['origen' => $origen->id, 'token' => $vista->viewData('token'), 'tipos' => ['actividad_manual']];
        $resumen = $this->postJson(route('campus.aulas.contenidos.importar.resumen', $parcial), $seleccion)
            ->assertOk()->assertJsonPath('incluidos', 1)->assertJsonPath('total', 1)->assertJsonPath('bloques', 1)->json();
        $this->assertCount(1, $resumen['bloques_adicionales']);
        $this->assertStringContainsString('Proyecto reutilizable', $resumen['titulos_incluidos'][0]);
        $this->post(route('campus.aulas.contenidos.importar.store', $parcial), $seleccion + ['firma' => $resumen['firma']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $parcial->bloquesCalificacion()->count());
        $this->assertSame(2, $parcial->secciones()->with('contenidos')->get()->flatMap->contenidos->count());

        $vista = $this->get(route('campus.aulas.contenidos.importar', [$destino, 'origen' => $origen->id]))->assertOk();
        $peticion = ['origen' => $origen->id, 'token' => $vista->viewData('token'), 'todo' => 1];
        $resumen = $this->postJson(route('campus.aulas.contenidos.importar.resumen', $destino), $peticion)
            ->assertOk()->assertJsonPath('total', 5)->assertJsonPath('bloques', 1)
            ->assertJsonPath('reutiliza_general', true)->assertDontSee($archivoOriginal->ruta_archivo)
            ->assertDontSee('Historial privado')->json();
        $this->assertSame(5, array_sum($resumen['por_tipo']));
        $this->assertCount(5, $resumen['titulos_incluidos']);
        $this->postJson(route('campus.aulas.contenidos.importar.resumen', $destino), [
            'origen' => $origen->id, 'token' => $vista->viewData('token'),
            'secciones' => [$general->id], 'contenidos' => [$material->id],
        ])->assertOk()->assertJsonPath('total', $general->contenidos()->count());
        $peticion['firma'] = $resumen['firma'];
        $this->post(route('campus.aulas.contenidos.importar.store', $destino), array_merge($peticion, ['contenidos' => [$parcial->secciones()->firstOrFail()->contenidos()->firstOrFail()->id]]))->assertForbidden();
        $archivoPregunta = $version->archivos()->firstOrFail()->archivo;
        $originalBytes = Storage::disk('local')->get($archivoPregunta->ruta_archivo);
        Storage::disk('local')->put($archivoPregunta->ruta_archivo, 'Archivo de prueba alterado');
        try {
            $this->from(route('campus.aulas.contenidos.importar', [$destino, 'origen' => $origen->id]))
                ->post(route('campus.aulas.contenidos.importar.store', $destino), $peticion)->assertRedirect()->assertSessionHasErrors('contenidos');
            $this->assertSame(2, $destino->secciones()->count());
            $this->assertSame(0, $destino->bloquesCalificacion()->count());
            $this->assertSame([], Storage::disk('local')->allFiles('campus/'.$destino->id.'/importados'));
        } finally {
            Storage::disk('local')->put($archivoPregunta->ruta_archivo, $originalBytes);
        }
        $this->post(route('campus.aulas.contenidos.importar.store', $destino), $peticion)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $destino->secciones()->where('titulo', 'Información general')->count());
        $this->assertSame('#13678A', $destino->fresh()->portada_color);
        $this->assertSame('Unidad Listening', $preexistente->fresh()->titulo);
        $contenidos = $destino->secciones()->with('contenidos')->get()->flatMap->contenidos->keyBy('titulo');
        $this->assertCount(5, $contenidos);
        $this->assertTrue($contenidos->every(fn ($contenido) => $contenido->estado === 'borrador' && $contenido->publicado_at === null));
        $nuevoProyecto = $contenidos['Proyecto reutilizable']->actividad;
        $this->assertNotSame($bloque->id, $nuevoProyecto->aula_bloque_calificacion_id);
        $this->assertSame($destino->id, $nuevoProyecto->bloqueCalificacion->aula_virtual_id);
        $this->assertSame(0, $nuevoProyecto->calificaciones()->count());
        $nuevaTarea = $contenidos['Tarea reutilizable']->actividad->tarea;
        $this->assertSame('2031-07-20', $nuevaTarea->fecha_limite->toDateString());
        $this->assertSame(0, $nuevaTarea->entregas()->count());
        $nuevaEvaluacion = $contenidos['Quiz reutilizable']->actividad->evaluacion;
        $nuevaVersion = $nuevaEvaluacion->preguntas()->firstOrFail()->preguntaVersion;
        $this->assertNotSame($version->id, $nuevaVersion->id);
        $this->assertNull($nuevaEvaluacion->congelada_at);
        $this->assertNull($nuevaVersion->congelada_at);
        $this->assertSame(1, $nuevaVersion->opciones()->where('es_correcta', true)->count());
        $this->assertSame(0, $nuevaEvaluacion->intentos()->count());
        $this->assertSame(0, $nuevaEvaluacion->excepciones()->count());
        $this->assertSame(0, $contenidos['Foro reutilizable']->foro->participaciones()->count());
        $archivoNuevo = $contenidos['Lectura reutilizable']->material->archivo;
        $this->assertNotSame($archivoOriginal->id, $archivoNuevo->id);
        $this->assertSame($archivoOriginal->sha256, $archivoNuevo->sha256);
        Storage::disk('local')->assertExists([$archivoOriginal->ruta_archivo, $archivoNuevo->ruta_archivo]);
        $this->get(route('campus.aulas.materiales.descargar', [$destino, $contenidos['Lectura reutilizable']]))->assertOk();
        $this->get(route('campus.aulas.materiales.descargar', [$destino, $material]))->assertNotFound();
        $this->get(route('campus.aulas.evaluaciones.show', [$destino, $nuevaEvaluacion]))->assertOk()->assertSee('Look at the picture');
        $preguntaNueva = $nuevaEvaluacion->preguntas()->firstOrFail();
        $vinculoNuevo = $nuevaVersion->archivos()->firstOrFail();
        $this->assertNotSame($archivoPregunta->id, $vinculoNuevo->archivo_id);
        $this->get(route('campus.aulas.evaluaciones.apoyo', [$destino, $nuevaEvaluacion, $preguntaNueva, 'pregunta', $vinculoNuevo->id]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $datos['titulo'] = 'Quiz importado editable';
        $datos['preguntas'][0]['id'] = $preguntaNueva->id;
        $datos['preguntas'][0]['archivos'] = [$vinculoNuevo->id];
        $datos['revision'] = $this->app->make(GestionarEvaluacionesCampusService::class)->revisionConstructor($nuevaEvaluacion);
        $this->put(route('campus.aulas.evaluaciones.update', [$destino, $contenidos['Quiz reutilizable']->seccion, $nuevaEvaluacion]), ['constructor' => json_encode($datos)], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('Quiz importado editable', $nuevaEvaluacion->fresh()->actividad->contenido->titulo);
        $this->assertSame('Quiz reutilizable', $evaluacion->fresh()->actividad->contenido->titulo);
        $this->assertNotNull($version->fresh()->congelada_at);
        $this->assertSame(1, $tarea->entregas()->count());
        $this->assertSame(1, $foro->participaciones()->count());
        $this->autenticarCampus($ajeno['user'])->get(route('campus.aulas.contenidos.importar', [$destino, 'origen' => $origen->id]))->assertForbidden();
        $this->autenticarCampus($estudiante['user'])->postJson(route('campus.aulas.contenidos.importar.resumen', $destino), $peticion)->assertForbidden();
        $this->post(route('campus.aulas.contenidos.importar.store', $destino), $peticion)->assertForbidden();
    }

    public function test_importacion_de_estimulos_y_opciones_multimedia_con_autorizacion_contextual(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $nuevo = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $ajeno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9184');
        $otroDocente = $this->crearDocenteConUsuario('9185');
        $estudiante = $this->crearEstudianteConUsuario('9186', $nuevo['nivel_id']);
        $otroEstudiante = $this->crearEstudianteConUsuario('9187', $nuevo['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $this->crearAsignacion($docente['docente_id'], $nuevo['grupo']->id, true);
        $this->crearAsignacion($otroDocente['docente_id'], $ajeno['grupo']->id, true);
        $this->crearMatricula($estudiante['estudiante_id'], $nuevo['grupo']->id, 'activa');
        $this->crearMatricula($otroEstudiante['estudiante_id'], $nuevo['grupo']->id, 'activa');
        $crear = $this->app->make(CrearAulaVirtualService::class);
        $origen = $crear->ejecutar($contexto['grupo']);
        $destino = $crear->ejecutar($nuevo['grupo']);
        $aulaAjena = $crear->ejecutar($ajeno['grupo']);
        $seccion = $origen->secciones()->firstOrFail();
        $servicio = $this->app->make(GestionarEvaluacionesCampusService::class);
        $datos = ['titulo' => 'Quiz de estímulo compartido', 'categoria' => 'quiz', 'puntos_maximos' => 2,
            'duracion_minutos' => 15, 'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor',
            'navegacion' => 'libre', 'modo_resultados' => 'inmediato'];
        $evaluacion = $servicio->guardar($origen, $seccion, $docente['user'], $datos);
        $pregunta = $servicio->agregarPregunta($origen, $evaluacion, $docente['user'], [
            'tipo' => 'seleccion_unica', 'modo_calificacion' => 'automatica', 'enunciado' => 'Choose the picture', 'puntos_maximos' => 2,
            'opciones' => [['texto' => '0', 'es_correcta' => true], ['texto' => '1', 'es_correcta' => false]],
        ]);
        $imagen = UploadedFile::fake()->createWithContent('support.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2Z0AAAAASUVORK5CYII='));
        $archivo = $this->app->make(\App\Services\Campus\Archivos\GestionarArchivoPrivadoCampusService::class)->guardarDetectado(new UploadedFile($imagen->getRealPath(), 'support.png', null, null, true), $origen, $docente['user'], 'evaluaciones');
        $estimulo = $evaluacion->estimulos()->create(['titulo' => 'Read the stimulus', 'contenido_texto' => 'Look and choose.']);
        $estimulo->archivos()->create(['archivo_id' => $archivo->id, 'orden' => 1]);
        $pregunta->update(['aula_evaluacion_estimulo_id' => $estimulo->id]);
        $pregunta->preguntaVersion->opciones()->where('es_correcta', true)->update(['archivo_id' => $archivo->id]);
        $servicio->publicar($origen, $evaluacion);

        $this->autenticarCampus($docente['user'])->get(route('campus.aulas.contenidos.importar', [$destino, 'origen' => $aulaAjena->id]))->assertForbidden();
        $vista = $this->get(route('campus.aulas.contenidos.importar', [$destino, 'origen' => $origen->id]))->assertOk();
        $peticion = ['origen' => $origen->id, 'token' => $vista->viewData('token'), 'todo' => 1];
        $firma = $this->postJson(route('campus.aulas.contenidos.importar.resumen', $destino), $peticion)
            ->assertOk()->assertJsonPath('por_tipo.evaluacion', 1)->json('firma');
        $this->post(route('campus.aulas.contenidos.importar.store', $destino), $peticion + compact('firma'))
            ->assertRedirect()->assertSessionHasNoErrors();
        $copia = $destino->secciones()->firstOrFail()->contenidos()->firstOrFail()->actividad->evaluacion;
        $preguntaCopia = $copia->preguntas()->firstOrFail();
        $estimuloCopia = $preguntaCopia->estimulo;
        $vinculo = $estimuloCopia->archivos()->firstOrFail();
        $opcion = $preguntaCopia->preguntaVersion->opciones()->whereNotNull('archivo_id')->firstOrFail();
        $this->assertNotSame($estimulo->id, $estimuloCopia->id);
        $this->assertNotSame($archivo->id, $vinculo->archivo_id);
        $this->assertSame($vinculo->archivo_id, $opcion->archivo_id);
        $this->assertSame($copia->id, $estimuloCopia->aula_evaluacion_id);
        $this->get(route('campus.aulas.evaluaciones.show', [$destino, $copia]))->assertOk()->assertSee('Guardar configuración')->assertSee('Read the stimulus');
        $url = fn ($tipo, $id, $intento = null) => route('campus.aulas.evaluaciones.apoyo', [$destino, $copia, $preguntaCopia, $tipo, $id] + ($intento ? ['intento' => $intento->id] : []));
        $this->get($url('estimulo', $vinculo->id))->assertOk();
        $this->get($url('opcion', $opcion->id))->assertOk();
        $this->put(route('campus.aulas.evaluaciones.update', [$destino, $destino->secciones()->firstOrFail(), $copia]), array_merge($datos, ['duracion_minutos' => 20]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(20, $copia->fresh()->duracion_minutos);
        $this->assertSame($estimuloCopia->id, $preguntaCopia->fresh()->aula_evaluacion_estimulo_id);
        $this->patch(route('campus.aulas.evaluaciones.estado', [$destino, $copia]), ['estado' => 'publicado'])->assertRedirect()->assertSessionHasNoErrors();
        $this->autenticarCampus($estudiante['user'])->post(route('campus.aulas.evaluaciones.iniciar', [$destino, $copia]))->assertRedirect();
        $intento = $copia->intentos()->firstOrFail();
        $this->get(route('campus.aulas.evaluaciones.intento', [$destino, $copia, $intento]))->assertOk()->assertSee('Consultar archivo de la opción')->assertSee('Read the stimulus')->assertDontSee($vinculo->archivo->ruta_archivo);
        $this->get($url('estimulo', $vinculo->id, $intento))->assertOk();
        $this->get($url('opcion', $opcion->id, $intento))->assertOk();
        $this->autenticarCampus($otroEstudiante['user'])->get($url('opcion', $opcion->id, $intento))->assertForbidden();
        $this->assertSame(0, $evaluacion->intentos()->count());
    }

    public function test_preparacion_docente_sin_matriculas_y_activacion_posterior(): void
    {
        $contexto = $this->crearContextoAcademico('2031-07-01', '2031-09-30', '2031-06-30');
        $grupo = $contexto['grupo'];
        $docente = $this->crearDocenteConUsuario('9191');
        $nuevo = $this->crearDocenteConUsuario('9192');
        $estudiante = $this->crearEstudianteConUsuario('9193', $contexto['nivel_id']);
        $admin = $this->crearUsuario($this->crearPersona('AdministradorCampus'), 'EDMA-ADM-2099-9194', 'Administrador');
        $this->actingAs($admin, 'web')->withSession(['password_hash_web' => $admin->getAuthPassword()]);
        $this->post(route('portal.grupos.docentes.store', $grupo), [
            'docente_id' => $docente['docente_id'],
            'fecha_inicio' => '2031-07-01',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $asignacion = $grupo->docentes()->firstOrFail();
        $crear = $this->app->make(CrearAulaVirtualService::class);
        $aula = AulaVirtual::query()->where('grupo_id', $grupo->id)->firstOrFail();
        $this->assertSame('preparacion', $aula->estado);
        $this->assertNull($aula->activada_at);
        $this->assertSame(0, $grupo->matriculas()->count());
        $this->assertSame($aula->id, $crear->ejecutar($grupo)->id);

        $this->autenticarCampus($docente['user'])->get(route('campus.aulas', ['estado' => 'preparacion']))->assertOk()->assertSee($grupo->nombre);
        $this->post(route('campus.aulas.secciones.store', $aula), ['titulo' => 'Unidad anticipada'])->assertRedirect();
        $seccion = $aula->secciones()->where('titulo', 'Unidad anticipada')->firstOrFail();
        $this->patch(route('campus.aulas.secciones.estado', [$aula, $seccion]), ['estado' => 'publicada'])->assertRedirect();
        $this->assertSame('publicada', $seccion->fresh()->estado);

        $this->post(route('campus.aulas.materiales.store', [$aula, $seccion]), [
            'titulo' => 'Lectura anticipada', 'tipo_recurso' => 'texto', 'contenido_texto' => 'Welcome to English class.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $material = $seccion->contenidos()->where('titulo', 'Lectura anticipada')->firstOrFail();
        $this->patch(route('campus.aulas.materiales.estado', [$aula, $material]), ['estado' => 'publicado'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('campus.aulas.anuncios.store', $aula), [
            'titulo' => 'Bienvenida anticipada', 'contenido' => 'Nos vemos al iniciar las clases.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $anuncio = $aula->anuncios()->firstOrFail();
        $this->patch(route('campus.aulas.anuncios.estado', [$aula, $anuncio]), ['estado' => 'publicado'])->assertRedirect()->assertSessionHasNoErrors();

        $this->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
            'titulo' => 'Tarea anticipada', 'descripcion' => 'Preparar una presentación.',
            'puntos_maximos' => 10, 'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor',
            'modalidades' => ['texto'], 'disponible_desde' => '2031-07-01 08:00:00',
            'fecha_limite' => '2031-07-15 23:59:00', 'cierre_entregas' => '2031-07-15 23:59:00',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $tarea = $seccion->contenidos()->where('titulo', 'Tarea anticipada')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$aula, $tarea]), ['estado' => 'publicado'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('campus.aulas.evaluaciones.store', [$aula, $seccion]), [
            'titulo' => 'Quiz anticipado', 'descripcion' => 'Evaluación inicial', 'categoria' => 'quiz',
            'puntos_maximos' => 10, 'duracion_minutos' => 20, 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $evaluacion = $seccion->contenidos()->where('titulo', 'Quiz anticipado')->firstOrFail()->actividad->evaluacion;
        $this->post(route('campus.aulas.evaluaciones.preguntas.store', [$aula, $evaluacion]), [
            'tipo' => 'seleccion_unica', 'modo_calificacion' => 'automatica', 'enunciado' => 'Selecciona la respuesta correcta',
            'puntos_maximos' => 10, 'opciones' => [
                ['texto' => 'Correcta', 'es_correcta' => 1], ['texto' => 'Incorrecta', 'es_correcta' => 0],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]), ['estado' => 'publicado'])->assertRedirect()->assertSessionHasNoErrors();

        $this->crearMatricula($estudiante['estudiante_id'], $grupo->id, 'activa');
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.contenidos', $aula))->assertForbidden();
        $this->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), ['contenido_texto' => 'Anticipada', 'enviar' => 1])->assertForbidden();
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertForbidden();
        $this->assertSame(0, $tarea->entregas()->count());
        $this->assertSame(0, $evaluacion->intentos()->count());
        $this->get(route('campus.aulas'))->assertOk()->assertDontSee($grupo->nombre);

        $this->actingAs($admin, 'web')->withSession(['password_hash_web' => $admin->getAuthPassword()]);
        $this->patch(route('portal.grupos.docentes.cambiar-estado', [$grupo, $asignacion]))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('portal.grupos.docentes.store', $grupo), [
            'docente_id' => $nuevo['docente_id'],
            'fecha_inicio' => '2031-07-01',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->autenticarCampus($docente['user'])->get(route('campus.aulas.show', $aula))->assertForbidden();
        $this->autenticarCampus($nuevo['user'])->get(route('campus.aulas.contenidos', $aula))->assertOk()->assertSee('Unidad anticipada');

        Carbon::setTestNow('2031-07-01 10:00:00');
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.contenidos', $aula))->assertOk()->assertSee('Unidad anticipada')->assertSee('Lectura anticipada')->assertSee('Bienvenida anticipada');
        $this->assertSame('activa', $aula->fresh()->estado);
        $this->get(route('campus.aulas.tareas.show', [$aula, $tarea]))->assertOk();
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk();
        $this->assertSame(1, AulaVirtual::query()->where('grupo_id', $grupo->id)->count());
    }

    public function test_preparacion_docente_no_activa_aula_sin_matriculas_o_sin_cierre(): void
    {
        $docente = $this->crearDocenteConUsuario('9195');
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $abierto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', null);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $this->crearAsignacion($docente['docente_id'], $abierto['grupo']->id, true);
        $estudiante = $this->crearEstudianteConUsuario('9196', $abierto['nivel_id']);
        $this->crearMatricula($estudiante['estudiante_id'], $abierto['grupo']->id, 'activa');
        $sincronizar = $this->app->make(SincronizarAulasVirtualesService::class);
        $sincronizar->ejecutar([$contexto['grupo']->id, $abierto['grupo']->id]);
        foreach ([$contexto['grupo'], $abierto['grupo']] as $grupo) {
            $aula = AulaVirtual::query()->where('grupo_id', $grupo->id)->firstOrFail();
            $this->assertSame('preparacion', $aula->estado);
            $this->assertNull($aula->activada_at);
        }
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas'))->assertOk()->assertDontSee($abierto['grupo']->nombre);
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

        $this->get(route('campus.aulas'))->assertOk()->assertSee('value="activa"', false)->assertSee('value="cerrada"', false)
            ->assertDontSee('value="archivada"', false)->assertDontSee('value="preparacion"', false);
        foreach (['preparacion', 'archivada', 'desconocida'] as $estado) {
            $this->getJson(route('campus.aulas', compact('estado')))->assertUnprocessable()->assertJsonValidationErrors('estado');
        }
        $this->get(route('campus.aulas', ['estado' => 'cerrada']))->assertOk()->assertSee('No encontramos aulas');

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
        $destinoAnuncio = route('campus.aulas.contenidos', $aula);
        $anuncio->update(['publicar_at' => now()->addDay()]);
        $this->get($destinoAnuncio)->assertOk()->assertDontSee('Aviso de prueba')
            ->assertDontSee('id="anuncio-'.$anuncio->id.'"', false);
        $this->get(route('campus.inicio'))->assertOk()->assertDontSee('#anuncio-'.$anuncio->id, false);
        $anuncio->update(['publicar_at' => null]);
        $this->get($destinoAnuncio)->assertOk()->assertSee('id="anuncio-'.$anuncio->id.'"', false);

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
        $url = route('campus.aulas.calificaciones.lote', [$aula, $actividad]);
        $html = $this->get(route('campus.aulas.calificaciones', $aula))->assertOk()->assertSee('Guardar cambios')->getContent();
        preg_match_all('/data-fila="(\d+)"\s+data-version="([a-f0-9]{64})"/', $html, $coincidencias);
        $versiones = array_combine($coincidencias[1], $coincidencias[2]);
        $filas = [
            $matricula => ['version' => $versiones[$matricula], 'estado' => 'calificada', 'puntos_obtenidos' => 0],
            $matriculaOtra => ['version' => $versiones[$matriculaOtra], 'estado' => 'calificada', 'puntos_obtenidos' => 41],
        ];
        $historial = $this->connection->table('aula_historial_calificaciones')->count();
        $this->putJson($url, compact('filas'))->assertUnprocessable()->assertJsonValidationErrors("filas.{$matriculaOtra}.puntos_obtenidos");
        $this->assertSame(0, $actividad->calificaciones()->count());
        $this->assertSame($historial, $this->connection->table('aula_historial_calificaciones')->count());
        $filas[$matriculaOtra]['puntos_obtenidos'] = 30;
        $resultado = $this->putJson($url, compact('filas'))->assertOk()->json('guardadas');
        $this->assertCount(2, $resultado);
        $externo = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $idExterno = $this->crearMatricula($estudiante['estudiante_id'], $externo['grupo']->id, 'activa');
        $this->putJson($url, ['filas' => [$idExterno => $filas[$matricula]]])->assertNotFound();
        $this->assertSame(0.0, (float) $actividad->calificaciones()->where('matricula_id', $matricula)->sole()->puntos_obtenidos);
        $this->assertSame(2, $actividad->calificaciones()->whereNull('publicada_at')->count());
        $this->assertSame($historial + 2, $this->connection->table('aula_historial_calificaciones')->count());
        $this->putJson($url, compact('filas'))->assertUnprocessable()->assertJsonValidationErrors("filas.{$matricula}.version");
        $this->autenticarCampus($estudiante['user'])->putJson($url, compact('filas'))->assertForbidden();
        $this->autenticarCampus($docente['user']);
        $cambio = ['version' => $resultado[$matricula]['version'], 'estado' => 'calificada',
            'puntos_obtenidos' => 32.5, 'retroalimentacion' => 'Buen trabajo'];
        $edicion = $this->putJson($url, ['filas' => [$matricula => $cambio]])->assertOk()->json('guardadas');
        $nota = $actividad->calificaciones()->where('matricula_id', $matricula)->firstOrFail();
        $this->patch(route('campus.aulas.calificaciones.publicar', [$aula, $nota]), ['publicar' => 1])
            ->assertRedirect();
        $this->putJson($url, ['filas' => [$matricula => ['version' => $edicion[$matricula]['version']] + $cambio]])
            ->assertUnprocessable()->assertJsonValidationErrors("filas.{$matricula}.version");
        $pagina = $this->get(route('campus.aulas.calificaciones', $aula))->assertOk();
        preg_match('/data-fila="'.$matricula.'"\s+data-version="([a-f0-9]{64})"/', $pagina->getContent(), $actual);
        $correccion = ['version' => $actual[1]] + $cambio;
        $this->putJson($url, ['filas' => [$matricula => $correccion]])
            ->assertUnprocessable()->assertJsonValidationErrors("filas.{$matricula}.motivo");
        $correccion['motivo'] = 'Aclaración de retroalimentación';
        $this->putJson($url, ['filas' => [$matricula => $correccion]])->assertOk();
        $this->assertDatabaseHas('aula_historial_calificaciones', [
            'aula_calificacion_id' => $nota->id, 'motivo' => $correccion['motivo'],
        ]);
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
        $detalle = route('campus.aulas.tareas.show', [$aula, $tarea]);
        $guardar = route('campus.aulas.tareas.entregar', [$aula, $tarea]);
        $this->get($detalle)->assertDontSee('name="url_externa"', false);
        $this->get(route('campus.asignaciones'))->assertOk()->assertSee('Ver y entregar')->assertSee('20/06/2031 23:59');
        $this->post($guardar, [
            'contenido_texto' => 'Texto en preparación', 'tipo_archivo' => 'documento',
            'archivo' => UploadedFile::fake()->create('anterior.pdf', 10, 'application/pdf'),
            'enviar' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $borrador = $tarea->entregas()->where('matricula_id', $matricula)->firstOrFail()->versiones()->firstOrFail();
        $previo = $borrador->archivos()->firstOrFail();
        $this->get($detalle)->assertOk()->assertSee('Texto en preparación')->assertSee('anterior.pdf');
        $this->get(route('campus.aulas.tareas', $aula))->assertOk()->assertSee('Continuar borrador');
        $this->post($guardar, ['contenido_texto' => 'Segunda edición', 'enviar' => 0])->assertSessionHasNoErrors();
        $this->assertSame($previo->archivo_id, $borrador->archivos()->sole()->archivo_id);
        $this->get($detalle.'?version='.$borrador->id)->assertForbidden();
        $this
            ->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), [
                'contenido_texto' => 'Mi solución', 'tipo_archivo' => 'documento', 'reemplazar' => $previo->id,
                'archivo' => UploadedFile::fake()->create('evidencia.pdf', 50, 'application/pdf'),
                'enviar' => 1,
            ])->assertRedirect();
        $version = $tarea->entregas()->where('matricula_id', $matricula)->firstOrFail()->versiones()->firstOrFail();
        $vinculo = $version->archivos()->sole();
        $this->assertNotSame($previo->archivo_id, $vinculo->archivo_id);
        $this->get($detalle)->assertOk()->assertSee('evidencia.pdf')->assertDontSee('anterior.pdf');
        $this->post($guardar, ['borrador_id' => $borrador->id, 'contenido_texto' => 'Cambio obsoleto', 'enviar' => 0])->assertSessionHasErrors('entrega');
        $this->assertSame('Mi solución', $version->fresh()->contenido_texto);
        $this->assertSame($borrador->id, $version->id);
        $this->get(route('campus.aulas.tareas', $aula))->assertOk()->assertSee('Ver tarea')->assertDontSee('Continuar borrador');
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

    public function test_revision_consecutiva_conserva_filtro_y_excluye_intentos_en_curso(): void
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
            'tipo' => 'respuesta_abierta', 'modo_calificacion' => 'manual', 'enunciado' => 'Describe una actividad',
            'puntos_maximos' => 10,
        ])->assertRedirect();
        $this->patch(route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]), ['estado' => 'publicado'])->assertRedirect();
        $servicio = $this->app->make(GestionarEvaluacionesCampusService::class);
        $matricula = \App\Models\Matricula::findOrFail($matriculaId);
        $this->autenticarCampus($estudiante['user'])->get(route('campus.asignaciones'))->assertOk()
            ->assertSee('data-asignaciones-pendientes="1"', false);
        $primero = $servicio->iniciar($aula, $evaluacion, $matricula);
        $this->get(route('campus.asignaciones'))->assertOk()->assertSee('data-asignaciones-pendientes="1"', false);
        $servicio->finalizar($primero);
        $this->get(route('campus.asignaciones'))->assertOk()->assertDontSee('data-asignaciones-pendientes', false);
        $this->autenticarCampus($docente['user']);
        $segundo = $servicio->iniciar($aula, $evaluacion, $matricula);
        $ruta = route('campus.aulas.evaluaciones.show', [$aula, $evaluacion, 'revision' => 'pendientes']);
        $this->get($ruta)->assertOk()->assertSee('Intentos pendientes de revisión: 1')
            ->assertSee('data-asignaciones-pendientes="1"', false)
            ->assertSee('Siguiente pendiente')->assertDontSee('revision-'.$segundo->id, false);
        $servicio->finalizar($segundo);
        $this->get($ruta)->assertOk()->assertSee('Intentos pendientes de revisión: 2')
            ->assertSee('data-asignaciones-pendientes="2"', false);
        $otro = $this->crearDocenteConUsuario('9793');
        $this->autenticarCampus($otro['user'])->get(route('campus.asignaciones'))->assertOk()
            ->assertDontSee('data-asignaciones-pendientes', false)->assertDontSee('data-calendario-proximo', false);
        $this->get($ruta)->assertForbidden();
        $this->autenticarCampus($docente['user']);
        $url = fn ($intento) => route('campus.aulas.evaluaciones.calificar', [
            $aula, $evaluacion, $intento->preguntas()->firstOrFail(), 'revision' => 'pendientes',
        ]);
        $datos = ['puntos_obtenidos' => 0, 'motivo' => 'Respuesta sin desarrollar'];
        $this->from($ruta)->put($url($segundo), ['puntos_obtenidos' => 11] + $datos)->assertSessionHasErrors('puntos_obtenidos');
        $this->get($ruta)->assertOk()->assertSee('Intentos pendientes de revisión: 2')
            ->assertSee('data-asignaciones-pendientes="2"', false);
        $this->put($url($segundo), $datos)->assertRedirect($ruta.'#revision-'.$primero->id);
        $this->get($ruta)->assertOk()->assertSee('Intentos pendientes de revisión: 1');
        $this->put($url($primero), $datos)->assertRedirect($ruta.'#attempts-title');
        $this->get($ruta)->assertOk()->assertSee('No quedan intentos pendientes')->assertDontSee('Guardar revisión')->assertDontSee('data-asignaciones-pendientes', false);
        $this->autenticarCampus($estudiante['user'])->put($url($primero), $datos)->assertForbidden();
        $this->get($ruta)->assertOk()->assertDontSee('Siguiente pendiente');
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

    public function test_constructor_evaluacion_guarda_edita_ordena_y_publica_los_cinco_tipos(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9781');
        $estudiante = $this->crearEstudianteConUsuario('9782', $contexto['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $matriculaId = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();
        $this->autenticarCampus($docente['user'])->get(route('campus.aulas.evaluaciones.crear', $aula))
            ->assertOk()->assertSee('Agregar pregunta')->assertSee('Respuesta larga');
        $opciones = [['texto' => 'Yes', 'es_correcta' => true], ['texto' => 'No', 'es_correcta' => false]];
        $base = ['puntos_maximos' => '2.00', 'modo_calificacion' => 'automatica'];
        $preguntas = [
            $base + ['tipo' => 'seleccion_unica', 'enunciado' => 'Choose one', 'opciones' => $opciones],
            $base + ['tipo' => 'seleccion_multiple', 'enunciado' => 'Choose several', 'opciones' => $opciones],
            $base + ['tipo' => 'verdadero_falso', 'enunciado' => 'English is a language', 'opciones' => [['texto'=>'Verdadero','es_correcta'=>true], ['texto'=>'Falso','es_correcta'=>false]]],
            $base + ['tipo' => 'respuesta_corta', 'enunciado' => 'Say hello', 'respuestas_aceptadas' => ['Hello']],
            ['tipo' => 'respuesta_abierta', 'enunciado' => 'Write a paragraph', 'modo_calificacion' => 'manual', 'puntos_maximos' => '2.00'],
        ];
        $datos = ['titulo' => 'Constructor English quiz', 'categoria' => 'quiz', 'duracion_minutos' => 15,
            'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato', 'preguntas' => $preguntas];
        $this->postJson(route('campus.aulas.evaluaciones.store', [$aula, $seccion]), $datos)->assertOk();
        $evaluacion = AulaEvaluacion::query()->whereHas('actividad.contenido', fn ($query) => $query->where('titulo', $datos['titulo']))->firstOrFail();
        $this->assertSame('10.00', $evaluacion->actividad->puntos_maximos);
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertSee('Choose one');
        $servicio = $this->app->make(GestionarEvaluacionesCampusService::class);
        foreach ($evaluacion->preguntas()->orderBy('orden')->get() as $indice => $vinculo) {
            $preguntas[$indice]['id'] = $vinculo->id;
        }
        $preguntas[0]['enunciado'] = 'Choose one revised';
        $duplicada = $preguntas[0];
        unset($duplicada['id']);
        $datos['preguntas'] = [$preguntas[4], $preguntas[0], $preguntas[1], $preguntas[2], $preguntas[3], $duplicada];
        $datos['revision'] = $servicio->revisionConstructor($evaluacion);
        $ruta = route('campus.aulas.evaluaciones.update', [$aula, $seccion, $evaluacion]);
        $this->putJson($ruta, $datos)->assertOk();
        $this->assertSame('12.00', $evaluacion->fresh()->actividad->puntos_maximos);
        $this->assertSame('respuesta_abierta', $evaluacion->preguntas()->orderBy('orden')->first()->preguntaVersion->tipo);
        $this->putJson($ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('evaluacion');
        $datos['revision'] = $servicio->revisionConstructor($evaluacion->fresh());
        array_pop($datos['preguntas']);
        $this->putJson($ruta, $datos)->assertOk();
        $this->assertSame(5, $evaluacion->preguntas()->count());
        $datos['revision'] = $servicio->revisionConstructor($evaluacion->fresh());
        $original = $datos['preguntas'][1];
        $datos['preguntas'][1] = array_replace($original, ['tipo' => 'respuesta_corta', 'opciones' => [], 'respuestas_aceptadas' => ['Yes']]);
        $this->putJson($ruta, $datos)->assertOk();
        $this->assertSame('respuesta_corta', $evaluacion->preguntas()->whereKey($original['id'])->firstOrFail()->preguntaVersion->tipo);
        $this->patchJson(route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]), ['estado' => 'publicado', 'revision' => $datos['revision']])
            ->assertUnprocessable()->assertJsonValidationErrors('evaluacion');
        $datos['revision'] = $servicio->revisionConstructor($evaluacion->fresh());
        $datos['preguntas'][1] = $original;
        $this->putJson($ruta, $datos)->assertOk();
        $revision = $servicio->revisionConstructor($evaluacion->fresh());
        $this->patch(route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]), ['estado' => 'publicado', 'revision' => $revision])->assertRedirect();
        $this->putJson($ruta, $datos)->assertUnprocessable();
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.evaluaciones.crear', $aula))->assertForbidden();
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertDontSee('Choose one revised');
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertRedirect();
        $intento = $evaluacion->intentos()->where('matricula_id', $matriculaId)->firstOrFail();
        $this->get(route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $intento]))->assertOk()->assertDontSee('es_correcta');
        foreach ($intento->preguntas()->with(['evaluacionPregunta.preguntaVersion', 'opciones.preguntaOpcion'])->get() as $respuesta) {
            $tipo = $respuesta->evaluacionPregunta->preguntaVersion->tipo;
            $this->putJson(route('campus.aulas.evaluaciones.respuestas.guardar', [$aula, $evaluacion, $intento, $respuesta]), [
                'revision_respuesta' => 0,
                'respuesta_texto' => in_array($tipo, ['respuesta_corta', 'respuesta_abierta']) ? 'Hello' : null,
                'opciones' => $respuesta->opciones->filter(fn ($opcion) => $opcion->preguntaOpcion->getRawOriginal('es_correcta'))->pluck('aula_pregunta_opcion_id')->all(),
            ])->assertOk();
        }
        $this->post(route('campus.aulas.evaluaciones.finalizar', [$aula, $evaluacion, $intento]))->assertRedirect();
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertSee('Requiere revisión docente');
        $manual = $intento->preguntas()->whereNull('puntos_obtenidos')->firstOrFail();
        $this->autenticarCampus($docente['user'])->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertSee('Guardar revisión');
        $this->put(route('campus.aulas.evaluaciones.calificar', [$aula, $evaluacion, $manual]), ['puntos_obtenidos' => 2, 'motivo' => 'Revisión de prueba'])->assertRedirect();
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertSee('10.00 de 10.00 puntos');
        $this->assertDatabaseMissing('calificaciones_finales', ['matricula_id' => $matriculaId]);
    }

    public function test_evaluacion_multimedia_privada_y_evidencia_de_voz_respetan_intentos(): void
    {
        Storage::fake('local');
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9783');
        $docenteAjeno = $this->crearDocenteConUsuario('9786');
        $estudiante = $this->crearEstudianteConUsuario('9784', $contexto['nivel_id']);
        $otro = $this->crearEstudianteConUsuario('9785', $contexto['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearMatricula($otro['estudiante_id'], $contexto['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();
        $onda = 'RIFF'.pack('V', 836).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', 800).str_repeat(chr(128), 800);
        $temporales = [];
        $crearArchivo = function ($nombre, $contenido) use (&$temporales) {
            $fake = UploadedFile::fake()->createWithContent($nombre, $contenido);
            $temporales[] = $fake;
            return new UploadedFile($fake->getRealPath(), $nombre, null, null, true);
        };
        $audio = fn ($nombre) => $crearArchivo($nombre, $onda);
        $imagen = fn ($nombre) => $crearArchivo($nombre, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2Z0AAAAASUVORK5CYII='));
        $opciones = [['texto' => 'Yes', 'es_correcta' => true], ['texto' => 'No', 'es_correcta' => false]];
        $datos = [
            'titulo' => 'Quiz multimedia de prueba', 'categoria' => 'quiz', 'duracion_minutos' => 15,
            'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'secuencial', 'modo_resultados' => 'inmediato',
            'preguntas' => [
                ['tipo' => 'seleccion_unica', 'enunciado' => 'Look at the picture', 'modo_calificacion' => 'automatica', 'puntos_maximos' => '2.00', 'opciones' => $opciones, 'archivos' => []],
                ['tipo' => 'seleccion_unica', 'enunciado' => 'Listen and choose', 'modo_calificacion' => 'automatica', 'puntos_maximos' => '2.00', 'opciones' => $opciones, 'archivos' => []],
                ['tipo' => 'entrega_archivo', 'enunciado' => 'Record your greeting', 'modo_calificacion' => 'manual', 'puntos_maximos' => '2.00', 'archivos' => []],
            ],
        ];
        $headers = ['Accept' => 'application/json'];
        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.evaluaciones.store', [$aula, $seccion]), [
            'constructor' => json_encode($datos), 'archivos_nuevos' => [[ $imagen('picture.png') ], [ $audio('listening.wav') ]],
        ], $headers)->assertOk();
        $evaluacion = AulaEvaluacion::query()->whereHas('actividad.contenido', fn ($query) => $query->where('titulo', $datos['titulo']))->firstOrFail();
        $preguntas = $evaluacion->preguntas()->orderBy('orden')->with('preguntaVersion.archivos.archivo')->get();
        $primera = $preguntas[0]->preguntaVersion->archivos->firstOrFail();
        $segunda = $preguntas[1]->preguntaVersion->archivos->firstOrFail();
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))
            ->assertOk()->assertSee('picture.png')->assertSee('listening.wav')->assertDontSee($primera->archivo->ruta_archivo);
        $url = fn ($pregunta, $vinculo, $intento = null) => route('campus.aulas.evaluaciones.apoyo', [$aula, $evaluacion, $pregunta, 'pregunta', $vinculo->id] + ($intento ? ['intento' => $intento->id] : []));
        $this->get($url($preguntas[0], $primera))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($url($preguntas[1], $segunda), ['Range' => 'bytes=0-15'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-15/844');
        $this->autenticarCampus($docenteAjeno['user'])->get($url($preguntas[0], $primera))->assertForbidden();
        $this->autenticarCampus($docente['user']);
        foreach ($preguntas as $indice => $pregunta) {
            $datos['preguntas'][$indice]['id'] = $pregunta->id;
            $datos['preguntas'][$indice]['archivos'] = $pregunta->preguntaVersion->archivos->pluck('id')->all();
        }
        $servicio = $this->app->make(GestionarEvaluacionesCampusService::class);
        $datos['revision'] = $servicio->revisionConstructor($evaluacion->fresh());
        $datos['preguntas'][0]['archivos'] = [];
        $archivoEnganoso = $crearArchivo('malformado.png', '<script>alert(1)</script>');
        $cantidadAntes = \App\Models\AulaArchivo::query()->count();
        $this->post(route('campus.aulas.evaluaciones.update', [$aula, $seccion, $evaluacion]), [
            '_method' => 'PUT', 'constructor' => json_encode($datos), 'archivos_nuevos' => [[ $archivoEnganoso ]],
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('preguntas.0.archivos');
        $this->assertSame($cantidadAntes, \App\Models\AulaArchivo::query()->count());
        $this->post(route('campus.aulas.evaluaciones.update', [$aula, $seccion, $evaluacion]), [
            '_method' => 'PUT', 'constructor' => json_encode($datos), 'archivos_nuevos' => [[ $imagen('replacement.png') ]],
        ], $headers)->assertOk();
        Storage::disk('local')->assertExists($primera->archivo->ruta_archivo);
        $preguntas = $evaluacion->preguntas()->orderBy('orden')->with('preguntaVersion.archivos.archivo')->get();
        $actual = $preguntas[0]->preguntaVersion->archivos->firstOrFail();
        $this->assertSame('replacement.png', $actual->archivo->nombre_original);
        $this->get($url($preguntas[0], $primera))->assertNotFound();
        $this->patch(route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]), ['estado' => 'publicado'])->assertRedirect();
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertSee('replacement.png')->assertSee('<audio', false);
        $this->autenticarCampus($estudiante['user'])->get($url($preguntas[0], $actual))->assertNotFound();
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertRedirect();
        $intento = $evaluacion->intentos()->where('matricula_id', $matricula)->firstOrFail();
        $this->get(route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $intento]))
            ->assertOk()->assertSee('Look at the picture')->assertDontSee('Listen and choose')->assertDontSee($actual->archivo->ruta_archivo)->assertDontSee('es_correcta');
        $this->get($url($preguntas[0], $actual, $intento))->assertOk();
        $this->get($url($preguntas[1], $segunda, $intento))->assertForbidden();
        $respuestas = $intento->preguntas()->orderBy('orden')->with('opciones.preguntaOpcion')->get();
        foreach ($respuestas->take(2) as $indice => $respuesta) {
            $this->putJson(route('campus.aulas.evaluaciones.respuestas.guardar', [$aula, $evaluacion, $intento, $respuesta]), [
                'revision_respuesta' => 0, 'opciones' => [$respuesta->opciones->first(fn ($opcion) => $opcion->preguntaOpcion->getRawOriginal('es_correcta'))->aula_pregunta_opcion_id],
            ])->assertOk();
            if ($indice === 0) {
                $this->get(route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $intento]))->assertOk()->assertSee('<audio', false);
                $this->get($url($preguntas[1], $segunda, $intento), ['Range' => 'bytes=0-15'])->assertStatus(206);
                $this->get($url($preguntas[0], $actual, $intento))->assertForbidden();
            }
        }
        $this->get(route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $intento]))->assertOk()->assertSee('Adjuntar archivo o grabación de voz');
        $rutaRespuesta = route('campus.aulas.evaluaciones.respuestas.guardar', [$aula, $evaluacion, $intento, $respuestas[2]]);
        $this->post($rutaRespuesta, ['_method' => 'PUT', 'revision_respuesta' => 0, 'archivo' => $audio('voice.wav')], $headers)->assertOk()->assertJson(['respondida' => true, 'revision_respuesta' => 1]);
        $archivosAntes = Storage::disk('local')->allFiles();
        $this->post($rutaRespuesta, ['_method' => 'PUT', 'revision_respuesta' => 0, 'archivo' => $audio('duplicate.wav')], $headers)->assertUnprocessable();
        $this->assertSame($archivosAntes, Storage::disk('local')->allFiles());
        $evidencia = $respuestas[2]->archivos()->with('archivo')->firstOrFail();
        $rutaEvidencia = route('campus.aulas.evaluaciones.evidencia', [$aula, $evaluacion, $intento, $evidencia]);
        $this->get($rutaEvidencia)->assertOk();
        $this->autenticarCampus($otro['user'])->get($url($preguntas[0], $actual, $intento))->assertForbidden();
        $this->get($rutaEvidencia)->assertForbidden();
        $this->autenticarCampus($docente['user'])->get($rutaEvidencia)->assertForbidden();
        Carbon::setTestNow(now()->addMinutes(16));
        $this->autenticarCampus($estudiante['user'])->get($rutaEvidencia)->assertForbidden();
        $this->post(route('campus.aulas.evaluaciones.finalizar', [$aula, $evaluacion, $intento]))->assertRedirect();
        $this->assertSame('tiempo', $intento->fresh()->motivo_finalizacion);
        $this->get($url($preguntas[0], $actual, $intento))->assertForbidden();
        $this->post($rutaRespuesta, ['_method' => 'PUT', 'revision_respuesta' => 1, 'archivo' => $audio('late.wav')], $headers)->assertUnprocessable();
        $this->assertSame(1, $respuestas[2]->archivos()->count());
        $this->autenticarCampus($docente['user'])->get($rutaEvidencia)->assertOk();
        $this->autenticarCampus($docenteAjeno['user'])->get($rutaEvidencia)->assertForbidden();
        $this->autenticarCampus($docente['user']);
        $this->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertSee('voice.wav')->assertSee('Guardar revisión');
        $this->put(route('campus.aulas.evaluaciones.calificar', [$aula, $evaluacion, $respuestas[2]]), ['puntos_obtenidos' => 2, 'motivo' => 'Revisión oral'])->assertRedirect();
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()->assertSee('6.00 de 6.00 puntos');
        $this->assertDatabaseMissing('calificaciones_finales', ['matricula_id' => $matricula]);
        \App\Models\Matricula::query()->findOrFail($matricula)->delete();
        $this->get($rutaEvidencia)->assertForbidden();
        $this->autenticarCampus($docente['user'])->get($rutaEvidencia)->assertOk();
    }

    public function test_excepciones_individuales_de_tarea_amplian_plazos_y_auditan_sustituciones(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $ajeno = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9791');
        $estudiante = $this->crearEstudianteConUsuario('9792', $contexto['nivel_id']);
        $otro = $this->crearEstudianteConUsuario('9793', $contexto['nivel_id']);
        $externo = $this->crearEstudianteConUsuario('9794', $ajeno['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearMatricula($otro['estudiante_id'], $contexto['grupo']->id, 'activa');
        $matriculaAjena = $this->crearMatricula($externo['estudiante_id'], $ajeno['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();
        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.tareas.store', [$aula, $seccion]), [
            'titulo' => 'Tarea excepción individual', 'descripcion' => 'English practice', 'puntos_maximos' => 10,
            'fecha_limite' => '2031-06-14 18:00:00', 'cierre_entregas' => '2031-06-14 18:00:00', 'intentos_maximos' => 1,
            'metodo_calificacion_intentos' => 'mejor', 'modalidades' => ['texto'],
        ])->assertRedirect();
        $tarea = $seccion->contenidos()->where('titulo', 'Tarea excepción individual')->firstOrFail()->actividad->tarea;
        $this->patch(route('campus.aulas.tareas.estado', [$aula, $tarea]), ['estado' => 'publicado'])->assertRedirect();
        $ruta = route('campus.aulas.tareas.excepciones.guardar', [$aula, $tarea]);
        $detalle = route('campus.aulas.tareas.show', [$aula, $tarea, 'matricula_excepcion' => $matricula]);
        $this->get($detalle)->assertOk()->assertSee('Excepciones individuales')->assertSee('General')->assertSee('Individual efectiva');
        $this->postJson($ruta, ['matricula_id' => $matriculaAjena, 'intentos_adicionales' => 1, 'motivo' => 'Fuera del grupo'])->assertNotFound();
        $this->postJson($ruta, ['matricula_id' => $matricula, 'motivo' => 'Sin beneficio'])->assertUnprocessable();
        $this->post($ruta, [
            'matricula_id' => $matricula, 'intentos_adicionales' => 1, 'autoriza_reenvio' => 1,
            'fecha_limite_autorizada' => '2031-06-16 18:00:00', 'cierre_autorizado' => '2031-07-05 18:00:00', 'motivo' => 'Prórroga privada',
        ])->assertRedirect();
        $entrega = $tarea->entregas()->where('matricula_id', $matricula)->firstOrFail();
        $primera = $entrega->excepciones()->firstOrFail();
        $this->post($ruta, ['matricula_id' => $matricula, 'intentos_adicionales' => 1, 'fecha_limite_autorizada' => '2031-06-17 18:00:00', 'motivo' => 'Segundo beneficio'])->assertRedirect();
        $segunda = $entrega->excepciones()->orderByDesc('id')->firstOrFail();
        $this->get($detalle)->assertOk()->assertSee('Prórroga privada')->assertSee('Segundo beneficio')->assertSee('05/07/2031 18:00');
        $this->autenticarCampus($otro['user'])->get(route('campus.aulas.tareas.show', [$aula, $tarea]))
            ->assertOk()->assertDontSee('Excepciones individuales')->assertDontSee('Prórroga privada')->assertDontSee('Condiciones individuales autorizadas');
        $this->postJson($ruta, ['matricula_id' => $matricula, 'intentos_adicionales' => 1, 'motivo' => 'No autorizado'])->assertForbidden();
        $this->get(route('campus.calendario', ['mes' => '2031-07']))->assertOk()
            ->assertViewHas('eventos_mes', fn ($eventos) => ! $eventos->contains(fn ($evento) => $evento['titulo'] === 'Tarea excepción individual'));
        $this->get(route('campus.asignaciones'))->assertOk()->assertDontSee('data-asignaciones-pendientes', false);
        $this->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), ['contenido_texto' => 'Late', 'enviar' => 1])->assertSessionHasErrors('entrega');
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.tareas.show', [$aula, $tarea]))
            ->assertOk()->assertSee('17/06/2031 18:00')->assertSee('Intentos: 3')->assertSee('Condiciones individuales autorizadas')->assertDontSee('Prórroga privada');
        $this->get(route('campus.aulas.tareas', $aula))->assertOk()->assertSee('05/07/2031 18:00')->assertSee('17/06/2031 18:00');
        $this->get(route('campus.asignaciones'))->assertOk()->assertSee('05/07/2031 18:00')->assertSee('Fecha límite individual: 17/06/2031 18:00');
        $this->get(route('campus.calendario', ['mes' => '2031-06']))->assertOk()->assertSee('Fecha límite individual: Tarea excepción individual')
            ->assertSee('data-asignaciones-pendientes="1"', false)->assertSee('data-calendario-proximo', false);
        $this->get(route('campus.calendario', ['mes' => '2031-07']))->assertOk()
            ->assertViewHas('eventos_mes', fn ($eventos) => $eventos->contains(fn ($evento) => $evento['titulo'] === 'Tarea excepción individual' && $evento['fecha']->format('Y-m-d') === '2031-07-05'));
        $this->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), ['contenido_texto' => 'First answer', 'enviar' => 1])->assertRedirect();
        $version = $entrega->versiones()->firstOrFail();
        $this->assertSame('2031-06-17 18:00:00', $version->fecha_limite_aplicada->format('Y-m-d H:i:s'));
        Carbon::setTestNow('2031-06-18 10:00:00');
        $this->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), ['contenido_texto' => 'Second answer', 'enviar' => 1])->assertRedirect();
        $this->assertSame(2, $entrega->versiones()->where('estado', 'enviada')->count());
        $this->autenticarCampus($docente['user'])->get(route('campus.aulas.tareas.show', [$aula, $tarea, 'matricula_excepcion' => $matricula, 'editar_excepcion' => $primera->id]))
            ->assertOk()->assertSee('Editar autorización');
        $this->post($ruta, ['matricula_id' => $matricula, 'excepcion_id' => $primera->id, 'intentos_adicionales' => 2, 'autoriza_reenvio' => 1,
            'cierre_autorizado' => '2031-07-07 18:00:00', 'motivo' => 'Ampliación revisada'])->assertRedirect();
        $this->assertNotNull($primera->fresh()->revocado_at);
        $this->assertSame('Prórroga privada', $primera->fresh()->motivo);
        $this->patch(route('campus.aulas.tareas.excepciones.revocar', [$aula, $tarea, $segunda->id]), ['matricula_id' => $matricula, 'motivo' => 'Retirada justificada'])->assertRedirect();
        $this->assertSame('Retirada justificada', $segunda->fresh()->motivo_revocacion);
        $this->assertSame('2031-06-17 18:00:00', $version->fresh()->fecha_limite_aplicada->format('Y-m-d H:i:s'));
        $this->assertSame(1, $tarea->fresh()->intentos_maximos);
        $this->assertSame('2031-06-14 18:00:00', $tarea->fresh()->fecha_limite->format('Y-m-d H:i:s'));
        $sustituta = $entrega->excepciones()->whereNull('revocado_at')->firstOrFail();
        $this->patch(route('campus.aulas.tareas.excepciones.revocar', [$aula, $tarea, $sustituta->id]), ['matricula_id' => $matricula, 'motivo' => 'Fin de prórroga'])->assertRedirect();
        $this->autenticarCampus($estudiante['user'])->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), ['contenido_texto' => 'Third answer', 'enviar' => 1])->assertSessionHasErrors('entrega');
        $this->assertSame(2, $entrega->versiones()->where('estado', 'enviada')->count());
        \App\Models\Matricula::query()->findOrFail($matricula)->delete();
        $this->get(route('campus.aulas.tareas.show', [$aula, $tarea]))->assertForbidden();
        $this->autenticarCampus($docente['user'])->get($detalle)->assertOk()->assertSee('Consulta histórica')->assertSee('Fin de prórroga')->assertDontSee('Autorizar excepción');
    }

    public function test_excepciones_individuales_de_evaluacion_acumulan_y_respetan_intentos_iniciados(): void
    {
        $contexto = $this->crearContextoAcademico('2031-06-01', '2031-08-31', '2031-05-31');
        $docente = $this->crearDocenteConUsuario('9795');
        $estudiante = $this->crearEstudianteConUsuario('9796', $contexto['nivel_id']);
        $otro = $this->crearEstudianteConUsuario('9797', $contexto['nivel_id']);
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $matricula = $this->crearMatricula($estudiante['estudiante_id'], $contexto['grupo']->id, 'activa');
        $this->crearMatricula($otro['estudiante_id'], $contexto['grupo']->id, 'activa');
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $seccion = $aula->secciones()->firstOrFail();
        $servicio = $this->app->make(GestionarEvaluacionesCampusService::class);
        $evaluacion = $servicio->guardar($aula, $seccion, $docente['user'], [
            'titulo' => 'Quiz excepción individual', 'categoria' => 'quiz', 'puntos_maximos' => 1,
            'disponible_desde' => '2031-06-16 08:00:00', 'cierre_at' => '2031-06-20 18:00:00', 'duracion_minutos' => 10,
            'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
        ]);
        $servicio->agregarPregunta($aula, $evaluacion, $docente['user'], ['tipo' => 'verdadero_falso', 'enunciado' => 'English practice', 'modo_calificacion' => 'automatica',
            'puntos_maximos' => 1, 'opciones' => [['texto' => 'True', 'es_correcta' => true], ['texto' => 'False', 'es_correcta' => false]]]);
        $servicio->publicar($aula, $evaluacion);
        $ruta = route('campus.aulas.evaluaciones.excepciones.guardar', [$aula, $evaluacion]);
        $detalle = route('campus.aulas.evaluaciones.show', [$aula, $evaluacion, 'matricula_excepcion' => $matricula]);
        $this->autenticarCampus($docente['user'])->get($detalle)->assertOk()->assertSee('Excepciones individuales');
        $this->postJson($ruta, ['matricula_id' => $matricula, 'cierre_autorizado' => '2031-09-01 18:00:00', 'motivo' => 'Fuera del aula'])->assertUnprocessable();
        $this->post($ruta, ['matricula_id' => $matricula, 'intentos_adicionales' => 1, 'minutos_adicionales' => 10,
            'disponible_desde_autorizado' => '2031-06-14 08:00:00', 'cierre_autorizado' => '2031-07-02 18:00:00', 'motivo' => 'Reposición individual'])->assertRedirect();
        $primera = $evaluacion->excepciones()->firstOrFail();
        $this->post($ruta, ['matricula_id' => $matricula, 'intentos_adicionales' => 1, 'minutos_adicionales' => 5, 'cierre_autorizado' => '2031-07-03 18:00:00', 'motivo' => 'Tiempo adicional'])->assertRedirect();
        $segunda = $evaluacion->excepciones()->orderByDesc('id')->firstOrFail();
        $this->get($detalle)->assertOk()->assertSee('Reposición individual')->assertSee('03/07/2031 18:00');
        $this->autenticarCampus($otro['user'])->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()
            ->assertSee('10 min')->assertDontSee('25 min')->assertDontSee('Reposición individual')->assertDontSee('Excepciones individuales')
            ->assertDontSee('data-asignaciones-pendientes', false);
        $this->postJson($ruta, ['matricula_id' => $matricula, 'minutos_adicionales' => 1, 'motivo' => 'No autorizado'])->assertForbidden();
        $this->get(route('campus.calendario', ['mes' => '2031-07']))->assertOk()
            ->assertViewHas('eventos_mes', fn ($eventos) => ! $eventos->contains(fn ($evento) => $evento['titulo'] === 'Quiz excepción individual'));
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertSessionHasErrors('intento');
        $this->autenticarCampus($estudiante['user'])->get(route('campus.aulas.evaluaciones.show', [$aula, $evaluacion]))->assertOk()
            ->assertSee('25 min')->assertSee('03/07/2031 18:00')->assertSee('Condiciones individuales autorizadas');
        $this->get(route('campus.asignaciones'))->assertOk()->assertSee('03/07/2031 18:00')->assertSee('Apertura individual: 14/06/2031 08:00');
        $this->get(route('campus.calendario', ['mes' => '2031-06']))->assertOk()->assertSee('Apertura individual: Quiz excepción individual')
            ->assertSee('data-asignaciones-pendientes="1"', false)->assertSee('data-calendario-proximo', false);
        $this->get(route('campus.calendario', ['mes' => '2031-07']))->assertOk()
            ->assertViewHas('eventos_mes', fn ($eventos) => $eventos->contains(fn ($evento) => $evento['titulo'] === 'Quiz excepción individual' && $evento['fecha']->format('Y-m-d') === '2031-07-03'));
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertRedirect();
        $intento = $evaluacion->intentos()->where('matricula_id', $matricula)->firstOrFail();
        $vence = $intento->vence_at->format('Y-m-d H:i:s');
        $this->assertSame('2031-06-15 10:25:00', $vence);
        $this->autenticarCampus($docente['user'])->patch(route('campus.aulas.evaluaciones.excepciones.revocar', [$aula, $evaluacion, $primera->id]), ['matricula_id' => $matricula, 'motivo' => 'Retirada prospectiva'])->assertRedirect();
        $this->post($ruta, ['matricula_id' => $matricula, 'excepcion_id' => $segunda->id, 'intentos_adicionales' => 1, 'minutos_adicionales' => 7,
            'cierre_autorizado' => '2031-07-04 18:00:00', 'motivo' => 'Corrección de autorización'])->assertRedirect();
        $this->assertNotNull($segunda->fresh()->revocado_at);
        $this->assertSame($vence, $intento->fresh()->vence_at->format('Y-m-d H:i:s'));
        $this->autenticarCampus($estudiante['user'])->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertRedirect();
        $this->assertSame(1, $evaluacion->intentos()->count());
        $this->post(route('campus.aulas.evaluaciones.finalizar', [$aula, $evaluacion, $intento]))->assertRedirect();
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertSessionHasErrors('intento');
        Carbon::setTestNow('2031-06-16 10:00:00');
        $this->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertRedirect();
        $nuevo = $evaluacion->intentos()->orderByDesc('id')->firstOrFail();
        $this->assertSame('2031-06-16 10:17:00', $nuevo->vence_at->format('Y-m-d H:i:s'));
        $this->assertSame($vence, $intento->fresh()->vence_at->format('Y-m-d H:i:s'));
        $this->assertSame(10, $evaluacion->fresh()->duracion_minutos);
        $this->assertSame(1, $evaluacion->fresh()->intentos_maximos);
        $sustituta = $evaluacion->excepciones()->whereNull('revocado_at')->firstOrFail();
        $this->autenticarCampus($docente['user'])->patch(route('campus.aulas.evaluaciones.excepciones.revocar', [$aula, $evaluacion, $sustituta->id]),
            ['matricula_id' => $matricula, 'motivo' => 'Retirar beneficio futuro'])->assertRedirect();
        $this->assertSame('2031-06-16 10:17:00', $nuevo->fresh()->vence_at->format('Y-m-d H:i:s'));
        Carbon::setTestNow('2031-06-16 10:18:00');
        $this->autenticarCampus($estudiante['user'])->post(route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]))->assertSessionHasErrors('intento');
        $this->assertSame('enviado', $nuevo->fresh()->estado);
        $this->assertSame('tiempo', $nuevo->fresh()->motivo_finalizacion);
        $this->assertSame(2, $evaluacion->intentos()->count());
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
        $estados = ['ausente', 'ausente_justificada', 'presente', 'presente'];
        foreach ($estados as $indice => $estado) {
            $adicional = $this->crearEstudianteConUsuario((string) (9740 + $indice), $contexto['nivel_id']);
            $this->crearMatricula($adicional['estudiante_id'], $contexto['grupo']->id, 'activa');
        }
        $this->crearAsignacion($docente['docente_id'], $contexto['grupo']->id, true);
        $aula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($contexto['grupo']);
        $this->crearMatricula($estudiante['estudiante_id'], $otroContexto['grupo']->id, 'activa');
        $otraAula = $this->app->make(CrearAulaVirtualService::class)->ejecutar($otroContexto['grupo']);

        $turno = \App\Models\Horario::create([
            'nombre'=>'EDMA '.uniqid(), 'hora_inicio'=>'08:00', 'hora_fin'=>'09:00',
            'zona_horaria'=>config('app.timezone'), 'activo'=>true,
        ]);
        $contexto['grupo']->horarios()->create(['dia_semana'=>'lunes', 'horario_id'=>$turno->id]);
        $ruta = route('campus.aulas.asistencia.generar', $aula);
        $datos = ['desde'=>'2031-06-15','hasta'=>'2031-06-24','accion'=>'consultar'];
        $this->autenticarCampus($estudiante['user'])->post($ruta,$datos)->assertForbidden();
        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.asistencia.generar',$otraAula),$datos)->assertForbidden();
        $this->get(route('campus.aulas.asistencia', $aula))->assertOk()->assertSee('Generar sesiones');
        $this->post($ruta, $datos)->assertOk()->assertSee('2031-06-16 08:00')->assertSee('2031-06-23 08:00');
        $this->postJson($ruta, ['desde'=>'2031-05-01'] + $datos)->assertUnprocessable();

        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.asistencia.store', $aula), [
            'inicio_at' => now()->format('Y-m-d H:i:s'), 'fin_at' => now()->addHour()->format('Y-m-d H:i:s'), 'observaciones' => 'Sesión focalizada',
        ])->assertRedirect();
        $sesion = AulaSesionClase::query()->where('aula_virtual_id', $aula->id)->firstOrFail();
        $asistencia = $sesion->asistencias()->where('matricula_id', $matricula)->firstOrFail();
        $this->assertSame(1, $sesion->asistencias()->where('matricula_id', $matricula)->count());
        $this->get(route('campus.aulas.asistencia', $aula))
            ->assertOk()->assertSee('15/06/2031 10:00')->assertSee('5 estudiantes');
        $this->get(route('campus.calendario'))->assertOk()
            ->assertViewHas('eventos_mes', fn ($items) => $items->isEmpty())
            ->assertViewHas('proximos', fn ($items) => $items->isEmpty())
            ->assertDontSee('data-calendario-proximo', false)
            ->assertDontSee('data-asignaciones-pendientes', false);
        $this->get(route('campus.aulas.asistencia.show', [$aula, $sesion]))
            ->assertOk()->assertSee('Guardar asistencia')->assertSee('Marcar pendientes como presentes')
            ->assertSee('resumenAsistencia')->assertSee('type="button" id="marcarPresentes"', false);
        $filas = [$asistencia->id => ['estado' => 'tardanza', 'observaciones' => 'Ingreso posterior']];
        foreach ($sesion->asistencias()->whereKeyNot($asistencia->id)->orderBy('id')->get() as $indice => $otra) {
            $filas[$otra->id] = ['estado' => $estados[$indice], 'observaciones' => 'Registro individual '.$indice];
        }
        $this->put(route('campus.aulas.asistencia.registrar', [$aula, $sesion]), [
            'asistencias' => $filas, 'motivo' => 'Registro de prueba',
        ])->assertRedirect()->assertSessionHasNoErrors();
        foreach ($filas as $id => $fila) {
            $this->assertDatabaseHas('aula_asistencias', ['id' => $id] + $fila);
        }
        $this->assertDatabaseHas('aula_historial_asistencias', ['aula_asistencia_id' => $asistencia->id, 'estado_anterior' => 'pendiente', 'estado_nuevo' => 'tardanza']);
        $confirmar = ['accion'=>'confirmar', 'sesiones'=>['20310616080000-20310616090000']] + $datos;
        $turno->update(['activo' => false]);
        $this->post($ruta, $confirmar)->assertSessionHas('success', fn ($mensaje) => str_contains($mensaje, 'creadas: 0'));
        $turno->update(['activo' => true]);
        $this->post($ruta, $confirmar)->assertRedirect();
        $this->post($ruta, $confirmar)->assertSessionHas('success', fn ($mensaje) => str_contains($mensaje, 'creadas: 0'));
        $this->post($ruta, $datos)->assertOk()->assertSee('Ocupada');
        $this->assertSame(2, AulaSesionClase::where('aula_virtual_id',$aula->id)->count());
        $this->assertSame(5, AulaSesionClase::where('aula_virtual_id',$aula->id)->where('estado','programada')->firstOrFail()->asistencias()->where('estado','pendiente')->count());
        $this->get(route('campus.aulas.asistencia.show', [$otraAula, $sesion]))->assertForbidden();
        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.asistencia', $aula))
            ->assertOk()->assertSee('Consulta tu registro individual')->assertSee('Asistencia: 100%');
        $this->get(route('campus.aulas.asistencia.show', [$aula, $sesion]))
            ->assertOk()->assertSee('Mi asistencia')->assertSee('Tardanza')->assertDontSee('Marcar pendientes como presentes');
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
        $this->get(route('campus.aulas.foros', $aula))->assertOk()->assertSee('Foro focalizado')->assertSee('Publicado');
        $this->get(route('campus.aulas.foros.show', [$aula, $foro]))->assertOk()->assertSee('Publicar tema');
        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.aulas.foros', $aula))->assertOk()->assertSee('Foro focalizado')->assertDontSee('Borrador');
        $this->get(route('campus.aulas.foros.show', [$aula, $foro]))->assertOk()->assertSee('Publicar tema');
        $this->post(route('campus.aulas.foros.participar', [$aula, $foro]), ['contenido' => '<script>alert(1)</script> Aporte seguro'])->assertRedirect();
        $participacion = $foro->participaciones()->firstOrFail();
        $this->assertSame('alert(1) Aporte seguro', $participacion->contenido);
        $this->autenticarCampus($docente['user'])->post(route('campus.aulas.foros.participar', [$aula, $foro]), [
            'participacion_padre_id' => $participacion->id, 'contenido' => 'Respuesta docente autorizada',
        ])->assertRedirect();
        $this->get(route('campus.aulas.foros.show', [$aula, $foro]))
            ->assertOk()->assertSee('Aporte seguro')->assertSee('Respuesta docente autorizada');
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
        foreach ([
            ['quiz', 'Quiz de calendario', null],
            ['examen', 'Examen de calendario', '2031-06-20 10:00:00'],
            ['recuperacion', 'Actividad fuera de agenda', null],
        ] as [$categoria, $titulo, $desde]) {
            $evaluacion = $evaluaciones->guardar($aula, $seccion, $docente['user'], [
                'titulo' => $titulo, 'descripcion' => 'Actividad programada', 'categoria' => $categoria,
                'disponible_desde' => $desde,
                'puntos_maximos' => 5, 'cierre_at' => '2031-06-22 16:00:00', 'duracion_minutos' => 10,
                'intentos_maximos' => 1, 'metodo_calificacion_intentos' => 'mejor', 'navegacion' => 'libre', 'modo_resultados' => 'inmediato',
            ]);
            $evaluaciones->agregarPregunta($aula, $evaluacion, $docente['user'], [
                'tipo' => 'verdadero_falso', 'enunciado' => 'Pregunta calendario', 'modo_calificacion' => 'automatica', 'puntos_maximos' => 5,
                'opciones' => [['texto' => 'Verdadero', 'es_correcta' => true], ['texto' => 'Falso', 'es_correcta' => false]],
            ]);
            $evaluaciones->publicar($aula, $evaluacion);
        }
        $sesion = $this->app->make(\App\Services\Campus\Asistencia\GestionarAsistenciaCampusService::class)->crearSesion($aula, $docente['user'], [
            'inicio_at' => '2031-06-18 08:00:00', 'fin_at' => '2031-06-18 09:00:00', 'observaciones' => 'Sesión de calendario',
        ]);

        $this->get(route('campus.calendario', ['mes' => '2031-06']))->assertOk()->assertSee('Tarea privada calendario')->assertSee('Examen de calendario')->assertDontSee('Actividad fuera de agenda')
            ->assertDontSee('Sesión de calendario')->assertDontSee('value="sesion"', false)
            ->assertDontSee('data-asignaciones-pendientes', false)->assertSee('data-calendario-proximo', false);
        $this->connection->flushQueryLog();
        $this->connection->enableQueryLog();
        $this->autenticarCampus($estudiante['user'])->get(route('campus.calendario', ['mes' => '2031-06']))
            ->assertOk()->assertSee('Tarea de calendario')->assertSee('Quiz de calendario')->assertDontSee('Sesión de calendario')->assertDontSee('Tarea privada calendario')->assertDontSee('Actividad fuera de agenda')
            ->assertSee('data-asignaciones-pendientes="3"', false)->assertSee('data-calendario-proximo', false)
            ->assertSee('campus-calendar-legend')->assertDontSee('value="sesion"', false);
        $consultas = collect($this->connection->getQueryLog())->pluck('query');
        $this->connection->disableQueryLog();
        foreach (['aula_tareas', 'aula_evaluaciones'] as $tabla) {
            $this->assertCount(1, $consultas->filter(fn ($sql) => str_contains($sql, 'from `'.$tabla.'`')));
        }
        $this->assertFalse($consultas->contains(fn ($sql) => str_contains($sql, 'aula_sesiones_clase')));
        $this->getJson(route('campus.calendario', ['tipo' => 'sesion']))->assertUnprocessable()->assertJsonValidationErrors('tipo');
        $this->get(route('campus.calendario', ['mes' => '2031-06', 'tipo' => 'quiz', 'aula' => $aula->id]))
            ->assertOk()->assertSee('Quiz de calendario')->assertDontSee('Tarea de calendario')
            ->assertSee('data-asignaciones-pendientes="3"', false);
        $this->get(route('campus.calendario', ['mes' => '2031-06', 'tipo' => 'examen']))
            ->assertOk()->assertSee('Examen de calendario')->assertDontSee('Quiz de calendario')->assertDontSee('Tarea de calendario');
        $this->get(route('campus.calendario', ['mes' => '2031-06', 'tipo' => 'tarea']))
            ->assertOk()->assertSee('Tarea de calendario')->assertDontSee('Quiz de calendario')->assertDontSee('Sesión de calendario');
        $this->get(route('campus.calendario', ['mes' => '2031-06', 'aula' => 999999]))->assertForbidden();
        $this->assertSame($matricula, $sesion->asistencias()->value('matricula_id'));
        $this->get(route('campus.inicio'))->assertOk()->assertSee('Quiz de calendario')
            ->assertDontSee('Actividad fuera de agenda')->assertDontSee('Sesión de calendario');
        Carbon::setTestNow('2031-06-20 11:00:00');
        $this->get(route('campus.asignaciones'))->assertOk()->assertSee('data-asignaciones-pendientes="4"', false);
        Carbon::setTestNow('2031-06-23 10:00:00');
        $this->get(route('campus.calendario'))->assertOk()->assertDontSee('data-calendario-proximo', false)
            ->assertDontSee('data-asignaciones-pendientes', false)->assertSee('No hay eventos próximos');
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

        foreach (['calificaciones', 'asistencia'] as $tipo) {
            $url = route('campus.aulas.reportes.documento', [$aula, $tipo, 'xlsx', 'matricula' => $matriculaId]);
            $this->get(route('campus.aulas.reportes', [$aula, 'tipo'=>$tipo]))->assertOk()->assertSee('Excel');
            if ($tipo === 'asistencia') {
                $this->get(route('campus.aulas.reportes', [$aula, 'tipo'=>'asistencia', 'hasta'=>'2031-06-18']))
                    ->assertOk()->assertDontSee('<td>Presente</td>', false);
            }
            $tmp = tmpfile();
            fwrite($tmp, $this->get($url)->assertOk()->streamedContent());
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open(stream_get_meta_data($tmp)['uri']));
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('=2+2', $xml);
            $this->assertStringNotContainsString('<f>', $xml);
            $this->assertStringNotContainsString('EDMA-2099-9742', $xml);
            $this->assertStringContainsString($tipo === 'asistencia' ? '<v>1</v>' : '<v>8.00</v>', $xml);
            $zip->close();
            fclose($tmp);
            $pdf = $this->get(str_replace('.xlsx', '.pdf', $url))->assertOk()->streamedContent();
            $this->assertStringStartsWith('%PDF-', $pdf);
            preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $partes);
            $texto = collect($partes[1])->map(fn ($parte) => @gzuncompress($parte) ?: $parte)->implode('');
            $this->assertStringContainsString($tipo === 'asistencia' ? 'Presente' : 'Actividad de', $texto);
            $this->assertStringNotContainsString('9742', $texto);
            $this->assertStringContainsString('9741', $texto);
            $this->assertStringContainsString('Docente', $texto);
            $this->get(route('campus.aulas.reportes.documento', [$aula, $tipo, 'pdf', 'matricula'=>-1]))->assertForbidden();
            $this->autenticarCampus($estudiante['user'])->get($url)->assertForbidden();
            $this->autenticarCampus($docente['user']);
        }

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

        $lista = route('campus.aulas.tareas', $aula);
        $this->get($lista)->assertOk()->assertSee('Crear evaluación')->assertSee('Nueva tarea')
            ->assertSee('Tarea privada integrada')->assertSee('Quiz integrado próximo');
        $this->get($lista.'?tipo=evaluacion')->assertOk()->assertDontSee('Tarea integrada próxima')->assertSee('Quiz integrado próximo');
        $this->get(route('campus.asignaciones'))
            ->assertOk()->assertSee('Tarea integrada próxima')->assertSee('Tarea privada integrada')->assertSee('Quiz integrado próximo')
            ->assertSee('En curso');
        $this->get(route('campus.asignaciones', ['aula' => $aulaAjena->id]))->assertForbidden();

        $this->autenticarCampus($estudiante['user'])
            ->get(route('campus.asignaciones'))
            ->assertOk()->assertSee('Tarea integrada próxima')->assertSee('Quiz integrado próximo')->assertSee('Pendiente')
            ->assertSee('data-asignaciones-pendientes="2"', false)->assertSee('data-calendario-proximo', false)
            ->assertDontSee('Tarea privada integrada');
        $this->get(route('campus.aulas.tareas', $aula))->assertOk()->assertSee('Tarea integrada próxima')
            ->assertSee('Quiz integrado próximo')->assertDontSee('Tarea privada integrada')->assertDontSee('Crear evaluación');
        $this->get(route('campus.inicio'))
            ->assertOk()->assertSee('Próximas asignaciones')->assertSee('Tarea integrada próxima')->assertSee('Anuncio integrado reciente')->assertSee(route('campus.aulas.contenidos', $aula).'#anuncio-'.$anuncio->id, false);
        $this->get(route('campus.aulas.contenidos', $aula))->assertOk()->assertSee('id="anuncio-'.$anuncio->id.'"', false);
        $this->get(route('campus.aulas.contenidos', $aulaAjena))->assertForbidden();
        $this->post(route('campus.aulas.tareas.entregar', [$aula, $tarea]), [
            'contenido_texto' => 'Entrega integrada pendiente', 'enviar' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('aula_tarea_entregas', ['matricula_id' => $matriculaId, 'aula_tarea_id' => $tarea->id]);
        $this->get(route('campus.asignaciones'))->assertOk()->assertSee('En revisión')
            ->assertSee('data-asignaciones-pendientes="1"', false);

        $this->autenticarCampus($docente['user'])
            ->get(route('campus.inicio'))
            ->assertOk()->assertSee('Entregas pendientes de revisión')->assertSee('Tarea integrada próxima')
            ->assertSee('data-asignaciones-pendientes="1"', false)
            ->assertSee('Anuncio integrado reciente')->assertSee(route('campus.aulas.contenidos', $aula).'#anuncio-'.$anuncio->id, false);

        $version = \App\Models\AulaTareaEntregaVersion::query()
            ->whereHas('entrega', fn ($query) => $query->where('aula_tarea_id', $tarea->id)->where('matricula_id', $matriculaId))
            ->firstOrFail();
        $revision = route('campus.aulas.tareas.show', [$aula, $tarea, 'version' => $version->id, 'pendientes' => 1]);
        $this->get($revision)->assertOk()->assertSee('Entrega seleccionada')->assertSee('Mostrar todas');
        $this->get(route('campus.aulas.tareas.show', [$aula, $tarea, 'version' => $version->id + 1]))->assertNotFound();
        $this->get(route('campus.aulas.tareas.show', [$aulaAjena, $tarea, 'version' => $version->id]))->assertForbidden();
        $this->put(route('campus.aulas.tareas.calificar', [$aula, $version]), [
            'pendientes' => 1, 'puntos_obtenidos' => 9, 'retroalimentacion' => 'Buen trabajo.', 'motivo' => 'Revisión inicial',
        ])->assertRedirectContains('#intento-'.$version->id);
        $this->get($revision)->assertOk()->assertSee('Entrega seleccionada')->assertSee('Revisada')
            ->assertDontSee('data-asignaciones-pendientes', false);
        $this->get(route('campus.aulas.tareas.show', [$aula, $tarea, 'pendientes' => 1]))->assertOk()->assertDontSee('Entrega integrada pendiente');
        $this->autenticarCampus($estudiante['user'])->get($revision)->assertForbidden();
        $this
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
