@extends('layouts.campus')

@section('title', $evaluacion->actividad->contenido->titulo.' | Evaluación')

@section('content')
    <div class="campus-exam" data-exam-root data-navigation="{{ $evaluacion->navegacion }}" data-total="{{ $totalPreguntas }}" data-answered="{{ $preguntasRespondidas }}">
        <header class="campus-exam-header">
            <div class="campus-exam-header__title">
                <span>{{ str($evaluacion->actividad->categoria)->replace('_', ' ')->title() }} · Intento {{ $intento->numero_intento }}</span>
                <h1>{{ $evaluacion->actividad->contenido->titulo }}</h1>
            </div>
            <div class="campus-exam-timer" role="timer" aria-live="off" data-evaluation-timer data-expires="{{ $intento->vence_at->toIso8601String() }}">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span>Tiempo restante<strong>--:--</strong></span>
            </div>
        </header>

        <section class="campus-exam-progress" aria-label="Progreso de la evaluación">
            <div class="campus-exam-progress__summary">
                <span>Pregunta <strong data-current-number>1</strong> de {{ $totalPreguntas }}</span>
                <span><strong data-answered-count>{{ $preguntasRespondidas }}</strong> respondidas · <strong data-pending-count>{{ max(0, $totalPreguntas - $preguntasRespondidas) }}</strong> pendientes</span>
            </div>
            <div class="progress" role="progressbar" aria-label="Preguntas respondidas" aria-valuemin="0" aria-valuemax="{{ $totalPreguntas }}" aria-valuenow="{{ $preguntasRespondidas }}">
                <div class="progress-bar" data-exam-progress style="width: {{ $totalPreguntas ? ($preguntasRespondidas / $totalPreguntas) * 100 : 0 }}%"></div>
            </div>
            @if($evaluacion->navegacion === 'libre' && $intento->preguntas->count() > 1)
                <nav class="campus-exam-question-nav" aria-label="Ir a una pregunta">
                    @foreach($intento->preguntas as $respuesta)
                        <button type="button" data-question-jump="{{ $loop->index }}" class="{{ $respuesta->respondida_at ? 'is-answered' : '' }}" aria-label="Pregunta {{ $respuesta->orden }}{{ $respuesta->respondida_at ? ', respondida' : ', pendiente' }}">{{ $respuesta->orden }}</button>
                    @endforeach
                </nav>
            @endif
        </section>

        <div class="campus-exam-warning" data-time-warning hidden role="alert"></div>

        @if($errors->any())
            <div class="alert alert-danger campus-classroom-alert" role="alert"><i class="bi bi-exclamation-triangle-fill"></i> {{ $errors->first() }}</div>
        @endif

        <main class="campus-exam-questions">
            @foreach($intento->preguntas as $respuesta)
                @php
                    $version = $respuesta->evaluacionPregunta->preguntaVersion;
                @endphp
                <article class="campus-exam-question" data-exam-question data-question-index="{{ $loop->index }}" data-question-order="{{ $respuesta->orden }}" data-responded="{{ $respuesta->respondida_at ? 'true' : 'false' }}" @if(!$loop->first) hidden @endif>
                    <header>
                        <div><span>Pregunta {{ $respuesta->orden }}</span><small>{{ str($version->tipo)->replace('_', ' ')->title() }}</small></div>
                        <strong>{{ number_format((float) $respuesta->evaluacionPregunta->puntos_maximos, 2) }} puntos</strong>
                    </header>
                    <h2>{{ $version->enunciado }}</h2>
                    @include('campus.aulas.evaluaciones.apoyo', ['pregunta' => $respuesta->evaluacionPregunta])

                    <form method="POST" enctype="multipart/form-data" action="{{ route('campus.aulas.evaluaciones.respuestas.guardar', [$aula, $evaluacion, $intento, $respuesta]) }}" data-answer-form>
                        @csrf @method('PUT')
                        <input type="hidden" name="revision_respuesta" value="{{ $respuesta->revision_respuesta }}" data-answer-revision>
                        <div class="campus-exam-answer-options">
                            @if(in_array($version->tipo, ['seleccion_unica', 'verdadero_falso'], true))
                                @foreach($respuesta->opciones as $opcion)
                                    <label class="campus-exam-option"><input type="radio" name="opciones[]" value="{{ $opcion->aula_pregunta_opcion_id }}" @checked($opcion->seleccionada)><span><i class="bi bi-circle" aria-hidden="true"></i>{{ filled($opcion->preguntaOpcion->texto) ? $opcion->preguntaOpcion->texto : 'Opción '.$opcion->orden }}</span></label>
                                    @if($opcion->preguntaOpcion->archivo_id)<a class="small ms-3" href="{{ route('campus.aulas.evaluaciones.apoyo', [$aula, $evaluacion, $respuesta->evaluacionPregunta, 'opcion', $opcion->aula_pregunta_opcion_id, 'intento' => $intento->id]) }}" target="_blank" rel="noopener">Consultar archivo de la opción {{ $opcion->orden }}</a>@endif
                                @endforeach
                            @elseif($version->tipo === 'seleccion_multiple')
                                <p class="campus-exam-help"><i class="bi bi-info-circle"></i> Puedes seleccionar más de una opción.</p>
                                @foreach($respuesta->opciones as $opcion)
                                    <label class="campus-exam-option"><input type="checkbox" name="opciones[]" value="{{ $opcion->aula_pregunta_opcion_id }}" @checked($opcion->seleccionada)><span><i class="bi bi-square" aria-hidden="true"></i>{{ filled($opcion->preguntaOpcion->texto) ? $opcion->preguntaOpcion->texto : 'Opción '.$opcion->orden }}</span></label>
                                    @if($opcion->preguntaOpcion->archivo_id)<a class="small ms-3" href="{{ route('campus.aulas.evaluaciones.apoyo', [$aula, $evaluacion, $respuesta->evaluacionPregunta, 'opcion', $opcion->aula_pregunta_opcion_id, 'intento' => $intento->id]) }}" target="_blank" rel="noopener">Consultar archivo de la opción {{ $opcion->orden }}</a>@endif
                                @endforeach
                            @elseif($version->tipo === 'entrega_archivo')
                                <label class="form-label">Adjuntar archivo o grabación de voz<input class="form-control" type="file" name="archivo" data-answer-file accept=".jpg,.jpeg,.png,.webp,.gif,.mp3,.wav,.m4a,.ogg,.mp4,.webm,.mov,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt"></label>
                                <p class="small text-muted">Puedes adjuntar archivos adicionales antes de finalizar. Guarda cada archivo y verifica la confirmación.</p>
                                <div data-answer-files>
                                    @foreach($respuesta->archivos as $vinculo)
                                        <a class="d-block text-break" href="{{ route('campus.aulas.evaluaciones.evidencia', [$aula, $evaluacion, $intento, $vinculo]) }}">{{ $vinculo->archivo->nombre_original }}</a>
                                    @endforeach
                                </div>
                            @elseif($version->tipo === 'respuesta_corta')
                                <label class="visually-hidden" for="respuesta-{{ $respuesta->id }}">Tu respuesta</label>
                                <input class="form-control" type="text" id="respuesta-{{ $respuesta->id }}" name="respuesta_texto" placeholder="Escribe tu respuesta aquí" value="{{ $respuesta->respuesta_texto }}">
                            @else
                                <label class="visually-hidden" for="respuesta-{{ $respuesta->id }}">Tu respuesta</label>
                                <textarea class="form-control campus-exam-text-answer" id="respuesta-{{ $respuesta->id }}" name="respuesta_texto" rows="6" placeholder="Escribe tu respuesta aquí">{{ $respuesta->respuesta_texto }}</textarea>
                            @endif
                        </div>
                        <div class="campus-exam-save-row">
                            <button type="submit" class="btn btn-outline-primary" data-save-answer><i class="bi bi-cloud-arrow-up"></i> {{ $evaluacion->navegacion === 'secuencial' && $respuesta->orden < $totalPreguntas ? 'Guardar y continuar' : 'Guardar respuesta' }}</button>
                            <span class="campus-exam-save-status {{ $respuesta->guardada_at ? 'is-saved' : '' }}" data-save-status aria-live="polite">
                                <i class="bi {{ $respuesta->guardada_at ? 'bi-cloud-check-fill' : 'bi-cloud' }}" aria-hidden="true"></i>
                                <span>{{ $respuesta->guardada_at ? 'Respuesta guardada' : 'Sin cambios guardados' }}</span>
                            </span>
                        </div>
                    </form>
                </article>
            @endforeach
        </main>

        <footer class="campus-exam-footer">
            <div class="campus-exam-navigation">
                @if($evaluacion->navegacion === 'libre')
                    <button type="button" class="btn btn-light" data-question-previous disabled><i class="bi bi-arrow-left"></i> Anterior</button>
                    <button type="button" class="btn btn-primary" data-question-next>Siguiente <i class="bi bi-arrow-right"></i></button>
                @else
                    <span class="campus-exam-sequential-note"><i class="bi bi-signpost-split"></i> Navegación secuencial: no podrás volver a preguntas anteriores.</span>
                @endif
            </div>
            <button type="button" class="campus-sections__submit" data-finalize-trigger><i class="bi bi-send-check"></i> Finalizar evaluación</button>
        </footer>

        <form id="finalizarEvaluacionForm" method="POST" action="{{ route('campus.aulas.evaluaciones.finalizar', [$aula, $evaluacion, $intento]) }}" data-finalize-form>@csrf</form>

        <div class="modal fade" id="confirmarEntrega" tabindex="-1" aria-labelledby="confirmarEntregaTitulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered"><div class="modal-content campus-section-modal">
                <div class="modal-header"><div><span class="campus-welcome__eyebrow">Confirmar entrega</span><h2 class="modal-title" id="confirmarEntregaTitulo">¿Finalizar la evaluación?</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body"><p>Has respondido <strong data-modal-answered>{{ $preguntasRespondidas }}</strong> de {{ $totalPreguntas }} preguntas.</p><div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle"></i> Después de entregar este intento no podrás modificar tus respuestas.</div></div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Seguir revisando</button><button type="submit" form="finalizarEvaluacionForm" class="campus-sections__submit"><i class="bi bi-send-check"></i> Entregar intento</button></div>
            </div></div>
        </div>
    </div>
@endsection
