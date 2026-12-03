// Convierte cualquier error de una carga (respuesta del servidor, sesión
// vencida, sin internet...) en { titulo, mensaje, accion } para
// AvisoErrorCarga.vue -- nunca un texto técnico suelto (2026-12-02).
// El servidor ya manda `explicacion` para los errores de Meta/TikTok/
// AppsFlyer/base de datos (ver App\Support\ErrorImportacion).
export function explicarError(err, porDefecto = 'No se pudo completar la carga.') {
    const r = err?.response;
    const data = r?.data ?? {};

    if (data.explicacion) {
        return { ...data.explicacion, pausaHasta: data.pausaHasta ?? null, puedeReintentar: !!data.puedeReintentar };
    }
    if (!r) {
        return {
            titulo: 'Sin conexión',
            mensaje: 'No pudimos comunicarnos con el dashboard.',
            accion: 'Revisa tu internet y vuelve a intentarlo.',
        };
    }
    if (r.status === 419) {
        return {
            titulo: 'Tu sesión expiró',
            mensaje: 'Pasó un rato sin actividad y la sesión se cerró por seguridad.',
            accion: 'Recarga la página y vuelve a intentarlo.',
        };
    }
    if (r.status === 429) {
        return {
            titulo: 'Demasiados intentos seguidos',
            mensaje: 'Se hicieron varios intentos en muy poco tiempo.',
            accion: 'Espera un minuto y vuelve a intentarlo una sola vez.',
        };
    }
    if (r.status === 413) {
        return {
            titulo: 'El archivo es demasiado grande',
            mensaje: 'El archivo pesa más de 30 MB.',
            accion: 'Exporta el CSV por un rango más corto o filtrado por país.',
        };
    }
    if (r.status >= 500) {
        return {
            titulo: 'Algo falló en el dashboard',
            mensaje: 'Ocurrió un error inesperado y no se completó la acción.',
            accion: 'Reintenta en un momento. Si se repite, avísale al equipo de desarrollo.',
        };
    }

    const validacion = data.errors ? Object.values(data.errors).flat()[0] : null;

    return { titulo: 'No se pudo completar la carga', mensaje: validacion || data.error || data.message || porDefecto, accion: '' };
}

export function horaCorta(iso) {
    return new Date(iso).toLocaleTimeString('es-MX', { hour: 'numeric', minute: '2-digit' });
}
