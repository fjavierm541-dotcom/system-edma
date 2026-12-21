<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Services\Campus\Docentes\ObtenerDashboardDocenteService;
use App\Services\Campus\Estudiantes\ObtenerDashboardEstudianteService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InicioCampusController extends Controller
{
    /**
     * Secciones provisionales disponibles durante la validacion del layout.
     * No consultan ni exponen informacion academica.
     *
     * @var array<string, array{titulo: string, descripcion: string, icono: string}>
     */
    private const SECCIONES = [
        'inicio' => [
            'titulo' => 'Inicio',
            'descripcion' => 'Punto de entrada al entorno de aprendizaje de EDMA.',
            'icono' => 'bi-house-door',
        ],
        'aulas' => [
            'titulo' => 'Mis aulas',
            'descripcion' => 'El acceso a las aulas se habilitará en una siguiente etapa.',
            'icono' => 'bi-journal-bookmark',
        ],
        'asignaciones' => [
            'titulo' => 'Asignaciones',
            'descripcion' => 'Las tareas y evaluaciones se incorporarán en una siguiente etapa.',
            'icono' => 'bi-clipboard-check',
        ],
        'calendario' => [
            'titulo' => 'Calendario',
            'descripcion' => 'La agenda académica se incorporará en una siguiente etapa.',
            'icono' => 'bi-calendar3',
        ],
    ];

    public function inicio(
        Request $request,
        ObtenerDashboardDocenteService $dashboardDocente,
        ObtenerDashboardEstudianteService $dashboardEstudiante
    ): View {
        $user = $request->user('campus');
        abort_unless($user, 403);

        if ($user->tieneRolActivo('Docente')) {
            $user->loadMissing('persona');

            return view('campus.docente.inicio', [
                'usuario' => $user,
                ...$dashboardDocente->ejecutar($user),
            ]);
        }

        if ($user->tieneRolActivo('Estudiante')) {
            $user->loadMissing('persona');
            $nombres = collect([
                $user->persona?->primer_nombre,
                $user->persona?->segundo_nombre,
            ])->filter()->implode(' ');

            return view('campus.estudiante.inicio', [
                'usuario' => $user,
                'nombres' => $nombres ?: 'estudiante',
                'aulas' => $dashboardEstudiante->ejecutar($user),
            ]);
        }

        return $this->mostrar($request, 'inicio');
    }

    public function aulas(Request $request): View
    {
        return $this->mostrar($request, 'aulas');
    }

    public function asignaciones(Request $request): View
    {
        return $this->mostrar($request, 'asignaciones');
    }

    public function calendario(Request $request): View
    {
        return $this->mostrar($request, 'calendario');
    }

    private function mostrar(Request $request, string $seccion): View
    {
        abort_unless($request->user('campus'), 403);

        abort_unless(array_key_exists($seccion, self::SECCIONES), 404);

        return view('campus.inicio', [
            'seccion' => $seccion,
            'contenido' => self::SECCIONES[$seccion],
        ]);
    }
}
