@php
    $estimulo = $pregunta->estimulo;
    $recursos = $pregunta->preguntaVersion->archivos->sortBy('orden')->map(fn ($vinculo) => ['tipo' => 'pregunta', 'vinculo' => $vinculo])
        ->concat($estimulo?->archivos->sortBy('orden')->map(fn ($vinculo) => ['tipo' => 'estimulo', 'vinculo' => $vinculo]) ?? collect());
@endphp
@if($estimulo || $recursos->isNotEmpty())
    <div class="campus-question-media mb-3">
        @if($estimulo)
            @if($estimulo->titulo)<h3 class="h6">{{ $estimulo->titulo }}</h3>@endif
            @if($estimulo->contenido_texto)<p class="text-break" style="white-space: pre-wrap">{{ $estimulo->contenido_texto }}</p>@endif
        @endif
        @foreach($recursos as $recurso)
            @php
                $vinculo = $recurso['vinculo'];
                $archivo = $vinculo->archivo;
                $parametros = [$aula, $evaluacion, $pregunta, $recurso['tipo'], $vinculo->id];
                if(isset($intento)) $parametros['intento'] = $intento->id;
                $url = route('campus.aulas.evaluaciones.apoyo', $parametros);
            @endphp
            @if($archivo?->estado === 'disponible')
                <div class="mb-3">
                    @if(str_starts_with($archivo->mime_type, 'image/'))
                        <img class="campus-media-preview" src="{{ $url }}" loading="lazy" alt="{{ $archivo->nombre_original }}">
                    @elseif(str_starts_with($archivo->mime_type, 'audio/'))
                        <audio class="campus-media-preview" controls preload="none" src="{{ $url }}" aria-label="{{ $archivo->nombre_original }}"></audio>
                    @elseif(str_starts_with($archivo->mime_type, 'video/'))
                        <video class="campus-media-preview" controls preload="none" src="{{ $url }}" aria-label="{{ $archivo->nombre_original }}"></video>
                    @else
                        <a class="campus-resource-link text-break" href="{{ $url }}"><i class="bi bi-file-earmark-arrow-down"></i> {{ $archivo->nombre_original }}</a>
                    @endif
                </div>
            @endif
        @endforeach
    </div>
@endif
