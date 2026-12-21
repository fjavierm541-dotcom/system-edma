@extends('layouts.campus')

@section('title', 'Mis aulas | Campus EDMA')

@section('content')
    <header class="campus-section-header">
        <div>
            <span class="campus-welcome__eyebrow">Campus EDMA</span>
            <h1>Mis aulas</h1>
            <p>Consulta los espacios académicos asociados a tu matrícula o asignación docente.</p>
        </div>
    </header>

    <form method="GET" action="{{ route('campus.aulas') }}" class="campus-aula-filters" role="search">
        <div class="campus-aula-filters__search">
            <label class="visually-hidden" for="buscar-aula">Buscar aula</label>
            <i class="bi bi-search" aria-hidden="true"></i>
            <input
                type="search"
                name="buscar"
                id="buscar-aula"
                value="{{ $buscar }}"
                placeholder="Buscar por grupo, programa, nivel o período"
                maxlength="100"
            >
        </div>

        <div class="campus-aula-filters__select">
            <label class="visually-hidden" for="estado-aula">Filtrar por estado</label>
            <select name="estado" id="estado-aula">
                <option value="">Todos los estados</option>
                <option value="preparacion" @selected($estado === 'preparacion')>Preparación</option>
                <option value="activa" @selected($estado === 'activa')>Activa</option>
                <option value="cerrada" @selected($estado === 'cerrada')>Cerrada</option>
                <option value="archivada" @selected($estado === 'archivada')>Archivada</option>
            </select>
        </div>

        <button type="submit" class="campus-aula-filters__submit">Aplicar</button>

        @if (filled($buscar) || filled($estado))
            <a href="{{ route('campus.aulas') }}" class="campus-aula-filters__clear">Limpiar</a>
        @endif
    </form>

    @if ($aulas->isEmpty())
        <section class="campus-empty-state" aria-labelledby="aulas-vacias-title">
            <span aria-hidden="true"><i class="bi bi-journal-bookmark"></i></span>
            <h2 id="aulas-vacias-title">No hay aulas disponibles</h2>
            <p>
                @if (filled($buscar) || filled($estado))
                    No encontramos aulas que coincidan con los filtros seleccionados.
                @else
                    Cuando tengas una matrícula o asignación docente autorizada, tus aulas aparecerán aquí.
                @endif
            </p>
        </section>
    @else
        <div class="campus-aulas-grid">
            @foreach ($aulas as $aula)
                @php
                    $grupo = $aula->grupoHistorico;
                    $nivel = $grupo?->nivelHistorico;
                    $programa = $nivel?->programaHistorico;
                    $periodo = $grupo?->periodoAcademicoHistorico;
                    $segmento = match ($programa?->segmento) {
                        'niños' => 'Niños',
                        'jóvenes_adultos' => 'Jóvenes y adultos',
                        default => str($programa?->segmento ?? 'Sin segmento')->replace('_', ' ')->title(),
                    };
                    $estadoEtiqueta = match ($aula->estado) {
                        'preparacion' => 'Preparación',
                        'activa' => 'Activa',
                        'cerrada' => 'Cerrada',
                        'archivada' => 'Archivada',
                        default => str($aula->estado)->title(),
                    };
                @endphp

                <article class="campus-aula-card">
                    <div class="campus-aula-card__header">
                        <span>{{ $programa?->nombre ?? 'Programa no disponible' }}</span>
                        <span class="campus-aula-status campus-aula-status--{{ $aula->estado }}">{{ $estadoEtiqueta }}</span>
                    </div>

                    <div class="campus-aula-card__body">
                        <span class="campus-aula-card__level">{{ $nivel?->nombre ?? 'Nivel no disponible' }}</span>
                        <h2>{{ $grupo?->nombre ?? 'Grupo histórico' }}</h2>

                        <dl>
                            <div><dt>Segmento</dt><dd>{{ $segmento }}</dd></div>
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
            @endforeach
        </div>

        <div class="campus-pagination">{{ $aulas->links() }}</div>
    @endif
@endsection
