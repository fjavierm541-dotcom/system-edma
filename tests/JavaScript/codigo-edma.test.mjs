import assert from 'node:assert/strict';
import {
    formatearCodigoEdma,
    limpiarCodigoEdma,
} from '../../resources/js/auth/codigo-edma.js';

const casos = new Map([
    ['doc20260001', 'DOC-2026-0001'],
    ['20260001', '2026-0001'],
    ['emp20261234', 'EMP-2026-1234'],
    ['EDMA-DOC-2026-0001', 'DOC-2026-0001'],
    ['edma-2026-0001', '2026-0001'],
    [' d o c - 2 0 2 6 - 0 0 0 1 ', 'DOC-2026-0001'],
    ['DOC', 'DOC-'],
    ['doc202', 'DOC-202'],
    ['2026', '2026'],
    ['2026000', '2026-000'],
    ['DOC-2026-001', 'DOC-2026-001'],
    ['DOC20260001999', 'DOC-2026-0001'],
    ['20260001999', '2026-0001'],
    ['', ''],
]);

for (const [entrada, esperado] of casos) {
    assert.equal(formatearCodigoEdma(entrada), esperado, entrada);
}

assert.equal(limpiarCodigoEdma('edma-doc-2026-0001'), 'DOC20260001');
assert.equal(formatearCodigoEdma('@@@'), '');
assert.equal(formatearCodigoEdma('abc20260001'), 'ABC');

console.log(`Código EDMA: ${casos.size + 3} casos aprobados.`);
