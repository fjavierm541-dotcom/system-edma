@extends('layouts.campus')

@section('title', $evaluacion->actividad->contenido->titulo.' | Campus EDMA')

@section('content')
    <x-campus.aula-encabezado :aula="$aula" :pagina="$paginaAula" :puede-gestionar="$puedeGestionar" />

    @if(session('success'))
        <div class="alert alert-success campus-classroom-alert" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> {{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger campus-classroom-alert" role="alert"><strong>No fue posible completar la acción.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section class="campus-evaluation-overview" aria-labelledby="evaluation-title">
        <div class="campus-evaluation-overview__main">
            <span class="campus-evaluation-overview__type">{{ str($evaluacion->actividad->categoria)->replace('_', ' ')->title() }}</span>
            <h1 id="evaluation-title">{{ $evaluacion->actividad->contenido->titulo }}</h1>
            <p>{{ $evaluacion->actividad->contenido->descripcion ?: 'Lee la información de la evaluación antes de comenzar.' }}</p>
        </div>
        <a class="btn btn-light" href="{{ route('campus.aulas.evaluaciones', $aula) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a evaluaciones</a>
    </section>

    <div class="campus-evaluation-facts" aria-label="Resumen de la evaluación">
        <div><i class="bi bi-list-check" aria-hidden="true"></i><span><strong>{{ $evaluacion->preguntas->count() }}</strong> preguntas</span></div>
        <div><i class="bi bi-award" aria-hidden="true"></i><span><strong>{{ number_format((float) $evaluacion->actividad->puntos_maximos, 2) }}</strong> puntos</span></div>
        <div><i class="bi bi-clock" aria-hidden="true"></i><span><strong>{{ $condiciones['duracion'] ? $condiciones['duracion'].' min' : 'Sin duración fija' }}</strong></span></div>
        <div><i class="bi bi-arrow-repeat" aria-hidden="true"></i><span><strong>{{ $condiciones['intentos'] ?? 'Sin límite' }}</strong> intentos</span></div>
    </div>
    @if($panelExcepciones)
        @include('campus.aulas.excepciones.panel')
    @endif

    @if($esDocente)
        <div class="campus-evaluation-layout">
            <section class="campus-module-panel" aria-labelledby="questions-title">
                <div class="campus-sections__heading">
                    <div><span class="campus-welcome__eyebrow">Configuración docente</span><h2 id="questions-title">Preguntas</h2><p>La suma de puntos debe coincidir con el máximo antes de publicar.</p></div>
                </div>

                <div class="campus-evaluation-question-list">
                    @forelse($evaluacion->preguntas->sortBy('orden') as $pregunta)
                        @php
                            $version = $pregunta->preguntaVersion;
                        @endphp
                        <article class="campus-evaluation-question-summary">
                            <span class="campus-evaluation-question-summary__number">{{ $pregunta->orden }}</span>
                            <div>
                                <div class="campus-evaluation-question-summary__meta"><span>{{ str($version->tipo)->replace('_', ' ')->title() }}</span><span>{{ number_format((float) $pregunta->puntos_maximos, 2) }} puntos</span><span>{{ $version->modo_calificacion === 'automatica' ? 'Calificación automática' : 'Revisión manual' }}</span></div>
                                <h3>{{ $version->enunciado }}</h3>
                                @include('campus.aulas.evaluaciones.apoyo', ['pregunta' => $pregunta])
                                @if($version->opciones->isNotEmpty())
                                    <ul class="campus-evaluation-answer-key">
                                        @foreach($version->opciones->sortBy('orden') as $opcion)
                                            <li class="{{ $opcion->getRawOriginal('es_correcta') ? 'is-correct' : '' }}"><i class="bi {{ $opcion->getRawOriginal('es_correcta') ? 'bi-check-circle-fill' : 'bi-circle' }}" aria-hidden="true"></i> {{ $opcion->texto }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="campus-empty-state"><span><i class="bi bi-question-circle"></i></span><h3>Aún no hay preguntas</h3><p>Agrega las preguntas antes de publicar la evaluación.</p></div>
                    @endforelse
                </div>

                @if($puedeGestionar)
                    <div class="campus-evaluation-actions">
                        <form method="POST" action="{{ route('campus.aulas.evaluaciones.estado', [$aula, $evaluacion]) }}">@csrf @method('PATCH')<input type="hidden" name="estado" value="{{ $evaluacion->actividad->contenido->estado === 'publicado' ? 'borrador' : 'publicado' }}"><button class="btn {{ $evaluacion->actividad->contenido->estado === 'publicado' ? 'btn-outline-secondary' : 'btn-primary' }}"><i class="bi {{ $evaluacion->actividad->contenido->estado === 'publicado' ? 'bi-eye-slash' : 'bi-snow' }}" aria-hidden="true"></i> {{ $evaluacion->actividad->contenido->estado === 'publicado' ? 'Ocultar evaluación' : 'Publicar y congelar' }}</button></form>
                        @if(in_array($aula->estado, ['activa', 'cerrada'], true) && $evaluacion->modo_resultados === 'manual' && !$evaluacion->resultados_liberados_at)
                            <form method="POST" action="{{ route('campus.aulas.evaluaciones.resultados', [$aula, $evaluacion]) }}">@csrf @method('PATCH')<button class="btn btn-outline-primary"><i class="bi bi-send-check"></i> Publicar resultados revisados</button></form>
                        @elseif($evaluacion->resultados_liberados_at)
                            <span class="campus-evaluation-published"><i class="bi bi-check-circle-fill"></i> Resultados publicados</span>
                        @endif
                    </div>
                @endif
            </section>

            <section class="campus-module-panel" aria-labelledby="attempts-title">
                <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">Seguimiento</span><h2 id="attempts-title">Intentos realizados</h2><p>Consulta respuestas y completa las revisiones manuales pendientes.</p></div></div>
                <div class="campus-evaluation-attempts">
                    @forelse($intentos->sortByDesc('id') as $intento)
                        @php
                            $pendientes = $intento->preguntas->whereNull('puntos_obtenidos');
                        @endphp
                        <article class="campus-evaluation-attempt-card">
                            <header><div><strong>{{ $intento->matricula?->estudiante?->persona?->nombre_completo ?? $intento->matricula?->codigo_matricula }}</strong><small>Intento {{ $intento->numero_intento }} · {{ str($intento->estado)->replace('_', ' ')->title() }}</small></div><span class="badge {{ $pendientes->isEmpty() ? 'text-bg-success' : 'text-bg-warning' }}">{{ $pendientes->isEmpty() ? 'Revisado' : $pendientes->count().' pendiente(s)' }}</span></header>
                            <p class="campus-evaluation-attempt-score">{{ number_format((float) $intento->preguntas->whereNotNull('puntos_obtenidos')->sum('puntos_obtenidos'), 2) }} puntos revisados</p>
                            @if($intento->estado === 'enviado')
                                @foreach($intento->preguntas as $respuestaArchivo)
                                    @foreach($respuestaArchivo->archivos as $vinculo)
                                        <div class="px-3 pb-2">
                                            <a class="text-break" href="{{ route('campus.aulas.evaluaciones.evidencia', [$aula, $evaluacion, $intento, $vinculo]) }}"><i class="bi bi-paperclip"></i> Pregunta {{ $respuestaArchivo->orden }} · {{ $vinculo->archivo->nombre_original }}</a>
                                        </div>
                                    @endforeach
                                @endforeach
                            @endif
                            @foreach($pendientes as $respuesta)
                                <form class="campus-evaluation-review" method="POST" action="{{ route('campus.aulas.evaluaciones.calificar', [$aula, $evaluacion, $respuesta]) }}">@csrf @method('PUT')
                                    <div class="campus-evaluation-review__answer"><small>Respuesta {{ $respuesta->orden }}</small><p>{{ $respuesta->respuesta_texto ?: ($respuesta->archivos->isNotEmpty() ? 'Archivo adjunto' : 'Sin respuesta textual') }}</p></div>
                                    <label>Puntos<input class="form-control" type="number" step="0.01" min="0" max="{{ $respuesta->evaluacionPregunta->puntos_maximos }}" name="puntos_obtenidos" required></label>
                                    <label>Motivo<input class="form-control" name="motivo" maxlength="2000" required></label>
                                    <label class="campus-form-span">Retroalimentación<textarea class="form-control" name="retroalimentacion" rows="2" maxlength="16000"></textarea></label>
                                    <button class="campus-sections__submit">Guardar revisión</button>
                                </form>
                            @endforeach
                        </article>
                    @empty
                        <div class="campus-empty-state"><span><i class="bi bi-inbox"></i></span><h3>No hay intentos entregados</h3><p>Los intentos estudiantiles aparecerán aquí.</p></div>
                    @endforelse
                </div>
            </section>
        </div>
    @else
        @php
            $activo = $intentos->firstWhere('estado', 'en_curso');
        @endphp
        <section class="campus-module-panel campus-evaluation-briefing" aria-labelledby="instructions-title">
            <div class="campus-evaluation-briefing__instructions">
                @if($condiciones['individual'])<span class="badge text-bg-primary mb-2">Condiciones individuales autorizadas</span>@endif
                <span class="campus-welcome__eyebrow">Antes de comenzar</span><h2 id="instructions-title">Instrucciones</h2>
                <p>{{ $evaluacion->actividad->contenido->descripcion ?: 'Responde cada pregunta con atención y verifica que tus respuestas queden guardadas antes de entregar.' }}</p>
                <div class="campus-evaluation-dates"><span><i class="bi bi-calendar-check"></i><strong>Disponible desde</strong>{{ $disponibleDesde?->format('d/m/Y H:i') ?? 'Sin fecha específica' }}</span><span><i class="bi bi-calendar-x"></i><strong>Cierre</strong>{{ $cierreAt?->format('d/m/Y H:i') ?? 'Según cierre del aula' }}</span></div>
            </div>
            <aside class="campus-evaluation-start-card">
                <h3>{{ $activo ? 'Tienes un intento en curso' : '¿Listo para comenzar?' }}</h3>
                <p>{{ $activo ? 'Continúa desde tu progreso guardado.' : 'El temporizador comenzará únicamente cuando presiones “Iniciar evaluación”.' }}</p>
                <dl><div><dt>Intentos usados</dt><dd>{{ $intentos->count() }}</dd></div><div><dt>Disponibles</dt><dd>{{ $intentosDisponibles ?? 'Sin límite' }}</dd></div><div><dt>Navegación</dt><dd>{{ $evaluacion->navegacion === 'libre' ? 'Libre' : 'Secuencial' }}</dd></div></dl>
                @if($activo)
                    <a class="campus-sections__submit" href="{{ route('campus.aulas.evaluaciones.intento', [$aula, $evaluacion, $activo]) }}"><i class="bi bi-play-fill"></i> Continuar intento</a>
                @elseif($puedeIniciar)
                    <form method="POST" action="{{ route('campus.aulas.evaluaciones.iniciar', [$aula, $evaluacion]) }}">@csrf<button class="campus-sections__submit"><i class="bi bi-play-fill"></i> Iniciar evaluación</button></form>
                @else
                    <div class="campus-evaluation-unavailable"><i class="bi bi-info-circle"></i> La evaluación no está disponible para iniciar en este momento.</div>
                @endif
            </aside>
        </section>

        <section class="campus-module-panel" aria-labelledby="my-attempts-title">
            <div class="campus-sections__heading"><div><span class="campus-welcome__eyebrow">Tu progreso</span><h2 id="my-attempts-title">Mis intentos</h2></div></div>
            <div class="campus-evaluation-results">
                @forelse($intentos->where('estado', 'enviado')->sortByDesc('numero_intento') as $intento)
                    @php
                        $revisado = $intento->preguntas->doesntContain(fn($pregunta) => $pregunta->puntos_obtenidos === null);
                        $publicable = $resultadosDisponibles;
                    @endphp
                    <article class="campus-evaluation-result-card"><span class="campus-evaluation-result-card__icon"><i class="bi bi-check2-circle"></i></span><div><h3>Intento {{ $intento->numero_intento }} entregado</h3><p>Recibimos tu evaluación el {{ $intento->enviado_at?->format('d/m/Y H:i') }}.</p>
                        @if($revisado && $publicable)<strong class="campus-evaluation-result-card__score">{{ number_format((float) $intento->preguntas->sum('puntos_obtenidos'), 2) }} de {{ number_format((float) $evaluacion->actividad->puntos_maximos, 2) }} puntos</strong>
                        @elseif(!$revisado)<span class="campus-evaluation-result-card__pending"><i class="bi bi-hourglass-split"></i> Requiere revisión docente</span>
                        @else<span class="campus-evaluation-result-card__pending"><i class="bi bi-lock"></i> Resultado pendiente de publicación</span>@endif
                    </div></article>
                @empty
                    <div class="campus-empty-state"><span><i class="bi bi-ui-checks-grid"></i></span><h3>Aún no has entregado intentos</h3><p>Consulta las instrucciones antes de iniciar.</p></div>
                @endforelse
            </div>
        </section>
    @endif

@endsection
