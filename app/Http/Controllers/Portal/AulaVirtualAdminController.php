<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AulaContenido;
use App\Models\AulaVirtual;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Matricula;
use App\Models\Nivel;
use App\Models\PeriodoAcademico;
use App\Models\Programa;
use App\Services\Campus\Aulas\GestionarPortadaAulaService;
use App\Services\Campus\Aulas\SincronizarAulasVirtualesService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AulaVirtualAdminController extends Controller
{
    private const ESTADOS = [
        'preparacion' => 'Preparación', 'activa' => 'Activa',
        'cerrada' => 'Cerrada', 'archivada' => 'Archivada',
    ];

    public function index(Request $request): View
    {
        $this->autorizar($request);
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'periodo' => ['nullable', 'integer', 'min:1'],
            'programa' => ['nullable', 'integer', 'min:1'],
            'nivel' => ['nullable', 'integer', 'min:1'],
            'docente' => ['nullable', 'integer', 'min:1'],
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
        ]);

        $conteos = AulaVirtual::query()->selectRaw('estado, COUNT(*) AS total')->groupBy('estado')->pluck('total', 'estado');
        $resumen = ['total' => (int) $conteos->sum()];
        foreach (self::ESTADOS as $estado => $etiqueta) {
            $resumen[$estado] = (int) $conteos->get($estado, 0);
        }

        $aulas = $this->consultaAulas()
            ->when($filtros['estado'] ?? null, fn ($query, $estado) => $query->where('estado', $estado))
            ->whereHas('grupoHistorico', function (Builder $grupo) use ($filtros): void {
                $grupo->when($filtros['periodo'] ?? null, fn ($query, $id) => $query->where('periodo_academico_id', $id))
                    ->when($filtros['nivel'] ?? null, fn ($query, $id) => $query->where('nivel_id', $id))
                    ->when($filtros['programa'] ?? null, fn ($query, $id) => $query->whereHas('nivelHistorico', fn ($nivel) => $nivel->where('programa_id', $id)))
                    ->when($filtros['docente'] ?? null, fn ($query, $id) => $query->whereHas('docentes', fn ($asignacion) => $asignacion->where('docente_id', $id)));

                if (filled($filtros['buscar'] ?? null)) {
                    $termino = '%'.trim($filtros['buscar']).'%';
                    $grupo->where(function ($busqueda) use ($termino): void {
                        $busqueda->where('codigo', 'like', $termino)->orWhere('nombre', 'like', $termino)
                            ->orWhereHas('nivelHistorico', fn ($nivel) => $nivel->where('nombre', 'like', $termino)->orWhere('codigo', 'like', $termino))
                            ->orWhereHas('nivelHistorico.programaHistorico', fn ($programa) => $programa->where('nombre', 'like', $termino)->orWhere('codigo', 'like', $termino))
                            ->orWhereHas('periodoAcademicoHistorico', fn ($periodo) => $periodo->where('nombre', 'like', $termino)->orWhere('codigo', 'like', $termino));
                    });
                }
            })
            ->orderByDesc('id')->paginate(15)->withQueryString();

        $pendientes = Grupo::query()
            ->where(fn ($query) => $query
                ->where(fn ($vigentes) => $vigentes->whereIn('estado', ['planificado', 'activo'])->whereDate('fecha_fin', '>=', now()->toDateString()))
                ->orWhere(fn ($matricula) => $matricula->matriculaHabilitadaCampus()))
            ->whereHas('docentes', fn ($query) => $query->where('activo', true))
            ->whereDoesntHave('aulaVirtual')
            ->with($this->relacionesGrupo())
            ->orderBy('fecha_inicio')->orderBy('id')->paginate(8, ['*'], 'pendientes_page')->withQueryString();
        $gruposElegibles = Grupo::query()->whereKey($pendientes->getCollection()->modelKeys())
            ->where(fn ($query) => $query->preparacionDocenteCampus()->orWhere(fn ($query) => $query->matriculaHabilitadaCampus()))
            ->pluck('id');

        return view('portal.aulas-virtuales.index', [
            'aulas' => $aulas, 'resumen' => $resumen, 'estados' => self::ESTADOS, 'filtros' => $filtros,
            'programas' => Programa::withTrashed()->orderBy('nombre')->get(['id', 'nombre']),
            'niveles' => Nivel::withTrashed()->with('programaHistorico')->orderBy('programa_id')->orderBy('orden')->get(['id', 'programa_id', 'nombre']),
            'periodos' => PeriodoAcademico::withTrashed()->orderByDesc('fecha_inicio')->get(['id', 'nombre']),
            'docentes' => Docente::withTrashed()->with($this->relacionesDocente())->orderBy('codigo_docente')->get(['id', 'empleado_id', 'codigo_docente']),
            'pendientes' => $pendientes, 'gruposElegibles' => $gruposElegibles,
        ]);
    }

    public function show(Request $request, AulaVirtual $aulaVirtual): View
    {
        $this->autorizar($request);
        $aula = $this->consultaAulas()->findOrFail($aulaVirtual->id);
        $conteos = AulaContenido::query()->whereHas('seccion', fn ($query) => $query->where('aula_virtual_id', $aula->id))
            ->whereIn('tipo', ['material', 'tarea', 'evaluacion'])->selectRaw('tipo, COUNT(*) AS total')->groupBy('tipo')->pluck('total', 'tipo');

        $portada = ['nombre' => 'Apariencia predeterminada', 'imagen' => null, 'color' => null];
        if ($aula->portada_clave && isset(GestionarPortadaAulaService::PORTADAS[$aula->portada_clave])) {
            $opcion = GestionarPortadaAulaService::PORTADAS[$aula->portada_clave];
            $portada = ['nombre' => $opcion['nombre'], 'imagen' => asset($opcion['ruta']), 'color' => null];
        } elseif ($aula->portada_color && isset(GestionarPortadaAulaService::COLORES[$aula->portada_color])) {
            $portada = ['nombre' => GestionarPortadaAulaService::COLORES[$aula->portada_color], 'imagen' => null, 'color' => $aula->portada_color];
        } elseif ($aula->portada_archivo_id) {
            $portada['nombre'] = 'Imagen personalizada';
        }

        return view('portal.aulas-virtuales.show', [
            'aula' => $aula, 'estados' => self::ESTADOS, 'conteos' => $conteos, 'portada' => $portada,
        ]);
    }

    public function sincronizar(Request $request, SincronizarAulasVirtualesService $servicio): RedirectResponse
    {
        $this->autorizar($request);
        $resultado = $servicio->ejecutar();

        return redirect()->route('portal.aulas-virtuales.index')->with('success', "Sincronización completada. Aulas creadas: {$resultado['creadas']}. Estados actualizados: {$resultado['actualizadas']}.");
    }

    private function consultaAulas(): Builder
    {
        return AulaVirtual::query()
            ->addSelect(['estudiantes_activos' => Matricula::query()->selectRaw('COUNT(DISTINCT estudiante_id)')
                ->whereColumn('grupo_id', 'aulas_virtuales.grupo_id')->where('estado', 'activa')])
            ->with(['grupoHistorico' => fn ($grupo) => $grupo->with($this->relacionesGrupo())]);
    }

    private function relacionesGrupo(): array
    {
        return [
            'nivelHistorico.programaHistorico', 'periodoAcademicoHistorico',
            'docentes' => fn ($query) => $query->orderByDesc('activo')->orderByDesc('fecha_inicio')->orderByDesc('id')
                ->with(['docente' => fn ($docente) => $docente->withTrashed()->select('id', 'empleado_id', 'codigo_docente')->with($this->relacionesDocente())]),
        ];
    }

    private function relacionesDocente(): array
    {
        return ['empleado' => fn ($empleado) => $empleado->withTrashed()->select('id', 'persona_id')->with([
            'persona' => fn ($persona) => $persona->withTrashed()->select('id', 'primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido'),
        ])];
    }

    private function autorizar(Request $request): void
    {
        $usuario = $request->user('web');
        abort_unless($usuario?->activo && \App\Services\Seguridad\PermisosSesion::permite($usuario, 'Administrador'), 403);
    }
}
