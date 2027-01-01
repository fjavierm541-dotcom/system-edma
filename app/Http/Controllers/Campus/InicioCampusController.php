<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Services\Campus\Docentes\ObtenerDashboardDocenteService;
use App\Services\Campus\Estudiantes\ObtenerDashboardEstudianteService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InicioCampusController extends Controller
{
    public function inicio(
        Request $request,
        ObtenerDashboardDocenteService $dashboardDocente,
        ObtenerDashboardEstudianteService $dashboardEstudiante
    ): View {
        $user = $request->user('campus');
        abort_unless($user, 403);

        if (\App\Services\Seguridad\PermisosSesion::permite($user, 'Docente', 'campus')) {
            $user->loadMissing('persona');

            return view('campus.docente.inicio', [
                'usuario' => $user,
                ...$dashboardDocente->ejecutar($user),
            ]);
        }

        if (\App\Services\Seguridad\PermisosSesion::permite($user, 'Estudiante', 'campus')) {
            $user->loadMissing('persona');
            $nombres = collect([
                $user->persona?->primer_nombre,
                $user->persona?->segundo_nombre,
            ])->filter()->implode(' ');

            return view('campus.estudiante.inicio', [
                'usuario' => $user,
                'nombres' => $nombres ?: 'estudiante',
                ...$dashboardEstudiante->ejecutar($user),
            ]);
        }

        abort(403);
    }
}
