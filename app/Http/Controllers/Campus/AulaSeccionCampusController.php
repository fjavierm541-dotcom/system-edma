<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Http\Requests\Campus\CambiarEstadoAulaSeccionRequest;
use App\Http\Requests\Campus\ReordenarAulaSeccionesRequest;
use App\Http\Requests\Campus\StoreAulaSeccionRequest;
use App\Http\Requests\Campus\UpdateAulaSeccionRequest;
use App\Models\AulaSeccion;
use App\Models\AulaVirtual;
use App\Services\Campus\Secciones\GestionarSeccionesAulaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AulaSeccionCampusController extends Controller
{
    public function store(
        StoreAulaSeccionRequest $request,
        AulaVirtual $aulaVirtual,
        GestionarSeccionesAulaService $servicio
    ): RedirectResponse {
        $this->autorizar($request, $aulaVirtual);
        $servicio->crear($aulaVirtual, $request->validated());

        return back()->with('success', 'La sección fue creada correctamente.');
    }

    public function update(
        UpdateAulaSeccionRequest $request,
        AulaVirtual $aulaVirtual,
        AulaSeccion $aulaSeccion,
        GestionarSeccionesAulaService $servicio
    ): RedirectResponse {
        $this->autorizar($request, $aulaVirtual);
        $this->asegurarPertenencia($aulaVirtual, $aulaSeccion);
        $servicio->actualizar($aulaVirtual, $aulaSeccion, $request->validated());

        return back()->with('success', 'La sección fue actualizada correctamente.');
    }

    public function cambiarEstado(
        CambiarEstadoAulaSeccionRequest $request,
        AulaVirtual $aulaVirtual,
        AulaSeccion $aulaSeccion,
        GestionarSeccionesAulaService $servicio
    ): RedirectResponse {
        $this->autorizar($request, $aulaVirtual);
        $this->asegurarPertenencia($aulaVirtual, $aulaSeccion);
        $servicio->cambiarEstado($aulaVirtual, $aulaSeccion, $request->validated('estado'));

        return back()->with('success', 'La visibilidad de la sección fue actualizada.');
    }

    public function reordenar(
        ReordenarAulaSeccionesRequest $request,
        AulaVirtual $aulaVirtual,
        GestionarSeccionesAulaService $servicio
    ): RedirectResponse {
        $this->autorizar($request, $aulaVirtual);
        $servicio->reordenar($aulaVirtual, $request->validated('secciones'));

        return back()->with('success', 'El orden de las secciones fue actualizado.');
    }

    public function destroy(
        Request $request,
        AulaVirtual $aulaVirtual,
        AulaSeccion $aulaSeccion,
        GestionarSeccionesAulaService $servicio
    ): RedirectResponse {
        $this->autorizar($request, $aulaVirtual);
        $this->asegurarPertenencia($aulaVirtual, $aulaSeccion);
        $servicio->eliminar($aulaVirtual, $aulaSeccion);

        return back()->with('success', 'La sección fue eliminada correctamente.');
    }

    private function autorizar(Request $request, AulaVirtual $aula): void
    {
        $user = $request->user('campus');
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('manageSections', $aula);
    }

    private function asegurarPertenencia(AulaVirtual $aula, AulaSeccion $seccion): void
    {
        abort_unless((int) $seccion->aula_virtual_id === (int) $aula->id, 404);
    }
}
