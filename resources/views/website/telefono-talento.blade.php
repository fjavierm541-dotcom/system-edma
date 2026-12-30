<div class="dropdown mb-2" id="selector-telefono">
    <select name="telefono_region" id="telefono_region" class="form-select" aria-label="País y prefijo del teléfono">
        @foreach (\App\Support\TelefoniaTalento::regiones() as $iso => $region)
            <option value="{{ $iso }}" data-ejemplo="{{ $region['ejemplo'] }}" @selected(old('telefono_region', 'HN') === $iso)>{{ $region['nombre'] }} ({{ $region['prefijo'] }})</option>
        @endforeach
    </select>
    <input type="hidden" name="prefijo_manual" value="{{ old('prefijo_manual') === '1' ? '1' : '0' }}">
    <button type="button" class="form-select text-start text-truncate" id="prefijo-actual" hidden
            data-bs-toggle="dropdown" aria-expanded="false" aria-controls="paises-telefono"></button>
    <div class="dropdown-menu w-100 p-2 shadow" id="paises-telefono">
        <input type="search" id="buscar-prefijo" class="form-control mb-2" autocomplete="off"
               placeholder="Buscar país o prefijo" aria-label="Buscar país o prefijo">
        <div class="talento-regiones"></div>
    </div>
</div>
@error('telefono_region')<div class="text-danger">{{ $message }}</div>@enderror
<input type="tel" id="telefono" name="telefono" autocomplete="tel-national" maxlength="30" required
       pattern="\+?[0-9\s\(\).\x2D]+" class="form-control @error('telefono') is-invalid @enderror"
       aria-describedby="ejemplo-telefono" value="{{ is_string(old('telefono')) ? old('telefono') : '' }}">
<div id="ejemplo-telefono" aria-live="polite"></div>
