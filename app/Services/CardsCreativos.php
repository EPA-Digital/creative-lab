<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Cards de creativos de un mes, compartidas por Análisis creativo y el
 * Asistente (2026-12-04) -- así el chat da exactamente los mismos números
 * que la pestaña.
 */
final class CardsCreativos
{
    /**
     * Arma las "cards" (forma que espera VentaRealYAgrupacion::agruparPorArteYFunnel)
     * a partir de Creativo+Resultado(mes) ya cargados -- una card por Ad ID,
     * SIN consolidar todavía (eso lo hace el caller). cac/cpo/cpi/ctr/cpm YA
     * vienen calculados en `resultados` -- se pasan tal cual porque un
     * creativo que NO se agrupa con nadie (arte/funnel null, o único en su
     * grupo) sale de agruparPorArteYFunnel() sin tocar, y necesita esos
     * campos ya resueltos.
     *
     * @return list<array<string, mixed>>
     */
    public static function desdeMes(Collection $creativos): array
    {
        return $creativos->map(function ($c) {
            $r = $c->resultados->first();

            return [
                'id' => $c->id,
                'adId' => $c->ad_id,
                'adIdMostrable' => $c->ad_id,
                'arte' => $c->nombre_comun,
                'etapaFunnel' => $c->funnel ?? 'Sin clasificar',
                'plataforma' => $c->plataforma,
                'tipoCuenta' => $c->tipo_cuenta,
                // Clasificación propia de la cuenta (null en TaDa).
                'funnelPropio' => $c->funnel_propio,
                'tipoCampania' => $c->tipo_campania,
                'tipoCampaniaNombre' => $c->tipo_campania_nombre,
                'formato' => $c->formato,
                'imageUrl' => $c->imagen_url ?? '',
                'adNameShort' => $c->nombre_completo,
                'campaignName' => $c->nombre_campania ?? '',
                'copyBodies' => ! empty($c->copy['texto'] ?? null) ? [$c->copy['texto']] : [],
                'nombreAmigable' => $c->nombre_amigable,
                'secondaryStatusApi' => null,
                'cost' => $r?->cost !== null ? (float) $r->cost : null,
                'impressions' => $r?->impressions,
                'clicks' => $r?->clicks,
                'installs' => $r?->installs,
                'newCustomers' => $r?->nc,
                'orders' => $r?->orders,
                'ncReal' => $r?->nc,
                'ordersReal' => $r?->orders,
                'cac' => $r?->cac !== null ? (float) $r->cac : null,
                'cpo' => $r?->cpo !== null ? (float) $r->cpo : null,
                'cpi' => $r?->cpi !== null ? (float) $r->cpi : null,
                'ctr' => $r?->ctr !== null ? (float) $r->ctr : null,
                'cpm' => $r?->cpm !== null ? (float) $r->cpm : null,
                'tieneMeta' => $r?->tiene_meta ?? false,
            ];
        })->all();
    }
}
