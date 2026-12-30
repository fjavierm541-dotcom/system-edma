@extends('layouts.campus')

@section('title', 'Calificaciones | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar || $puedeCalificar" />

    @if (session('success'))<div class="alert alert-success campus-classroom-alert" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger campus-classroom-alert" role="alert"><strong>No fue posible completar la acción.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="campus-module-panel">
        <div class="campus-sections__heading">
            <div><span class="campus-welcome__eyebrow">Libro interno del Campus</span><h2>Calificaciones</h2><p>Las calificaciones de este espacio no modifican la nota académica oficial.</p></div>
            <div class="campus-inline-actions">
            <a class="btn btn-light" href="{{ route('campus.aulas.reportes', $aula) }}"><i class="bi bi-file-earmark-bar-graph"></i> Reportes</a>
            @if ($puedeGestionar)
                <div class="campus-inline-actions">
                    <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#crearBloque">Nuevo bloque</button>
                    <button class="campus-sections__create" data-bs-toggle="modal" data-bs-target="#crearActividad">Nueva actividad</button>
                </div>
            @endif
            </div>
        </div>

        @if ($puedeGestionar && $bloques->isNotEmpty())
            <div class="campus-block-list" aria-label="Bloques de calificación">
                @foreach ($bloques as $bloque)
                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#editarBloque{{ $bloque->id }}">{{ $bloque->titulo }} <i class="bi bi-pencil"></i></button>
                    <div class="modal fade" id="editarBloque{{ $bloque->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
                        <form method="POST" action="{{ route('campus.aulas.bloques.update', [$aula, $bloque]) }}">@csrf @method('PUT')
                            <div class="modal-header"><h2 class="modal-title">Editar bloque</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body"><label>Título</label><input name="titulo" value="{{ $bloque->titulo }}" maxlength="150" required><label>Descripción</label><textarea name="descripcion" rows="3">{{ $bloque->descripcion }}</textarea></div>
                            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Guardar</button></div>
                        </form>
                    </div></div></div>
                @endforeach
            </div>
        @endif

        @if ($esDocente)
            <div class="campus-gradebook">
                @forelse ($actividades as $actividad)
                    <article class="campus-grade-activity">
                        <header><div><h3>{{ $actividad->contenido->titulo }}</h3><p>{{ $actividad->bloqueCalificacion?->titulo ?? 'Sin bloque' }} · {{ number_format((float) $actividad->puntos_maximos, 2) }} puntos</p></div><span>{{ $actividad->contenido->estado === 'publicado' ? 'Publicada' : 'Borrador' }}</span></header>
                        @if ($actividad->contenido->tipo === 'actividad_manual' && $puedeGestionar)
                            <form method="POST" action="{{ route('campus.aulas.actividades.estado', [$aula, $actividad]) }}" class="campus-inline-actions">
                                @csrf @method('PATCH')<input type="hidden" name="estado" value="{{ $actividad->contenido->estado === 'publicado' ? 'borrador' : 'publicado' }}">
                                <button class="btn btn-sm btn-outline-primary">{{ $actividad->contenido->estado === 'publicado' ? 'Ocultar actividad' : 'Publicar actividad' }}</button>
                            </form>
                        @endif
                        <div class="campus-grade-list" data-libro>
                            @foreach ($matriculas as $matricula)
                                @php $nota = $calificaciones->get($actividad->id.'-'.$matricula->id); @endphp
                                @php
                                    $editable = $puedeCalificar && ($nota || (! $matricula->trashed() && in_array($matricula->estado, ['activa', 'finalizada'], true)));
                                    $requiereMotivo = $nota?->publicada_at || in_array($nota?->origen_puntuacion, ['tarea', 'evaluacion'], true);
                                @endphp
                                <div class="campus-grade-row" data-fila="{{ $matricula->id }}"
                                     data-version="{{ $editable ? \App\Services\Campus\Calificaciones\GestionarCalificacionesCampusService::versionFila($actividad, $matricula->id, $nota) : '' }}">
                                    <strong>{{ $matricula->estudiante?->persona?->nombre_completo ?? 'Estudiante' }} <small class="text-primary" data-modificada hidden>Modificada</small></strong>
                                    <select aria-label="Estado" name="estado" @disabled(!$editable)>
                                        @foreach (['pendiente' => 'Pendiente', 'calificada' => 'Calificada', 'no_entregada' => 'No entregada', 'exonerada' => 'Exonerada'] as $valor => $etiqueta)
                                            <option value="{{ $valor }}" @selected(($nota?->estado ?? 'pendiente') === $valor)>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" aria-label="Puntos" name="puntos_obtenidos" min="0" max="{{ $actividad->puntos_maximos }}" step="0.01" value="{{ $nota?->puntos_obtenidos }}" placeholder="Puntos" @disabled(!$editable)>
                                    <input aria-label="Retroalimentación" name="retroalimentacion" value="{{ $nota?->retroalimentacion }}" placeholder="Observación" @disabled(!$editable)>
                                    @if ($requiereMotivo)
                                        <input name="motivo" aria-label="Motivo de corrección" placeholder="Motivo de corrección" maxlength="2000" @disabled(!$editable)>
                                    @endif
                                    <small class="text-danger text-break" style="grid-column:1/-1" data-error role="alert"></small>
                                </div>
                                @if ($editable)
                                    <form method="POST" @if($nota) action="{{ route('campus.aulas.calificaciones.publicar', [$aula, $nota]) }}" @else hidden @endif class="campus-grade-publish">
                                        @csrf @method('PATCH')<input type="hidden" name="publicar" value="{{ $nota?->publicada_at ? 0 : 1 }}">
                                        <button class="btn btn-sm btn-link">{{ $nota?->publicada_at ? 'Ocultar al estudiante' : 'Publicar al estudiante' }}</button>
                                    </form>
                                @endif
                            @endforeach
                            @if($puedeCalificar && $matriculas->isNotEmpty())
                                <form method="POST" action="{{ route('campus.aulas.calificaciones.lote', [$aula, $actividad]) }}" class="d-flex flex-wrap gap-2 align-items-center justify-content-between p-3 bg-white border-top sticky-bottom" data-guardar>
                                    @csrf @method('PUT')
                                    <span class="small" role="status" data-resumen>Sin cambios pendientes</span>
                                    <button class="btn btn-primary" disabled>Guardar cambios</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="campus-empty-state"><span><i class="bi bi-bar-chart"></i></span><h2>No hay actividades calificables</h2><p>Las actividades y tareas aparecerán aquí.</p></div>
                @endforelse
            </div>
        @else
            @php $matricula = $matriculas->first(); @endphp
            <div class="campus-gradebook">
                @if ($actividades->isEmpty())
                    <div class="campus-empty-state"><h2>Aún no hay calificaciones publicadas</h2><p>Las actividades publicadas aparecerán en este espacio.</p></div>
                @else
                @foreach ($bloques->concat(collect([(object) ['id' => null, 'titulo' => 'Sin bloque']])) as $bloque)
                    @php
                        $delBloque = $actividades->filter(fn ($actividad) => $actividad->aula_bloque_calificacion_id === $bloque->id);
                        $aplicables = $delBloque->filter(function ($actividad) use ($calificaciones, $matricula) {
                            $nota = $matricula ? $calificaciones->get($actividad->id.'-'.$matricula->id) : null;
                            return !$nota || $nota->estado !== 'exonerada';
                        });
                        $obtenidos = $aplicables->sum(fn ($actividad) => (float) ($calificaciones->get($actividad->id.'-'.$matricula->id)?->puntos_obtenidos ?? 0));
                        $maximos = $aplicables->sum(fn ($actividad) => (float) $actividad->puntos_maximos);
                        $provisional = $aplicables->contains(function ($actividad) use ($calificaciones, $matricula) {
                            $nota = $matricula ? $calificaciones->get($actividad->id.'-'.$matricula->id) : null;
                            return !$nota || in_array($nota->estado, ['pendiente', 'no_entregada'], true);
                        });
                    @endphp
                    @if ($delBloque->isNotEmpty())
                        <article class="campus-grade-activity">
                            <header><div><h3>{{ $bloque->titulo }}</h3><p>{{ number_format($obtenidos, 2) }} de {{ number_format($maximos, 2) }} puntos aplicables @if($provisional) · Resultado provisional @endif</p></div></header>
                            @foreach ($delBloque as $actividad)
                                @php $nota = $matricula ? $calificaciones->get($actividad->id.'-'.$matricula->id) : null; @endphp
                                <div class="campus-student-grade">
                                    <div><strong>{{ $actividad->contenido->titulo }}</strong><small>{{ number_format((float) $actividad->puntos_maximos, 2) }} puntos máximos</small></div>
                                    @if (!$nota)<span>Pendiente de publicación</span>
                                    @elseif ($nota->estado === 'exonerada')<span>Exonerada</span>
                                    @elseif ($nota->estado === 'pendiente')<span>Pendiente</span>
                                    @else<span><strong>{{ number_format((float) ($nota->puntos_obtenidos ?? 0), 2) }}</strong> puntos</span>@endif
                                    @if ($nota?->retroalimentacion)<p>{{ $nota->retroalimentacion }}</p>@endif
                                </div>
                            @endforeach
                        </article>
                    @endif
                @endforeach
                @endif
            </div>
        @endif
    </section>

    @if ($puedeGestionar)
        <div class="modal fade" id="crearBloque" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
            <form method="POST" action="{{ route('campus.aulas.bloques.store', $aula) }}">@csrf
                <div class="modal-header"><h2 class="modal-title">Nuevo bloque</h2><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div>
                <div class="modal-body"><label>Título</label><input name="titulo" maxlength="150" required><label>Descripción</label><textarea name="descripcion" rows="3"></textarea></div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Crear bloque</button></div>
            </form>
        </div></div></div>
        <div class="modal fade" id="crearActividad" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
            <form id="crearActividadForm" method="POST" action="{{ route('campus.aulas.actividades.store', [$aula, $secciones->first()?->id]) }}">@csrf
                <div class="modal-header"><h2 class="modal-title">Nueva actividad</h2><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <label>Sección</label><select id="crearActividadSeccion">@foreach($secciones as $seccion)<option value="{{ route('campus.aulas.actividades.store', [$aula, $seccion]) }}">{{ $seccion->titulo }}</option>@endforeach</select>
                    <label>Título</label><input name="titulo" maxlength="200" required><label>Descripción</label><textarea name="descripcion" rows="3"></textarea>
                    <label>Categoría</label><select name="categoria" required><option value="proyecto">Proyecto</option><option value="exposicion">Exposición</option><option value="participacion">Participación</option><option value="practica">Práctica</option><option value="recuperacion">Recuperación</option><option value="reposicion">Reposición</option><option value="otros">Otra</option></select>
                    <label>Nombre de otra categoría</label><input name="categoria_otro" maxlength="100">
                    <label>Puntos máximos</label><input type="number" name="puntos_maximos" min="0.01" step="0.01" required>
                    <label>Bloque opcional</label><select name="aula_bloque_calificacion_id"><option value="">Sin bloque</option>@foreach($bloques as $bloque)<option value="{{ $bloque->id }}">{{ $bloque->titulo }}</option>@endforeach</select>
                    <label>Fecha</label><input type="datetime-local" name="fecha_actividad">
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button class="campus-sections__submit">Crear borrador</button></div>
            </form>
        </div></div></div>
    @endif
@endsection

@push('scripts')
    <script>
        document.getElementById('crearActividadSeccion')?.addEventListener('change', function () {
            document.getElementById('crearActividadForm').action = this.value;
        });
    </script>
@endpush

@if($puedeCalificar)
    @push('scripts')
        @include('campus.aulas.calificaciones-lote')
    @endpush
@endif
