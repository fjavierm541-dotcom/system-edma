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
                <x-campus.aula-card :aula="$aula" />
            @endforeach
        </div>

        <div class="campus-pagination">{{ $aulas->links() }}</div>
    @endif
@endsection
