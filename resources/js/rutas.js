import { usePage } from '@inertiajs/vue3';

// URLs del dashboard por cuenta y país (multi-cuenta, 2026-11-04):
// /{cuenta}/pais/{pais}/... Sin cuenta explícita usa la actual de la página
// (prop compartido `cuentaActual`, ver HandleInertiaRequests).
export function cuentaActualSlug() {
    return usePage().props.cuentaActual?.slug ?? 'tada';
}

export function urlPais(pais, resto = '', cuenta = null) {
    return `/${cuenta ?? cuentaActualSlug()}/pais/${pais}${resto}`;
}

// Nombre del país para mostrar ("México", no el slug "mexico") -- 2026-12-04.
// Sale de las cuentas del usuario (prop compartido `misCuentas`); el respaldo
// cubre las pantallas que no lo traen.
const NOMBRES_PAIS = { ecuador: 'Ecuador', mexico: 'México', panama: 'Panamá', peru: 'Perú' };

export function nombrePais(slug) {
    for (const c of usePage().props.misCuentas ?? []) {
        const p = (c.paises ?? []).find((x) => x.id === slug);
        if (p?.nombre) return p.nombre;
    }
    return NOMBRES_PAIS[slug] ?? (slug ? slug.charAt(0).toUpperCase() + slug.slice(1) : '');
}
