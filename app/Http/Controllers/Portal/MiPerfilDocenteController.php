<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\FormacionAcademica;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MiPerfilDocenteController extends Controller
{
    public function index(
        Request $request
    ): View {
        $user =
            $request->user();

        abort_unless(
            $user
            && \App\Services\Seguridad\PermisosSesion::permite($user, 'Docente'),
            403
        );

        /*
        |--------------------------------------------------------------------------
        | Persona asociada al usuario
        |--------------------------------------------------------------------------
        */

        $user->load([
            'persona',
        ]);

        $persona =
            $user->persona;

        abort_unless(
            $persona,
            403,
            'No se encontró un expediente personal asociado a tu cuenta.'
        );

        /*
        |--------------------------------------------------------------------------
        | Expediente docente
        |--------------------------------------------------------------------------
        */

        $docente = $persona->empleado?->docente;

        abort_unless(
            $docente,
            403,
            'No se encontró un expediente docente asociado a tu cuenta.'
        );

        /*
        |--------------------------------------------------------------------------
        | Formación académica
        |--------------------------------------------------------------------------
        */

        $formaciones =
            FormacionAcademica::query()
                ->where(
                    'persona_id',
                    $persona->id
                )
                ->where(
                    'estado',
                    'activo'
                )
                ->with([
                    'pais',
                ])
                ->orderByDesc(
                    'es_principal'
                )
                ->orderByDesc(
                    'anio_graduacion'
                )
                ->get();

        /*
        |--------------------------------------------------------------------------
        | Formación principal
        |--------------------------------------------------------------------------
        */

        $formacionPrincipal =
            $formaciones
                ->firstWhere(
                    'es_principal',
                    true
                )
            ?? $formaciones->first();

        return view(
            'portal.docente.perfil',
            [
                'user' =>
                    $user,

                'persona' =>
                    $persona,

                'docente' =>
                    $docente,

                'empleado' =>
                    $docente->empleado,

                'formaciones' =>
                    $formaciones,

                'formacionPrincipal' =>
                    $formacionPrincipal,
            ]
        );
    }
}
