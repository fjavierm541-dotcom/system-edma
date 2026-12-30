<article class="campus-resource-card campus-task-card" style="min-width:0;overflow-wrap:anywhere">
    <div class="campus-resource-card__title">
        <i class="bi {{ $asignacion['tipo']==='tarea'?'bi-clipboard-check':'bi-ui-checks-grid' }}"></i>
        <div><h3>{{$asignacion['titulo']}}</h3><small>{{$asignacion['tipo_etiqueta']}} · {{$asignacion['aula']}}</small></div>
        <span class="campus-assignment-status campus-assignment-status--{{ $asignacion['estado_visual']['clave'] }}"><i class="bi {{ $asignacion['estado_visual']['icono'] }}" aria-hidden="true"></i> {{ $asignacion['estado_visual']['etiqueta'] }}</span>
    </div>
    <p>{{str($asignacion['descripcion'])->limit(160)}}</p>
    @php $fechas = $asignacion['condiciones']; @endphp
    <div class="campus-task-meta">
        @if($fechas['desde'])<span>{{ isset($asignacion['fechas_adicionales']['Apertura individual']) ? 'Apertura individual' : 'Disponible' }}: {{ $fechas['desde']->format('d/m/Y H:i') }}</span>@endif
        @if($fechas['limite'] ?? null)<span>Fecha límite{{ ($asignacion['individual'] ?? false) && ($asignacion['fechas_adicionales'] ?? []) ? ' individual' : '' }}: {{ $fechas['limite']->format('d/m/Y H:i') }}</span>@endif
        @if($fechas['cierre_efectivo'])<span>Cierre: {{ $fechas['cierre_efectivo']->format('d/m/Y H:i') }}</span>@endif
        @unless($asignacion['fecha'] || $fechas['cierre_efectivo'])<span>Sin fecha definida</span>@endunless
        @if(($es_docente ?? false) && $asignacion['estado'] === 'publicado')<span>Publicada</span>@endif
        @isset($tarea)<span>{{ $tarea->actividad->puntos_maximos === null ? 'Práctica sin puntos' : number_format((float) $tarea->actividad->puntos_maximos, 2).' puntos' }}</span>@endisset
    </div>
    @if($asignacion['individual'] ?? false)
        <span class="badge text-bg-primary mb-2">Condiciones individuales</span>
    @endif
    <a class="campus-resource-link" href="{{$asignacion['url']}}">{{ $asignacion['accion'] }} <i class="bi bi-arrow-right"></i></a>
    @isset($tarea)
        @include('campus.aulas.tareas.acciones')
    @endisset
</article>
