<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\AulaVirtual;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;
use App\Services\Campus\Aulas\ImportarContenidoAulaService;
use App\Services\Campus\Aulas\ObtenerAulasAutorizadasCampusService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ImportarContenidoCampusController extends Controller
{
    public function index(Request $request, AulaVirtual $aulaVirtual, ObtenerAulasAutorizadasCampusService $aulas, AutorizarAulaVirtualService $autorizacion, ImportarContenidoAulaService $importar): View
    {
        $actor = $request->user('campus');
        Gate::forUser($actor)->authorize('manageSections', $aulaVirtual);
        $datos = $request->validate(['buscar' => ['nullable', 'string', 'max:100'], 'origen' => ['nullable', 'integer']]);
        $buscar = trim($datos['buscar'] ?? '');
        $origenes = $aulas->ejecutar($actor)->filter(function (AulaVirtual $aula) use ($actor, $aulaVirtual, $autorizacion, $buscar) {
            if ($aula->id === $aulaVirtual->id || ! $autorizacion->puedeVerComoDocente($actor, $aula)) {
                return false;
            }
            $grupo = $aula->grupoHistorico;
            $texto = implode(' ', [$grupo?->nombre, $grupo?->codigo, $grupo?->nivelHistorico?->nombre, $grupo?->nivelHistorico?->programaHistorico?->nombre, $grupo?->periodoAcademicoHistorico?->nombre]);
            return $buscar === '' || Str::contains(Str::lower($texto), Str::lower($buscar));
        });

        $origen = null;
        $token = null;
        if (isset($datos['origen'])) {
            $origen = AulaVirtual::query()->findOrFail($datos['origen']);
            $importar->autorizar($actor, $aulaVirtual, $origen);
            $origen->load([
                'grupoHistorico.nivelHistorico.programaHistorico', 'grupoHistorico.periodoAcademicoHistorico',
                'secciones' => fn ($query) => $query->orderBy('orden')->orderBy('id'),
                'secciones.contenidos' => fn ($query) => $query->orderBy('orden')->orderBy('id'),
                'secciones.contenidos.actividad.bloqueCalificacion',
                'bloquesCalificacion' => fn ($query) => $query->orderBy('orden')->orderBy('id'),
            ]);
            $token = Crypt::encryptString(json_encode([
                'usuario' => $actor->id, 'destino' => $aulaVirtual->id, 'origen' => $origen->id,
                'vence' => now()->addHours(2)->timestamp, 'nonce' => (string) Str::uuid(),
            ], JSON_THROW_ON_ERROR));
        }

        $aulaVirtual->load(['grupoHistorico.nivelHistorico.programaHistorico', 'grupoHistorico.periodoAcademicoHistorico']);
        return view('campus.aulas.importar', [
            'aula' => $aulaVirtual, 'origenes' => $origenes, 'origen' => $origen,
            'buscar' => $buscar, 'token' => $token, 'tipos' => ImportarContenidoAulaService::TIPOS,
        ]);
    }

    public function resumen(Request $request, AulaVirtual $aulaVirtual, ImportarContenidoAulaService $importar): JsonResponse
    {
        [$actor, $origen, $datos] = $this->validarSeleccion($request, $aulaVirtual, $importar);

        return response()->json($importar->resumen($actor, $aulaVirtual, $origen, $datos))
            ->header('Cache-Control', 'private, no-store');
    }

    private function validarSeleccion(Request $request, AulaVirtual $aulaVirtual, ImportarContenidoAulaService $importar): array
    {
        $actor = $request->user('campus');
        Gate::forUser($actor)->authorize('manageSections', $aulaVirtual);
        $datos = $request->validate([
            'origen' => ['required', 'integer'], 'token' => ['required', 'string', 'max:2048'],
            'firma' => ['nullable', 'string', 'size:64'],
            'todo' => ['sometimes', 'boolean'],
            'secciones' => ['sometimes', 'array'], 'secciones.*' => ['integer', 'distinct'],
            'contenidos' => ['sometimes', 'array'], 'contenidos.*' => ['integer', 'distinct'],
            'bloques' => ['sometimes', 'array'], 'bloques.*' => ['integer', 'distinct'],
            'tipos' => ['sometimes', 'array'], 'tipos.*' => [Rule::in(array_keys(ImportarContenidoAulaService::TIPOS)), 'distinct'],
        ]);
        $origen = AulaVirtual::query()->findOrFail($datos['origen']);
        $importar->autorizar($actor, $aulaVirtual, $origen);
        try {
            $token = json_decode(Crypt::decryptString($datos['token']), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException $e) {
            throw ValidationException::withMessages(['contenidos' => 'Actualiza la previsualización para confirmar la importación.']);
        }
        abort_unless(($token['usuario'] ?? null) === $actor->id && ($token['destino'] ?? null) === $aulaVirtual->id && ($token['origen'] ?? null) === $origen->id, 403);
        if (($token['vence'] ?? 0) < now()->timestamp) {
            throw ValidationException::withMessages(['contenidos' => 'La previsualización ha caducado. Vuelve a seleccionar el contenido.']);
        }
        return [$actor, $origen, $datos, $token];
    }

    public function store(Request $request, AulaVirtual $aulaVirtual, ImportarContenidoAulaService $importar): RedirectResponse
    {
        [$actor, $origen, $datos, $token] = $this->validarSeleccion($request, $aulaVirtual, $importar);
        $resultado = $importar->ejecutar($actor, $aulaVirtual, $origen, $datos, 'campus:importar:'.$token['nonce']);

        return redirect()->route('campus.aulas.contenidos', $aulaVirtual)->with('success', $resultado
            ? "Importación completada. {$resultado['contenidos']} contenidos, {$resultado['secciones']} secciones nuevas, {$resultado['bloques']} bloques y {$resultado['archivos']} archivos. Revisa los borradores y sus fechas antes de publicar."
            : 'Esta importación ya fue procesada. Los contenidos están disponibles en el aula.');
    }
}
