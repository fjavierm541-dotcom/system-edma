<?php

namespace Tests\Feature;

use App\Http\Requests\GuardarCalificacionesGrupoRequest;
use App\Http\Requests\RectificarCalificacionRequest;
use App\Models\AulaCalificacion;
use App\Models\CalificacionFinal;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\HistorialCambioGrupoMatricula;
use App\Models\HistorialEstadoMatricula;
use App\Services\Calificaciones\GuardarBorradoresCalificacionesService;
use App\Services\Calificaciones\RectificarCalificacionService;
use App\Services\Matriculas\CambiarGrupoMatriculaService;
use App\Services\Matriculas\CrearMatriculaService;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CampusCorreccionesH01H02Test extends TestCase
{
    private ?Connection $testingConnection = null;

    private array $initialCounts = [];

    private bool $transactionStarted = false;

    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep the connection guard ahead of every fixture and transaction.
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('.env.testing', $this->app->environmentFile());
        $this->assertFalse($this->app->configurationIsCached());
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('system_edma_testing', config('database.connections.mysql.database'));
        $this->assertSame('edma_testing', config('database.connections.mysql.username'));
        $this->assertEmpty(config('database.connections.mysql.url'));
        $this->assertEmpty(config('database.connections.mysql.read'));
        $this->assertEmpty(config('database.connections.mysql.write'));

        $this->testingConnection = DB::connection();
        $identity = $this->testingConnection->selectOne(
            'SELECT DATABASE() AS db, CURRENT_USER() AS account, @@FOREIGN_KEY_CHECKS AS fk',
            [],
            false
        );
        $this->assertSame('system_edma_testing', $identity->db);
        $this->assertSame('edma_testing@127.0.0.1', $identity->account);
        $this->assertSame(1, (int) $identity->fk);

        $denied = false;
        try {
            $this->testingConnection->select('SELECT 1 FROM system_edma.users LIMIT 0', [], false);
        } catch (QueryException $exception) {
            $denied = in_array((int) ($exception->errorInfo[1] ?? 0), [1044, 1142], true);
        }
        $this->assertTrue($denied, 'La cuenta de pruebas debe tener denegado el acceso a system_edma.');

        $tables = $this->testingConnection->select(
            "SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME",
            [],
            false
        );
        $this->assertCount(82, $tables);
        $this->assertSame(86, $this->testingConnection->table('migrations')->count());
        foreach ($tables as $table) {
            $this->assertSame('InnoDB', $table->engine, $table->name);
            $this->initialCounts[$table->name] = $this->testingConnection->table($table->name)->count();
        }

        $this->assertSame(0, $this->testingConnection->transactionLevel());
        $this->testingConnection->beginTransaction();
        $this->transactionStarted = true;
        Carbon::setTestNow('2031-06-15 12:00:00');
        $this->prefix = 'T' . bin2hex(random_bytes(5));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->transactionStarted) {
                try {
                    $this->assertSame(1, $this->testingConnection->transactionLevel());
                } finally {
                    // Only the dedicated connection and its test transaction are reverted.
                    while ($this->testingConnection->transactionLevel() > 0) {
                        $this->testingConnection->rollBack();
                    }
                }

                foreach ($this->initialCounts as $table => $count) {
                    $this->assertSame($count, $this->testingConnection->table($table)->count(), $table);
                }
            }
        } finally {
            Carbon::setTestNow();
            parent::tearDown();
        }
    }

    public function test_h01_registra_matricula_y_mantiene_historiales_independientes(): void
    {
        $fixture = $this->crearDatosAcademicos();

        $matricula = $this->app->make(CrearMatriculaService::class)->ejecutar(
            $fixture['estudiante'],
            $fixture['grupo']->id,
            $fixture['usuarioEstudiante']
        );

        $this->assertSame(1, $this->testingConnection->transactionLevel());
        $this->assertSame('activa', $matricula->estado);
        $this->assertSame($fixture['grupo']->id, $matricula->grupo_id);
        $this->assertSame(3, $matricula->cuotas()->count());
        $this->assertSame('pagada', $matricula->cuotas()->where('numero_cuota', 1)->firstOrFail()->estado);
        $this->assertSame($matricula->id, (int) $this->testingConnection->table('pagos')
            ->where('id', $fixture['pago'])->value('matricula_id'));

        $this->assertSame(1, $matricula->historialEstados()->count());
        $historial = $matricula->historialEstados()->firstOrFail();
        $this->assertInstanceOf(HistorialEstadoMatricula::class, $historial);
        $this->assertNull($historial->estado_anterior);
        $this->assertSame('activa', $historial->estado_nuevo);
        $this->assertSame($fixture['usuarioEstudiante'], $historial->cambiado_por);
        $this->assertNotNull($historial->cambiado_at);
        $this->assertSame(0, $matricula->historialCambiosGrupo()->count());

        $cambiada = $this->app->make(CambiarGrupoMatriculaService::class)->ejecutar(
            $fixture['estudiante'],
            $fixture['grupoNuevo']->id,
            $fixture['usuarioEstudiante']
        );
        $this->assertSame(1, $this->testingConnection->transactionLevel());
        $this->assertSame($fixture['grupoNuevo']->id, $cambiada->grupo_id);
        $this->assertSame(1, $cambiada->historialEstados()->count());
        $this->assertSame($historial->id, $cambiada->historialEstados()->firstOrFail()->id);
        $this->assertSame(1, $cambiada->historialCambiosGrupo()->count());
        $cambio = $cambiada->historialCambiosGrupo()->firstOrFail();
        $this->assertInstanceOf(HistorialCambioGrupoMatricula::class, $cambio);
        $this->assertSame($fixture['grupo']->id, $cambio->grupo_anterior_id);
        $this->assertSame($fixture['grupoNuevo']->id, $cambio->grupo_nuevo_id);
    }

    public function test_h02_redondeo_registro_rectificacion_e_independencia_campus(): void
    {
        $fixture = $this->crearDatosAcademicos();
        $matricula = $this->app->make(CrearMatriculaService::class)->ejecutar(
            $fixture['estudiante'],
            $fixture['grupo']->id,
            $fixture['usuarioEstudiante']
        );
        $campus = $this->crearCalificacionCampus($fixture['grupo']->id, $matricula->id, $fixture['usuarioDocente']);
        $campusOriginal = $campus->getRawOriginal();
        $historialCampus = $this->testingConnection->table('aula_historial_calificaciones')->count();
        $guardar = $this->app->make(GuardarBorradoresCalificacionesService::class);
        $rectificar = $this->app->make(RectificarCalificacionService::class);
        $reglasGuardar = (new GuardarCalificacionesGrupoRequest())->rules();
        $reglasRectificar = (new RectificarCalificacionRequest())->rules();

        $casos = [
            ['0', '0.00', 'reprobado'],
            ['79.49', '79.00', 'reprobado'],
            ['79.50', '80.00', 'aprobado'],
            ['80.10', '80.00', 'aprobado'],
            ['80.49', '80.00', 'aprobado'],
            ['80.50', '81.00', 'aprobado'],
            ['99.50', '100.00', 'aprobado'],
            ['100', '100.00', 'aprobado'],
        ];

        foreach ($casos as [$entrada, $esperada, $resultado]) {
            $datos = Validator::make($this->datosRegistro($matricula->id, $entrada), $reglasGuardar)->validate();
            $guardar->ejecutar($fixture['docente'], $fixture['grupo'], $datos, $fixture['usuarioDocente']);
            $this->assertSame(1, $this->testingConnection->transactionLevel());
            $calificacion = CalificacionFinal::query()->where('matricula_id', $matricula->id)->firstOrFail();
            $this->assertSame($esperada, $calificacion->nota_final, $entrada);
            $this->assertSame($resultado, $calificacion->resultado, $entrada);
            $this->assertSame('borrador', $calificacion->estado);
            $this->assertSame($campusOriginal, $campus->fresh()->getRawOriginal());
        }

        // Prepare only the synthetic official grade for the real rectification service.
        $calificacion->update(['estado' => 'bloqueada', 'bloqueada_at' => now()]);
        $this->assertSame(0, $calificacion->historial()->count());

        // Alternate results that round to 80 so each rectification is a real change.
        foreach ([0, 1, 2, 6, 3, 5, 4, 7] as $indice) {
            [$entrada, $esperada, $resultado] = $casos[$indice];
            $anterior = $calificacion->nota_final;
            $resultadoAnterior = $calificacion->resultado;
            $datos = Validator::make([
                'tipo_resultado' => 'normal',
                'nota_final' => $entrada,
                'motivo' => 'Rectificación ficticia de prueba funcional.',
            ], $reglasRectificar)->validate();
            $calificacion = $rectificar->ejecutar($calificacion, $datos, $fixture['usuarioAdmin']);
            $this->assertSame(1, $this->testingConnection->transactionLevel());
            $this->assertSame($esperada, $calificacion->nota_final, $entrada);
            $this->assertSame($resultado, $calificacion->resultado, $entrada);
            $this->assertSame('bloqueada', $calificacion->estado);
            $historial = $calificacion->historial()->latest('id')->firstOrFail();
            $this->assertSame($anterior, $historial->nota_anterior);
            $this->assertSame($esperada, $historial->nota_nueva);
            $this->assertSame($resultadoAnterior, $historial->resultado_anterior);
            $this->assertSame($resultado, $historial->resultado_nuevo);
            $this->assertSame($fixture['usuarioAdmin'], $historial->cambiado_por);
            $this->assertSame('Rectificación ficticia de prueba funcional.', $historial->motivo);
            $this->assertSame($campusOriginal, $campus->fresh()->getRawOriginal());
        }

        $this->assertSame(8, $calificacion->historial()->count());
        foreach (['-0.01', '100.01'] as $invalida) {
            // The real FormRequest rules reject out-of-range input before the service is invoked.
            $validarRegistro = Validator::make($this->datosRegistro($matricula->id, $invalida), $reglasGuardar);
            $this->assertTrue($validarRegistro->fails());
            $this->assertTrue($validarRegistro->errors()->has('calificaciones.0.nota_final'));
            $validarRectificacion = Validator::make([
                'tipo_resultado' => 'normal',
                'nota_final' => $invalida,
                'motivo' => 'Rectificación ficticia de prueba funcional.',
            ], $reglasRectificar);
            $this->assertTrue($validarRectificacion->fails());
            $this->assertTrue($validarRectificacion->errors()->has('nota_final'));
        }
        $this->assertSame('100.00', $calificacion->fresh()->nota_final);
        $this->assertSame(8, $calificacion->historial()->count());
        $this->assertSame('37.25', $campus->fresh()->puntos_obtenidos);
        $this->assertSame($campusOriginal, $campus->fresh()->getRawOriginal());
        $this->assertSame($historialCampus, $this->testingConnection->table('aula_historial_calificaciones')->count());
    }

    private function datosRegistro(int $matricula, string $nota): array
    {
        return ['calificaciones' => [[
            'matricula_id' => $matricula,
            'tipo_resultado' => 'normal',
            'nota_final' => $nota,
        ]]];
    }

    private function crearDatosAcademicos(): array
    {
        $programa = $this->insertar('programas', [
            'codigo' => $this->prefix, 'nombre' => 'Programa ficticio de prueba',
        ]);
        $nivel = $this->insertar('niveles', [
            'programa_id' => $programa, 'codigo' => $this->prefix, 'nombre' => 'Nivel de prueba',
            'orden' => 1, 'nota_minima_aprobacion' => '80.00',
        ]);
        $periodo = $this->insertar('periodos_academicos', [
            'codigo' => $this->prefix, 'nombre' => 'Periodo ficticio de prueba',
            'fecha_inicio' => '2031-06-01', 'fecha_fin' => '2031-08-31',
            'fecha_inicio_matricula' => '2031-06-01', 'fecha_fin_matricula' => '2031-06-30',
            'calificaciones_desde' => '2031-06-01 00:00:00', 'calificaciones_hasta' => '2031-08-31 23:59:59',
            'estado' => 'matricula_abierta',
        ]);
        $grupos = [];
        foreach (['A', 'B'] as $letra) {
            $grupos[] = $this->insertar('grupos', [
                'nivel_id' => $nivel, 'periodo_academico_id' => $periodo,
                'codigo' => $this->prefix . $letra, 'nombre' => 'Grupo ficticio ' . $letra,
                'fecha_inicio' => '2031-06-01', 'fecha_fin' => '2031-08-31', 'estado' => 'activo',
            ]);
        }
        $personaEstudiante = $this->insertar('personas', ['primer_nombre' => 'Estudiante', 'primer_apellido' => 'Ficticio']);
        $personaDocente = $this->insertar('personas', ['primer_nombre' => 'Docente', 'primer_apellido' => 'Ficticio']);
        $personaAdmin = $this->insertar('personas', ['primer_nombre' => 'Administrador', 'primer_apellido' => 'Ficticio']);
        $usuarioEstudiante = $this->crearUsuario($personaEstudiante, 'E');
        $usuarioDocente = $this->crearUsuario($personaDocente, 'D');
        $usuarioAdmin = $this->crearUsuario($personaAdmin, 'A');
        $estudiante = $this->insertar('estudiantes', [
            'persona_id' => $personaEstudiante, 'nivel_autorizado_id' => $nivel,
            'codigo_estudiante' => $this->prefix, 'estado' => 'activo',
        ]);
        $empleado = $this->insertar('empleados', [
            'persona_id' => $personaDocente, 'codigo_empleado' => $this->prefix,
            'fecha_ingreso' => '2031-05-01',
        ]);
        $docente = $this->insertar('docentes', [
            'empleado_id' => $empleado, 'codigo_docente' => $this->prefix,
        ]);
        $this->insertar('grupo_docentes', [
            'grupo_id' => $grupos[0], 'docente_id' => $docente,
            'fecha_inicio' => '2031-06-01', 'activo' => true,
        ]);
        $pago = $this->insertar('pagos', [
            'codigo_pago' => $this->prefix, 'estudiante_id' => $estudiante,
            'periodo_academico_id' => $periodo, 'monto_total' => '700.00',
            'metodo_pago' => 'transferencia', 'fecha_pago' => now(),
            'estado' => 'aprobado', 'revisado_por' => $usuarioAdmin, 'revisado_at' => now(),
        ]);

        return [
            'estudiante' => Estudiante::findOrFail($estudiante),
            'docente' => Docente::findOrFail($docente),
            'grupo' => Grupo::findOrFail($grupos[0]),
            'grupoNuevo' => Grupo::findOrFail($grupos[1]),
            'usuarioEstudiante' => $usuarioEstudiante,
            'usuarioDocente' => $usuarioDocente,
            'usuarioAdmin' => $usuarioAdmin,
            'pago' => $pago,
        ];
    }

    private function crearUsuario(int $persona, string $sufijo): int
    {
        return $this->insertar('users', [
            'persona_id' => $persona,
            'username' => $this->prefix . $sufijo,
            'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
    }

    private function crearCalificacionCampus(int $grupo, int $matricula, int $usuario): AulaCalificacion
    {
        $aula = $this->insertar('aulas_virtuales', ['grupo_id' => $grupo, 'estado' => 'activa']);
        $seccion = $this->insertar('aula_secciones', ['aula_virtual_id' => $aula, 'titulo' => 'Prueba']);
        $contenido = $this->insertar('aula_contenidos', [
            'aula_seccion_id' => $seccion, 'tipo' => 'actividad_manual',
            'titulo' => 'Actividad ficticia', 'creado_por' => $usuario,
        ]);
        $actividad = $this->insertar('aula_actividades', [
            'aula_contenido_id' => $contenido, 'categoria' => 'practica', 'puntos_maximos' => '100.00',
        ]);
        $id = $this->insertar('aula_calificaciones', [
            'aula_actividad_id' => $actividad, 'matricula_id' => $matricula,
            'puntos_obtenidos' => '37.25', 'estado' => 'calificada', 'origen_puntuacion' => 'manual',
            'calificada_por' => $usuario, 'calificada_at' => now(),
        ]);
        return AulaCalificacion::findOrFail($id);
    }

    private function insertar(string $tabla, array $atributos): int
    {
        return (int) $this->testingConnection->table($tabla)->insertGetId($atributos);
    }
}
