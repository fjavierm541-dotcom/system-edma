import '../../css/website/selector-talento.css';

const flags = import.meta.glob('../../../node_modules/flag-icons/flags/4x3/*.svg', {
    eager: true, query: '?url', import: 'default',
});
const form = document.getElementById('perfil-talento');
const region = form.elements.telefono_region;
const manual = form.elements.prefijo_manual;
const current = document.getElementById('prefijo-actual');
const search = document.getElementById('buscar-prefijo');
const list = form.querySelector('.talento-regiones');
const options = Array.from(region.options);
const normalize = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

function label(option) {
    // Ascensión y Tristán de Acuña pertenecen al territorio ISO SH.
    const iso = ({ AC: 'sh-ac', TA: 'sh-ta', SH: 'sh-hl' })[option.value] ?? option.value.toLowerCase();
    const flag = new Image();
    flag.alt = '';
    flag.loading = 'lazy';
    flag.width = 24;
    flag.height = 18;
    flag.className = 'me-2';
    flag.src = flags['../../../node_modules/flag-icons/flags/4x3/' + iso + '.svg'];
    return [flag, option.text];
}

function update() {
    const option = region.selectedOptions[0];
    current.replaceChildren(...label(option));
    const example = option.dataset.ejemplo;
    form.elements.telefono.placeholder = example;
    document.getElementById('ejemplo-telefono').textContent = example ? 'Ejemplo: ' + example : '';
}

function results() {
    const term = normalize(search.value.trim());
    list.replaceChildren();
    for (const option of options) {
        if (!normalize(option.text + ' ' + option.value).includes(term)) continue;
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'dropdown-item text-wrap';
        item.classList.toggle('active', option.selected);
        item.append(...label(option));
        item.addEventListener('click', () => {
            region.value = option.value;
            manual.value = '1';
            update();
            current.focus();
        });
        list.append(item);
    }
    if (!list.childElementCount) list.textContent = 'Sin coincidencias';
    list.scrollTop = 0;
}

region.hidden = true;
current.hidden = false;
current.addEventListener('shown.bs.dropdown', () => {
    search.value = '';
    results();
    search.focus();
});
search.addEventListener('input', results);
search.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === 'ArrowDown') {
        event.preventDefault();
        event.stopPropagation();
        const first = list.querySelector('button');
        if (event.key === 'Enter') first?.click();
        else first?.focus();
    }
});
form.elements.pais_nacionalidad_id.addEventListener('change', event => {
    const iso = event.target.selectedOptions[0]?.dataset.iso;
    if (manual.value !== '1' && options.some(option => option.value === iso)) {
        region.value = iso;
        update();
    }
});
update();

const cv = form.elements.cv;
const detail = document.getElementById('cv-detalle');
const replace = document.getElementById('cv-reemplazar');
replace.addEventListener('click', () => cv.click());
cv.addEventListener('change', () => {
    const file = cv.files[0];
    let error = '';
    if (file && !/\.pdf$/i.test(file.name)) error = 'Selecciona un archivo con extensión .pdf.';
    else if (file?.size > 5242880) error = 'El PDF no puede superar los 5 MiB.';
    else if (file?.size === 0) error = 'El archivo está vacío.';
    cv.setCustomValidity(error);
    cv.classList.toggle('is-invalid', Boolean(error));
    const feedback = cv.nextElementSibling;
    if (feedback.classList.contains('invalid-feedback')) feedback.hidden = true;
    detail.classList.toggle('text-danger', Boolean(error));
    if (!file) {
        detail.textContent = 'Selecciona tu PDF.';
        return;
    }
    const size = file.size > 5242880 || file.size < 1024
        ? file.size.toLocaleString('es-HN') + ' bytes'
        : file.size < 1048576 ? (file.size / 1024).toFixed(1) + ' KiB' : (file.size / 1048576).toFixed(2) + ' MiB';
    detail.textContent = [file.name, size, error].filter(Boolean).join(' · ');
    replace.hidden = !file;
});

const submit = form.querySelector('button[type=submit]');
const status = document.getElementById('envio-talento');
form.addEventListener('submit', event => {
    if (submit.disabled) return event.preventDefault();
    submit.disabled = true;
    status.textContent = 'Enviando…';
});
window.addEventListener('pageshow', () => {
    update();
    submit.disabled = false;
    status.textContent = '';
});
