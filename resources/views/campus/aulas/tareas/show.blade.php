@extends('layouts.campus')

@section('title', $tarea->actividad->contenido->titulo.' | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeRevisar" />
    @if (session('success'))<div class="alert alert-success campus-classroom-alert">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger campus-classroom-alert"><strong>No fue posible completar la acción.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="campus-module-panel campus-task-detail">
        <a href="{{ route('campus.aulas.tareas', $aula) }}" class="campus-resource-link d-flex align-items-center gap-1 mb-2"><i class="bi bi-arrow-left"></i> Asignaciones</a>
        <span class="campus-welcome__eyebrow">{{ $tarea->actividad->contenido->seccion->titulo }}</span>
        <h2>{{ $tarea->actividad->contenido->titulo }}</h2>
        <p>{{ $tarea->actividad->contenido->descripcion }}</p>
        <div class="campus-task-meta">
            @if($tarea->disponible_desde)<span>Disponible: {{ $tarea->disponible_desde->format('d/m/Y H:i') }}</span>@endif
            @if($condiciones['limite'])<span>Fecha límite: {{ $condiciones['limite']->format('d/m/Y H:i') }}</span>@endif
            @if($condiciones['cierre_efectivo'])<span>Cierre: {{ $condiciones['cierre_efectivo']->format('d/m/Y H:i') }}</span>@endif
            @if(!$esDocente)<span>Intentos: {{ $condiciones['intentos'] ?? 'Sin límite' }}</span><span>Reenvío: {{ $condiciones['reenvio'] ? 'Permitido' : 'Según autorización' }}</span>@endif
            <span>{{ $tarea->actividad->puntos_maximos !== null ? number_format((float)$tarea->actividad->puntos_maximos, 2).' puntos' : 'Práctica sin puntos' }}</span>
        </div>
        <p><strong>Modalidades:</strong> {{ $tarea->modalidades->pluck('modalidad')->map(fn($m) => str($m)->replace('_', ' ')->title())->implode(', ') }}</p>
        @if(!$esDocente && $condiciones['individual'])<span class="badge text-bg-primary">Condiciones individuales autorizadas</span>@endif
    </section>
    @if($panelExcepciones)
        @include('campus.aulas.excepciones.panel')
    @endif

    @if (!$esDocente)
        <section class="campus-module-panel">
            <h2>Mi entrega</h2>
            @php
                $entrega = $entregas->first();
                $borrador = $entrega?->versiones->firstWhere('estado', 'borrador');
                $modos = $tarea->modalidades->pluck('modalidad');
                $tipos = collect(['documento'=>'Documento', 'imagen'=>'Imagen', 'audio'=>'Audio', 'video'=>'Video'])->only($modos->all());
            @endphp
            @foreach ($entrega?->versiones?->sortBy('numero_intento') ?? [] as $version)
                @continue($puedeEntregar && $version->estado === 'borrador')
                <article class="campus-submission-card text-break"><strong>Intento {{ $version->numero_intento }} · {{ $version->estado === 'enviada' ? 'Enviado' : 'Borrador' }}</strong>
                    @if($version->enviada_at)<small>{{ $version->enviada_at->format('d/m/Y H:i') }} @if($version->fecha_limite_aplicada && $version->enviada_at->gt($version->fecha_limite_aplicada)) · Tardía @endif</small>@endif
                    @if(filled($version->contenido_texto))<p>{{ $version->contenido_texto }}</p>@endif
                    @foreach($version->enlaces as $enlace)<a href="{{ $enlace->url_externa }}" target="_blank" rel="noopener noreferrer">Enlace entregado</a>@endforeach
                    @foreach($version->archivos as $vinculo)<a href="{{ route('campus.aulas.tareas.archivos.descargar', [$aula, $version, $vinculo]) }}"><i class="bi bi-download"></i> {{ $vinculo->archivo->nombre_original }}</a>@endforeach
                    @if($version->calificada_at)<p><strong>{{ $version->puntos_obtenidos !== null ? number_format((float)$version->puntos_obtenidos, 2).' puntos' : 'Revisada' }}</strong> {{ $version->retroalimentacion }}</p>@endif
                    @if($version->devuelta_at)<p class="text-warning"><strong>Devuelta para corregir:</strong> {{ $version->motivo_devolucion }}</p>@endif
                </article>
            @endforeach
            @if($puedeEntregar)
                <form method="POST" action="{{ route('campus.aulas.tareas.entregar', [$aula, $tarea]) }}" enctype="multipart/form-data" class="campus-delivery-form" style="grid-template-columns:minmax(0,1fr)">@csrf
                    <input type="hidden" name="borrador_id" value="{{ $borrador?->id ?? 0 }}">
                    <h3>{{ $borrador ? 'Continuar borrador' : 'Preparar entrega' }}</h3>
                    @if($modos->contains('texto'))
                        <label>Texto de la entrega<textarea name="contenido_texto" rows="5">{{ old('contenido_texto', $borrador?->contenido_texto) }}</textarea></label>
                    @endif
                    @if($modos->contains('enlace'))
                        @foreach($borrador?->enlaces ?? [] as $enlace)
                            <label>Enlace {{ $loop->iteration }}<input required type="url" name="enlaces[{{ $enlace->id }}]" value="{{ old('enlaces.'.$enlace->id, $enlace->url_externa) }}"></label>
                        @endforeach
                        <label>Agregar enlace<input type="url" name="url_externa" value="{{ old('url_externa') }}" placeholder="https://"></label>
                    @endif
                    @if($tipos->isNotEmpty())
                        @foreach($borrador?->archivos ?? [] as $vinculo)
                            <a class="text-break" href="{{ route('campus.aulas.tareas.archivos.descargar', [$aula, $borrador, $vinculo]) }}">Adjunto actual: {{ $vinculo->archivo->nombre_original }}</a>
                        @endforeach
                        @if($borrador?->archivos->isNotEmpty())
                            <label>Al subir un archivo<select class="w-100" name="reemplazar">
                                <option value="">Conservar adjuntos y agregar otro</option>
                                @foreach($borrador->archivos as $vinculo)
                                    <option value="{{ $vinculo->id }}">Reemplazar {{ $vinculo->archivo->nombre_original }}</option>
                                @endforeach
                            </select></label>
                        @endif
                        <label>Tipo de archivo<select name="tipo_archivo">
                            @foreach($tipos as $valor => $nombre)
                                <option value="{{ $valor }}" @selected(old('tipo_archivo') === $valor)>{{ $nombre }}</option>
                            @endforeach
                        </select></label>
                        <label>Archivo<input class="w-100" type="file" name="archivo"></label>
                    @endif
                    <p>Guardar el borrador permite seguir editando. Enviar la entrega consume un intento.</p>
                    <div class="campus-inline-actions flex-wrap"><button class="btn btn-outline-primary" name="enviar" value="0">Guardar borrador</button><button class="btn btn-primary" name="enviar" value="1">Enviar entrega</button></div>
                </form>
            @else
                <p class="campus-section-card__empty">No hay un envío disponible en este momento.</p>
            @endif
        </section>
    @else
        <section class="campus-module-panel">
            <h2 id="entregas">Entregas de estudiantes</h2>
            <a class="btn btn-outline-primary mb-3" href="{{ route('campus.aulas.tareas.show', [$aula, $tarea, 'pendientes' => (int) ! $pendientes]) }}#entregas" aria-pressed="{{ $pendientes ? 'true' : 'false' }}">{{ $pendientes ? 'Mostrar todas' : 'Solo pendientes' }}</a>
            @forelse($entregas as $entrega)
                <article class="campus-submission-card">
                    <h3>{{ $entrega->matricula?->estudiante?->persona?->nombre_completo ?? 'Estudiante' }}</h3>
                    @forelse($entrega->versiones->where('estado', 'enviada')->sortBy('numero_intento') as $version)
                        <div id="intento-{{ $version->id }}" style="scroll-margin-top: 7rem" class="campus-submission-version {{ $seleccion === $version->id ? 'border border-primary rounded p-3' : '' }}">
                            @if($seleccion === $version->id)
                                <span class="badge text-bg-primary text-wrap">Entrega seleccionada · {{ $entrega->matricula?->estudiante?->persona?->nombre_completo }}</span>
                                @if(session('success'))<span role="status">{{ session('success') }}</span>@endif
                            @endif
                            @if(!$version->calificada_at && !$version->devuelta_at)<span class="badge text-bg-warning">Pendiente</span>@elseif($version->devuelta_at)<span>Devuelta</span>@else<span>Revisada</span>@endif
                            <strong>Intento {{ $version->numero_intento }}</strong><small>{{ $version->enviada_at?->format('d/m/Y H:i') }}</small>
                            @if($version->contenido_texto)<p>{{ $version->contenido_texto }}</p>@endif
                            @foreach($version->enlaces as $enlace)<a href="{{ $enlace->url_externa }}" target="_blank" rel="noopener noreferrer">Abrir enlace</a>@endforeach
                            @foreach($version->archivos as $vinculo)<a href="{{ route('campus.aulas.tareas.archivos.descargar', [$aula, $version, $vinculo]) }}"><i class="bi bi-download"></i> {{ $vinculo->archivo->nombre_original }}</a>@endforeach
                            @if($puedeRevisar)
                                <form method="POST" action="{{ route('campus.aulas.tareas.calificar', [$aula, $version]) }}" class="campus-grade-row" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr))">@csrf<input type="hidden" name="pendientes" value="{{ (int) $pendientes }}"> @method('PUT')
                                    @if($tarea->actividad->puntos_maximos !== null)<input type="number" name="puntos_obtenidos" min="0" max="{{ $tarea->actividad->puntos_maximos }}" step="0.01" value="{{ $version->puntos_obtenidos }}" placeholder="Puntos">@endif
                                    <input name="retroalimentacion" value="{{ $version->retroalimentacion }}" placeholder="Retroalimentación">
                                    @if($version->calificada_at)<input name="motivo" placeholder="Motivo de corrección">@endif
                                    <button class="btn btn-sm btn-primary">Guardar revisión</button>
                                </form>
                                @unless($version->devuelta_at)<form method="POST" action="{{ route('campus.aulas.tareas.devolver', [$aula, $version]) }}" class="campus-inline-actions">@csrf @method('PATCH')<input type="hidden" name="pendientes" value="{{ (int) $pendientes }}"><input name="motivo" required placeholder="Motivo para devolver"><button class="btn btn-sm btn-outline-warning">Devolver para corregir</button></form>@endunless
                            @endif
                        </div>
                    @empty<p>Sin intentos enviados.</p>@endforelse
                </article>
            @empty<div class="campus-empty-state"><h2>{{ $pendientes ? 'Sin entregas pendientes' : 'Aún no hay entregas' }}</h2></div>@endforelse
        </section>
    @endif
@endsection
