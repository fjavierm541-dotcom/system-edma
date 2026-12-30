<script>
(() => {
    const pendientes = new Set();
    window.addEventListener('beforeunload', event => {
        if (!pendientes.size) return;
        event.preventDefault();
        event.returnValue = '';
    });

    for (const formulario of document.querySelectorAll('[data-guardar]')) {
        const libro = formulario.closest('[data-libro]');
        const resumen = formulario.querySelector('[data-resumen]');
        const boton = formulario.querySelector('button');
        const filas = [...libro.querySelectorAll('[data-fila]')];
        const cambios = new Set();
        const valores = fila => Object.fromEntries([...fila.querySelectorAll('[name]')].map(input => [input.name, input.value]));
        const originales = new Map(filas.map(fila => [fila, JSON.stringify(valores(fila))]));

        function marcar(fila) {
            const modificada = originales.get(fila) !== JSON.stringify(valores(fila));
            if (modificada) {
                cambios.add(fila);
                pendientes.add(fila);
            } else {
                cambios.delete(fila);
                pendientes.delete(fila);
            }
            fila.querySelector('[data-modificada]').hidden = !modificada;
            fila.classList.toggle('bg-primary-subtle', modificada);
            fila.querySelector('[data-error]').textContent = '';
            boton.disabled = !cambios.size;
            resumen.textContent = cambios.size ? 'Filas modificadas: ' + cambios.size : 'Sin cambios pendientes';
        }
        libro.addEventListener('input', event => {
            const fila = event.target.closest('[data-fila]');
            if (!fila) return;
            const estado = fila.querySelector('[name="estado"]');
            if (event.target.name === 'puntos_obtenidos' && event.target.value && estado.value === 'pendiente') {
                estado.value = 'calificada';
            }
            if (event.target === estado && ['pendiente', 'exonerada', 'no_entregada'].includes(estado.value)) {
                fila.querySelector('[name="puntos_obtenidos"]').value = '';
            }
            marcar(fila);
        });

        formulario.addEventListener('submit', async event => {
            event.preventDefault();
            if (!cambios.size || libro.inert) return;
            const datos = new FormData(formulario);
            for (const fila of cambios) {
                const puntos = fila.querySelector('[name="puntos_obtenidos"]');
                if (puntos.validity.badInput) {
                    fila.querySelector('[data-error]').textContent = 'Introduce un número válido.';
                    puntos.focus();
                    return;
                }
            }
            for (const fila of cambios) {
                const prefijo = 'filas[' + fila.dataset.fila + ']';
                datos.append(prefijo + '[version]', fila.dataset.version);
                for (const [clave, valor] of Object.entries(valores(fila))) {
                    datos.append(prefijo + '[' + clave + ']', valor);
                }
                fila.querySelector('[data-error]').textContent = '';
            }
            libro.inert = true;
            resumen.textContent = 'Guardando…';
            try {
                const respuesta = await fetch(formulario.action, {
                    method: 'POST', body: datos, headers: {Accept: 'application/json'},
                });
                if (respuesta.status === 422) {
                    const {errors} = await respuesta.json();
                    for (const fila of cambios) {
                        const prefijo = 'filas.' + fila.dataset.fila + '.';
                        fila.querySelector('[data-error]').textContent = Object.entries(errors)
                            .filter(([campo]) => campo.startsWith(prefijo))
                            .flatMap(([, mensajes]) => mensajes).join(' ');
                    }
                    resumen.textContent = errors.aula?.[0] ?? errors.filas?.[0] ?? 'No se guardó ninguna fila. Revisa los errores indicados.';
                    libro.querySelector('[data-error]:not(:empty)')?.scrollIntoView({block: 'center'});
                    return;
                }
                if (!respuesta.ok) throw new Error();
                const {guardadas} = await respuesta.json();
                for (const fila of [...cambios]) {
                    const nota = guardadas[fila.dataset.fila];
                    fila.dataset.version = nota.version;
                    const motivo = fila.querySelector('[name="motivo"]');
                    if (motivo) motivo.value = '';
                    const publicar = fila.nextElementSibling;
                    publicar.action = nota.publicacion;
                    publicar.hidden = false;
                    originales.set(fila, JSON.stringify(valores(fila)));
                    marcar(fila);
                }
                resumen.textContent = 'Cambios guardados. La publicación se gestiona por separado.';
            } catch {
                resumen.textContent = 'No se pudo confirmar el guardado. Comprueba la conexión y vuelve a intentar.';
            } finally {
                libro.inert = false;
            }
        });
    }
})();
</script>
