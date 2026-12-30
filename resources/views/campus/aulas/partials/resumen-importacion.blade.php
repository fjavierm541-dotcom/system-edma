<script>
(() => {
    const form = document.getElementById('seleccionImportacion');
    const modal = document.getElementById('confirmarImportacion');
    const salida = modal.querySelector('[data-resumen-importacion]');
    const aceptar = modal.querySelector('[type=submit]');
    const tipos = @json($tipos);
    let consulta;

    function invalidar() {
        consulta?.abort();
        form.elements.firma.value = '';
        aceptar.disabled = true;
    }

    function linea(texto, clase = '') {
        const parrafo = document.createElement('p');
        parrafo.className = 'mb-2 ' + clase;
        parrafo.textContent = texto;
        salida.append(parrafo);
    }

    modal.addEventListener('show.bs.modal', async () => {
        invalidar();
        consulta = new AbortController();
        const {signal} = consulta;
        salida.textContent = 'Calculando la selección…';
        try {
            const respuesta = await fetch(form.dataset.resumen, {
                method: 'POST', body: new FormData(form), signal, headers: {Accept: 'application/json'},
            });
            const datos = await respuesta.json();
            if (signal.aborted) return;
            salida.replaceChildren();
            if (!respuesta.ok || !datos.firma) {
                linea(datos.errors?.contenidos?.[0] || 'No se pudo revisar la selección. Actualiza la página.', 'text-danger');
                return;
            }
            linea('Origen: ' + datos.origen);
            linea('Destino: ' + datos.destino);
            const lista = document.createElement('ul');
            for (const [tipo, total] of Object.entries(datos.por_tipo)) {
                const item = document.createElement('li');
                item.textContent = (tipos[tipo] || 'Otros') + ': ' + total;
                lista.append(item);
            }
            salida.append(lista);
            linea('Total de contenidos: ' + datos.total, 'fw-bold');
            linea('Secciones: ' + datos.secciones + ' · Bloques de calificación: ' + datos.bloques);
            if (datos.incluidos) {
                linea('De ese total, ' + datos.incluidos + ' se incluyen aunque su casilla esté desmarcada. Para excluirlos, desmarca la sección, el tipo o la selección completa que los incluye.', 'alert alert-warning small');
                const detalle = document.createElement('details');
                const titulo = document.createElement('summary');
                titulo.textContent = 'Ver contenidos incluidos automáticamente';
                detalle.className = 'mb-2 small';
                detalle.append(titulo);
                for (const nombre of datos.titulos_incluidos) {
                    const item = document.createElement('div');
                    item.textContent = nombre;
                    detalle.append(item);
                }
                salida.append(detalle);
            }
            if (datos.secciones_adicionales.length) linea('Secciones necesarias: ' + datos.secciones_adicionales.join(', '));
            if (datos.bloques_adicionales.length) linea('Bloques necesarios: ' + datos.bloques_adicionales.join(', '));
            if (datos.reutiliza_general) linea('Se usará la sección Información general que ya existe en destino.');
            form.elements.firma.value = datos.firma;
            aceptar.disabled = false;
        } catch {
            if (!signal.aborted) salida.textContent = 'No se pudo obtener el resumen. Cierra y vuelve a intentar.';
        }
    });
    form.addEventListener('change', invalidar);
    modal.addEventListener('hidden.bs.modal', invalidar);
    form.addEventListener('submit', event => {
        if (aceptar.disabled || !form.elements.firma.value) event.preventDefault();
        else aceptar.disabled = true;
    });
})();
</script>
