<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\CambiarPasswordRequest;
use App\Services\Seguridad\SesionInstitucional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CambiarPasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.cambiar-password', [
            'temporal' => $request->user('web')->debe_cambiar_password,
        ]);
    }

    public function update(CambiarPasswordRequest $request, SesionInstitucional $sesiones): RedirectResponse
    {
        $sesiones->cambiarClave('web', $request->validated('password'), $request->validated('current_password'));

        return redirect()->route('portal.inicio')
            ->with('success', 'Su contraseña se actualizó correctamente.');
    }
}
