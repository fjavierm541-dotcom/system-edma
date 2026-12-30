<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InicioPortalController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $inicio = $request->attributes->get('portal.inicio');
        abort_unless($inicio, 403);

        return redirect()->route($inicio);
    }
}
