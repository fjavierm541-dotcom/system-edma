document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-evaluation-builder]');
    if (!form) return;

    const cards = form.querySelector('[data-builder-cards]');
    const template = document.querySelector('[data-builder-template]');
    const status = form.querySelector('[data-builder-status]');
    const errors = form.querySelector('[data-builder-errors]');
    const publish = form.querySelector('[data-builder-publish]');
    const submit = form.querySelector('button[type="submit"]');
    let dirty = false;
    let serial = 0;
    let saving = false;
    const multimedia = new WeakMap();
    const objective = type => ['seleccion_unica', 'seleccion_multiple', 'verdadero_falso'].includes(type);
    const field = (card, name) => card.querySelector('[data-field="' + name + '"]');

    function updateSummary() {
        const items = [...cards.children];
        items.forEach((card, index) => {
            card.querySelector('[data-question-number]').textContent = 'Pregunta ' + (index + 1);
            card.querySelector('[data-action="up"]').disabled = index === 0;
            card.querySelector('[data-action="down"]').disabled = index === items.length - 1;
        });
        form.querySelector('[data-builder-count]').textContent = items.length;
        form.querySelector('[data-builder-total]').textContent = (items.reduce((sum, card) => sum + Math.round((Number(field(card, 'puntos_maximos').value) || 0) * 100), 0) / 100).toFixed(2);
        if (publish) publish.disabled = dirty || saving || !items.length;
    }

    function changed() {
        dirty = true;
        status.textContent = 'Cambios sin guardar';
        updateSummary();
    }

    function addOption(card, option = {}) {
        const list = card.querySelector('[data-option-list]');
        if (list.children.length >= 20) return;
        const row = document.createElement('div');
        row.className = 'input-group mb-2';
        const check = document.createElement('input');
        check.className = 'form-check-input mt-0';
        check.type = field(card, 'tipo').value === 'seleccion_multiple' ? 'checkbox' : 'radio';
        check.name = 'correcta-' + card.dataset.serial;
        check.checked = Boolean(option.es_correcta);
        check.setAttribute('aria-label', 'Respuesta correcta');
        const wrapper = document.createElement('span');
        wrapper.className = 'input-group-text';
        wrapper.append(check);
        const input = document.createElement('input');
        input.className = 'form-control';
        input.placeholder = 'Escribe una opción';
        input.setAttribute('aria-label', 'Texto de opción');
        input.value = option.texto || '';
        input.maxLength = 5000;
        input.required = true;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-outline-secondary';
        remove.setAttribute('aria-label', 'Eliminar opción');
        remove.innerHTML = '<i class="bi bi-x-lg"></i>';
        remove.addEventListener('click', () => { row.remove(); changed(); });
        row.append(wrapper, input, remove);
        list.append(row);
    }

    function refresh(card, reset = false) {
        const type = field(card, 'tipo').value;
        const mode = field(card, 'modo_calificacion');
        const list = card.querySelector('[data-option-list]');
        if (reset) {
            const prev = card.dataset.previousType;
            if (prev === 'verdadero_falso' || type === 'verdadero_falso') {
                list.replaceChildren();
            }
            mode.value = ['respuesta_abierta', 'entrega_archivo'].includes(type) ? 'manual' : 'automatica';
        }
        card.dataset.previousType = type;
        if (objective(type)) mode.value = 'automatica';
        if (['respuesta_abierta', 'entrega_archivo'].includes(type)) mode.value = 'manual';
        card.querySelector('[data-mode]').hidden = type !== 'respuesta_corta';
        card.querySelector('[data-options]').hidden = !objective(type);
        const automaticShort = type === 'respuesta_corta' && mode.value === 'automatica';
        card.querySelector('[data-short]').hidden = !automaticShort;
        card.querySelector('[data-manual]').hidden = mode.value !== 'manual';
        if (objective(type) && !list.children.length) {
            addOption(card, type === 'verdadero_falso' ? {texto: 'Verdadero'} : {});
            addOption(card, type === 'verdadero_falso' ? {texto: 'Falso'} : {});
        }
        for (const row of list.children) {
            row.querySelector('.form-check-input').type = type === 'seleccion_multiple' ? 'checkbox' : 'radio';
            row.querySelector('input.form-control').disabled = !objective(type);
            row.querySelector('input.form-control').readOnly = type === 'verdadero_falso';
            row.querySelector('button').hidden = type === 'verdadero_falso';
        }
        card.querySelector('[data-action="option"]').hidden = type === 'verdadero_falso';
    }

    function read(card) {
        const type = field(card, 'tipo').value;
        const mode = field(card, 'modo_calificacion').value;
        return {
            id: card.dataset.id ? Number(card.dataset.id) : null,
            tipo: type,
            enunciado: field(card, 'enunciado').value,
            puntos_maximos: field(card, 'puntos_maximos').value,
            modo_calificacion: mode,
            distingue_mayusculas: type === 'respuesta_corta' && mode === 'automatica' && field(card, 'distingue_mayusculas').checked,
            opciones: objective(type) ? [...card.querySelector('[data-option-list]').children].map(row => ({
                texto: row.querySelector('input.form-control').value,
                es_correcta: row.querySelector('.form-check-input').checked,
            })) : [],
            respuestas_aceptadas: type === 'respuesta_corta' && mode === 'automatica'
                ? field(card, 'respuestas_aceptadas').value.split(/\r?\n/).map(value => value.trim()).filter(Boolean) : [],
            archivos: (multimedia.get(card) || []).filter(item => item.id).map(item => item.id),
            cantidad_nuevos: (multimedia.get(card) || []).filter(item => item.file).length,
        };
    }

    function renderMedia(card) {
        const list = card.querySelector('[data-media-list]');
        const items = multimedia.get(card);
        list.replaceChildren();
        card.querySelector('[data-media-count]').textContent = items.length ? '(' + items.length + ')' : '';
        items.forEach((item, index) => {
            const row = document.createElement('div');
            row.className = 'border rounded p-2';
            const title = document.createElement('div');
            title.className = 'small text-break fw-semibold mb-2';
            title.textContent = item.nombre;
            row.append(title);
            const type = item.mime.split('/')[0];
            if (['image', 'audio', 'video'].includes(type)) {
                const preview = document.createElement(type === 'image' ? 'img' : type);
                preview.src = item.url;
                preview.className = 'campus-media-preview';
                if (type === 'image') { preview.alt = item.nombre; preview.loading = 'lazy'; }
                else { preview.controls = true; preview.preload = 'none'; }
                row.append(preview);
            } else {
                const link = document.createElement('a');
                link.href = item.url;
                link.textContent = 'Consultar documento';
                if (item.file) link.download = item.nombre;
                else { link.target = '_blank'; link.rel = 'noopener'; }
                row.append(link);
            }
            const actions = document.createElement('div');
            actions.className = 'd-flex flex-wrap gap-2 mt-2';
            const replace = document.createElement('input');
            replace.type = 'file';
            replace.accept = card.querySelector('[data-media-upload]').accept;
            replace.hidden = true;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-outline-secondary';
            button.textContent = 'Reemplazar';
            button.addEventListener('click', () => replace.click());
            replace.addEventListener('change', () => {
                if (!replace.files.length) return;
                if (item.file) URL.revokeObjectURL(item.url);
                const file = replace.files[0];
                items[index] = {file, nombre: file.name, mime: file.type || 'application/octet-stream', url: URL.createObjectURL(file)};
                renderMedia(card);
                changed();
            });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-outline-danger';
            remove.textContent = 'Retirar';
            remove.addEventListener('click', () => {
                if (item.file) URL.revokeObjectURL(item.url);
                items.splice(index, 1);
                renderMedia(card);
                changed();
            });
            actions.append(replace, button, remove);
            row.append(actions);
            list.append(row);
        });
    }

    function addCard(data = {}, after = null) {
        const card = template.content.firstElementChild.cloneNode(true);
        multimedia.set(card, (data.multimedia || data.archivos || []).map(item => item.file ? {...item, url: URL.createObjectURL(item.file)} : {...item}));
        renderMedia(card);
        card.querySelector('[data-media-upload]').addEventListener('change', event => {
            for (const file of event.target.files) {
                multimedia.get(card).push({file, nombre: file.name, mime: file.type || 'application/octet-stream', url: URL.createObjectURL(file)});
            }
            event.target.value = '';
            renderMedia(card);
            changed();
        });
        card.dataset.serial = ++serial;
        if (data.id) card.dataset.id = data.id;
        field(card, 'tipo').value = data.tipo || 'seleccion_unica';
        field(card, 'enunciado').value = data.enunciado || '';
        field(card, 'puntos_maximos').value = data.puntos_maximos || '1';
        field(card, 'modo_calificacion').value = data.modo_calificacion || 'automatica';
        field(card, 'distingue_mayusculas').checked = Boolean(data.distingue_mayusculas);
        field(card, 'respuestas_aceptadas').value = (data.respuestas_aceptadas || []).join('\n');
        (data.opciones || []).forEach(option => addOption(card, option));
        refresh(card);
        field(card, 'tipo').addEventListener('change', () => refresh(card, true));
        field(card, 'modo_calificacion').addEventListener('change', () => refresh(card));
        card.addEventListener('click', event => {
            const action = event.target.closest('[data-action]')?.dataset.action;
            if (!action) return;
            if (action === 'up' && card.previousElementSibling) cards.insertBefore(card, card.previousElementSibling);
            if (action === 'down' && card.nextElementSibling) cards.insertBefore(card.nextElementSibling, card);
            if (action === 'duplicate') addCard({...read(card), multimedia: multimedia.get(card), id: null}, card);
            if (action === 'remove') {
                for (const item of multimedia.get(card)) if (item.file) URL.revokeObjectURL(item.url);
                card.remove();
            }
            if (action === 'option') addOption(card);
            changed();
        });
        if (after) after.after(card); else cards.append(card);
        updateSummary();
        return card;
    }

    JSON.parse(document.getElementById('campus-builder-data').textContent).forEach(data => addCard(data));
    form.querySelector('[data-builder-add]').addEventListener('click', () => {
        field(addCard(), 'enunciado').focus();
        changed();
    });
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    window.addEventListener('beforeunload', event => {
        if (dirty) { event.preventDefault(); event.returnValue = ''; }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        const payload = Object.fromEntries(new FormData(form));
        payload.preguntas = [...cards.children].map(read);
        payload.revision = form.dataset.revision || null;
        const body = new FormData();
        body.append('constructor', JSON.stringify(payload));
        body.append('_token', payload._token);
        if (form.dataset.method === 'PUT') body.append('_method', 'PUT');
        [...cards.children].forEach((card, index) => {
            for (const item of multimedia.get(card)) {
                if (item.file) body.append('archivos_nuevos[' + index + '][]', item.file);
            }
        });
        errors.hidden = true;
        cards.querySelectorAll('[data-question-error]').forEach(item => { item.textContent = ''; });
        form.querySelectorAll('[data-field-error]').forEach(item => item.remove());
        saving = true;
        submit.disabled = true;
        form.inert = true;
        status.textContent = 'Guardando…';
        try {
            const response = await fetch(form.querySelector('[data-builder-section]').value, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': payload._token},
                body,
            });
            const result = await response.json();
            if (response.ok && result.url) {
                dirty = false;
                window.location.assign(result.url);
                return;
            }
            if (response.status !== 422) throw new Error();
            errors.textContent = 'Revisa los campos indicados antes de guardar.';
            errors.hidden = false;
            for (const [name, messages] of Object.entries(result.errors || {})) {
                const match = name.match(/^preguntas\.(\d+)\./);
                const target = match ? cards.children[Number(match[1])]?.querySelector('[data-question-error]') : null;
                if (target) target.textContent += messages.join(' ') + ' ';
                else {
                    const input = form.elements.namedItem(name);
                    const message = document.createElement('small');
                    message.className = 'text-danger d-block';
                    message.dataset.fieldError = '';
                    message.textContent = messages.join(' ');
                    if (input) input.after(message); else errors.append(document.createElement('br'), message);
                }
            }
        } catch {
            errors.textContent = 'No se pudo confirmar el guardado. Revisa tu conexión y conserva esta pantalla.';
            errors.hidden = false;
        } finally {
            saving = false;
            form.inert = false;
            submit.disabled = false;
            status.textContent = 'Cambios sin guardar';
            updateSummary();
        }
    });
});
