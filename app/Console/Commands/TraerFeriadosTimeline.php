<?php

namespace App\Console\Commands;

use App\Models\Cuenta;
use App\Models\Pais;
use App\Services\Timeline\Feriados;
use App\Support\CuentaActual;
use Illuminate\Console\Command;

/**
 * Feriados oficiales al Timeline (2026-12-07): de cada país de cada cuenta
 * activa, como sugeridos. Sin año, el siguiente (corre en diciembre).
 * Reimportar no duplica; si la API falla, avisa y sigue con el resto.
 */
class TraerFeriadosTimeline extends Command
{
    protected $signature = 'timeline:feriados
        {anio? : Año a traer (por omisión, el siguiente)}
        {--pais= : Slug de config/paises.php; por omisión, todos los de cada cuenta}';

    protected $description = 'Trae los feriados oficiales de cada país al Timeline como sugeridos';

    public function handle(Feriados $feriados): int
    {
        $anio = (int) ($this->argument('anio') ?: now()->addYear()->year);
        $codigos = collect(config('paises'))->filter(fn ($c, $slug) => ! $this->option('pais') || $slug === $this->option('pais'))
            ->mapWithKeys(fn ($c, $slug) => [$c['codigo'] => $slug]);
        if ($codigos->isEmpty()) {
            $this->error('Ese país no existe en config/paises.php.');

            return self::FAILURE;
        }

        foreach (Cuenta::where('activa', true)->get() as $cuenta) {
            CuentaActual::usar($cuenta, function () use ($cuenta, $feriados, $anio, $codigos) {
                $paises = $cuenta->paises()->whereIn('codigo', $codigos->keys())->get();
                foreach ($paises as $pais) {
                    /** @var Pais $pais */
                    $r = $feriados->traer($pais->id, $pais->codigo, $anio);
                    $r['error']
                        ? $this->warn("{$cuenta->nombre} · {$codigos[$pais->codigo]}: {$r['error']}")
                        : $this->info("{$cuenta->nombre} · {$codigos[$pais->codigo]}: {$r['nuevos']} feriados nuevos de {$anio}.");
                }
            });
        }

        return self::SUCCESS;
    }
}
