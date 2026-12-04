import { svgMonstruo } from '@/Components/Asistente/monstruos';

// Monstruos del tour (2026-12-07): los mismos dibujos del Asistente (con su
// gorro de temporada), en la firma que espera el motor del tour.
export function dibujarMonstruo(nombre, tam = 64) {
    return `<svg viewBox="0 0 60 60" width="${tam}" height="${tam}" aria-hidden="true" focusable="false" style="overflow:visible">${svgMonstruo(nombre)}</svg>`;
}
