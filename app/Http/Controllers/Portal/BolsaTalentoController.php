<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Pais;
use App\Models\PostulacionLaboral;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class BolsaTalentoController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:200'],
            'estado' => ['nullable', Rule::in(array_keys(PostulacionLaboral::ESTADOS))],
            'pais' => ['nullable', 'integer', 'exists:paises,id'],
            'area' => ['nullable', 'string', 'max:150'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ], ['*' => 'Revisa los filtros seleccionados.']);

        $query = PostulacionLaboral::with('paisNacionalidad');
        if ($request->filled('buscar')) {
            $term = $filtros['buscar'];
            $like = '%'.addcslashes($term, '\\%_').'%';
            $documento = '%'.addcslashes(PostulacionLaboral::normalizarDocumento($term), '\\%_').'%';
            $query->where(function ($q) use ($like, $documento) {
                $q->whereRaw("CONCAT(nombres, ' ', apellidos) LIKE ?", [$like])
                    ->orWhere('correo_electronico', 'like', $like)
                    ->orWhere('numero_documento', 'like', $documento);
            });
        }
        if ($request->filled('estado')) {
            $query->where('estado', $filtros['estado']);
        }
        if ($request->filled('pais')) {
            $query->where('pais_nacionalidad_id', $filtros['pais']);
        }
        if ($request->filled('area')) {
            $query->where('area_interes', 'like', '%'.addcslashes($filtros['area'], '\\%_').'%');
        }
        if ($request->filled('fecha')) {
            $query->whereDate('created_at', $filtros['fecha']);
        }

        return response()->view('portal.talento.index', [
            'postulaciones' => $query->latest()->orderByDesc('id')->paginate(15)->withQueryString(),
            'paises' => Pais::ordenados()->get(),
            'estados' => PostulacionLaboral::ESTADOS,
            'filtros' => $filtros,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(int $id)
    {
        return response()->view('portal.talento.show', [
            'perfil' => PostulacionLaboral::with(['paisNacionalidad', 'revisadaPor'])->findOrFail($id),
            'estados' => PostulacionLaboral::ESTADOS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id)
    {
        $datos = $request->validate([
            'estado' => ['required', 'string', Rule::in(array_keys(PostulacionLaboral::ESTADOS))],
            'observaciones_administracion' => ['nullable', 'string', 'max:16000'],
        ], [
            'estado.*' => 'Elija un estado válido.',
            'observaciones_administracion.*' => 'Escriba hasta 16 000 caracteres.',
        ]);

        $perfil = PostulacionLaboral::findOrFail($id);
        $perfil->estado = $datos['estado'];
        if (array_key_exists('observaciones_administracion', $datos)) {
            $perfil->observaciones_administracion = $datos['observaciones_administracion'];
        }
        $perfil->revisada_por = $request->user()->id;
        $perfil->revisada_at = now();
        $perfil->save();

        return redirect()->route('portal.talento.show', $id)->with('success', 'Revisión guardada.');
    }

    public function ver(int $id)
    {
        return $this->cv($id, 'inline');
    }

    public function descargar(int $id)
    {
        return $this->cv($id, 'attachment');
    }

    private function cv(int $id, string $disposition)
    {
        $perfil = PostulacionLaboral::findOrFail($id);
        $disk = Storage::disk('talento');
        $path = $perfil->cv_ruta_archivo;
        abort_unless($perfil->cv_disco === 'talento' && preg_match('/^[a-f0-9-]{36}\.pdf$/D', $path)
            && $disk->exists($path), 404);

        return $disk->response($path, "curriculum-{$id}.pdf", [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "frame-ancestors 'self'",
        ], $disposition);
    }
}
