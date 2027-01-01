<?php

namespace App\Http\Controllers\Campus\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\CambiarPasswordRequest;
use App\Services\Seguridad\SesionInstitucional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CambiarPasswordCampusController extends Controller
{
    public function edit(Request $request): View
    {
        return view('campus.auth.cambiar-password', [
            'temporal' => $request->user('campus')->debe_cambiar_password,
        ]);
    }

    public function update(CambiarPasswordRequest $request, SesionInstitucional $sesiones): RedirectResponse
    {
        $sesiones->cambiarClave('campus', $request->validated('password'), $request->validated('current_password'));

        return redirect()->route('campus.inicio')
            ->with('success', 'Su contraseña se actualizó correctamente.');
    }
}
