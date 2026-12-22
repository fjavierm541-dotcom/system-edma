@php
    $p = $panelExcepciones;
    $ruta = route($p['prefijo'].'.show', [$aula, $p['actividad']]);
    $seleccion = $p['seleccion'];
    $edicion = $p['edicion'];
    $campos = $p['evaluacion']
        ? ['desde' => 'Disponible desde', 'cierre_efectivo' => 'Cierre efectivo', 'duracion' => 'Duración (minutos)', 'intentos' => 'Intentos']
        : ['desde' => 'Disponible desde', 'limite' => 'Fecha límite', 'cierre_efectivo' => 'Cierre efectivo', 'intentos' => 'Intentos', 'reenvio' => 'Reenvío voluntario'];
    $mostrar = fn ($valor, $campo) => $valor instanceof \Carbon\CarbonInterface
        ? $valor->format('d/m/Y H:i') : (is_bool($valor) ? ($valor ? 'Sí' : 'No') : ($valor ?? (in_array($campo, ['duracion', 'intentos']) ? 'Sin límite' : 'Sin fecha')));
@endphp
<details class="campus-module-panel mt-3" id="excepciones-individuales" @if($seleccion || $p['buscar'] !== '') open @endif>
    <summary class="fw-semibold text-primary"><i class="bi bi-person-gear me-2" aria-hidden="true"></i> Excepciones individuales</summary>
    <p class="text-muted small mt-2">Autoriza condiciones especiales para un estudiante. Las autorizaciones vigentes se acumulan y solo afectan futuros intentos o envíos.</p>
    <form method="GET" action="{{ $ruta }}#excepciones-individuales" class="campus-calendar-filters">
        <label>Buscar estudiante<input class="form-control" name="buscar_excepcion" maxlength="100" value="{{ $p['buscar'] }}" placeholder="Nombre o código EDMA"></label>
        <label>Estudiante
            <select class="form-select" name="matricula_excepcion">
                <option value="">Selecciona un estudiante</option>
                @foreach($p['listado'] as $matriculaExcepcion)
                    @php $vigentes = $p['porMatricula']->get($matriculaExcepcion->id, collect())->whereNull('revocado_at')->count(); @endphp
                    <option value="{{ $matriculaExcepcion->id }}" @selected($seleccion?->id === $matriculaExcepcion->id)>
                        {{ $matriculaExcepcion->estudiante?->codigo_estudiante ?? $matriculaExcepcion->codigo_matricula }} · {{ $matriculaExcepcion->estudiante?->persona?->nombre_completo ?? 'Matrícula histórica' }}{{ $vigentes ? ' ('.$vigentes.' vigente(s))' : '' }}
                    </option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="btn btn-outline-primary">Consultar</button>
    </form>
    @if($p['listado']->isEmpty())
        <p class="small text-muted mt-3">No se encontraron estudiantes con los criterios indicados.</p>
    @endif
    @if($seleccion)
        <h3 class="h5 mt-4">{{ $seleccion->estudiante?->persona?->nombre_completo }}</h3>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th scope="col">Condición</th><th scope="col">General</th><th scope="col">Individual efectiva</th></tr></thead>
                <tbody>
                @foreach($campos as $campo => $etiqueta)
                    <tr><th scope="row">{{ $etiqueta }}</th><td>{{ $mostrar($p['general'][$campo], $campo) }}</td><td class="fw-semibold">{{ $mostrar($p['efectiva'][$campo], $campo) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($p['puedeEditar'])
        <form method="POST" action="{{ route($p['prefijo'].'.excepciones.guardar', [$aula, $p['actividad']]) }}" class="campus-form-grid border rounded p-3 mt-3">
            @csrf
            <input type="hidden" name="matricula_id" value="{{ $seleccion->id }}">
            @if($edicion)<input type="hidden" name="excepcion_id" value="{{ $edicion->id }}">@endif
            <h3 class="h6 campus-form-span">{{ $edicion ? 'Editar autorización' : 'Nueva autorización' }}</h3>
            <label>Intentos adicionales<input class="form-control" type="number" name="intentos_adicionales" min="0" max="65535" value="{{ old('intentos_adicionales', $edicion?->intentos_adicionales ?? 0) }}"></label>
            @if($p['evaluacion'])
                <label>Minutos adicionales<input class="form-control" type="number" name="minutos_adicionales" min="0" max="65535" value="{{ old('minutos_adicionales', $edicion?->minutos_adicionales ?? 0) }}"></label>
                <label>Apertura especial<input class="form-control" type="datetime-local" name="disponible_desde_autorizado" value="{{ old('disponible_desde_autorizado', $edicion?->disponible_desde_autorizado?->format('Y-m-d\TH:i')) }}"></label>
            @else
                <label class="campus-check"><input type="checkbox" name="autoriza_reenvio" value="1" @checked(old('autoriza_reenvio', $edicion?->autoriza_reenvio ?? false))> Autorizar reenvío voluntario</label>
                <label>Fecha límite ampliada<input class="form-control" type="datetime-local" name="fecha_limite_autorizada" value="{{ old('fecha_limite_autorizada', $edicion?->fecha_limite_autorizada?->format('Y-m-d\TH:i')) }}"></label>
                <p class="campus-form-span small text-muted mb-0">Para un reenvío voluntario, autoriza el reenvío y agrega intentos si el límite está agotado. Un cierre especial posterior a la fecha límite permite una entrega tardía.</p>
            @endif
            <label>Cierre especial<input class="form-control" type="datetime-local" name="cierre_autorizado" value="{{ old('cierre_autorizado', $edicion?->cierre_autorizado?->format('Y-m-d\TH:i')) }}"></label>
            <label class="campus-form-span">Motivo de la autorización<textarea class="form-control" name="motivo" required maxlength="2000" rows="2">{{ old('motivo', $edicion?->motivo) }}</textarea></label>
            <div class="campus-form-span d-flex flex-wrap gap-2">
                <button class="campus-sections__submit">{{ $edicion ? 'Guardar sustitución' : 'Autorizar excepción' }}</button>
                @if($edicion)<a class="btn btn-light" href="{{ route($p['prefijo'].'.show', [$aula, $p['actividad'], 'matricula_excepcion' => $seleccion->id]) }}#excepciones-individuales">Cancelar edición</a>@endif
            </div>
        </form>
        @else
            <p class="text-muted small">Consulta histórica de las autorizaciones registradas.</p>
        @endif
        <h3 class="h6 mt-4">Historial de autorizaciones</h3>
        @forelse($p['historial'] as $excepcion)
            <article class="campus-resource-card mb-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge {{ $excepcion->revocado_at ? 'text-bg-secondary' : 'text-bg-success' }}">{{ $excepcion->revocado_at ? 'Retirada' : 'Vigente' }}</span>
                    <small>{{ $excepcion->autorizado_at->format('d/m/Y H:i') }} · {{ $excepcion->autorizadoPor?->persona?->nombre_completo ?? $excepcion->autorizadoPor?->username }}</small>
                </div>
                <p class="mb-1">{{ $excepcion->motivo }}</p>
                <div class="campus-task-meta">
                    @if($excepcion->intentos_adicionales)<span>+{{ $excepcion->intentos_adicionales }} intentos</span>@endif
                    @if($p['evaluacion'])
                        @if($excepcion->minutos_adicionales)<span>+{{ $excepcion->minutos_adicionales }} minutos</span>@endif
                        @if($excepcion->disponible_desde_autorizado)<span>Apertura: {{ $excepcion->disponible_desde_autorizado->format('d/m/Y H:i') }}</span>@endif
                    @else
                        @if($excepcion->autoriza_reenvio)<span>Reenvío autorizado</span>@endif
                        @if($excepcion->fecha_limite_autorizada)<span>Límite: {{ $excepcion->fecha_limite_autorizada->format('d/m/Y H:i') }}</span>@endif
                    @endif
                    @if($excepcion->cierre_autorizado)<span>Cierre: {{ $excepcion->cierre_autorizado->format('d/m/Y H:i') }}</span>@endif
                </div>
                @if($excepcion->revocado_at)
                    <p class="small text-muted">Retirada el {{ $excepcion->revocado_at->format('d/m/Y H:i') }} · {{ $excepcion->revocadoPor?->persona?->nombre_completo ?? $excepcion->revocadoPor?->username }}. {{ $excepcion->motivo_revocacion }}</p>
                @elseif($p['puedeEditar'])
                    <div class="d-flex flex-wrap align-items-start gap-2">
                        <a class="btn btn-sm btn-outline-primary" href="{{ route($p['prefijo'].'.show', [$aula, $p['actividad'], 'matricula_excepcion' => $seleccion->id, 'editar_excepcion' => $excepcion->id]) }}#excepciones-individuales">Editar</a>
                        <details><summary class="btn btn-sm btn-outline-danger">Retirar</summary>
                            <form class="d-flex flex-wrap gap-2 mt-2" method="POST" action="{{ route($p['prefijo'].'.excepciones.revocar', [$aula, $p['actividad'], $excepcion->id]) }}">@csrf @method('PATCH')
                                <input type="hidden" name="matricula_id" value="{{ $seleccion->id }}">
                                <input class="form-control" name="motivo" required maxlength="2000" placeholder="Motivo de retirada" aria-label="Motivo de retirada">
                                <button class="btn btn-danger btn-sm">Confirmar retirada</button>
                            </form>
                        </details>
                    </div>
                @endif
            </article>
        @empty
            <p class="text-muted small">Este estudiante todavía no tiene excepciones.</p>
        @endforelse
    @endif
    @if($p['evaluacion'] && $p['puedeEditar'])
        <p class="small text-muted mt-3">Si se divulgaron las respuestas correctas, se requiere una evaluación distinta de reposición. Las nuevas evaluaciones mantienen la visibilidad del aula.</p>
    @endif
</details>
