<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreGrupoDocenteRequest;
use App\Http\Requests\UpdateGrupoDocenteRequest;
use App\Models\Grupo;
use App\Models\GrupoDocente;
use App\Services\Campus\Aulas\CrearAulaVirtualService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class GrupoDocenteController extends Controller
{
    public function __construct(private readonly CrearAulaVirtualService $crearAula) {}

    public function store(
        StoreGrupoDocenteRequest $request,
        Grupo $grupo
    ): RedirectResponse {
        DB::transaction(function () use ($grupo, $request): void {
            $grupo = Grupo::query()->lockForUpdate()->findOrFail($grupo->id);
            $grupo->docentes()->create($request->validated());
            $this->crearAula->ejecutar($grupo);
        }, 3);

        return back()->with(
            'success',
            'El docente fue asignado correctamente al grupo.'
        );
    }

    public function update(
        UpdateGrupoDocenteRequest $request,
        Grupo $grupo,
        GrupoDocente $grupoDocente
    ): RedirectResponse {
        if (
            $grupoDocente->grupo_id
            !== $grupo->id
        ) {
            abort(404);
        }

        DB::transaction(function () use ($grupo, $grupoDocente, $request): void {
            $grupo = Grupo::query()->lockForUpdate()->findOrFail($grupo->id);
            $grupoDocente->update($request->validated());
            if ($grupoDocente->activo) {
                $this->crearAula->ejecutar($grupo);
            }
        }, 3);

        return back()->with(
            'success',
            'La asignación docente fue actualizada correctamente.'
        );
    }

    public function cambiarEstado(
        Grupo $grupo,
        GrupoDocente $grupoDocente
    ): RedirectResponse {
        if (
            $grupoDocente->grupo_id
            !== $grupo->id
        ) {
            abort(404);
        }

        /*
        |--------------------------------------------------------------------------
        | Reactivar asignación
        |--------------------------------------------------------------------------
        */

        if (!$grupoDocente->activo) {

            $existePrincipalActivo =
                GrupoDocente::query()
                    ->where(
                        'grupo_id',
                        $grupo->id
                    )
                    ->where(
                        'tipo_asignacion',
                        'principal'
                    )
                    ->where(
                        'activo',
                        true
                    )
                    ->where(
                        'id',
                        '!=',
                        $grupoDocente->id
                    )
                    ->exists();

            if ($existePrincipalActivo) {
                return back()->with(
                    'error',
                    'El grupo ya tiene un docente principal activo. Finalice esa asignación antes de reactivar esta.'
                );
            }

            DB::transaction(function () use ($grupo, $grupoDocente): void {
                $grupo = Grupo::query()->lockForUpdate()->findOrFail($grupo->id);
                $grupoDocente->update(['activo' => true, 'fecha_fin' => null]);
                $this->crearAula->ejecutar($grupo);
            }, 3);

            return back()->with(
                'success',
                'La asignación docente fue activada correctamente.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Finalizar asignación
        |--------------------------------------------------------------------------
        */

        $grupoDocente->update([
            'activo' => false,
            'fecha_fin' =>
                max($grupoDocente->fecha_inicio->toDateString(), min(
                    now()->toDateString(),
                    $grupo->fecha_fin->format('Y-m-d')
                )),
        ]);

        return back()->with(
            'success',
            'La asignación docente fue finalizada correctamente.'
        );
    }
}
