@forelse($asignaciones as $asignacion)
    <div>
        <strong>{{ $asignacion->docente?->empleado?->persona?->nombre_completo ?: 'Docente histórico' }}</strong>
        @if(!$asignacion->activo)<small class="text-muted d-block">Asignación histórica</small>@endif
    </div>
@empty
    <span class="text-muted">Sin docente asignado</span>
@endforelse
