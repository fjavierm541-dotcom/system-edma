@props(['aula'])

@php
    $grupo = $aula->grupoHistorico;
    $nivel = $grupo?->nivelHistorico;
    $programa = $nivel?->programaHistorico;
    $periodo = $grupo?->periodoAcademicoHistorico;
    $docentes = $grupo?->relationLoaded('docentes')
        ? $grupo->docentes
            ->where('activo', true)
            ->map(fn ($asignacion) => $asignacion->docente?->empleado?->persona?->nombre_completo)
            ->filter()
            ->unique()
            ->implode(', ')
        : null;
    $segmento = match ($programa?->segmento) {
        'niños' => 'Niños',
        'jóvenes_adultos' => 'Jóvenes y adultos',
        default => str($programa?->segmento ?? 'Sin segmento')->replace('_', ' ')->title(),
    };
    $portada = match ($programa?->segmento) {
        'niños' => asset('images/website/program-kids.jpg'),
        'jóvenes_adultos' => asset('images/website/program-adults.jpg'),
        default => null,
    };
    $estadoEtiqueta = match ($aula->estado) {
        'preparacion' => 'Preparación',
        'activa' => 'Activa',
        'cerrada' => 'Cerrada',
        'archivada' => 'Archivada',
        default => str($aula->estado)->title(),
    };
@endphp

<article {{ $attributes->class('campus-aula-card') }}>
    <div class="campus-aula-card__cover {{ $portada ? '' : 'campus-aula-card__cover--fallback' }}">
        @if($portada)
            <img src="{{ $portada }}" alt="" loading="lazy">
        @else
            <i class="bi bi-mortarboard" aria-hidden="true"></i>
        @endif
        <div class="campus-aula-card__header">
            <span>{{ $programa?->nombre ?? 'Programa no disponible' }}</span>
            <span class="campus-aula-status campus-aula-status--{{ $aula->estado }}">{{ $estadoEtiqueta }}</span>
        </div>
    </div>
    <div class="campus-aula-card__body">
        <span class="campus-aula-card__level">{{ $nivel?->nombre ?? 'Nivel no disponible' }}</span>
        <h2>{{ $grupo?->nombre ?? 'Grupo histórico' }}</h2>
        <dl>
            <div><dt>Segmento</dt><dd>{{ $segmento }}</dd></div>
            <div><dt>Docente</dt><dd>{{ $docentes ?: 'Por asignar' }}</dd></div>
            <div><dt>Período</dt><dd>{{ $periodo?->nombre ?? 'No disponible' }}</dd></div>
        </dl>
    </div>
    <div class="campus-aula-card__footer">
        <a href="{{ route('campus.aulas.show', $aula) }}">
            Ingresar al aula
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </a>
    </div>
</article>
