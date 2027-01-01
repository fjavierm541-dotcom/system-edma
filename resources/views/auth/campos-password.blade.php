@foreach (['current_password' => 'Contraseña actual', 'password' => 'Nueva contraseña', 'password_confirmation' => 'Confirmar nueva contraseña'] as $campo => $etiqueta)
    @continue($temporal && $campo === 'current_password')
    <div class="mb-3">
        <label for="{{ $campo }}" class="form-label fw-semibold">{{ $etiqueta }}</label>
        <div class="input-group has-validation">
            <input type="password" name="{{ $campo }}" id="{{ $campo }}"
                class="form-control @error($campo) is-invalid @enderror"
                autocomplete="{{ $campo === 'current_password' ? 'current-password' : 'new-password' }}"
                @if ($campo === 'password') aria-describedby="requisitos" @endif
                required>
            <button type="button" class="btn btn-outline-secondary" aria-controls="{{ $campo }}"
                data-visibilidad="{{ $etiqueta }}" aria-label="Mostrar {{ $etiqueta }}">Mostrar</button>
            @error($campo)
                <div class="invalid-feedback d-block" role="alert">{{ $message }}</div>
            @enderror
        </div>
        @if ($campo === 'password')
            <div class="form-text" id="requisitos">
                Use al menos 8 caracteres. Incluya una mayúscula, una minúscula, un número
                y uno de estos símbolos <span class="text-break">@ $ ! % * ? &amp; . # _ -</span>.
                Elija una contraseña distinta de la actual.
            </div>
        @endif
    </div>
@endforeach
<script>
    document.querySelectorAll('[data-visibilidad]').forEach(boton => {
        boton.addEventListener('click', () => {
            const campo = document.getElementById(boton.getAttribute('aria-controls'));
            campo.type = campo.type === 'password' ? 'text' : 'password';
            boton.textContent = campo.type === 'password' ? 'Mostrar' : 'Ocultar';
            boton.setAttribute('aria-label', boton.textContent + ' ' + boton.dataset.visibilidad);
        });
    });
</script>
