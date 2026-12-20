<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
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

    public function inicio(Request $request): View
    {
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
