export function limpiarCodigoEdma(valor) {
    let limpio = String(valor)
        .toUpperCase()
        .replace(/\s+/g, '')
        .replace(/-/g, '');

    if (limpio.startsWith('EDMA')) {
        limpio = limpio.substring(4);
    }

    return limpio;
}

export function formatearCodigoEdma(valor) {
    const limpio = limpiarCodigoEdma(valor);

    if (!limpio) {
        return '';
    }

    if (/^[A-Z]/.test(limpio)) {
        const letras = limpio
            .replace(/[^A-Z]/g, '')
            .substring(0, 3);

        if (letras.length < 3) {
            return letras;
        }

        if (letras !== 'DOC' && letras !== 'EMP') {
            return letras;
        }

        const numeros = limpio
            .substring(3)
            .replace(/\D/g, '')
            .substring(0, 8);

        if (numeros.length === 0) {
            return `${letras}-`;
        }

        if (numeros.length <= 4) {
            return `${letras}-${numeros}`;
        }

        return `${letras}-${numeros.substring(0, 4)}-${numeros.substring(4, 8)}`;
    }

    if (/^\d/.test(limpio)) {
        const numeros = limpio
            .replace(/\D/g, '')
            .substring(0, 8);

        if (numeros.length <= 4) {
            return numeros;
        }

        return `${numeros.substring(0, 4)}-${numeros.substring(4, 8)}`;
    }

    return '';
}

function inicializarCampoCodigoEdma(input) {
    const aplicarFormato = () => {
        input.value = formatearCodigoEdma(input.value);
        input.setSelectionRange(input.value.length, input.value.length);
    };

    input.addEventListener('input', aplicarFormato);

    if (input.value) {
        aplicarFormato();
    }
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        document
            .querySelectorAll('[data-edma-code-input]')
            .forEach(inicializarCampoCodigoEdma);
    });
}
